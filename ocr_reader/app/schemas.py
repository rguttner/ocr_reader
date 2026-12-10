from pydantic import BaseModel, Field


class TextBlock(BaseModel):
    text: str
    confidence: float = Field(ge=0, le=1)
    coordinates: list[list[int]] = Field(min_length=4, max_length=4)


class OcrResponse(BaseModel):
    success: bool
    model_name: str
    full_text: str
    text_blocks: list[TextBlock]


class HealthResponse(BaseModel):
    status: str
    service: str
    model_loaded: bool
