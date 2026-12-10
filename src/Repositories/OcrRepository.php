<?php

declare(strict_types=1);

namespace App\Repositories;

use Dibi\Connection;
use Dibi\Row;
use JsonException;
use Throwable;

final class OcrRepository
{
    public function __construct(private readonly Connection $database)
    {
    }

    /** @param array{filename: string, filepath: string, mime_type: string, file_size: int} $image */
    public function createAnalysis(array $image): int
    {
        return (int) $this->database->query(
            'INSERT INTO ocr_analyses (filename, filepath, mime_type, file_size, status)
             VALUES (%s, %s, %s, %i, %s)
             RETURNING id',
            $image['filename'],
            $image['filepath'],
            $image['mime_type'],
            $image['file_size'],
            'processing'
        )->fetchSingle();
    }

    /**
     * @param list<array{text: string, confidence: float, coordinates: list<list<int>>}> $blocks
     * @throws JsonException
     */
    public function completeAnalysis(int $id, string $fullText, string $modelName, array $blocks): void
    {
        $this->database->begin();
        try {
            $this->database->query(
                "UPDATE ocr_analyses
                 SET status = %s, full_text = %s, model_name = %s, completed_at = CURRENT_TIMESTAMP,
                     error_message = NULL
                 WHERE id = %i",
                'completed',
                $fullText,
                $modelName,
                $id
            );

            foreach ($blocks as $position => $block) {
                $coordinates = json_encode($block['coordinates'], JSON_THROW_ON_ERROR);
                $this->database->query(
                    'INSERT INTO ocr_text_blocks (analysis_id, text, confidence, coordinates, position_order)
                     VALUES (%i, %s, %f, %s::jsonb, %i)',
                    $id,
                    $block['text'],
                    $block['confidence'],
                    $coordinates,
                    $position
                );
            }

            $this->database->commit();
        } catch (Throwable $error) {
            $this->database->rollback();
            throw $error;
        }
    }

    public function failAnalysis(int $id, string $message): void
    {
        $this->database->query(
            "UPDATE ocr_analyses
             SET status = %s, error_message = %s, completed_at = CURRENT_TIMESTAMP
             WHERE id = %i",
            'failed',
            $message,
            $id
        );
    }

    /** @return list<array<string, mixed>> */
    public function listAnalyses(int $limit, int $offset): array
    {
        $rows = $this->database->query(
            'SELECT id, filename, mime_type, status, model_name, created_at, completed_at
             FROM ocr_analyses
             ORDER BY created_at DESC, id DESC
             LIMIT %i OFFSET %i',
            $limit,
            $offset
        )->fetchAll();

        return array_map(static fn (Row $row): array => $row->toArray(), $rows);
    }

    /** @return array{total: int, completed: int, failed: int} */
    public function getStats(): array
    {
        $row = $this->database->query(
            "SELECT COUNT(*) AS total,
                    COUNT(*) FILTER (WHERE status = 'completed') AS completed,
                    COUNT(*) FILTER (WHERE status = 'failed') AS failed
             FROM ocr_analyses"
        )->fetch();

        return [
            'total' => (int) $row['total'],
            'completed' => (int) $row['completed'],
            'failed' => (int) $row['failed'],
        ];
    }

    /** @return array<string, mixed>|null */
    public function findAnalysis(int $id): ?array
    {
        $row = $this->database->query(
            'SELECT id, filename, filepath, mime_type, file_size, status, full_text,
                    model_name, created_at, completed_at, error_message
             FROM ocr_analyses
             WHERE id = %i',
            $id
        )->fetch();

        if ($row === null) {
            return null;
        }

        $analysis = $row->toArray();
        $blockRows = $this->database->query(
            'SELECT text, confidence, coordinates, position_order
             FROM ocr_text_blocks
             WHERE analysis_id = %i
             ORDER BY position_order ASC',
            $id
        )->fetchAll();
        $analysis['text_blocks'] = array_map(static fn (Row $block): array => $block->toArray(), $blockRows);
        foreach ($analysis['text_blocks'] as &$block) {
            if (is_string($block['coordinates'])) {
                $block['coordinates'] = json_decode($block['coordinates'], true, 512, JSON_THROW_ON_ERROR);
            }
        }
        unset($block);

        return $analysis;
    }

    /** @return array{filepath: string, mime_type: string}|null */
    public function findImage(int $id): ?array
    {
        $row = $this->database->query(
            'SELECT filepath, mime_type
             FROM ocr_analyses
             WHERE id = %i',
            $id
        )->fetch();

        return $row?->toArray();
    }

    public function countAnalyses(): int
    {
        return (int) $this->database->query('SELECT COUNT(*) FROM ocr_analyses')->fetchSingle();
    }

    public function deleteAnalysis(int $id): ?string
    {
        $filepath = $this->database->query(
            'SELECT filepath FROM ocr_analyses WHERE id = %i',
            $id
        )->fetchSingle();

        if (!is_string($filepath)) {
            return null;
        }

        $this->database->query('DELETE FROM ocr_analyses WHERE id = %i', $id);
        return $filepath;
    }
}
