<?php

namespace App\Services;

/**
 * Playlist tables and helpers for the DNA SQLite CMS database.
 *
 * The mobile app consumes an exported snapshot of this database, so a
 * playlist item stores its own audio URL snapshot instead of requiring the
 * app to resolve nested categories, media links, or Quran audio.
 */
class PlaylistService
{
    public const SOURCE_TYPES = ['category', 'item', 'quran_sura', 'quran_juz', 'custom'];

    public function ensureSchema(): void
    {
        $db = CmsService::db();

        $db->statement("CREATE TABLE IF NOT EXISTS playlists (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            slug TEXT NOT NULL UNIQUE,
            title TEXT NOT NULL,
            title_en TEXT,
            description TEXT,
            language_code TEXT NOT NULL DEFAULT 'gu',
            is_default INTEGER NOT NULL DEFAULT 0,
            is_visible INTEGER NOT NULL DEFAULT 1,
            sequence INTEGER NOT NULL DEFAULT 0,
            cover_url TEXT,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT DEFAULT CURRENT_TIMESTAMP
        )");

        $db->statement("CREATE TABLE IF NOT EXISTS playlist_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            playlist_id INTEGER NOT NULL,
            sequence INTEGER NOT NULL DEFAULT 0,
            title TEXT NOT NULL,
            title_en TEXT,
            audio_url TEXT NOT NULL,
            source_type TEXT NOT NULL DEFAULT 'custom',
            source_id TEXT,
            reciter TEXT,
            duration_ms INTEGER,
            is_visible INTEGER NOT NULL DEFAULT 1,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT DEFAULT CURRENT_TIMESTAMP
        )");

        $db->statement('CREATE INDEX IF NOT EXISTS idx_playlist_items_playlist ON playlist_items (playlist_id, sequence)');

        $db->statement('CREATE INDEX IF NOT EXISTS idx_playlist_items_source ON playlist_items (source_type, source_id)');

        app(RecordingService::class)->ensureSchema();
    }

    /**
     * Recordings for one content source. A category can have several audio
     * files through categories.audio_url and media_links; both are returned so
     * the admin can add several artists' recordings for the same zikr.
     *
     * @return array<int, array{audio_url: string, reciter: string|null}>
     */
    public function audioCandidates(string $sourceType, int $sourceId): array
    {
        $db = CmsService::db();
        $candidates = [];

        if ($sourceType === 'category') {
            $audioUrl = $db->table('categories')->where('id', $sourceId)->value('audio_url');
            if (is_string($audioUrl) && trim($audioUrl) !== '') {
                $candidates[] = ['audio_url' => trim($audioUrl), 'reciter' => null, 'label' => null];
            }

            foreach (app(RecordingService::class)->forCategory($sourceId) as $recording) {
                $candidates[] = $recording;
            }
        }

        if (in_array($sourceType, ['category', 'quran_sura', 'quran_juz'], true)) {
            $rows = $db->table('media_links as l')
                ->join('media_assets as a', 'a.id', '=', 'l.asset_id')
                ->leftJoin('media_creators as cr', 'cr.id', '=', 'a.creator_id')
                ->leftJoin('media_files as f', function ($join) {
                    $join->on('f.asset_id', '=', 'a.id')->where('f.is_primary', '=', 1);
                })
                ->where('l.owner_type', $sourceType)
                ->where('l.owner_id', $sourceId)
                ->where('a.media_type', 'audio')
                ->orderBy('l.sequence')
                ->orderBy('a.sequence')
                ->orderBy('a.id')
                ->get(['f.source_url', 'cr.name_en as reciter']);

            foreach ($rows as $row) {
                $url = trim((string) ($row->source_url ?? ''));
                if ($url !== '') {
                    $candidates[] = [
                        'audio_url' => $url,
                        'reciter' => filled($row->reciter) ? trim((string) $row->reciter) : null,
                        'label' => null,
                    ];
                }
            }
        }

        if ($sourceType === 'quran_sura' && $candidates === []) {
            $url = $db->table('quran')->where('sura_id', $sourceId)->whereNotNull('audio_url')->value('audio_url');
            if (is_string($url) && trim($url) !== '') {
                $candidates[] = ['audio_url' => trim($url), 'reciter' => null, 'label' => null];
            }
        }

        $seen = [];
        $unique = [];
        foreach ($candidates as $candidate) {
            if (isset($seen[$candidate['audio_url']])) {
                continue;
            }
            $seen[$candidate['audio_url']] = true;
            $unique[] = $candidate;
        }

        return $unique;
    }

