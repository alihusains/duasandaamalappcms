<?php

namespace App\Services;

/**
 * Extra recordings (different reciters) for a category/zikr.
 *
 * categories.audio_url remains the legacy primary URL; this table adds any
 * number of alternatives with reciter and label metadata for playlists.
 */
class RecordingService
{
    public function ensureSchema(): void
    {
        $db = CmsService::db();

        $db->statement('CREATE TABLE IF NOT EXISTS category_recordings (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            category_id INTEGER NOT NULL,
            label TEXT,
            reciter TEXT,
            audio_url TEXT NOT NULL,
            duration_ms INTEGER,
            is_primary INTEGER NOT NULL DEFAULT 0,
            is_visible INTEGER NOT NULL DEFAULT 1,
            sequence INTEGER NOT NULL DEFAULT 0,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT DEFAULT CURRENT_TIMESTAMP
        )');

        $db->statement('CREATE INDEX IF NOT EXISTS idx_category_recordings_cat ON category_recordings (category_id, sequence)');
    }

    /**
     * Visible extra recordings for a category, in display order.
     *
     * @return array<int, array{audio_url: string, reciter: string|null, label: string|null}>
     */
    public function forCategory(int $categoryId): array
    {
        $this->ensureSchema();

        $rows = CmsService::db()->table('category_recordings')
            ->where('category_id', $categoryId)
            ->where('is_visible', 1)
            ->orderByDesc('is_primary')
            ->orderBy('sequence')
            ->orderBy('id')
            ->get(['audio_url', 'reciter', 'label']);

        $out = [];
        foreach ($rows as $row) {
            $url = trim((string) ($row->audio_url ?? ''));
            if ($url === '') {
                continue;
            }
            $out[] = [
                'audio_url' => $url,
                'reciter' => filled($row->reciter) ? trim((string) $row->reciter) : null,
                'label' => filled($row->label) ? trim((string) $row->label) : null,
            ];
        }

        return $out;
    }
}
