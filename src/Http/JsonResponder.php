<?php

declare(strict_types=1);

namespace App\Http;

final class JsonResponder
{
    /** @param array<string, mixed> $data */
    public static function send(array $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
}
