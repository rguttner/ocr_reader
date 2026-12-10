<?php

declare(strict_types=1);

use App\Controllers\ApiController;
use App\Controllers\OcrController;
use App\Database\Database;
use App\Repositories\OcrRepository;
use App\Services\ImageUploadService;
use App\Services\PythonApiService;
use Dotenv\Dotenv;
use FastRoute\RouteCollector;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

require dirname(__DIR__) . '/vendor/autoload.php';

$backendRoot = dirname(__DIR__);
Dotenv::createImmutable($backendRoot)->safeLoad();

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
    $uploadDirectory = $backendRoot . DIRECTORY_SEPARATOR . 'uploads';
    $imageUpload = new ImageUploadService($uploadDirectory);

    $aiApiKey = $env('AI_API_KEY');
    $pythonApiUrl = $env('PYTHON_API_URL', 'http://127.0.0.1:8001');
    if ($aiApiKey === null || $aiApiKey === '') {
        throw new RuntimeException('AI_API_KEY must be configured in backend/.env');
    }

    $api = new ApiController(
        $repository,
        $imageUpload,
        new PythonApiService($pythonApiUrl, $aiApiKey)
    );
    $templates = new Environment(new FilesystemLoader($backendRoot . '/templates'), [
        'autoescape' => 'html',
        'cache' => false,
    ]);
    $web = new OcrController($templates, $repository, $imageUpload);

    $dispatcher = FastRoute\simpleDispatcher(static function (RouteCollector $routes) use ($api, $web): void {
        $routes->addRoute('GET', '/', [$web, 'dashboard']);
        $routes->addRoute('GET', '/upload', [$web, 'uploadPage']);
        $routes->addRoute('GET', '/analyses', [$web, 'history']);
        $routes->addRoute('GET', '/analyses/{id:\d+}', static fn (array $vars) => $web->detail((int) $vars['id']));

        $routes->addRoute('POST', '/api/ocr', [$api, 'upload']);
        $routes->addRoute('GET', '/api/analyses', [$api, 'listAnalyses']);
        $routes->addRoute('GET', '/api/analyses/{id:\d+}', static fn (array $vars) => $api->showAnalysis((int) $vars['id']));
        $routes->addRoute('GET', '/api/analyses/{id:\d+}/image', static fn (array $vars) => $api->showImage((int) $vars['id']));
        $routes->addRoute('DELETE', '/api/analyses/{id:\d+}', static fn (array $vars) => $api->deleteAnalysis((int) $vars['id']));
    });

    $routeInfo = $dispatcher->dispatch(
        $_SERVER['REQUEST_METHOD'] ?? 'GET',
        parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'
    );

    if ($routeInfo[0] === FastRoute\Dispatcher::FOUND) {
        if (is_array($routeInfo[1])) {
            [$controller, $method] = $routeInfo[1];
            $controller->{$method}(...array_values($routeInfo[2]));
        } else {
            $routeInfo[1]($routeInfo[2]);
        }
        exit;
    }

    if (str_starts_with((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/api/')) {
        http_response_code($routeInfo[0] === FastRoute\Dispatcher::METHOD_NOT_ALLOWED ? 405 : 404);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Požadovaný endpoint nebyl nalezen.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    http_response_code($routeInfo[0] === FastRoute\Dispatcher::METHOD_NOT_ALLOWED ? 405 : 404);
    echo $templates->render('error.twig', [
        'title' => 'Stránka nebyla nalezena',
        'message' => 'Požadovaná stránka neexistuje.',
    ]);
} catch (Throwable $error) {
    error_log(sprintf('Application request failed: %s', $error->getMessage()));
    http_response_code(500);
    if (str_starts_with((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/api/')) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Interní chyba aplikace.'], JSON_UNESCAPED_UNICODE);
    } else {
        echo 'Interní chyba aplikace.';
    }
}
