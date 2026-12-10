import os
from io import BytesIO
from types import SimpleNamespace

import pytest
from fastapi.testclient import TestClient
from PIL import Image

os.environ.setdefault("AI_API_KEY", "test-only-key")

from app import main
from app.config import MAX_UPLOAD_BYTES
from app.ocr_engine import normalize_results
from app.schemas import OcrResponse


class FakeEngine:
    def analyze(self, image: object) -> OcrResponse:
        return OcrResponse(
            success=True,
            model_name="PP-OCRv6_medium",
            full_text="",
            text_blocks=[],
        )


@pytest.fixture
def client(monkeypatch: pytest.MonkeyPatch) -> TestClient:
    monkeypatch.setattr(main, "OcrEngine", FakeEngine)
    with TestClient(main.app) as test_client:
        yield test_client


def png_bytes() -> bytes:
    image = Image.new("RGB", (4, 4), "white")
    output = BytesIO()
    image.save(output, format="PNG")
    return output.getvalue()


def gif_bytes() -> bytes:
    image = Image.new("RGB", (4, 4), "white")
    output = BytesIO()
    image.save(output, format="GIF")
    return output.getvalue()


def jpeg_bytes() -> bytes:
    image = Image.new("RGB", (4, 4), "white")
    output = BytesIO()
    image.save(output, format="JPEG")
    return output.getvalue()


def test_normalize_results_preserves_czech_text_and_quadrilateral() -> None:
    result = SimpleNamespace(
        json={
            "res": {
                "rec_texts": ["Celkem 485 Kč"],
                "rec_scores": [0.98],
                "rec_polys": [[[10, 20], [90, 20], [90, 45], [10, 45]]],
            }
        }
    )

    response = normalize_results([result], "PP-OCRv6_medium")

    assert response.success is True
    assert response.full_text == "Celkem 485 Kč"
    assert response.text_blocks[0].coordinates == [
        [10, 20],
        [90, 20],
        [90, 45],
        [10, 45],
    ]


def test_normalize_results_omits_blank_text_and_invalid_polygons() -> None:
    result = SimpleNamespace(
        json={
            "res": {
                "rec_texts": [" ", "Platba kartou"],
                "rec_scores": [0.9, 0.8],
                "rec_polys": [
                    [[0, 0], [1, 0], [1, 1], [0, 1]],
                    [[0, 0], [1, 0], [1, 1]],
                ],
            }
        }
    )

    response = normalize_results([result], "PP-OCRv6_medium")

    assert response.full_text == ""
    assert response.text_blocks == []


def test_normalize_results_rejects_malformed_payload() -> None:
    with pytest.raises(ValueError, match="invalid result"):
        normalize_results([SimpleNamespace(json={"res": None})], "PP-OCRv6_medium")


def test_health_reports_loaded_model(client: TestClient) -> None:
    response = client.get("/health")

    assert response.status_code == 200
    assert response.json()["model_loaded"] is True


def test_ocr_requires_internal_api_key(client: TestClient) -> None:
    response = client.post("/ocr", files={"file": ("sample.png", png_bytes(), "image/png")})

    assert response.status_code == 401


def test_ocr_accepts_valid_image_and_empty_text(client: TestClient) -> None:
    response = client.post(
        "/ocr",
        headers={"X-API-Key": os.environ["AI_API_KEY"]},
        files={"file": ("sample.png", png_bytes(), "image/png")},
    )

    assert response.status_code == 200
    assert response.json()["success"] is True
    assert response.json()["full_text"] == ""
    assert response.json()["text_blocks"] == []


def test_ocr_accepts_jpeg(client: TestClient) -> None:
    response = client.post(
        "/ocr",
        headers={"X-API-Key": os.environ["AI_API_KEY"]},
        files={"file": ("sample.jpg", jpeg_bytes(), "image/jpeg")},
    )

    assert response.status_code == 200
    assert response.json()["success"] is True


def test_ocr_rejects_unsupported_and_invalid_image(client: TestClient) -> None:
    headers = {"X-API-Key": os.environ["AI_API_KEY"]}
    unsupported = client.post(
        "/ocr",
        headers=headers,
        files={"file": ("image.gif", gif_bytes(), "image/gif")},
    )
    invalid = client.post(
        "/ocr",
        headers=headers,
        files={"file": ("broken.png", b"not an image", "image/png")},
    )

    assert unsupported.status_code == 415
    assert invalid.status_code == 400


def test_ocr_rejects_empty_and_oversized_uploads(client: TestClient) -> None:
    headers = {"X-API-Key": os.environ["AI_API_KEY"]}
    empty = client.post("/ocr", headers=headers, files={"file": ("empty.png", b"", "image/png")})
    oversized = client.post(
        "/ocr",
        headers=headers,
        files={"file": ("large.png", b"x" * (MAX_UPLOAD_BYTES + 1), "image/png")},
    )

    assert empty.status_code == 400
    assert oversized.status_code == 413


def test_ocr_failure_is_reported_as_server_error(client: TestClient) -> None:
    class BrokenEngine:
        def analyze(self, image: object) -> OcrResponse:
            raise RuntimeError("model failure")

    main.app.state.ocr_engine = BrokenEngine()
    response = client.post(
        "/ocr",
        headers={"X-API-Key": os.environ["AI_API_KEY"]},
        files={"file": ("sample.png", png_bytes(), "image/png")},
    )

    assert response.status_code == 500
    assert response.json()["detail"] == "OCR processing failed"