    /**
     * Categories with at least one audio recording, for the admin picker.
     *
     * @return array<int, array{id: int, title: string, title_en: string, recordings: array<int, array{audio_url: string, reciter: string|null}>}>
     */
    public function categoryPickerData(): array
    {
        $db = CmsService::db();
        $rows = $db->table('categories')
            ->where(function ($query) {
                $query->whereNotNull('audio_url')->where('audio_url', '<>', '');
            })
            ->orWhereIn('id', $db->table('media_links')
                ->join('media_assets', 'media_assets.id', '=', 'media_links.asset_id')
                ->where('media_links.owner_type', 'category')
                ->where('media_assets.media_type', 'audio')
                ->select('media_links.owner_id'))
            ->orderBy('english_name')
            ->orderBy('id')
            ->get(['id', 'lang_name', 'english_name']);

        $data = [];
        foreach ($rows as $row) {
            $recordings = $this->audioCandidates('category', (int) $row->id);
            if ($recordings === []) {
                continue;
            }
            $data[] = [
                'id' => (int) $row->id,
                'title' => (string) ($row->lang_name ?: $row->english_name ?: 'Category #'.$row->id),
                'title_en' => (string) ($row->english_name ?: ''),
                'recordings' => $recordings,
            ];
        }

        return $data;
    }

    /**
     * Quran surahs with audio, for the admin picker.
     *
     * @return array<int, array{id: int, title: string, title_en: string, recordings: array<int, array{audio_url: string, reciter: string|null}>}>
     */
    public function quranPickerData(): array
    {
        $db = CmsService::db();
        $rows = $db->table('quran')
            ->where('ayat_no', 1)
            ->orderBy('sura_id')
            ->get(['sura_id', 'sura_name_guj']);

        $data = [];
        foreach ($rows as $row) {
            $recordings = $this->audioCandidates('quran_sura', (int) $row->sura_id);
            if ($recordings === []) {
                continue;
            }
            $data[] = [
                'id' => (int) $row->sura_id,
                'title' => (string) ($row->sura_name_guj ?: 'Surah '.$row->sura_id),
                'title_en' => 'Surah '.$row->sura_id,
                'recordings' => $recordings,
            ];
        }

        return $data;
    }

