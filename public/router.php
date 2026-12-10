<?php

declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$documentRoot = realpath(__DIR__);
$file = realpath(__DIR__ . DIRECTORY_SEPARATOR . str_replace(
    ['/', '\\'],
    DIRECTORY_SEPARATOR,
    ltrim((string) $path, '/\\')
));

if (
    $file !== false
    && $documentRoot !== false
    && str_starts_with($file, $documentRoot . DIRECTORY_SEPARATOR)
    && is_file($file)
) {
    return false;
}

require __DIR__ . '/index.php';
