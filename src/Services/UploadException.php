<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

final class UploadException extends RuntimeException
{
    public function __construct(string $message, public readonly int $httpStatus)
    {
        parent::__construct($message);
    }
}
