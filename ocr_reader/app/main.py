import hmac
import logging
from contextlib import asynccontextmanager
from io import BytesIO
from typing import AsyncIterator

import numpy as np
from fastapi import Depends, FastAPI, File, Header, HTTPException, UploadFile
from fastapi.concurrency import run_in_threadpool
from PIL import Image, UnidentifiedImageError

from app.config import AI_API_KEY, MAX_UPLOAD_BYTES
from app.ocr_engine import OcrEngine
from app.schemas import HealthResponse, OcrResponse

logging.basicConfig(level=logging.INFO)
logger = logging.getLogger(__name__)


@asynccontextmanager
async def lifespan(app: FastAPI) -> AsyncIterator[None]:
    app.state.ocr_engine = OcrEngine()
    yield


app = FastAPI(title="Smart OCR Analyzer AI Service", lifespan=lifespan)


def verify_api_key(x_api_key: str | None = Header(default=None)) -> None:
    if x_api_key is None or not hmac.compare_digest(x_api_key, AI_API_KEY):
        raise HTTPException(status_code=401, detail="Invalid or missing API key")


@app.get("/health", response_model=HealthResponse)
async def health() -> HealthResponse:
    return HealthResponse(
        status="ok",
        service="smart-ocr-analyzer",
        model_loaded=getattr(app.state, "ocr_engine", None) is not None,
    )


@app.post("/ocr", response_model=OcrResponse, dependencies=[Depends(verify_api_key)])
async def recognize(file: UploadFile = File(...)) -> OcrResponse:
    contents = await file.read(MAX_UPLOAD_BYTES + 1)
    if not contents:
        raise HTTPException(status_code=400, detail="The uploaded image is empty")
    if len(contents) > MAX_UPLOAD_BYTES:
        raise HTTPException(status_code=413, detail="Image exceeds the 10 MB limit")

    try:
        with Image.open(BytesIO(contents)) as source:
            if source.format not in {"JPEG", "PNG"}:
                raise HTTPException(status_code=415, detail="Only JPG and PNG images are supported")
            source.verify()

        with Image.open(BytesIO(contents)) as source:
            if source.width * source.height > 50_000_000:
                raise HTTPException(status_code=413, detail="Image dimensions are too large")
            image = np.asarray(source.convert("RGB"))[:, :, ::-1].copy()
    except HTTPException:
        raise
    except (UnidentifiedImageError, OSError, Image.DecompressionBombError) as error:
        raise HTTPException(status_code=400, detail="The uploaded file is not a valid image") from error

    try:
        return await run_in_threadpool(app.state.ocr_engine.analyze, image)
    except Exception as error:
        logger.exception("OCR inference failed")
        raise HTTPException(status_code=500, detail="OCR processing failed") from error
