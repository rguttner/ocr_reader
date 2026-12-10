<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\OcrRepository;
use App\Services\ImageUploadService;
use Twig\Environment;

final class OcrController
{
    public function __construct(
        private readonly Environment $templates,
        private readonly OcrRepository $repository,
        private readonly ImageUploadService $imageUpload
    ) {
    }

    public function dashboard(): void
    {
        echo $this->templates->render('dashboard.twig', [
            'stats' => $this->repository->getStats(),
            'analyses' => $this->repository->listAnalyses(5, 0),
        ]);
    }

    public function uploadPage(): void
    {
        echo $this->templates->render('upload.twig');
    }

    public function history(): void
    {
        $page = isset($_GET['page']) && ctype_digit((string) $_GET['page'])
            ? max(1, (int) $_GET['page'])
            : 1;

        echo $this->templates->render('history.twig', [
            'analyses' => $this->repository->listAnalyses(20, ($page - 1) * 20),
            'page' => $page,
            'total_pages' => max(1, (int) ceil($this->repository->countAnalyses() / 20)),
        ]);
    }

    public function detail(int $id): void
    {
        $analysis = $this->repository->findAnalysis($id);
        if ($analysis === null) {
            http_response_code(404);
            echo $this->templates->render('error.twig', [
                'title' => 'Analýza nebyla nalezena',
                'message' => 'Požadovaná analýza neexistuje nebo byla odstraněna.',
            ]);
            return;
        }

        foreach ($analysis['text_blocks'] as &$block) {
            $block['polygon_points'] = implode(' ', array_map(
                static fn (array $point): string => (int) $point[0] . ',' . (int) $point[1],
                $block['coordinates']
            ));
        }
        unset($block);

        $dimensions = $this->imageUpload->dimensions((string) $analysis['filepath']);
        echo $this->templates->render('detail.twig', [
            'analysis' => $analysis,
            'image_dimensions' => $dimensions,
        ]);
    }
}
