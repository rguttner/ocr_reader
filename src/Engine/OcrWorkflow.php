<?php

declare(strict_types=1);

namespace App\Engine;

use App\Repositories\OcrRepository;
use App\Services\ImageUploadService;
use App\Services\PythonApiService;
use App\Services\UploadException;
use Throwable;

final class OcrWorkflow
{
    public function __construct(
        private readonly OcrRepository $repository,
        private readonly ImageUploadService $imageUpload,
        private readonly PythonApiService $pythonApi
    ) {
    }

    /**
     * @param array<string, mixed> $file
     * @return array{id: int, status: string, full_text: string, text_blocks: list<array<string, mixed>>}
     */
    public function upload(array $file): array
    {
        $storedImage = null;
        $analysisId = null;

        try {
            $storedImage = $this->imageUpload->store($file);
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

            return [
                'id' => $analysisId,
                'status' => 'completed',
                'full_text' => $result['full_text'],
                'text_blocks' => $result['text_blocks'],
            ];
        } catch (UploadException $error) {
            if ($storedImage !== null && $analysisId === null) {
                $this->removeStoredFile($storedImage['filepath']);
            }

            throw $error;
        } catch (Throwable $error) {
            error_log(sprintf('OCR analysis failed: %s', $error->getMessage()));

            if ($analysisId !== null) {
                try {
                    $this->repository->failAnalysis(
                        $analysisId,
                        'OCR zpracování se nezdařilo. Zkuste to prosím znovu.'
                    );
                } catch (Throwable $statusError) {
                    error_log(sprintf(
                        'Could not mark OCR analysis %d as failed: %s',
                        $analysisId,
                        $statusError->getMessage()
                    ));
                }
            } elseif ($storedImage !== null) {
                $this->removeStoredFile($storedImage['filepath']);
            }

            throw new OcrProcessingException($analysisId, $error);
        }
    }

    private function removeStoredFile(string $filepath): void
    {
        try {
            $this->imageUpload->delete($filepath);
        } catch (Throwable $error) {
            error_log(sprintf('Could not remove unreferenced upload: %s', $error->getMessage()));
        }
    }
}