    /**
     * Starter playlists chosen from Google Analytics demand and available audio.
     *
     * @return array<int, array{slug: string, title: string, title_en: string, description: string, items: array<int, array{source_type: string, source_id: string, title: string, title_en: string}>}>
     */
    public function starterDefinitions(): array
    {
        return [
            [
                'slug' => 'daily-surahs',
                'title' => 'સૂરતો',
                'title_en' => 'Daily Surahs',
                'description' => 'Surah Yasin, Waqiah, Mulk and Rahman — the most opened Quran surahs.',
                'items' => [
                    ['source_type' => 'quran_sura', 'source_id' => '36', 'title' => 'સૂરએ યાસીન', 'title_en' => 'Surah Yasin'],
                    ['source_type' => 'quran_sura', 'source_id' => '56', 'title' => 'સૂરએ વાકેઆહ', 'title_en' => 'Surah Waqiah'],
                    ['source_type' => 'quran_sura', 'source_id' => '67', 'title' => 'સૂરએ મુલ્ક', 'title_en' => 'Surah Mulk'],
                    ['source_type' => 'quran_sura', 'source_id' => '55', 'title' => 'સૂરએ રહેમાન', 'title_en' => 'Surah Rahman'],
                ],
            ],
            [
                'slug' => 'morning',
                'title' => 'સવારની દુઆઓ',
                'title_en' => 'Morning',
                'description' => 'Dua Ahad, Ziyarat Ashura, Aale Yasin, Jamea Kabira and Aminullah.',
                'items' => [
                    ['source_type' => 'category', 'source_id' => '221', 'title' => 'દુઆ એ અહદ', 'title_en' => 'Dua Ahad'],
                    ['source_type' => 'category', 'source_id' => '120', 'title' => 'ઝિયારતે આશુરા', 'title_en' => 'Ziyarat Ashura'],
                    ['source_type' => 'category', 'source_id' => '122', 'title' => 'ઝિયારતે આલે યાસીન', 'title_en' => 'Ziyarat Aale Yasin'],
                    ['source_type' => 'category', 'source_id' => '157', 'title' => 'ઝિયારતે જામેઆ કબીર', 'title_en' => 'Ziyarat Jamea Kabira'],
                    ['source_type' => 'category', 'source_id' => '121', 'title' => 'ઝિયારતે અમીનુલ્લાહ', 'title_en' => 'Ziyarat Aminullah'],
                ],
            ],
            [
                'slug' => 'thursday-night',
                'title' => 'શબે જુમઆ',
                'title_en' => 'Thursday Night',
                'description' => 'Ziyarat Warisa, Dua Kumayl and Ziyarat Imam Husain (Shabe Juma).',
                'items' => [
                    ['source_type' => 'category', 'source_id' => '119', 'title' => 'ઝિયારત વારેસા', 'title_en' => 'Ziyarat Warisa'],
                    ['source_type' => 'category', 'source_id' => '226', 'title' => 'દુઆ એ કુમૈલ', 'title_en' => 'Dua Kumayl'],
                    ['source_type' => 'category', 'source_id' => '138', 'title' => 'ઝિયારતે હુસૈન (અ.સ.) (શબે જુમા)', 'title_en' => 'Ziyarat Imam Husain (Shabe Juma)'],
                ],
            ],
            [
                'slug' => 'friday',
                'title' => 'જુમઆની દુઆઓ',
                'title_en' => 'Friday',
                'description' => 'Dua Nudbah, Dua Simaat and Surah Jumuah.',
                'items' => [
                    ['source_type' => 'category', 'source_id' => '227', 'title' => 'દુઆ એ નુદબા', 'title_en' => 'Dua Nudbah'],
                    ['source_type' => 'category', 'source_id' => '228', 'title' => 'દુઆ એ સેમાત', 'title_en' => 'Dua Simaat'],
                    ['source_type' => 'quran_sura', 'source_id' => '62', 'title' => 'સૂરએ જુમ્આ', 'title_en' => 'Surah Jumuah'],
                ],
            ],
            [
                'slug' => 'rajab',
                'title' => 'માહે રજબ',
                'title_en' => 'Rajab',
                'description' => 'Ziyarat Mahe Rajab, Munajaat Imam Ali, Dua Kumayl, Dua Nudbah and Dua Tawassul.',
                'items' => [
                    ['source_type' => 'category', 'source_id' => '44', 'title' => 'ઝિયારત (માહે રજબ)', 'title_en' => 'Ziyarat Mahe Rajab'],
                    ['source_type' => 'category', 'source_id' => '79', 'title' => 'મુનાજાતે હ.અલી (અ.સ.)', 'title_en' => 'Munajaat Imam Ali'],
                    ['source_type' => 'category', 'source_id' => '226', 'title' => 'દુઆ એ કુમૈલ', 'title_en' => 'Dua Kumayl'],
                    ['source_type' => 'category', 'source_id' => '227', 'title' => 'દુઆ એ નુદબા', 'title_en' => 'Dua Nudbah'],
                    ['source_type' => 'category', 'source_id' => '220', 'title' => 'દુઆ એ તવસ્સુલ', 'title_en' => 'Dua Tawassul'],
                ],
            ],
            [
                'slug' => 'ramazan-nights',
                'title' => 'માહે રમઝાન ની રાત્રીઓ',
                'title_en' => 'Mahe Ramazan Nights',
                'description' => 'Dua Iftitah and Ya Uddati for the nights of Ramazan.',
                'items' => [
                    ['source_type' => 'item', 'source_id' => '70:257', 'title' => 'દુઆ એ ઇફતેતાહ', 'title_en' => 'Dua Iftitah', 'audio_url' => 'https://audio.shiacompanion.app/dua_iftitah_96k.mp3'],
                    ['source_type' => 'item', 'source_id' => '62:7532-7661', 'title' => 'દુઆ : યા ઉદદતી ફી કુરબતી...', 'title_en' => 'Ya Uddati', 'audio_url' => 'https://audio.shiacompanion.app/aa13_sahar-3ya-uddate.mp3'],
                ],
            ],
            [
                'slug' => 'ramazan-suhoor',
                'title' => 'માહે રમઝાન સહેરી',
                'title_en' => 'Mahe Ramazan Suhoor',
                'description' => 'Dua Sahar (Ya Mafzai), Dua Baha and Dua Abu Hamza Thumali for suhoor.',
                'items' => [
                    ['source_type' => 'item', 'source_id' => '62:3229-3247', 'title' => 'સહેરીની નાની દુઆ : યા મફઝઈ ઈન્દ...', 'title_en' => 'Dua Sahar (Ya Mafzai)', 'audio_url' => 'https://audio.shiacompanion.app/aa16_ya-mafzai.mp3'],
                    ['source_type' => 'item', 'source_id' => '62:3248-3295', 'title' => 'સહેરીની મોટી દુઆ (દુઆ એ બહા)', 'title_en' => 'Dua Baha', 'audio_url' => 'https://audio.shiacompanion.app/dua_baha_96k.mp3'],
                    ['source_type' => 'item', 'source_id' => '62:2272-2494', 'title' => 'દુઆ એ અબુ હમઝા સેમાલી', 'title_en' => 'Dua Abu Hamza Thumali', 'audio_url' => 'https://audio.shiacompanion.app/dua_abu_hamza_thumali_96k.mp3'],
                ],
            ],
        ];
    }

