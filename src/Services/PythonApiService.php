<?php

declare(strict_types=1);

namespace App\Services;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\TransferException;
use JsonException;
use RuntimeException;

final class PythonApiService
{
    private readonly Client $client;

    public function __construct(string $baseUrl, private readonly string $apiKey)
    {
        $this->client = new Client([
            'base_uri' => rtrim($baseUrl, '/') . '/',
            'connect_timeout' => 5,
            'timeout' => 120,
            'http_errors' => false,
        ]);
    }

    /**
     * @return array{success: bool, model_name: string, full_text: string, text_blocks: list<array{text: string, confidence: float, coordinates: list<list<int>>}>}
     */
    public function recognize(string $imagePath): array
    {
        $stream = fopen($imagePath, 'rb');
        if ($stream === false) {
            throw new RuntimeException('Stored image could not be opened.');
        }

        try {
            $response = $this->client->request('POST', 'ocr', [
                'headers' => ['X-API-Key' => $this->apiKey],
                'multipart' => [
                    [
                        'name' => 'file',
                        'contents' => $stream,
                        'filename' => basename($imagePath),
                    ],
                ],
            ]);
        } catch (TransferException $error) {
            throw new RuntimeException('OCR service is unavailable.', 0, $error);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if ($response->getStatusCode() !== 200) {
            throw new RuntimeException(sprintf(
                'OCR service returned HTTP %d.',
                $response->getStatusCode()
            ));
        }

        try {
            $data = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new RuntimeException('OCR service returned invalid JSON.', 0, $error);
        }

        if (
            !is_array($data)
            || ($data['success'] ?? null) !== true
            || !is_string($data['model_name'] ?? null)
            || !is_string($data['full_text'] ?? null)
            || !is_array($data['text_blocks'] ?? null)
        ) {
            throw new RuntimeException('OCR service returned an invalid response.');
        }

        $blocks = [];
        foreach ($data['text_blocks'] as $block) {
            if (
                !is_array($block)
                || !is_string($block['text'] ?? null)
                || !is_numeric($block['confidence'] ?? null)
                || !is_array($block['coordinates'] ?? null)
                || count($block['coordinates']) !== 4
            ) {
                throw new RuntimeException('OCR service returned an invalid text block.');
            }

            $coordinates = [];
            foreach ($block['coordinates'] as $point) {
                if (
                    !is_array($point)
                    || count($point) !== 2
                    || !is_numeric($point[0])
                    || !is_numeric($point[1])
                ) {
                    throw new RuntimeException('OCR service returned invalid coordinates.');
                }
                $coordinates[] = [(int) round((float) $point[0]), (int) round((float) $point[1])];
            }

            $confidence = (float) $block['confidence'];
            if (!is_finite($confidence) || $confidence < 0 || $confidence > 1) {
                throw new RuntimeException('OCR service returned an invalid confidence score.');
            }

            $blocks[] = [
                'text' => $block['text'],
                'confidence' => $confidence,
                'coordinates' => $coordinates,
            ];
        }

        return [
            'success' => true,
            'model_name' => $data['model_name'],
            'full_text' => $data['full_text'],
            'text_blocks' => $blocks,
        ];
    }
}
