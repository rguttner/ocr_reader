<?php

declare(strict_types=1);

use App\Controllers\ApiController;
use App\Controllers\OcrController;
use App\Database\Database;
use App\Engine\AnalysisEngine;
use App\Engine\OcrWorkflow;
use App\Http\JsonResponder;
use App\Repositories\OcrRepository;
use App\Routing\ActionRouter;
use App\Services\ImageUploadService;
use App\Services\PythonApiService;
use Dotenv\Dotenv;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

require dirname(__DIR__) . '/vendor/autoload.php';

$projectRoot = dirname(__DIR__);
Dotenv::createImmutable($projectRoot)->safeLoad();

$env = static function (string $name, ?string $default = null): ?string {
    if (array_key_exists($name, $_ENV)) {
        return (string) $_ENV[$name];
    }

    $value = getenv($name);
    return $value === false ? $default : $value;
};

try {
    $database = Database::getConnection();
    $repository = new OcrRepository($database);
    $uploadDirectory = $projectRoot . DIRECTORY_SEPARATOR . 'uploads';
    $imageUpload = new ImageUploadService($uploadDirectory);

    $aiApiKey = $env('AI_API_KEY');
    $pythonApiUrl = $env('PYTHON_API_URL', 'http://127.0.0.1:8001');
    if ($aiApiKey === null || $aiApiKey === '') {
        throw new RuntimeException('AI_API_KEY must be configured in .env');
    }

    $analysis = new AnalysisEngine($repository, $imageUpload);
    $ocr = new OcrWorkflow(
        $repository,
        $imageUpload,
        new PythonApiService($pythonApiUrl, $aiApiKey)
    );
    $api = new ApiController($ocr, $analysis);
    $templates = new Environment(new FilesystemLoader($projectRoot . '/templates'), [
        'autoescape' => 'html',
        'cache' => false,
    ]);
    $web = new OcrController($templates, $analysis);
    (new ActionRouter($api, $web))->dispatch();
} catch (Throwable $error) {
    error_log(sprintf('Application request failed: %s', $error->getMessage()));
    http_response_code(500);
    $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if (str_starts_with($requestPath, '/api/')) {
        JsonResponder::send(['error' => 'Interní chyba aplikace.'], 500);
    } else {
        echo 'Interní chyba aplikace.';
    }
}