    /**
     * Insert any missing starter playlists. Existing slugs are left untouched.
     *
     * @return array{created: int, skipped: int, items: int}
     */
    public function seedStarters(): array
    {
        $this->ensureSchema();
        $db = CmsService::db();
        $created = 0;
        $skipped = 0;
        $items = 0;

        foreach ($this->starterDefinitions() as $definition) {
            if ($db->table('playlists')->where('slug', $definition['slug'])->exists()) {
                $skipped++;

                continue;
            }

            $playlistId = $db->table('playlists')->insertGetId([
                'slug' => $definition['slug'],
                'title' => $definition['title'],
                'title_en' => $definition['title_en'],
                'description' => $definition['description'],
                'language_code' => 'gu',
                'is_default' => 1,
                'is_visible' => 1,
                'sequence' => (int) $db->table('playlists')->max('sequence') + 1,
                'created_at' => now()->toDateTimeString(),
                'updated_at' => now()->toDateTimeString(),
            ]);

            $created++;
            $sequence = 0;

            foreach ($definition['items'] as $item) {
                $sourceType = $item['source_type'];
                $sourceId = (string) $item['source_id'];
                $explicitAudioUrl = trim((string) ($item['audio_url'] ?? ''));

                if ($explicitAudioUrl !== '') {
                    $candidates = [[
                        'audio_url' => $explicitAudioUrl,
                        'reciter' => isset($item['reciter']) ? (string) $item['reciter'] : null,
                    ]];
                } else {
                    $candidates = $this->audioCandidates($sourceType, (int) $sourceId);
                }

                if ($candidates === []) {
                    continue;
                }

                $sequence++;
                $items++;
                $db->table('playlist_items')->insert([
                    'playlist_id' => $playlistId,
                    'sequence' => $sequence,
                    'title' => $item['title'],
                    'title_en' => $item['title_en'],
                    'audio_url' => $candidates[0]['audio_url'],
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
                    'reciter' => $candidates[0]['reciter'],
                    'is_visible' => 1,
                    'created_at' => now()->toDateTimeString(),
                    'updated_at' => now()->toDateTimeString(),
                ]);
            }
        }

        return ['created' => $created, 'skipped' => $skipped, 'items' => $items];
    }

    public function renumberItems(int $playlistId): void
    {
        $db = CmsService::db();
        $ids = $db->table('playlist_items')
            ->where('playlist_id', $playlistId)
            ->orderBy('sequence')
            ->orderBy('id')
            ->pluck('id')
            ->all();

        foreach ($ids as $index => $id) {
            $db->table('playlist_items')->where('id', $id)->update(['sequence' => $index + 1]);
        }
    }
}
