<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\OcrRepository;
use App\Services\ImageUploadService;
use App\Services\PythonApiService;
use App\Services\UploadException;
use Throwable;

final class ApiController
{
    public function __construct(
        private readonly OcrRepository $repository,
        private readonly ImageUploadService $imageUpload,
        private readonly PythonApiService $pythonApi
    ) {
    }

    public function upload(): never
    {
        if (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
            $contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
            $status = $contentLength > 10 * 1024 * 1024 ? 413 : 400;
            $this->respond(['error' => $status === 413 ? 'Soubor překračuje limit 10 MB.' : 'Vyberte obrázek.'], $status);
        }

        $storedImage = null;
        $analysisId = null;
        try {
            $storedImage = $this->imageUpload->store($_FILES['file']);
            $analysisId = $this->repository->createAnalysis($storedImage);

            $result = $this->pythonApi->recognize(
                $this->imageUpload->absolutePath($storedImage['filepath'])
            );
            $this->repository->completeAnalysis(
                $analysisId,
                $result['full_text'],
                $result['model_name'],
                $result['text_blocks']
            );

            $this->respond([
                'id' => $analysisId,
                'status' => 'completed',
                'full_text' => $result['full_text'],
                'text_blocks' => $result['text_blocks'],
            ], 201);
        } catch (UploadException $error) {
            if ($storedImage !== null && $analysisId === null) {
                $this->removeStoredFile($storedImage['filepath']);
            }
            $this->respond(['error' => $error->getMessage()], $error->httpStatus);
        } catch (Throwable $error) {
            error_log(sprintf('OCR analysis failed: %s', $error->getMessage()));

            if ($analysisId !== null) {
                try {
                    $this->repository->failAnalysis(
                        $analysisId,
                        'OCR zpracování se nezdařilo. Zkuste to prosím znovu.'
                    );
                } catch (Throwable $statusError) {
                    error_log(sprintf('Could not mark OCR analysis %d as failed: %s', $analysisId, $statusError->getMessage()));
                }
            } elseif ($storedImage !== null) {
                $this->removeStoredFile($storedImage['filepath']);
            }

            $this->respond([
                'error' => $analysisId === null
                    ? 'Analýzu se nepodařilo uložit.'
                    : 'OCR služba analýzu nedokončila. Zkuste to prosím znovu.',
                'id' => $analysisId,
            ], $analysisId === null ? 500 : 502);
        }
    }

    public function listAnalyses(): never
    {
        $perPage = $this->queryInteger('per_page', 20, 1, 100);
        $maxPage = intdiv(PHP_INT_MAX, $perPage) + 1;
        $page = $this->queryInteger('page', 1, 1, $maxPage);
        $analyses = $this->repository->listAnalyses($perPage, ($page - 1) * $perPage);

        $this->respond([
            'data' => $analyses,
            'page' => $page,
            'per_page' => $perPage,
        ]);
    }

    public function showAnalysis(int $id): never
    {
        $analysis = $this->repository->findAnalysis($id);
        if ($analysis === null) {
            $this->respond(['error' => 'Analýza nebyla nalezena.'], 404);
        }

        unset($analysis['filepath']);
        $this->respond(['data' => $analysis]);
    }

    public function showImage(int $id): never
    {
        $analysis = $this->repository->findAnalysis($id);
        if ($analysis === null) {
            $this->respond(['error' => 'Analýza nebyla nalezena.'], 404);
        }

        $path = $this->imageUpload->absolutePath((string) $analysis['filepath']);
        if (!is_file($path)) {
            $this->respond(['error' => 'Obrázek analýzy nebyl nalezen.'], 404);
        }

        header('Content-Type: ' . $analysis['mime_type']);
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: inline');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=3600');
        readfile($path);
        exit;
    }

    public function deleteAnalysis(int $id): never
    {
        $filepath = $this->repository->deleteAnalysis($id);
        if ($filepath === null) {
            $this->respond(['error' => 'Analýza nebyla nalezena.'], 404);
        }

        try {
            $this->imageUpload->delete($filepath);
        } catch (Throwable $error) {
            error_log(sprintf('Could not delete image for OCR analysis %d: %s', $id, $error->getMessage()));
            $this->respond(['error' => 'Analýza byla smazána, ale obrázek se nepodařilo odstranit.'], 500);
        }

        $this->respond(['deleted' => true]);
    }

    private function queryInteger(string $name, int $default, int $minimum, int $maximum): int
    {
        if (!isset($_GET[$name])) {
            return $default;
        }

        $value = filter_var($_GET[$name], FILTER_VALIDATE_INT);
        if ($value === false || $value < $minimum || $value > $maximum) {
            $this->respond(['error' => sprintf('Parametr %s má neplatnou hodnotu.', $name)], 400);
        }

        return $value;
    }

    private function removeStoredFile(string $filepath): void
    {
        try {
            $this->imageUpload->delete($filepath);
        } catch (Throwable $error) {
            error_log(sprintf('Could not remove unreferenced upload: %s', $error->getMessage()));
        }
    }

    /** @param array<string, mixed> $data */
    private function respond(array $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
}
