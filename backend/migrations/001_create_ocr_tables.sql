CREATE TABLE ocr_analyses (
    id BIGSERIAL PRIMARY KEY,
    filename VARCHAR(255) NOT NULL,
    filepath VARCHAR(500) NOT NULL,
    mime_type VARCHAR(100) NOT NULL,
    file_size BIGINT NOT NULL CHECK (file_size >= 0),
    status VARCHAR(20) NOT NULL CHECK (status IN ('processing', 'completed', 'failed')),
    full_text TEXT,
    model_name VARCHAR(100),
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at TIMESTAMP NULL,
    error_message TEXT NULL
);

CREATE INDEX idx_ocr_analyses_created_at ON ocr_analyses (created_at DESC);
CREATE INDEX idx_ocr_analyses_status ON ocr_analyses (status);

CREATE TABLE ocr_text_blocks (
    id BIGSERIAL PRIMARY KEY,
    analysis_id BIGINT NOT NULL REFERENCES ocr_analyses (id) ON DELETE CASCADE,
    text TEXT NOT NULL,
    confidence NUMERIC(6, 5) CHECK (confidence IS NULL OR (confidence >= 0 AND confidence <= 1)),
    coordinates JSONB,
    position_order INTEGER NOT NULL CHECK (position_order >= 0)
);

CREATE INDEX idx_ocr_text_blocks_analysis_order ON ocr_text_blocks (analysis_id, position_order);
