<?php

declare(strict_types=1);

namespace App\Services;

use finfo;
use RuntimeException;

final class ImageUploadService
{
    private const MAX_FILE_SIZE = 10 * 1024 * 1024;
    private const ALLOWED_MIME_TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
    ];

    public function __construct(private readonly string $uploadDirectory)
    {
    }

    /**
     * @param array<string, mixed> $file
     * @return array{filename: string, filepath: string, mime_type: string, file_size: int}
     */
    public function store(array $file): array
    {
        $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($error !== UPLOAD_ERR_OK) {
            $status = $error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE ? 413 : 400;
            throw new UploadException(
                $status === 413 ? 'Soubor překračuje limit 10 MB.' : 'Soubor se nepodařilo nahrát.',
                $status
            );
        }

        $temporaryPath = $file['tmp_name'] ?? null;
        if (!is_string($temporaryPath) || !is_uploaded_file($temporaryPath)) {
            throw new UploadException('Nahraný soubor není platný.', 400);
        }

        $fileSize = filesize($temporaryPath);
        if ($fileSize === false || $fileSize === 0) {
            throw new UploadException('Nahraný soubor je prázdný.', 400);
        }
        if ($fileSize > self::MAX_FILE_SIZE) {
            throw new UploadException('Soubor překračuje limit 10 MB.', 413);
        }

        $detectedMimeType = (new finfo(FILEINFO_MIME_TYPE))->file($temporaryPath);
        if (!is_string($detectedMimeType) || !isset(self::ALLOWED_MIME_TYPES[$detectedMimeType])) {
            throw new UploadException('Podporované jsou pouze obrázky JPG a PNG.', 415);
        }

        $imageInfo = getimagesize($temporaryPath);
        if ($imageInfo === false || ($imageInfo['mime'] ?? null) !== $detectedMimeType) {
            throw new UploadException('Soubor neobsahuje platný obrázek.', 400);
        }

        if (!is_dir($this->uploadDirectory) && !mkdir($this->uploadDirectory, 0750, true) && !is_dir($this->uploadDirectory)) {
            throw new RuntimeException('Upload directory could not be created.');
        }

        $storedName = bin2hex(random_bytes(16)) . '.' . self::ALLOWED_MIME_TYPES[$detectedMimeType];
        $destination = $this->uploadDirectory . DIRECTORY_SEPARATOR . $storedName;
        if (!move_uploaded_file($temporaryPath, $destination)) {
            throw new RuntimeException('Uploaded file could not be moved to storage.');
        }

        $originalName = (string) ($file['name'] ?? 'image');
        $originalName = basename(str_replace('\\', '/', str_replace("\0", '', $originalName)));
        $originalName = substr($originalName, 0, 255);
        if (preg_match('//u', $originalName) !== 1) {
            $originalName = 'image';
        }

        return [
            'filename' => $originalName !== '' ? $originalName : 'image',
            'filepath' => 'uploads/' . $storedName,
            'mime_type' => $detectedMimeType,
            'file_size' => $fileSize,
        ];
    }

    public function absolutePath(string $relativePath): string
    {
        if (!str_starts_with($relativePath, 'uploads/')) {
            throw new RuntimeException('Stored image path is invalid.');
        }

        $filename = substr($relativePath, strlen('uploads/'));
        if ($filename === '' || basename($filename) !== $filename) {
            throw new RuntimeException('Stored image path is invalid.');
        }

        return $this->uploadDirectory . DIRECTORY_SEPARATOR . $filename;
    }

    public function delete(string $relativePath): void
    {
        $path = $this->absolutePath($relativePath);
        if (is_file($path) && !unlink($path)) {
            throw new RuntimeException('Stored image could not be deleted.');
        }
    }

    /** @return array{width: int, height: int} */
    public function dimensions(string $relativePath): array
    {
        $path = $this->absolutePath($relativePath);
        $size = getimagesize($path);
        if ($size === false) {
            throw new RuntimeException('Stored image could not be read.');
        }

        return ['width' => $size[0], 'height' => $size[1]];
    }
}
