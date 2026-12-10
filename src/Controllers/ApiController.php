<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Engine\AnalysisDeletionException;
use App\Engine\AnalysisEngine;
use App\Engine\OcrProcessingException;
use App\Engine\OcrWorkflow;
use App\Http\JsonResponder;
use App\Services\UploadException;

final class ApiController
{
    public function __construct(
        private readonly OcrWorkflow $ocr,
        private readonly AnalysisEngine $analysis
    ) {
    }

    public function upload(): never
    {
        if (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
            $contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
            $status = $contentLength > 10 * 1024 * 1024 ? 413 : 400;
            JsonResponder::send([
                'error' => $status === 413 ? 'Soubor překračuje limit 10 MB.' : 'Vyberte obrázek.',
            ], $status);
        }

        try {
            JsonResponder::send($this->ocr->upload($_FILES['file']), 201);
        } catch (UploadException $error) {
            JsonResponder::send(['error' => $error->getMessage()], $error->httpStatus);
        } catch (OcrProcessingException $error) {
            JsonResponder::send([
                'error' => $error->analysisId === null
                    ? 'Analýzu se nepodařilo uložit.'
                    : 'OCR služba analýzu nedokončila. Zkuste to prosím znovu.',
                'id' => $error->analysisId,
            ], $error->analysisId === null ? 500 : 502);
        }
    }

    public function listAnalyses(): never
    {
        $perPage = $this->queryInteger('per_page', 20, 1, 100);
        $maxPage = intdiv(PHP_INT_MAX, $perPage) + 1;
        $page = $this->queryInteger('page', 1, 1, $maxPage);

        JsonResponder::send($this->analysis->apiHistory($perPage, $page));
    }

    public function showAnalysis(int $id): never
    {
        $analysis = $this->analysis->findAnalysis($id);
        if ($analysis === null) {
            JsonResponder::send(['error' => 'Analýza nebyla nalezena.'], 404);
        }

        unset($analysis['filepath']);
        JsonResponder::send(['data' => $analysis]);
    }

    public function showImage(int $id): never
    {
        $image = $this->analysis->image($id);
        if ($image === null) {
            JsonResponder::send(['error' => 'Obrázek analýzy nebyl nalezen.'], 404);
        }

        header('Content-Type: ' . $image['mime_type']);
        header('Content-Length: ' . filesize($image['path']));
        header('Content-Disposition: inline');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=3600');
        readfile($image['path']);
        exit;
    }

    public function deleteAnalysis(int $id): never
    {
        try {
            if (!$this->analysis->delete($id)) {
                JsonResponder::send(['error' => 'Analýza nebyla nalezena.'], 404);
            }
        } catch (AnalysisDeletionException $error) {
            JsonResponder::send(['error' => $error->getMessage()], 500);
        }

        JsonResponder::send(['deleted' => true]);
    }

    private function queryInteger(string $name, int $default, int $minimum, int $maximum): int
    {
        if (!isset($_GET[$name])) {
            return $default;
        }

        $value = filter_var($_GET[$name], FILTER_VALIDATE_INT);
        if ($value === false || $value < $minimum || $value > $maximum) {
            JsonResponder::send(['error' => sprintf('Parametr %s má neplatnou hodnotu.', $name)], 400);
        }

        return $value;
    }
}
