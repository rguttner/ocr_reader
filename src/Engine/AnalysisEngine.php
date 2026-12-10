<?php

declare(strict_types=1);

namespace App\Engine;

use App\Repositories\OcrRepository;
use App\Services\ImageUploadService;
use Throwable;

final class AnalysisEngine
{
    public function __construct(
        private readonly OcrRepository $repository,
        private readonly ImageUploadService $imageUpload
    ) {
    }

    /** @return array{stats: array{total: int, completed: int, failed: int}, analyses: list<array<string, mixed>>} */
    public function dashboardData(): array
    {
        return [
            'stats' => $this->repository->getStats(),
            'analyses' => $this->repository->listAnalyses(5, 0),
        ];
    }

    /** @return array{analyses: list<array<string, mixed>>, page: int, total_pages: int} */
    public function historyPageData(int $page): array
    {
        return [
            'analyses' => $this->repository->listAnalyses(20, ($page - 1) * 20),
            'page' => $page,
            'total_pages' => max(1, (int) ceil($this->repository->countAnalyses() / 20)),
        ];
    }

    /** @return array{data: list<array<string, mixed>>, page: int, per_page: int} */
    public function apiHistory(int $perPage, int $page): array
    {
        return [
            'data' => $this->repository->listAnalyses($perPage, ($page - 1) * $perPage),
            'page' => $page,
            'per_page' => $perPage,
        ];
    }

    /** @return array<string, mixed>|null */
    public function findAnalysis(int $id): ?array
    {
        return $this->repository->findAnalysis($id);
    }

    /** @return array{analysis: array<string, mixed>, image_dimensions: array{width: int, height: int}}|null */
    public function detailPageData(int $id): ?array
    {
        $analysis = $this->findAnalysis($id);
        if ($analysis === null) {
            return null;
        }

        foreach ($analysis['text_blocks'] as &$block) {
            $block['polygon_points'] = implode(' ', array_map(
                static fn (array $point): string => (int) $point[0] . ',' . (int) $point[1],
                $block['coordinates']
            ));
        }
        unset($block);

        return [
            'analysis' => $analysis,
            'image_dimensions' => $this->imageUpload->dimensions((string) $analysis['filepath']),
        ];
    }

    /** @return array{path: string, mime_type: string}|null */
    public function image(int $id): ?array
    {
        $image = $this->repository->findImage($id);
        if ($image === null) {
            return null;
        }

        $path = $this->imageUpload->absolutePath($image['filepath']);
        if (!is_file($path)) {
            return null;
        }

        return [
            'path' => $path,
            'mime_type' => $image['mime_type'],
        ];
    }

    public function delete(int $id): bool
    {
        $filepath = $this->repository->deleteAnalysis($id);
        if ($filepath === null) {
            return false;
        }

        try {
            $this->imageUpload->delete($filepath);
        } catch (Throwable $error) {
            error_log(sprintf('Could not delete image for OCR analysis %d: %s', $id, $error->getMessage()));
            throw new AnalysisDeletionException($id, $error);
        }

        return true;
    }
}
