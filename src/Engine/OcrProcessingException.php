<?php

declare(strict_types=1);

namespace App\Engine;

use RuntimeException;
use Throwable;

final class OcrProcessingException extends RuntimeException
{
    public function __construct(
        public readonly ?int $analysisId,
        Throwable $previous
    ) {
        parent::__construct('OCR processing failed.', 0, $previous);
    }
}
