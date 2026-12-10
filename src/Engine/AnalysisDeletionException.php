<?php

declare(strict_types=1);

namespace App\Engine;

use RuntimeException;
use Throwable;

final class AnalysisDeletionException extends RuntimeException
{
    public function __construct(int $analysisId, Throwable $previous)
    {
        parent::__construct(
            'Analýza byla smazána, ale obrázek se nepodařilo odstranit.',
            0,
            $previous
        );
    }
}
