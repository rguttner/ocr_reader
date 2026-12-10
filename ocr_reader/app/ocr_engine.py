import json
import logging
import math
from collections.abc import Mapping, Sequence
from typing import Any

from app.config import OCR_LANG, OCR_MODEL_NAME
from app.schemas import OcrResponse, TextBlock

logger = logging.getLogger(__name__)


def _to_list(value: Any) -> list[Any]:
    if hasattr(value, "tolist"):
        value = value.tolist()
    return list(value) if isinstance(value, Sequence) else []


def _page_data(result: Any) -> Mapping[str, Any]:
    raw = getattr(result, "json", result)
    if callable(raw):
        raw = raw()
    if isinstance(raw, str):
        raw = json.loads(raw)
    if not isinstance(raw, Mapping):
        raise ValueError("PaddleOCR returned an invalid result")

    data = raw.get("res", raw)
    if not isinstance(data, Mapping):
        raise ValueError("PaddleOCR returned an invalid result payload")
    return data


def normalize_results(results: Sequence[Any], model_name: str) -> OcrResponse:
    blocks: list[TextBlock] = []

    for result in results:
        page = _page_data(result)
        texts = _to_list(page.get("rec_texts"))
        scores = _to_list(page.get("rec_scores"))
        raw_polygons = page.get("rec_polys")
        if raw_polygons is None:
            raw_polygons = page.get("dt_polys")
        polygons = _to_list(raw_polygons)
        if len(texts) != len(scores) or len(texts) != len(polygons):
            raise ValueError("PaddleOCR returned mismatched text, score, and polygon results")

        for text, score, polygon in zip(texts, scores, polygons):
            normalized_text = str(text).strip()
            if not normalized_text:
                continue

            points = _to_list(polygon)
            if len(points) != 4:
                logger.warning("Skipping OCR block with a non-quadrilateral polygon")
                continue

            coordinates: list[list[int]] = []
            for point in points:
                xy = _to_list(point)
                if len(xy) != 2 or not all(math.isfinite(float(value)) for value in xy):
                    break
                coordinates.append([int(round(float(xy[0]))), int(round(float(xy[1])))])
            if len(coordinates) != 4:
                logger.warning("Skipping OCR block with invalid polygon coordinates")
                continue

            confidence = float(score)
            if not math.isfinite(confidence) or not 0 <= confidence <= 1:
                logger.warning("Skipping OCR block with an invalid confidence score")
                continue

            blocks.append(
                TextBlock(
                    text=normalized_text,
                    confidence=confidence,
                    coordinates=coordinates,
                )
            )

    return OcrResponse(
        success=True,
        model_name=model_name,
        full_text="\n".join(block.text for block in blocks),
        text_blocks=blocks,
    )


class OcrEngine:
    def __init__(self) -> None:
        from paddleocr import PaddleOCR

        self.pipeline = PaddleOCR(
            lang=OCR_LANG,
            ocr_version="PP-OCRv6",
            use_doc_orientation_classify=False,
            use_doc_unwarping=False,
            use_textline_orientation=False,
        )

    def analyze(self, image: Any) -> OcrResponse:
        results = self.pipeline.predict(image)
        return normalize_results(results, OCR_MODEL_NAME)
