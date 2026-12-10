<?php

declare(strict_types=1);

namespace App\Routing;

use App\Controllers\ApiController;
use App\Controllers\OcrController;
use App\Http\JsonResponder;
use FastRoute\Dispatcher;
use FastRoute\RouteCollector;
use LogicException;
use Throwable;

final class ActionRouter
{
    private readonly Dispatcher $dispatcher;

    public function __construct(
        private readonly ApiController $api,
        private readonly OcrController $pages
    ) {
        $this->dispatcher = \FastRoute\simpleDispatcher(static function (RouteCollector $routes): void {
            $routes->addRoute('GET', '/', 'page.dashboard');
            $routes->addRoute('GET', '/upload', 'page.upload');
            $routes->addRoute('GET', '/analyses', 'page.history');
            $routes->addRoute('GET', '/analyses/{id:\d+}', 'page.detail');

            $routes->addRoute('POST', '/api/ocr', 'ocr.upload');
            $routes->addRoute('GET', '/api/analyses', 'ocr.history');
            $routes->addRoute('GET', '/api/analyses/{id:\d+}', 'ocr.detail');
            $routes->addRoute('GET', '/api/analyses/{id:\d+}/image', 'ocr.image');
            $routes->addRoute('DELETE', '/api/analyses/{id:\d+}', 'ocr.delete');
        });
    }

    public function dispatch(): void
    {
        $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

        try {
            $routeInfo = $this->dispatcher->dispatch(
                $_SERVER['REQUEST_METHOD'] ?? 'GET',
                $requestPath
            );

            if ($routeInfo[0] === Dispatcher::FOUND) {
                $this->dispatchAction($routeInfo[1], $routeInfo[2]);
                return;
            }

            $status = $routeInfo[0] === Dispatcher::METHOD_NOT_ALLOWED ? 405 : 404;
            if (str_starts_with($requestPath, '/api/')) {
                JsonResponder::send(['error' => 'Požadovaný endpoint nebyl nalezen.'], $status);
            }

            $this->pages->notFound();
        } catch (Throwable $error) {
            error_log(sprintf('Application request failed: %s', $error->getMessage()));
            http_response_code(500);

            if (str_starts_with($requestPath, '/api/')) {
                JsonResponder::send(['error' => 'Interní chyba aplikace.'], 500);
            }

            echo 'Interní chyba aplikace.';
        }
    }

    /** @param array<string, string> $parameters */
    private function dispatchAction(string $action, array $parameters): void
    {
        switch ($action) {
            case 'page.dashboard':
                $this->pages->dashboard();
                return;
            case 'page.upload':
                $this->pages->uploadPage();
                return;
            case 'page.history':
                $this->pages->history();
                return;
            case 'page.detail':
                $this->pages->detail((int) $parameters['id']);
                return;
            case 'ocr.upload':
                $this->api->upload();
                return;
            case 'ocr.history':
                $this->api->listAnalyses();
                return;
            case 'ocr.detail':
                $this->api->showAnalysis((int) $parameters['id']);
                return;
            case 'ocr.image':
                $this->api->showImage((int) $parameters['id']);
                return;
            case 'ocr.delete':
                $this->api->deleteAnalysis((int) $parameters['id']);
                return;
        }

        throw new LogicException(sprintf('Unknown application action: %s', $action));
    }
}
