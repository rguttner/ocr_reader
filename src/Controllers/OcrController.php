<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Engine\AnalysisEngine;
use Twig\Environment;

final class OcrController
{
    public function __construct(
        private readonly Environment $templates,
        private readonly AnalysisEngine $analysis
    ) {
    }

    public function dashboard(): void
    {
        echo $this->templates->render('dashboard.twig', $this->analysis->dashboardData());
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

        echo $this->templates->render('history.twig', $this->analysis->historyPageData($page));
    }

    public function detail(int $id): void
    {
        $data = $this->analysis->detailPageData($id);
        if ($data === null) {
            http_response_code(404);
            echo $this->templates->render('error.twig', [
                'title' => 'Analýza nebyla nalezena',
                'message' => 'Požadovaná analýza neexistuje nebo byla odstraněna.',
            ]);
            return;
        }

        echo $this->templates->render('detail.twig', $data);
    }

    public function notFound(): void
    {
        http_response_code(404);
        echo $this->templates->render('error.twig', [
            'title' => 'Stránka nebyla nalezena',
            'message' => 'Požadovaná stránka neexistuje.',
        ]);
    }
}
