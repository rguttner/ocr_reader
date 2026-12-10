import os
from pathlib import Path

from dotenv import load_dotenv

load_dotenv(Path(__file__).resolve().parents[1] / ".env")

AI_API_KEY = os.getenv("AI_API_KEY", "")
OCR_LANG = os.getenv("OCR_LANG", "cs")
OCR_MODEL_NAME = os.getenv("OCR_MODEL_NAME", "PP-OCRv6_medium")
MAX_UPLOAD_BYTES = int(os.getenv("MAX_UPLOAD_BYTES", str(10 * 1024 * 1024)))

if not AI_API_KEY:
    raise RuntimeError("AI_API_KEY must be configured in ocr_reader/.env")
if MAX_UPLOAD_BYTES <= 0:
    raise RuntimeError("MAX_UPLOAD_BYTES must be a positive integer")
