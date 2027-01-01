<?php

namespace App\Services;

/**
 * Majmuo mirror, mapping, pending-change review and apply/reject workflow.
 *
 * All Majmuo tables live in the CMS DNA database and are stripped from the
 * client-facing export. Approved app content stays in the local items table.
 */
class MajmuoService
{
    public const DUA_META_FIELDS = [
        'dua_name', 'dua_name_guj', 'dua_name_ar', 'dua_reference', 'dua_video',
        'dua_pdf', 'dua_tags', 'dua_audio', 'dua_days', 'dua_dates', 'dua_time',
        'dua_status', 'thumb', 'created_on', 'modified_on',
    ];

    public const PENDING_TYPES = ['add', 'update', 'delete', 'new_dua', 'remove_dua'];

    public const MAP_STATUSES = ['matched', 'partial', 'unmatched', 'no_content', 'manual'];

    /** Base URL for majmuo dua audio files referenced by dua_audio JSON. */
    public const MAJMUO_AUDIO_BASE = 'https://majmuo.com/data/audio/';

    /**
     * Manual choices for old items that have more than one mapped majmuo dua.
     *
     * @var array<int, int>
     */
    public const HTML_REPLACE_ITEM_DUA_OVERRIDES = [
        109 => 1101,
        371 => 384,
        1077 => 1665,
    ];

    /**
     * Old items that must not be replaced automatically.
     *
     * @var array<int, string>
     */
    public const HTML_REPLACE_SKIP_ITEMS = [
        146 => 'multi-section day amal; only one part is mapped',
        150 => 'multi-section day amal; only one part is mapped',
        152 => 'multi-section day amal; only one part is mapped',
        273 => 'bundle of four duas; only one dua is mapped',
        404 => 'mapped duas do not match the item title',
        436 => 'mapped dua does not match the item title',
    ];

    public function __construct(private ?MajmuoApi $api = null)
    {
        $this->api ??= new MajmuoApi;
    }

    public function api(): MajmuoApi
    {
        return $this->api;
    }

    /**
     * Create the internal Majmuo tables and add the local line-link columns.
     */
    public function ensureSchema(): void
    {
        $db = CmsService::db();

        $db->statement('CREATE TABLE IF NOT EXISTS majmuo_duas (
            dua_id INTEGER PRIMARY KEY,
            cat_id INTEGER,
            sr_no INTEGER,
            dua_name TEXT,
            dua_name_guj TEXT,
            dua_name_ar TEXT,
            dua_reference TEXT,
            dua_video TEXT,
            dua_pdf TEXT,
            dua_tags TEXT,
            dua_audio TEXT,
            dua_days TEXT,
            dua_dates TEXT,
            dua_time TEXT,
            dua_status INTEGER,
            thumb TEXT,
            created_on TEXT,
            modified_on TEXT
        )');

        $db->statement("CREATE TABLE IF NOT EXISTS majmuo_dualines (
            cont_id INTEGER PRIMARY KEY,
            dua_id INTEGER NOT NULL,
            cont_lineno INTEGER NOT NULL DEFAULT 0,
            cont_action TEXT NOT NULL DEFAULT '',
            cont_ar TEXT NOT NULL DEFAULT '',
            cont_trans TEXT NOT NULL DEFAULT '',
            cont_translit TEXT NOT NULL DEFAULT '',
            cont_ref TEXT NOT NULL DEFAULT '',
            created_on TEXT,
            modified_on TEXT,
            cont_status INTEGER NOT NULL DEFAULT 1
        )");

        $db->statement('CREATE INDEX IF NOT EXISTS idx_dualines_dua ON majmuo_dualines (dua_id, cont_lineno)');
        $db->statement('CREATE INDEX IF NOT EXISTS idx_dualines_dua_status ON majmuo_dualines (dua_id, cont_status)');

        $db->statement('CREATE TABLE IF NOT EXISTS majmuo_local_map (
            dua_id INTEGER PRIMARY KEY,
            dua_name TEXT,
            dua_name_guj TEXT,
            local_category_id INTEGER,
            local_item_id INTEGER,
            local_title TEXT,
            score REAL,
            matched_lines INTEGER,
            matchable_lines INTEGER,
            status TEXT
        )');

        $db->statement('CREATE INDEX IF NOT EXISTS idx_local_map_cat ON majmuo_local_map (local_category_id)');

        $db->statement("CREATE TABLE IF NOT EXISTS majmuo_pending_changes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            category_id INTEGER,
            dua_id INTEGER,
            cont_id INTEGER,
            change_type TEXT NOT NULL,
            current_row_id INTEGER,
            sequence INTEGER,
            old_arabic TEXT,
            old_translation TEXT,
            old_transliteration TEXT,
            old_english TEXT,
            new_arabic TEXT,
            new_translation TEXT,
            new_transliteration TEXT,
            new_english TEXT,
            meta TEXT,
            status TEXT NOT NULL DEFAULT 'pending',
            batch_id TEXT,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP
        )");

        $db->statement('CREATE INDEX IF NOT EXISTS idx_pending_status ON majmuo_pending_changes (status, category_id)');
        $db->statement('CREATE INDEX IF NOT EXISTS idx_pending_dua ON majmuo_pending_changes (dua_id, change_type, status)');

        $db->statement('CREATE TABLE IF NOT EXISTS majmuo_place_audit (
            dua_id INTEGER PRIMARY KEY,
            in_app INTEGER NOT NULL DEFAULT 0,
            reason TEXT,
            checked_at TEXT
        )');

        $db->statement('CREATE TABLE IF NOT EXISTS majmuo_categories (
            cat_id INTEGER PRIMARY KEY,
            cat_name TEXT,
            cat_name_en TEXT,
            cat_parent INTEGER,
            cat_srno INTEGER,
            cat_status INTEGER,
            created_on TEXT,
            modified_on TEXT
        )');

        $db->statement('CREATE TABLE IF NOT EXISTS majmuo_category_imports (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            majmuo_cat_id INTEGER NOT NULL,
            local_category_id INTEGER NOT NULL,
            created_ids TEXT NOT NULL,
            item_ids TEXT,
            category_count INTEGER NOT NULL DEFAULT 0,
            item_count INTEGER NOT NULL DEFAULT 0,
            user_id INTEGER,
            user_name TEXT,
            created_at TEXT,
            reverted_at TEXT
        )');
        $db->statement('CREATE INDEX IF NOT EXISTS idx_cat_imports_majmuo ON majmuo_category_imports (majmuo_cat_id)');

        $columns = array_column($db->select('PRAGMA table_info(majmuo_category_imports)'), 'name');
        if (! in_array('item_ids', $columns, true)) {
            $db->statement('ALTER TABLE majmuo_category_imports ADD COLUMN item_ids TEXT');
        }

        $db->statement('CREATE TABLE IF NOT EXISTS majmuo_sync_state (
            key TEXT PRIMARY KEY,
            value TEXT
        )');

        $db->statement('CREATE TABLE IF NOT EXISTS majmuo_items_archive (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            item_id INTEGER NOT NULL,
            category_id INTEGER,
            dua_id INTEGER,
            sequence INTEGER,
            language_title TEXT,
            arabic TEXT,
            translation TEXT,
            transliteration TEXT,
            english TEXT,
            is_visible INTEGER,
            is_line_by_line INTEGER,
            majmuo_cont_id INTEGER,
            archived_at TEXT DEFAULT CURRENT_TIMESTAMP
        )');

        $db->statement('CREATE INDEX IF NOT EXISTS idx_items_archive_item ON majmuo_items_archive (item_id)');

        $db->statement('CREATE TABLE IF NOT EXISTS majmuo_events (
            ev_id INTEGER PRIMARY KEY,
            ev_day INTEGER,
            ev_month INTEGER,
            ev_title TEXT,
            ev_desc TEXT,
            ev_type TEXT
        )');

        $db->statement('CREATE INDEX IF NOT EXISTS idx_majmuo_events_date ON majmuo_events (ev_month, ev_day)');

        $existingEventsAamal = $db->selectOne("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'events_aamal_list'");

        if ((string) ($existingEventsAamal->sql ?? '') !== '' && ! str_contains((string) $existingEventsAamal->sql, 'UNIQUE(ev_id, dua_id, date_key)')) {
            $db->statement('DROP TABLE events_aamal_list');
        }

        $db->statement('CREATE TABLE IF NOT EXISTS events_aamal_list (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            ev_id INTEGER NOT NULL,
            event_day INTEGER NOT NULL,
            event_month INTEGER NOT NULL,
            date_key TEXT NOT NULL,
            scope TEXT NOT NULL,
            priority INTEGER NOT NULL,
            dua_id INTEGER NOT NULL,
            local_category_id INTEGER,
            lineno INTEGER NOT NULL DEFAULT 0,
            status INTEGER NOT NULL DEFAULT 1,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP,
            UNIQUE(ev_id, dua_id, date_key)
        )');

        $db->statement('CREATE INDEX IF NOT EXISTS idx_eal_ev ON events_aamal_list (ev_id, priority, lineno)');

        $itemColumns = collect($db->select("PRAGMA table_info('items')"))->pluck('name')->all();

        if ($itemColumns !== [] && ! in_array('is_line_by_line', $itemColumns, true)) {
            $db->statement('ALTER TABLE items ADD COLUMN is_line_by_line INTEGER NOT NULL DEFAULT 0');
        }

        if ($itemColumns !== [] && ! in_array('majmuo_cont_id', $itemColumns, true)) {
            $db->statement('ALTER TABLE items ADD COLUMN majmuo_cont_id INTEGER');
        }

        if ($itemColumns !== []) {
            $db->statement('CREATE INDEX IF NOT EXISTS majmuo_items_cat_seq ON items (category_id, sequence)');
            $db->statement('CREATE INDEX IF NOT EXISTS majmuo_items_cont ON items (majmuo_cont_id)');
        }
    }

    /**
     * @return array<string, string>
     */
    public function state(): array
    {
        $this->ensureSchema();

        return CmsService::db()->table('majmuo_sync_state')
            ->pluck('value', 'key')
            ->mapWithKeys(fn ($value, $key) => [(string) $key => (string) ($value ?? '')])
            ->all();
    }

    public function setState(string $key, string $value): void
    {
        CmsService::db()->table('majmuo_sync_state')->updateOrInsert(
            ['key' => $key],
            ['value' => $value]
        );
    }

    /**
     * Snapshot counts for the dashboard and MCP status action.
     *
     * @return array<string, mixed>
     */
    public function stats(): array
    {
        $this->ensureSchema();
        $db = CmsService::db();

        $state = $db->table('majmuo_sync_state')
            ->pluck('value', 'key')
            ->mapWithKeys(fn ($value, $key) => [(string) $key => (string) ($value ?? '')])
            ->all();

        $duas = (int) $db->table('majmuo_duas')->count();
        $lines = (int) $db->table('majmuo_dualines')->count();
        $mapped = (int) $db->table('majmuo_local_map')->whereNotNull('local_category_id')->count();

        $mapStatuses = $db->table('majmuo_local_map')
            ->selectRaw("COALESCE(status, 'unmatched') as map_status, COUNT(*) as total")
            ->groupBy('map_status')
            ->pluck('total', 'map_status')
            ->map(fn ($v) => (int) $v)
            ->all();

        $pendingByType = $db->table('majmuo_pending_changes')
            ->where('status', 'pending')
            ->selectRaw('change_type, COUNT(*) as total')
            ->groupBy('change_type')
            ->pluck('total', 'change_type')
            ->map(fn ($v) => (int) $v)
            ->all();

        return [
            'mirror_duas' => $duas,
            'mirror_lines' => $lines,
            'events' => (int) $db->table('majmuo_events')->count(),
            'event_aamals' => (int) $db->table('events_aamal_list')->count(),
            'mapped' => $mapped,
            'unmapped' => max(0, $duas - $mapped),
            'map_statuses' => $mapStatuses,
            'pending_total' => (int) $db->table('majmuo_pending_changes')->where('status', 'pending')->count(),
            'pending_by_type' => $pendingByType,
            'applied_total' => (int) $db->table('majmuo_pending_changes')->where('status', 'applied')->count(),
            'rejected_total' => (int) $db->table('majmuo_pending_changes')->where('status', 'rejected')->count(),
            'state' => $state,
        ];
    }

    /**
     * Mark pending new_dua duas whose content already exists in the app.
     *
     * A dua counts as already added when any of its lines is linked to an
     * existing item, when it is mapped to a local category, when one of its
     * lines matches an item's text exactly, or when a legacy HTML blob item
     * contains most of its content lines. Results are stored in
     * majmuo_place_audit so the place page stays fast.
     *
     * @return array<string, int>
     */
    public function auditPlacedDuas(): array
    {
        $this->ensureSchema();
        $db = CmsService::db();

        $duaIds = $db->table('majmuo_pending_changes')
            ->where('status', 'pending')
            ->where('change_type', 'new_dua')
            ->pluck('dua_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($duaIds === []) {
            return ['audited' => 0, 'in_app' => 0, 'not_added' => 0];
        }

        $itemLineSet = array_flip(array_map('intval', $db->table('items')
            ->whereNotNull('majmuo_cont_id')
            ->pluck('majmuo_cont_id')
            ->all()));

        $mappedSet = array_flip(array_map('intval', $db->table('majmuo_local_map')
            ->whereNotNull('local_category_id')
            ->pluck('dua_id')
            ->all()));

        $linesByDua = [];
        $lines = $db->table('majmuo_dualines')
            ->whereIn('dua_id', $duaIds)
            ->get(['dua_id', 'cont_id', 'cont_ar', 'cont_status']);
        foreach ($lines as $line) {
            if ($this->lineIsActive($line)) {
                $linesByDua[(int) $line->dua_id][] = $line;
            }
        }

        $itemTextSet = [];
        $blobTexts = [];
        $items = $db->table('items')
            ->whereNotNull('arabic')
            ->where('arabic', '!=', '')
            ->get(['id', 'arabic']);
        foreach ($items as $item) {
            $normalized = $this->normalizeText($item->arabic);
            if ($normalized === '') {
                continue;
            }
            $itemTextSet[$normalized] = true;
            if (mb_strlen($normalized) > 300) {
                $blobTexts[] = $normalized;
            }
        }

        $checkedAt = now()->toDateTimeString();
        $inApp = 0;
        $notAdded = 0;

        foreach ($duaIds as $duaId) {
            $contentLines = [];
            $reason = null;

            foreach ($linesByDua[$duaId] ?? [] as $line) {
                if (isset($itemLineSet[(int) $line->cont_id])) {
                    $reason = 'line_already_in_app';
                    break;
                }
                $normalized = $this->normalizeText($line->cont_ar);
                if (mb_strlen($normalized) > 25) {
                    $contentLines[] = $normalized;
                }
            }

            if ($reason === null && isset($mappedSet[$duaId])) {
                $reason = 'mapped_local_category';
            }

            if ($reason === null) {
                foreach ($contentLines as $normalized) {
                    if (mb_strlen($normalized) > 40 && isset($itemTextSet[$normalized])) {
                        $reason = 'line_text_already_in_app';
                        break;
                    }
                }
            }

            if ($reason === null && count($contentLines) >= 3) {
                $needed = (int) ceil(count($contentLines) * 0.6);
                foreach ($blobTexts as $blob) {
                    $matched = 0;
                    foreach ($contentLines as $normalized) {
                        if (str_contains($blob, $normalized)) {
                            $matched++;
                            if ($matched >= $needed) {
                                break;
                            }
                        }
                    }
                    if ($matched >= $needed) {
                        $reason = 'legacy_blob_contains_content';
                        break;
                    }
                }
            }

            $db->table('majmuo_place_audit')->updateOrInsert(
                ['dua_id' => $duaId],
                [
                    'in_app' => $reason !== null ? 1 : 0,
                    'reason' => $reason,
                    'checked_at' => $checkedAt,
                ]
            );

            if ($reason !== null) {
                $inApp++;
            } else {
                $notAdded++;
            }
        }

        return ['audited' => count($duaIds), 'in_app' => $inApp, 'not_added' => $notAdded];
    }

    /**
     * Mirror the majmuo.com category tree so previews can show where a dua
     * lives upstream.
     */
    public function syncMirrorCategories(): int
    {
        $this->ensureSchema();
        $db = CmsService::db();

        $count = 0;
        foreach ($this->api->fetchCategories() as $row) {
            if (! is_array($row) || ! isset($row['cat_id'])) {
                continue;
            }

            $db->table('majmuo_categories')->updateOrInsert(
                ['cat_id' => (int) $row['cat_id']],
                [
                    'cat_name' => (string) ($row['cat_name'] ?? ''),
                    'cat_name_en' => (string) ($row['cat_name_en'] ?? ''),
                    'cat_parent' => (int) ($row['cat_parent'] ?? 0),
                    'cat_srno' => (int) ($row['cat_srno'] ?? 0),
                    'cat_status' => (int) ($row['cat_status'] ?? 1),
                    'created_on' => $row['created_on'] ?? null,
                    'modified_on' => $row['modified_on'] ?? null,
                ]
            );
            $count++;
        }

        return $count;
    }

    /**
     * Upstream category path (root -> category) from the majmuo mirror.
     *
     * @return array<int, object>
     */
    public function mirrorCategoryPath(int $catId): array
    {
        $path = [];
        $current = $catId;
        $guard = 0;

        while ($current > 0 && $guard < 50) {
            $row = CmsService::db()->table('majmuo_categories')->where('cat_id', $current)->first();
            if (! $row) {
                break;
            }
            array_unshift($path, $row);
            $current = (int) ($row->cat_parent ?? 0);
            $guard++;
        }

        return $path;
    }

    /**
     * Copy a majmuo category and everything inside it (sub-folders with
     * duas, each dua as a category with line items) into the app tree
     * under a local parent category. Records the move for revert.
     *
     * @return array<string, mixed>
     */
    public function importMajmuoCategory(int $majmuoCatId, int $parentId, ?int $userId = null, ?string $userName = null, ?int $beforeId = null): array
    {
        $this->ensureSchema();
        $db = CmsService::db();

        $cat = $db->table('majmuo_categories')->where('cat_id', $majmuoCatId)->first();
        if (! $cat) {
            throw new \RuntimeException('Majmuo category #'.$majmuoCatId.' is not in the mirror yet. Run Sync first.');
        }

        $parent = $parentId > 0 ? $db->table('categories')->where('id', $parentId)->first() : null;
        if ($parentId > 0 && ! $parent) {
            throw new \RuntimeException('The destination folder no longer exists.');
        }

        $already = $db->table('majmuo_category_imports')
            ->where('majmuo_cat_id', $majmuoCatId)
            ->whereNull('reverted_at')
            ->first();
        if ($already) {
            throw new \RuntimeException('This majmuo folder was already added to the app.');
        }

        $mirrorRows = $db->table('majmuo_categories')->get(['cat_id', 'cat_name', 'cat_name_en', 'cat_parent']);
        $mirrorById = $mirrorRows->keyBy('cat_id');

        // BFS the majmuo subtree below the dragged folder.
        $childrenOf = [];
        foreach ($mirrorRows as $row) {
            $childrenOf[(int) ($row->cat_parent ?? 0)][] = (int) $row->cat_id;
        }
        $subtree = [$majmuoCatId];
        $queue = [$majmuoCatId];
        $guard = 0;
        while ($queue !== [] && $guard < 5000) {
            foreach ($childrenOf[array_shift($queue)] ?? [] as $childId) {
                $subtree[] = $childId;
                $queue[] = $childId;
            }
            $guard++;
        }

        $duasByCat = [];
        foreach ($db->table('majmuo_duas')->whereIn('cat_id', $subtree)->orderBy('sr_no')->orderBy('dua_id')->get() as $dua) {
            $duasByCat[(int) $dua->cat_id][] = $dua;
        }

        // A majmuo category needs a local copy when it (or a descendant) holds duas.
        $directCats = array_fill_keys(array_keys($duasByCat), true);
        $contentCats = [];
        foreach ($subtree as $id) {
            $cur = $id;
            $steps = 0;
            while ($cur > 0 && $steps < 50) {
                if (isset($directCats[$cur])) {
                    $contentCats[$id] = true;
                    break;
                }
                $row = $mirrorById[$cur] ?? null;
                if (! $row) {
                    break;
                }
                $cur = (int) ($row->cat_parent ?? 0);
                $steps++;
            }
        }

        $languageCode = (string) (($parent->language_code ?? null) ?: 'gu');
        $rootName = trim((string) ($cat->cat_name ?: $cat->cat_name_en)) ?: 'Majmuo folder #'.$majmuoCatId;
        $rootEnglish = trim((string) ($cat->cat_name_en ?: '')) ?: $rootName;

        $createdIds = [];
        $createdItemIds = [];
        $itemCount = 0;
        $skipped = 0;
        $localByMajmuo = [];

        $db->transaction(function () use (
            $db, $majmuoCatId, $parentId, $rootName, $rootEnglish, $languageCode, $beforeId,
            $subtree, $duasByCat, $contentCats, $mirrorById,
            &$createdIds, &$createdItemIds, &$itemCount, &$skipped, &$localByMajmuo
        ): void {
            $rootId = $this->createImportCategory($rootName, $rootEnglish, $parentId, $languageCode, 0, $beforeId);
            $createdIds[] = $rootId;
            $localByMajmuo[$majmuoCatId] = $rootId;

            foreach ($subtree as $id) {
                if ($id === $majmuoCatId || ! isset($contentCats[$id])) {
                    continue;
                }
                $row = $mirrorById[$id] ?? null;
                $parentLocal = $localByMajmuo[(int) ($row->cat_parent ?? 0)] ?? $rootId;
                $name = trim((string) ($row->cat_name ?: $row->cat_name_en)) ?: 'Majmuo folder #'.$id;
                $english = trim((string) ($row->cat_name_en ?: '')) ?: $name;
                $localByMajmuo[$id] = $this->createImportCategory($name, $english, $parentLocal, $languageCode);
                $createdIds[] = $localByMajmuo[$id];
            }

            foreach ($subtree as $id) {
                foreach ($duasByCat[$id] ?? [] as $dua) {
                    $lines = $db->table('majmuo_dualines')
                        ->where('dua_id', $dua->dua_id)
                        ->orderBy('cont_lineno')
                        ->orderBy('cont_id')
                        ->get()
                        ->filter(fn ($line) => $this->lineIsActive($line))
                        ->values();

                    if ($lines->isEmpty()) {
                        $skipped++;

                        continue;
                    }

                    $parentLocal = $localByMajmuo[$id] ?? $rootId;
                    $duaName = trim((string) ($dua->dua_name_guj ?: $dua->dua_name)) ?: 'Dua #'.$dua->dua_id;
                    $duaEnglish = trim((string) ($dua->dua_name ?: '')) ?: $duaName;

                    $hasTransliteration = false;
                    foreach ($lines as $line) {
                        [$ar, $tr, $tl] = $this->lineFields($line);
                        if ($tl !== null) {
                            $hasTransliteration = true;
                            break;
                        }
                    }

                    $duaCategoryId = $this->createImportCategory($duaName, $duaEnglish, $parentLocal, $languageCode, $hasTransliteration ? 1 : 0);
                    $createdIds[] = $duaCategoryId;

                    $firstItemId = null;
                    $count = 0;
                    foreach ($lines as $index => $line) {
                        [$ar, $tr, $tl, $en] = $this->lineFields($line);
                        $itemId = $db->table('items')->insertGetId([
                            'category_id' => $duaCategoryId,
                            'sequence' => 2 + $index,
                            'language_title' => $duaName,
                            'arabic' => $ar,
                            'translation' => $tr,
                            'transliteration' => $tl,
                            'is_visible' => 1,
                            'english' => $en,
                            'is_line_by_line' => 1,
                            'majmuo_cont_id' => (int) $line->cont_id,
                        ]);
                        if ($firstItemId === null) {
                            $firstItemId = (int) $itemId;
                        }
                        $createdItemIds[] = (int) $itemId;
                        $count++;
                    }
                    $itemCount += $count;

                    $db->table('majmuo_local_map')->updateOrInsert(
                        ['dua_id' => $dua->dua_id],
                        [
                            'dua_name' => (string) ($dua->dua_name ?? ''),
                            'dua_name_guj' => (string) ($dua->dua_name_guj ?? ''),
                            'local_category_id' => $duaCategoryId,
                            'local_item_id' => $firstItemId,
                            'local_title' => $duaName,
                            'score' => null,
                            'matched_lines' => $count,
                            'matchable_lines' => $count,
                            'status' => 'manual',
                        ]
                    );
                }
            }
        });

        $result = [
            'root_category_id' => $createdIds[0] ?? 0,
            'created_ids' => $createdIds,
            'category_count' => count($createdIds),
            'item_count' => $itemCount,
            'skipped' => $skipped,
        ];

        $db->table('majmuo_category_imports')->insert([
            'majmuo_cat_id' => $majmuoCatId,
            'local_category_id' => $result['root_category_id'],
            'created_ids' => json_encode($createdIds),
            'item_ids' => json_encode($createdItemIds),
            'category_count' => $result['category_count'],
            'item_count' => $itemCount,
            'user_id' => $userId,
            'user_name' => $userName,
            'created_at' => now()->toDateTimeString(),
        ]);

        CmsService::log(
            'majmuo_category_import',
            'categories',
            $result['root_category_id'],
            'Imported majmuo category "'.$rootName.'" (#'.$majmuoCatId.') as category #'.$result['root_category_id']
                .' ('.$result['category_count'].' folder(s), '.$itemCount.' item(s))',
            ['majmuo_cat_id' => $majmuoCatId, 'parent_id' => $parentId, 'skipped' => $skipped]
        );

        return $result;
    }

    /**
     * Undo an accidental category import. Only works while the whole
     * created subtree is still empty (no items, no new sub-categories).
     *
     * @return array<string, int>
     */
    public function revertMajmuoCategoryImport(int $importId): array
    {
        $this->ensureSchema();
        $db = CmsService::db();

        $import = $db->table('majmuo_category_imports')->where('id', $importId)->first();
        if (! $import) {
            throw new \RuntimeException('Move record not found.');
        }
        if ($import->reverted_at) {
            throw new \RuntimeException('This move was already reverted.');
        }

        $createdIds = array_values(array_filter(array_map('intval', json_decode((string) $import->created_ids, true) ?: [])));
        if ($createdIds === []) {
            throw new \RuntimeException('Nothing to revert for this move.');
        }
        $idSet = array_flip($createdIds);

        $rows = $db->table('categories')->whereIn('id', $createdIds)->get(['id', 'parent_id', 'lang_name'])->keyBy('id');

        foreach ($db->table('categories')->whereIn('parent_id', $createdIds)->get(['id', 'lang_name']) as $child) {
            if (! isset($idSet[(int) $child->id])) {
                throw new \RuntimeException('Cannot revert: "'.($child->lang_name ?: 'category #'.$child->id)
                    .'" was added inside the imported folder. Remove it first.');
            }
        }

        $importedItemIds = array_flip(array_map('intval', json_decode((string) $import->item_ids, true) ?: []));

        foreach ($db->table('items')->whereIn('category_id', $createdIds)->get(['id', 'category_id']) as $item) {
            if (! isset($importedItemIds[(int) $item->id])) {
                $name = $rows[(int) $item->category_id]->lang_name ?? ('category #'.$item->category_id);
                throw new \RuntimeException('Cannot revert: content was added inside "'.$name.'". Remove it first.');
            }
        }

        $depth = function (int $id) use ($rows): int {
            $depth = 0;
            $cur = $id;
            $guard = 0;
            while (isset($rows[$cur]) && $guard < 50) {
                $depth++;
                $cur = (int) ($rows[$cur]->parent_id ?? 0);
                $guard++;
            }

            return $depth;
        };

        $ordered = $createdIds;
        usort($ordered, fn ($a, $b) => $depth($b) <=> $depth($a));

        foreach ($ordered as $catId) {
            if ($rows->has($catId)) {
                $db->table('items')->where('category_id', $catId)->delete();
                $db->table('categories')->where('id', $catId)->delete();
            }
        }

        $db->table('majmuo_category_imports')->where('id', $importId)->update([
            'reverted_at' => now()->toDateTimeString(),
        ]);

        CmsService::log(
            'majmuo_category_import_reverted',
            'categories',
            (int) $import->local_category_id,
            'Reverted majmuo import #'.$importId.' (removed '.count($ordered).' category(ies))',
            ['import_id' => $importId, 'majmuo_cat_id' => (int) $import->majmuo_cat_id]
        );

        return ['deleted' => count($ordered)];
    }

    private function createImportCategory(string $langName, string $englishName, int $parentId, string $languageCode, int $isTrans = 0, ?int $beforeId = null): int
    {
        return CmsService::insertCategory([
            'parent_id' => $parentId > 0 ? $parentId : null,
            'sequence' => 0,
            'lang_name' => $langName,
            'english_name' => $englishName,
            'audio_url' => null,
            'video_url' => null,
            'duas_url' => null,
            'local_audio_url' => null,
            'local_video_url' => null,
            'is_trans' => $isTrans,
            'related1' => null,
            'related2' => null,
            'notify_hijri_date' => null,
            'label1' => null,
            'label2' => null,
            'is_last_level' => 0,
            'language_code' => $languageCode,
            'content_source_id' => null,
        ], $beforeId);
    }

    /**
     * Keep the Majmuo mirror in sync and record pending review changes.
     * Never edits local items.
     *
     * @return array<string, mixed>
     */
    public function sync(bool $full = false, bool $dryRun = false): array
    {
        ini_set('memory_limit', '512M');
        $this->ensureSchema();
        $db = CmsService::db();

        if (! $dryRun) {
            $this->syncMirrorCategories();
        }

        $metaRows = $this->api->fetchDuas();
        if (! is_array($metaRows)) {
            throw new \RuntimeException('duas.php returned an unexpected shape.');
        }

        $freshMetaById = [];
        foreach ($metaRows as $row) {
            if (! is_array($row) || ! isset($row['dua_id'])) {
                continue;
            }
            $freshMetaById[(int) $row['dua_id']] = $row;
        }

        $freshIds = array_keys($freshMetaById);
        sort($freshIds);

        $oldMeta = [];
        foreach ($db->table('majmuo_duas')->get() as $row) {
            $oldMeta[(int) $row->dua_id] = (array) $row;
        }

        $localMap = [];
        foreach ($db->table('majmuo_local_map')->whereNotNull('local_category_id')->get() as $map) {
            $localMap[(int) $map->dua_id] = (int) $map->local_category_id;
        }

        if ($full) {
            $touched = $freshIds;
        } else {
            $touched = [];
            foreach ($freshIds as $did) {
                if ($this->metaDiffers($oldMeta[$did] ?? null, $freshMetaById[$did])) {
                    $touched[] = $did;
                }
            }
        }

        $removed = array_values(array_diff(array_keys($oldMeta), $freshIds));
        $batchId = gmdate('Ymd\THis\Z');

        $stats = [
            'mode' => $full ? 'full' : 'incremental',
            'dry_run' => $dryRun,
            'fresh_total' => count($freshMetaById),
            'touched' => count($touched),
            'new' => 0,
            'changed' => 0,
            'new_duas' => 0,
            'pending' => 0,
            'removed' => count($removed),
            'removed_pending' => 0,
            'failures' => 0,
            'skipped' => 0,
            'line_changes' => 0,
            'batch_id' => $batchId,
        ];

        foreach ($removed as $did) {
            $existing = $db->table('majmuo_pending_changes')
                ->where('dua_id', $did)
                ->where('change_type', 'remove_dua')
                ->where('status', 'pending')
                ->exists();

            if (! $existing) {
                $stats['removed_pending']++;
                if (! $dryRun) {
                    $old = $oldMeta[$did] ?? [];
                    $meta = [
                        'dua_name' => $old['dua_name'] ?? '',
                        'dua_name_guj' => $old['dua_name_guj'] ?? '',
                        'dua_id' => $did,
                    ];

                    $db->table('majmuo_pending_changes')->insert([
                        'category_id' => $localMap[$did] ?? null,
                        'dua_id' => $did,
                        'change_type' => 'remove_dua',
                        'meta' => json_encode($meta, JSON_UNESCAPED_UNICODE),
                        'status' => 'pending',
                        'batch_id' => $batchId,
                        'created_at' => now()->toDateTimeString(),
                    ]);
                }
            }

            // Mirror rows are removed so a later sync does not keep queueing
            // remove_dua forever. Local app content is never touched here.
            if (! $dryRun) {
                $db->table('majmuo_duas')->where('dua_id', $did)->delete();
                $db->table('majmuo_dualines')->where('dua_id', $did)->delete();
            }
        }

        foreach (array_chunk($touched, 25) as $chunk) {
            $linesById = $this->api->fetchDuaLinesBatch($chunk);

            foreach ($chunk as $did) {
                $freshLines = $linesById[$did] ?? null;
                if (! is_array($freshLines)) {
                    $stats['failures']++;

                    continue;
                }

                $meta = $freshMetaById[$did];
                $old = $oldMeta[$did] ?? null;
                $isNew = $old === null;
                $changed = $isNew || $this->metaDiffers($old, $meta);

                $oldLines = $db->table('majmuo_dualines')
                    ->where('dua_id', $did)
                    ->orderBy('cont_lineno')
                    ->orderBy('cont_id')
                    ->get();

                $oldFields = [];
                foreach ($oldLines as $line) {
                    $oldFields[(int) $line->cont_id] = $this->lineFields($line);
                }

                $newFields = [];
                foreach ($freshLines as $line) {
                    if (! is_array($line) || ! isset($line['cont_id'])) {
                        continue;
                    }
                    $newFields[(int) $line['cont_id']] = $this->lineFields($line);
                }

                $added = count(array_diff_key($newFields, $oldFields));
                $deleted = count(array_diff_key($oldFields, $newFields));
                $changedCount = 0;
                foreach (array_intersect_key($newFields, $oldFields) as $cid => $fields) {
                    if ($fields !== $oldFields[$cid]) {
                        $changedCount++;
                    }
                }
                $hasLineChange = ($added + $deleted + $changedCount) > 0;

                if ($dryRun) {
                    if ($isNew) {
                        $stats['new']++;
                        $stats['new_duas']++;
                    } elseif ($changed || $hasLineChange) {
                        $stats['changed']++;
                    }
                    $stats['line_changes'] += $added + $deleted + $changedCount;

                    continue;
                }

                if ($changed) {
                    $this->upsertDua($meta);
                }

                if ($hasLineChange || $isNew) {
                    $this->upsertLines($did, $freshLines);
                }

                $cat = $localMap[$did] ?? null;
                if ($cat !== null && ($changed || $hasLineChange)) {
                    $curRows = $db->table('items')->where('category_id', $cat)->get(['id', 'majmuo_cont_id']);
                    $curCont = [];
                    foreach ($curRows as $row) {
                        if ($row->majmuo_cont_id !== null) {
                            $curCont[(int) $row->majmuo_cont_id] = true;
                        }
                    }
                    $freshCont = [];
                    foreach ($freshLines as $line) {
                        if (is_array($line) && isset($line['cont_id'])) {
                            $freshCont[(int) $line['cont_id']] = true;
                        }
                    }
                    $overlap = count(array_intersect_key($curCont, $freshCont));

                    // Legacy blob categories are protected from destructive line
                    // diffs. Line-mode categories with a tracked cont_id overlap
                    // also skip when the mapped dua is not the current source.
                    $isLegacyBlob = $curRows->count() > 0 && ! $this->categorySupportsLineRows($cat);
                    $noOverlap = $curRows->count() > 0 && $overlap === 0;
                    if ($isLegacyBlob || $noOverlap) {
                        $stats['skipped']++;
                    } else {
                        $n = $this->recomputePending($cat, $did, $batchId);
                        $stats['pending'] += $n;
                        $stats['line_changes'] += $added + $deleted + $changedCount;
                    }
                }

                if ($isNew) {
                    $already = $db->table('majmuo_pending_changes')
                        ->where('dua_id', $did)
                        ->where('change_type', 'new_dua')
                        ->where('status', 'pending')
                        ->exists();

                    if (! $already) {
                        $pendingMeta = [
                            'dua_name' => $meta['dua_name'] ?? '',
                            'dua_name_guj' => $meta['dua_name_guj'] ?? '',
                            'lines' => count($freshLines),
                        ];
                        if ($cat !== null) {
                            $pendingMeta['suggested_category_id'] = $cat;
                        }

                        $db->table('majmuo_pending_changes')->insert([
                            'category_id' => $cat,
                            'dua_id' => $did,
                            'cont_id' => null,
                            'change_type' => 'new_dua',
                            'meta' => json_encode($pendingMeta, JSON_UNESCAPED_UNICODE),
                            'status' => 'pending',
                            'batch_id' => $batchId,
                            'created_at' => now()->toDateTimeString(),
                        ]);
                    }
                    $stats['new_duas']++;
                }

                if ($isNew) {
                    $stats['new']++;
                } elseif ($changed || $hasLineChange) {
                    $stats['changed']++;
                }
            }
        }

        if (! $dryRun) {
            $this->setState('last_sync', $batchId);
            $this->setState('last_touched_count', (string) count($touched));
            $this->setState('last_sync_mode', $stats['mode']);
            $this->setState('last_sync_at', now()->toIso8601String());
            $this->setState('last_pending_written', (string) $stats['pending']);
            $this->setState('last_new_duas', (string) $stats['new_duas']);
            $this->setState('last_sync_failures', (string) $stats['failures']);

            CmsService::log(
                'majmuo_synced',
                'majmuo_sync',
                null,
                'Majmuo sync ('.$stats['mode'].'): '.$stats['touched'].' touched, '.$stats['pending'].' pending change(s)',
                $stats
            );

            if ($stats['new'] > 0 || $stats['changed'] > 0 || $stats['removed_pending'] > 0) {
                $this->refreshEventAamalsIfNeeded();
            }
        }

        return $stats;
    }

    /**
     * Fetch events for all 12 Hijri months into the majmuo_events mirror.
     *
     * @return array<string, mixed>
     */
    public function syncEvents(bool $dryRun = false): array
    {
        $this->ensureSchema();
        $db = CmsService::db();

        $events = [];
        $monthsOk = 0;
        $monthsFailed = 0;
        $failureMessages = [];

        for ($month = 1; $month <= 12; $month++) {
            try {
                $rows = $this->api->fetchEventsForMonth($month);
                $monthsOk++;
                foreach ($rows as $row) {
                    if (! is_array($row) || ! isset($row['ev_id'])) {
                        continue;
                    }
                    $events[(int) $row['ev_id']] = $row;
                }
            } catch (\Throwable $e) {
                $monthsFailed++;
                $failureMessages[] = 'month '.$month.': '.$e->getMessage();
            }

            if (! $dryRun && ! app()->environment('testing')) {
                usleep(300000);
            }
        }

        if ($monthsOk === 0) {
            throw new \RuntimeException('majmuo.com events.php failed for all months. '.implode(' | ', $failureMessages));
        }

        $stats = [
            'dry_run' => $dryRun,
            'fetched' => count($events),
            'months_ok' => $monthsOk,
            'months_failed' => $monthsFailed,
            'deleted' => 0,
            'failures' => $failureMessages,
        ];

        if ($dryRun) {
            $stats['aamal'] = $this->buildEventsAamalList(true, array_values($events));

            return $stats;
        }

        $freshIds = array_keys($events);
        $existingIds = $db->table('majmuo_events')->pluck('ev_id')->map(fn ($id) => (int) $id)->all();

        foreach ($events as $evId => $row) {
            $db->table('majmuo_events')->updateOrInsert(
                ['ev_id' => $evId],
                [
                    'ev_day' => isset($row['ev_day']) ? (int) $row['ev_day'] : null,
                    'ev_month' => isset($row['ev_month']) ? (int) $row['ev_month'] : null,
                    'ev_title' => (string) ($row['ev_title'] ?? ''),
                    'ev_desc' => (string) ($row['ev_desc'] ?? ''),
                    'ev_type' => (string) ($row['ev_type'] ?? ''),
                ]
            );
        }

        if ($monthsFailed === 0) {
            $removed = array_values(array_diff($existingIds, $freshIds));
            if ($removed !== []) {
                $db->table('majmuo_events')->whereIn('ev_id', $removed)->delete();
                $stats['deleted'] = count($removed);
            }
        }

        $this->setState('last_events_sync', gmdate('Ymd\THis\Z'));
        $this->setState('last_events_count', (string) count($events));
        $this->setState('last_events_months_failed', (string) $monthsFailed);

        $aamal = $this->buildEventsAamalList(false);
        $stats['aamal'] = $aamal;

        CmsService::log(
            'majmuo_events_synced',
            'majmuo_events',
            null,
            'Majmuo events sync: '.count($events).' event(s), '.$monthsFailed.' failed month(s)',
            $stats
        );

        return $stats;
    }

    /**
     * Rebuild events_aamal_list from the events/duas mirror and local mapping.
     * Mirrors the "Todays Dua" priority rules: day -> month -> global.
     *
     * @param  array<int, array<string, mixed>>|null  $eventsOverride  Preview rows for dry-run without writing the mirror
     * @return array<string, mixed>
     */
    public function buildEventsAamalList(bool $dryRun = false, ?array $eventsOverride = null): array
    {
        $this->ensureSchema();
        $db = CmsService::db();

        if ($eventsOverride !== null) {
            $events = collect($eventsOverride)
                ->map(fn (array $row) => (object) $row)
                ->sortBy(fn ($event) => sprintf('%04d-%04d-%06d', (int) ($event->ev_month ?? 0), (int) ($event->ev_day ?? 0), (int) ($event->ev_id ?? 0)))
                ->values();
        } else {
            $events = $db->table('majmuo_events')->orderBy('ev_month')->orderBy('ev_day')->orderBy('ev_id')->get();
        }
        $duas = $db->table('majmuo_duas')->get(['dua_id', 'dua_dates', 'dua_days']);
        $localMap = $db->table('majmuo_local_map')
            ->whereNotNull('local_category_id')
            ->pluck('local_category_id', 'dua_id')
            ->all();

        $parsedDuas = [];
        foreach ($duas as $dua) {
            $keys = [];
            foreach (preg_split('/\s*,\s*/', trim((string) ($dua->dua_dates ?? ''))) ?: [] as $key) {
                $key = trim($key);
                if ($key !== '') {
                    $keys[$key] = true;
                }
            }
            $days = array_values(array_filter(
                array_map(fn ($day) => ucfirst(strtolower(trim($day))), preg_split('/\s*,\s*/', trim((string) ($dua->dua_days ?? ''))) ?: []),
                fn ($day) => $day !== ''
            ));
            $parsedDuas[] = [(int) $dua->dua_id, $keys, $days];
        }

        $best = [];
        foreach ($events as $event) {
            $evId = (int) $event->ev_id;
            $day = (int) $event->ev_day;
            $month = (int) $event->ev_month;
            $dayKey = $day.'-'.$month;
            $monthKey = '0-'.$month;

            foreach ($parsedDuas as [$duaId, $keys, $_days]) {
                if (isset($keys[$dayKey])) {
                    $scope = 'day';
                    $priority = 1;
                    $dateKey = $dayKey;
                } elseif (isset($keys[$monthKey])) {
                    $scope = 'month';
                    $priority = 2;
                    $dateKey = $monthKey;
                } elseif (isset($keys['0-0'])) {
                    $scope = 'global';
                    $priority = 3;
                    $dateKey = '0-0';
                } else {
                    continue;
                }

                $best[$evId.':'.$duaId] = [
                    'ev_id' => $evId,
                    'event_day' => $day,
                    'event_month' => $month,
                    'date_key' => $dateKey,
                    'scope' => $scope,
                    'priority' => $priority,
                    'dua_id' => $duaId,
                    'local_category_id' => $localMap[$duaId] ?? null,
                ];
            }
        }

        $rows = array_values($best);

        foreach ($parsedDuas as [$duaId, $keys, $days]) {
            foreach ($days as $day) {
                $rows[] = [
                    'ev_id' => 0,
                    'event_day' => 0,
                    'event_month' => 0,
                    'date_key' => $day,
                    'scope' => 'weekday',
                    'priority' => 4,
                    'dua_id' => $duaId,
                    'local_category_id' => $localMap[$duaId] ?? null,
                ];
            }
        }
        usort($rows, function (array $a, array $b): int {
            $weekdayA = $a['ev_id'] === 0 ? 1 : 0;
            $weekdayB = $b['ev_id'] === 0 ? 1 : 0;

            if ($weekdayA !== $weekdayB) {
                return $weekdayA <=> $weekdayB;
            }

            if ($weekdayA === 1) {
                return [$a['date_key'], $a['dua_id']] <=> [$b['date_key'], $b['dua_id']];
            }

            return [$a['ev_id'], $a['priority'], $a['dua_id']] <=> [$b['ev_id'], $b['priority'], $b['dua_id']];
        });

        $lineNumbers = [];
        $scopeCounts = [];
        foreach ($rows as &$row) {
            $key = $row['scope'] === 'weekday'
                ? 'weekday:'.$row['date_key']
                : $row['ev_id'].':'.$row['scope'];
            $lineNumbers[$key] = ($lineNumbers[$key] ?? 0) + 1;
            $row['lineno'] = $lineNumbers[$key];
            $scopeCounts[$row['scope']] = ($scopeCounts[$row['scope']] ?? 0) + 1;
        }
        unset($row);

        $stats = [
            'dry_run' => $dryRun,
            'total_events' => count($events),
            'rows' => count($rows),
            'covered_events' => count(array_unique(array_filter(array_column($rows, 'ev_id'), fn ($id) => $id > 0))),
            'by_scope' => $scopeCounts,
        ];

        if ($dryRun) {
            return $stats;
        }

        $db->transaction(function () use ($db, $rows) {
            $db->table('events_aamal_list')->delete();
            foreach (array_chunk($rows, 100) as $chunk) {
                $db->table('events_aamal_list')->insert($chunk);
            }
        });

        $this->setState('last_aamal_rebuild', now()->toIso8601String());

        CmsService::log(
            'majmuo_event_aamal_rebuilt',
            'events_aamal_list',
            null,
            'Rebuilt events_aamal_list: '.$stats['rows'].' row(s), '.$stats['covered_events'].' of '.$stats['total_events'].' event(s) covered',
            $stats
        );

        return $stats;
    }

    /**
     * Content-based mapping of Majmuo duas to local item rows/categories.
     * Manual mappings are preserved.
     *
     * @return array<string, mixed>
     */
    public function mapDuas(): array
    {
        ini_set('memory_limit', '512M');
        $this->ensureSchema();
        $db = CmsService::db();

        $duas = $db->table('majmuo_duas')->orderBy('dua_id')->get();
        if ($duas->isEmpty()) {
            return ['total_duas' => 0, 'matched' => 0, 'partial' => 0, 'unmatched' => 0, 'no_content' => 0, 'preserved_manual' => 0];
        }

        $categories = $db->table('categories')->get()->keyBy('id');
        $docs = [];

        foreach ($db->table('items')->orderBy('category_id')->orderBy('sequence')->orderBy('id')->get() as $item) {
            $category = $categories->get((int) $item->category_id);
            if (! $category) {
                continue;
            }

            $textParts = [
                $item->language_title ?? '',
                $item->arabic ?? '',
                $item->translation ?? '',
                $item->transliteration ?? '',
                $item->english ?? '',
            ];
            $tokens = $this->tokens($this->normalizeText(implode(' ', $textParts)));
            if ($tokens === []) {
                continue;
            }

            $itemTitle = trim((string) ($item->language_title ?? ''));
            $docs[(int) $item->id] = [
                'tokens' => array_fill_keys($tokens, true),
                'token_list' => $tokens,
                'category_id' => (int) $category->id,
                'item_id' => (int) $item->id,
                'title' => $itemTitle !== '' ? $itemTitle : $this->categoryTitle($category),
            ];
        }

        $postings = [];
        $docFreq = [];
        foreach ($docs as $itemId => $doc) {
            foreach ($doc['token_list'] as $token) {
                $postings[$token][] = $itemId;
                $docFreq[$token] = ($docFreq[$token] ?? 0) + 1;
            }
        }

        $linesByDua = [];
        foreach ($db->table('majmuo_dualines')->orderBy('dua_id')->orderBy('cont_lineno')->orderBy('cont_id')->get() as $line) {
            $linesByDua[(int) $line->dua_id][] = $line;
        }

        $existingMaps = [];
        foreach ($db->table('majmuo_local_map')->get() as $map) {
            $existingMaps[(int) $map->dua_id] = $map;
        }

        $stats = [
            'total_duas' => $duas->count(),
            'matched' => 0,
            'partial' => 0,
            'unmatched' => 0,
            'no_content' => 0,
            'preserved_manual' => 0,
        ];

        foreach ($duas as $dua) {
            $duaId = (int) $dua->dua_id;
            $existing = $existingMaps[$duaId] ?? null;

            if ($existing && $existing->status === 'manual' && $existing->local_category_id !== null
                && $categories->has((int) $existing->local_category_id)) {
                $stats['preserved_manual']++;

                continue;
            }

            $activeLines = array_values(array_filter(
                $linesByDua[$duaId] ?? [],
                fn ($line) => $this->lineIsActive($line)
            ));

            $lineTexts = [];
            foreach ($activeLines as $line) {
                $fields = $this->lineFields($line);
                $text = implode(' ', array_filter($fields, fn ($v) => $v !== null));
                if (trim($text) !== '') {
                    $lineTexts[] = $text;
                }
            }

            $duaTokens = $this->tokens($this->normalizeText(implode(' ', $lineTexts)));
            $matchable = count($lineTexts);

            if ($duaTokens === [] || $matchable === 0) {
                if ($existing && $existing->local_category_id !== null) {
                    $this->clearPendingLineChanges($duaId);
                }
                $this->upsertMap($dua, null, null, null, null, 0, 0, 'no_content');
                $stats['no_content']++;

                continue;
            }

            $hits = [];
            foreach ($duaTokens as $token) {
                if (! isset($postings[$token]) || ($docFreq[$token] ?? 0) > 150) {
                    continue;
                }
                foreach ($postings[$token] as $itemId) {
                    $hits[$itemId] = ($hits[$itemId] ?? 0) + 1;
                }
            }

            arsort($hits);
            $bestId = null;
            $bestScore = 0.0;
            $duaTokenSet = array_fill_keys($duaTokens, true);

            foreach (array_slice($hits, 0, 5, true) as $itemId => $hitCount) {
                if (! isset($docs[$itemId])) {
                    continue;
                }
                $docTokenSet = $docs[$itemId]['tokens'];
                $inter = count(array_intersect_key($duaTokenSet, $docTokenSet));
                $denom = count($duaTokenSet) + count($docTokenSet);
                $score = $denom > 0 ? (2 * $inter / $denom) : 0.0;
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $bestId = $itemId;
                }
            }

            if ($bestId === null || $bestScore < 0.25) {
                if ($existing && $existing->local_category_id !== null) {
                    $this->clearPendingLineChanges($duaId);
                }
                $this->upsertMap($dua, null, null, null, round($bestScore, 4), 0, $matchable, 'unmatched');
                $stats['unmatched']++;

                continue;
            }

            $doc = $docs[$bestId];
            $docTokens = $doc['tokens'];
            $matchedLines = 0;
            foreach ($lineTexts as $text) {
                $lineTokens = $this->tokens($this->normalizeText($text));
                if ($lineTokens === []) {
                    continue;
                }
                $covered = 0;
                foreach ($lineTokens as $token) {
                    if (isset($docTokens[$token])) {
                        $covered++;
                    }
                }
                if ($covered / count($lineTokens) >= 0.5) {
                    $matchedLines++;
                }
            }

            $status = $bestScore >= 0.5 ? 'matched' : 'partial';
            $stats[$status]++;

            if ($status === 'matched') {
                if ($existing && (int) ($existing->local_category_id ?? 0) !== (int) $doc['category_id']) {
                    $this->clearPendingLineChanges($duaId);
                }
                $this->upsertMap(
                    $dua,
                    $doc['category_id'],
                    $doc['item_id'],
                    $doc['title'],
                    round($bestScore, 4),
                    $matchedLines,
                    $matchable,
                    'matched'
                );
            } else {
                if ($existing && $existing->local_category_id !== null) {
                    $this->clearPendingLineChanges($duaId);
                }
                $this->upsertMap($dua, null, null, null, round($bestScore, 4), $matchedLines, $matchable, 'partial');
            }
        }

        CmsService::log(
            'majmuo_mapped',
            'majmuo_local_map',
            null,
            'Majmuo mapping: '.$stats['matched'].' matched, '.$stats['partial'].' partial, '.$stats['unmatched'].' unmatched, '.$stats['no_content'].' no content',
            $stats
        );

        $this->refreshEventAamalsIfNeeded();

        return $stats;
    }

    /**
     * Manually map a Majmuo dua to a local category (pass null to unmap).
     *
     * @return array<string, mixed>
     */
    public function mapDua(int $duaId, ?int $categoryId): array
    {
        $this->ensureSchema();
        $db = CmsService::db();

        $dua = $db->table('majmuo_duas')->where('dua_id', $duaId)->first();
        if (! $dua) {
            throw new \InvalidArgumentException('Majmuo dua #'.$duaId.' is not in the mirror yet. Run sync first.');
        }

        if ($categoryId === null) {
            $db->table('majmuo_local_map')->where('dua_id', $duaId)->delete();
            $this->clearPendingLineChanges($duaId);

            CmsService::log('majmuo_unmapped', 'majmuo_local_map', $duaId, 'Unmapped Majmuo dua #'.$duaId);
            $this->refreshEventAamalsIfNeeded();

            return ['dua_id' => $duaId, 'status' => 'unmapped', 'local_category_id' => null];
        }

        $cat = $db->table('categories')->where('id', $categoryId)->first();
        if (! $cat) {
            throw new \InvalidArgumentException('Local category #'.$categoryId.' does not exist.');
        }

        $firstItemId = $db->table('items')->where('category_id', $categoryId)->orderBy('id')->value('id');
        $activeLines = $db->table('majmuo_dualines')
            ->where('dua_id', $duaId)
            ->get()
            ->filter(fn ($line) => $this->lineIsActive($line))
            ->count();

        $this->clearPendingLineChanges($duaId);

        $db->table('majmuo_local_map')->updateOrInsert(
            ['dua_id' => $duaId],
            [
                'dua_name' => (string) ($dua->dua_name ?? ''),
                'dua_name_guj' => (string) ($dua->dua_name_guj ?? ''),
                'local_category_id' => $categoryId,
                'local_item_id' => $firstItemId ? (int) $firstItemId : null,
                'local_title' => $this->categoryTitle($cat),
                'score' => 1,
                'matched_lines' => $activeLines,
                'matchable_lines' => $activeLines,
                'status' => 'manual',
            ]
        );

        CmsService::log(
            'majmuo_mapped_manual',
            'majmuo_local_map',
            $duaId,
            'Mapped Majmuo dua #'.$duaId.' to category #'.$categoryId,
            ['dua_id' => $duaId, 'local_category_id' => $categoryId]
        );

        $this->refreshEventAamalsIfNeeded();

        return ['dua_id' => $duaId, 'status' => 'manual', 'local_category_id' => $categoryId];
    }

    /**
     * Content mode for a local category: line, blob or empty.
     */
    public function categoryContentMode(int $categoryId): string
    {
        $db = CmsService::db();
        if (! $db->table('items')->where('category_id', $categoryId)->exists()) {
            return 'empty';
        }

        return $this->categorySupportsLineRows($categoryId) ? 'line' : 'blob';
    }

    /**
     * Apply selected pending changes. New-dua rows require a placement category.
     *
     * @param  array<int, int>  $ids
     * @param  array<int|string, int>  $placementOverrides  pending row id => parent category id
     * @return array<string, mixed>
     */
    public function applyPending(array $ids, ?int $placementCategoryId = null, array $placementOverrides = []): array
    {
        $this->ensureSchema();
        $db = CmsService::db();

        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return ['applied' => 0, 'skipped' => 0, 'errors' => []];
        }

        $rows = $db->table('majmuo_pending_changes')
            ->whereIn('id', $ids)
            ->where('status', 'pending')
            ->orderBy('id')
            ->get();

        $applied = 0;
        $skipped = 0;
        $errors = [];

        foreach ($rows as $change) {
            $type = (string) $change->change_type;

            if ($type === 'new_dua') {
                $parentId = $placementOverrides[(int) $change->id]
                    ?? $placementOverrides[(string) $change->id]
                    ?? $placementCategoryId;
                $parentId = $parentId !== null ? (int) $parentId : null;

                if ($parentId === null || $parentId <= 0) {
                    $skipped++;

                    continue;
                }

                $parent = $db->table('categories')->where('id', $parentId)->first();
                if (! $parent) {
                    $errors[] = 'Placement category #'.$parentId.' does not exist.';

                    continue;
                }

                try {
                    $this->placeNewDua($change, $parentId);
                } catch (\Throwable $e) {
                    $errors[] = $e->getMessage();

                    continue;
                }

                $db->table('majmuo_pending_changes')->where('id', $change->id)->update(['status' => 'applied']);
                $applied++;

                continue;
            }

            if ($type === 'update') {
                $row = $db->table('items')->where('id', $change->current_row_id)->first();
                if (! $row) {
                    $errors[] = 'Item row #'.$change->current_row_id.' not found for update.';

                    continue;
                }

                if (! $this->isLineRow($row)) {
                    $errors[] = 'Refusing to overwrite protected local row #'.$row->id.'. Only line-by-line rows can be updated.';

                    continue;
                }

                [$ar, $tr, $tl, $en] = $this->normalizeLineFields(
                    $change->new_arabic,
                    $change->new_translation,
                    $change->new_transliteration,
                    $change->new_english
                );

                $db->table('items')->where('id', $row->id)->update([
                    'arabic' => $ar,
                    'translation' => $tr,
                    'transliteration' => $tl,
                    'english' => $en,
                ]);
                $db->table('majmuo_pending_changes')->where('id', $change->id)->update(['status' => 'applied']);
                $applied++;

                continue;
            }

            if ($type === 'add') {
                $catId = $change->category_id !== null ? (int) $change->category_id : null;
                if ($catId === null || ! $db->table('categories')->where('id', $catId)->exists()) {
                    $errors[] = 'Category #'.($change->category_id ?? '?').' not found for added line.';

                    continue;
                }

                if (! $this->categorySupportsLineRows($catId)) {
                    $errors[] = 'Refusing to add a line to legacy blob category #'.$catId.'. Convert it to line-by-line mode first.';

                    continue;
                }

                $first = $db->table('items')->where('category_id', $catId)->orderBy('id')->first();
                $title = $first->language_title ?? '';
                $maxSeq = (int) $db->table('items')->where('category_id', $catId)->max('sequence');

                [$ar, $tr, $tl, $en] = $this->normalizeLineFields(
                    $change->new_arabic,
                    $change->new_translation,
                    $change->new_transliteration,
                    $change->new_english
                );

                $db->table('items')->insert([
                    'category_id' => $catId,
                    'sequence' => max(2, $maxSeq + 1),
                    'language_title' => $title,
                    'arabic' => $ar,
                    'translation' => $tr,
                    'transliteration' => $tl,
                    'is_visible' => 1,
                    'english' => $en,
                    'is_line_by_line' => 1,
                    'majmuo_cont_id' => $change->cont_id,
                ]);
                $db->table('majmuo_pending_changes')->where('id', $change->id)->update(['status' => 'applied']);
                $applied++;

                continue;
            }

            if ($type === 'delete') {
                $row = $change->current_row_id !== null
                    ? $db->table('items')->where('id', $change->current_row_id)->first()
                    : null;

                if ($row !== null) {
                    if (! $this->isLineRow($row) || (int) $row->sequence === 0) {
                        $errors[] = 'Refusing to delete protected local row #'.$row->id.'.';

                        continue;
                    }

                    $db->table('items')->where('id', $row->id)->delete();
                }

                $db->table('majmuo_pending_changes')->where('id', $change->id)->update(['status' => 'applied']);
                $applied++;

                continue;
            }

            if ($type === 'remove_dua') {
                // Review acknowledgement only; local content is never auto-deleted.
                $db->table('majmuo_pending_changes')->where('id', $change->id)->update(['status' => 'applied']);
                $applied++;

                continue;
            }

            $errors[] = 'Unknown change type "'.$type.'" for pending row #'.$change->id;
        }

        if ($applied > 0) {
            $this->refreshEventAamalsIfNeeded();

            CmsService::log(
                'majmuo_applied',
                'majmuo_pending_changes',
                null,
                'Applied '.$applied.' Majmuo pending change(s)'.($skipped ? ' ('.$skipped.' new dua(s) skipped)' : ''),
                ['ids' => $ids, 'applied' => $applied, 'skipped' => $skipped, 'errors' => $errors]
            );
        }

        return ['applied' => $applied, 'skipped' => $skipped, 'errors' => $errors];
    }

    /**
     * Reject selected pending changes.
     *
     * @param  array<int, int>  $ids
     */
    public function rejectPending(array $ids): int
    {
        $this->ensureSchema();
        $db = CmsService::db();

        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return 0;
        }

        $affected = $db->table('majmuo_pending_changes')
            ->whereIn('id', $ids)
            ->where('status', 'pending')
            ->update(['status' => 'rejected']);

        if ($affected > 0) {
            CmsService::log(
                'majmuo_rejected',
                'majmuo_pending_changes',
                null,
                'Rejected '.$affected.' Majmuo pending change(s)',
                ['ids' => $ids]
            );
        }

        return $affected;
    }

    /**
     * Compute add/update/delete pending rows for a mapped category.
     */
    public function recomputePending(int $categoryId, int $duaId, string $batchId): int
    {
        $db = CmsService::db();

        $db->table('majmuo_pending_changes')
            ->where('category_id', $categoryId)
            ->whereIn('change_type', ['add', 'update', 'delete'])
            ->where('status', 'pending')
            ->delete();

        $currentRows = $db->table('items')
            ->where('category_id', $categoryId)
            ->where(function ($query) {
                $query->where('is_line_by_line', 1)->orWhereNotNull('majmuo_cont_id');
            })
            ->orderBy('sequence')
            ->orderBy('id')
            ->get(['id', 'sequence', 'arabic', 'translation', 'transliteration', 'english', 'majmuo_cont_id']);

        $freshLines = $db->table('majmuo_dualines')
            ->where('dua_id', $duaId)
            ->orderBy('cont_lineno')
            ->orderBy('cont_id')
            ->get()
            ->filter(fn ($line) => $this->lineIsActive($line));

        $freshByCont = [];
        foreach ($freshLines as $line) {
            $freshByCont[(int) $line->cont_id] = $this->lineFields($line);
        }

        $currentByCont = [];
        $unmatched = [];
        foreach ($currentRows as $row) {
            $cid = $row->majmuo_cont_id !== null ? (int) $row->majmuo_cont_id : null;
            if ($cid !== null && array_key_exists($cid, $freshByCont) && ! array_key_exists($cid, $currentByCont)) {
                $currentByCont[$cid] = $row;
            } else {
                $unmatched[] = $row;
            }
        }

        $remaining = array_values(array_diff(array_keys($freshByCont), array_keys($currentByCont)));
        $stale = [];
        foreach ($unmatched as $row) {
            $key = $this->rowFields($row);
            $matchedCid = null;
            foreach ($remaining as $index => $cid) {
                if ($freshByCont[$cid] === $key) {
                    $matchedCid = $cid;
                    unset($remaining[$index]);
                    break;
                }
            }

            if ($matchedCid !== null) {
                $currentByCont[$matchedCid] = $row;
            } elseif ($row->majmuo_cont_id !== null) {
                $stale[] = [(int) $row->majmuo_cont_id, $row];
            }
        }

        $inserts = [];
        foreach ($freshByCont as $cid => $newFields) {
            $cur = $currentByCont[$cid] ?? null;
            if ($cur !== null) {
                $oldFields = $this->rowFields($cur);
                if ($oldFields !== $newFields) {
                    $inserts[] = [
                        'change_type' => 'update',
                        'current_row_id' => (int) $cur->id,
                        'cont_id' => $cid,
                        'sequence' => (int) $cur->sequence,
                        'old' => $oldFields,
                        'new' => $newFields,
                    ];
                }
            } else {
                $inserts[] = [
                    'change_type' => 'add',
                    'current_row_id' => null,
                    'cont_id' => $cid,
                    'sequence' => null,
                    'old' => [null, null, null, null],
                    'new' => $newFields,
                ];
            }
        }

        foreach ($stale as [$cid, $row]) {
            $inserts[] = [
                'change_type' => 'delete',
                'current_row_id' => (int) $row->id,
                'cont_id' => $cid,
                'sequence' => (int) $row->sequence,
                'old' => $this->rowFields($row),
                'new' => [null, null, null, null],
            ];
        }

        foreach ($inserts as $insert) {
            $db->table('majmuo_pending_changes')->insert([
                'category_id' => $categoryId,
                'dua_id' => $duaId,
                'cont_id' => $insert['cont_id'],
                'change_type' => $insert['change_type'],
                'current_row_id' => $insert['current_row_id'],
                'sequence' => $insert['sequence'],
                'old_arabic' => $insert['old'][0],
                'old_translation' => $insert['old'][1],
                'old_transliteration' => $insert['old'][2],
                'old_english' => $insert['old'][3],
                'new_arabic' => $insert['new'][0],
                'new_translation' => $insert['new'][1],
                'new_transliteration' => $insert['new'][2],
                'new_english' => $insert['new'][3],
                'meta' => null,
                'status' => 'pending',
                'batch_id' => $batchId,
                'created_at' => now()->toDateTimeString(),
            ]);
        }

        return count($inserts);
    }

    /**
     * Arabic-script tokens used for old-HTML vs majmuo-line matching.
     *
     * @return array<int, string>
     */
    public function arabicTokens(?string $text): array
    {
        $text = (string) $text;
        $text = preg_replace('#<(style|script)\b[^>]*>.*?</\1>#is', ' ', $text) ?? $text;
        $text = preg_replace('/<br\s*\/?>/i', ' ', $text) ?? $text;
        $text = preg_replace('/<[^>]+>/', ' ', $text) ?? $text;
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[\x{0610}-\x{061A}\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}\x{0640}]/u', '', $text) ?? $text;
        $text = str_replace(
            ['أ', 'إ', 'آ', 'ٱ', 'ى', 'ة', 'ؤ', 'ئ', 'ی', 'ک', 'ہ', 'ھ', 'ۃ', 'ۀ', 'ە', 'ڪ', 'ٹ', 'ڈ', 'ڑ', 'ں', 'ے', 'ۓ', '\u{200c}', '\u{200d}', '\u{200e}', '\u{200f}'],
            ['ا', 'ا', 'ا', 'ا', 'ي', 'ه', 'و', 'ي', 'ي', 'ك', 'ه', 'ه', 'ه', 'ه', 'ه', 'ك', 'ت', 'د', 'ر', 'ن', 'ي', 'ي', ' ', ' ', ' ', ' '],
            $text
        );
        $text = mb_strtolower($text, 'UTF-8');
        preg_match_all('/[\x{0600}-\x{06FF}]+/u', $text, $matches);

        return array_values(array_unique($matches[0] ?? []));
    }

    /**
     * @return array<int, string>
     */
    public function oldItemArabicTokens(object $item): array
    {
        $tokens = [];
        foreach (['arabic', 'translation', 'transliteration', 'english'] as $field) {
            $tokens = array_merge($tokens, $this->arabicTokens((string) ($item->{$field} ?? '')));
        }

        return array_values(array_unique($tokens));
    }

    /**
     * @return array<int, string>
     */
    public function duaArabicTokens(int $duaId): array
    {
        $tokens = [];
        $lines = CmsService::db()->table('majmuo_dualines')
            ->where('dua_id', $duaId)
            ->orderBy('cont_lineno')
            ->orderBy('cont_id')
            ->get();

        foreach ($lines as $line) {
            if (! $this->lineIsActive($line)) {
                continue;
            }
            $tokens = array_merge($tokens, $this->arabicTokens((string) ($line->cont_ar ?? '')));
        }

        return array_values(array_unique($tokens));
    }

    /**
     * @return array{percent:float,matched_tokens:int,new_tokens:int,old_tokens:int}
     */
    public function arabicMatch(object $item, int $duaId): array
    {
        $oldTokens = $this->oldItemArabicTokens($item);
        $newTokens = $this->duaArabicTokens($duaId);
        $matched = count(array_intersect($newTokens, $oldTokens));

        return [
            'percent' => $newTokens === [] ? 0.0 : round($matched / count($newTokens) * 100, 1),
            'matched_tokens' => $matched,
            'new_tokens' => count($newTokens),
            'old_tokens' => count($oldTokens),
        ];
    }

    /**
     * Archive an old HTML item row and replace it with active majmuo lines at
     * the same position in its category.
     *
     * @return array<string, mixed>
     */
    public function replaceItemWithLines(int $duaId, int $itemId): array
    {
        $this->ensureSchema();
        $db = CmsService::db();

        $item = $db->table('items')->where('id', $itemId)->first();
        if (! $item) {
            throw new \RuntimeException('Item #'.$itemId.' was not found.');
        }

        if (($item->majmuo_cont_id ?? null) !== null) {
            return ['status' => 'skipped', 'reason' => 'item is already a majmuo line row', 'item_id' => $itemId, 'dua_id' => $duaId, 'inserted' => 0];
        }

        $lines = $db->table('majmuo_dualines')
            ->where('dua_id', $duaId)
            ->orderBy('cont_lineno')
            ->orderBy('cont_id')
            ->get();

        $newRows = [];
        foreach ($lines as $line) {
            if (! $this->lineIsActive($line)) {
                continue;
            }

            [$ar, $tr, $tl, $en] = $this->normalizeLineFields(
                (string) ($line->cont_ar ?? ''),
                (string) ($line->cont_trans ?? ''),
                (string) ($line->cont_translit ?? ''),
                (string) ($line->cont_action ?? '')
            );

            if ($ar === null && $tr === null && $tl === null && $en === null) {
                continue;
            }

            $newRows[] = [
                'cont_id' => (int) $line->cont_id,
                'arabic' => $ar,
                'translation' => $tr,
                'transliteration' => $tl,
                'english' => $en,
            ];
        }

        if ($newRows === []) {
            throw new \RuntimeException('Majmuo dua #'.$duaId.' has no active lines to insert.');
        }

        $firstNewId = null;
        $inserted = 0;
        $categoryId = (int) $item->category_id;

        $db->transaction(function () use ($db, $item, $itemId, $duaId, $categoryId, $newRows, &$firstNewId, &$inserted): void {
            $db->table('majmuo_items_archive')->insert([
                'item_id' => $itemId,
                'category_id' => $categoryId,
                'dua_id' => $duaId,
                'sequence' => $item->sequence ?? null,
                'language_title' => $item->language_title ?? null,
                'arabic' => $item->arabic ?? null,
                'translation' => $item->translation ?? null,
                'transliteration' => $item->transliteration ?? null,
                'english' => $item->english ?? null,
                'is_visible' => $item->is_visible ?? 1,
                'is_line_by_line' => $item->is_line_by_line ?? 0,
                'majmuo_cont_id' => $item->majmuo_cont_id ?? null,
                'archived_at' => now()->toDateTimeString(),
            ]);

            $allItems = $db->table('items')
                ->where('category_id', $categoryId)
                ->orderBy('sequence')
                ->orderBy('id')
                ->get();

            $orderedIds = [];
            $replaced = false;

            foreach ($allItems as $row) {
                $rowId = (int) $row->id;
                if ($rowId === $itemId) {
                    $replaced = true;
                    foreach ($newRows as $newRow) {
                        $newId = (int) $db->table('items')->insertGetId([
                            'category_id' => $categoryId,
                            'sequence' => 0,
                            'language_title' => $item->language_title ?? null,
                            'arabic' => $newRow['arabic'],
                            'translation' => $newRow['translation'],
                            'transliteration' => $newRow['transliteration'],
                            'is_visible' => (int) ($item->is_visible ?? 1),
                            'english' => $newRow['english'],
                            'is_line_by_line' => 1,
                            'majmuo_cont_id' => $newRow['cont_id'],
                        ]);
                        $orderedIds[] = $newId;
                        if ($firstNewId === null) {
                            $firstNewId = $newId;
                        }
                        $inserted++;
                    }

                    continue;
                }

                $orderedIds[] = $rowId;
            }

            if (! $replaced) {
                foreach ($newRows as $newRow) {
                    $newId = (int) $db->table('items')->insertGetId([
                        'category_id' => $categoryId,
                        'sequence' => count($orderedIds) + 1,
                        'language_title' => $item->language_title ?? null,
                        'arabic' => $newRow['arabic'],
                        'translation' => $newRow['translation'],
                        'transliteration' => $newRow['transliteration'],
                        'is_visible' => (int) ($item->is_visible ?? 1),
                        'english' => $newRow['english'],
                        'is_line_by_line' => 1,
                        'majmuo_cont_id' => $newRow['cont_id'],
                    ]);
                    $orderedIds[] = $newId;
                    if ($firstNewId === null) {
                        $firstNewId = $newId;
                    }
                    $inserted++;
                }
            }

            $db->table('items')->where('id', $itemId)->delete();

            foreach ($orderedIds as $index => $orderedId) {
                $db->table('items')->where('id', $orderedId)->update(['sequence' => $index + 1]);
            }

            if ($firstNewId !== null) {
                $db->table('majmuo_local_map')->where('local_item_id', $itemId)->update(['local_item_id' => $firstNewId]);
            }

            $hasTransliteration = $db->table('items')
                ->where('category_id', $categoryId)
                ->whereNotNull('transliteration')
                ->where('transliteration', '<>', '')
                ->exists();

            $db->table('categories')->where('id', $categoryId)->update(['is_trans' => $hasTransliteration ? 1 : 0]);
        });

        CmsService::log(
            'majmuo_html_replaced',
            'items',
            $itemId,
            'Replaced old HTML item #'.$itemId.' with '.$inserted.' majmuo line row(s) from dua #'.$duaId,
            ['item_id' => $itemId, 'category_id' => $categoryId, 'dua_id' => $duaId, 'inserted' => $inserted, 'first_item_id' => $firstNewId]
        );

        $this->applyCategoryExtras($categoryId, $duaId);

        return ['status' => 'replaced', 'item_id' => $itemId, 'category_id' => $categoryId, 'dua_id' => $duaId, 'inserted' => $inserted, 'first_item_id' => $firstNewId];
    }

    /**
     * Fill missing category media and English name from the mapped majmuo dua.
     *
     * Media rule: existing audio/video is never replaced; only missing
     * media is added from majmuo. English rule: the name is set when it
     * is missing, still Gujarati, or equals the Gujarati title.
     *
     * @return array{media: array<string, string>, english: string|null}
     */
    public function applyCategoryExtras(int $categoryId, int $duaId): array
    {
        $db = CmsService::db();
        $category = $db->table('categories')->where('id', $categoryId)->first();
        $dua = $db->table('majmuo_duas')->where('dua_id', $duaId)->first();
        $result = ['media' => [], 'english' => null];

        if (! $category || ! $dua) {
            return $result;
        }

        $updates = [];

        $audio = json_decode((string) ($dua->dua_audio ?? '{}'), true);
        $audioUrl = is_array($audio) && ! empty($audio['ar'])
            ? self::MAJMUO_AUDIO_BASE.$audio['ar']
            : null;

        if (blank($category->audio_url) && $audioUrl !== null) {
            $updates['audio_url'] = $audioUrl;
            $result['media']['audio_url'] = $audioUrl;
        }

        if (blank($category->video_url) && ! empty($dua->dua_video)) {
            $updates['video_url'] = (string) $dua->dua_video;
            $result['media']['video_url'] = (string) $dua->dua_video;
        }

        $english = trim((string) ($category->english_name ?? ''));
        $duaName = trim((string) ($dua->dua_name ?? ''));
        $isLatinName = $duaName !== ''
            && preg_match('/[A-Za-z]/u', $duaName) === 1
            && preg_match('/[\x{0A80}-\x{0AFF}]/u', $duaName) === 0;
        $isGujaratiEnglish = preg_match('/[\x{0A80}-\x{0AFF}]/u', $english) === 1;
        $needsEnglish = $isLatinName
            && ($english === '' || $english === trim((string) ($category->lang_name ?? '')) || $isGujaratiEnglish);

        if ($needsEnglish) {
            $updates['english_name'] = $duaName;
            $result['english'] = $duaName;
        }

        if ($updates !== []) {
            $db->table('categories')->where('id', $categoryId)->update($updates);

            CmsService::log(
                'majmuo_category_extras',
                'categories',
                $categoryId,
                'Filled from majmuo dua #'.$duaId.': '.implode(', ', array_keys($updates)),
                $result
            );
        }

        return $result;
    }

    /**
     * Replace all mapped old HTML items whose Arabic content matches the mapped
     * majmuo dua by at least the given percentage.
     *
     * @param  array<int, int>  $onlyDuaIds
     * @return array<string, mixed>
     */
    public function replaceQualifyingHtmlWithLines(float $minPercent = 50.0, bool $dryRun = true, array $onlyDuaIds = []): array
    {
        $this->ensureSchema();
        $db = CmsService::db();
        $only = array_values(array_map('intval', $onlyDuaIds));

        $maps = $db->table('majmuo_local_map')
            ->whereNotNull('local_item_id')
            ->whereNotNull('local_category_id')
            ->orderBy('dua_id')
            ->get();

        $byItem = [];
        foreach ($maps as $map) {
            if ($only !== [] && ! in_array((int) $map->dua_id, $only, true)) {
                continue;
            }
            $byItem[(int) $map->local_item_id][] = $map;
        }

        $items = [];
        $skipped = [];
        $results = [];

        foreach ($byItem as $itemId => $itemMaps) {
            $item = $db->table('items')->where('id', $itemId)->first();
            if (! $item) {
                continue;
            }

            $title = trim((string) ($item->language_title ?? ''));

            if (isset(self::HTML_REPLACE_SKIP_ITEMS[$itemId])) {
                $skipped[] = ['item_id' => $itemId, 'title' => $title, 'reason' => self::HTML_REPLACE_SKIP_ITEMS[$itemId]];

                continue;
            }

            if ((int) ($item->is_line_by_line ?? 0) === 1 || ($item->majmuo_cont_id ?? null) !== null) {
                continue;
            }

            $candidates = [];
            foreach ($itemMaps as $map) {
                $match = $this->arabicMatch($item, (int) $map->dua_id);
                $candidates[] = [
                    'dua_id' => (int) $map->dua_id,
                    'score' => (float) ($map->score ?? 0),
                    'name' => (string) ($map->dua_name_guj ?: $map->dua_name ?: ''),
                    'match' => $match,
                ];
            }

            usort($candidates, function (array $a, array $b): int {
                return [$b['match']['percent'], $b['score'], $a['dua_id']] <=> [$a['match']['percent'], $a['score'], $b['dua_id']];
            });

            $qualified = array_values(array_filter($candidates, fn (array $c): bool => $c['match']['percent'] >= $minPercent));
            if ($qualified === []) {
                $best = $candidates[0] ?? null;
                $skipped[] = [
                    'item_id' => $itemId,
                    'title' => $title,
                    'reason' => 'Arabic match below '.$minPercent.'%'.($best ? ' (best '.$best['match']['percent'].'% dua #'.$best['dua_id'].')' : ''),
                ];

                continue;
            }

            $chosen = $qualified[0];
            $override = self::HTML_REPLACE_ITEM_DUA_OVERRIDES[$itemId] ?? null;
            if ($override !== null) {
                $chosen = null;
                foreach ($qualified as $candidate) {
                    if ($candidate['dua_id'] === $override) {
                        $chosen = $candidate;
                        break;
                    }
                }
                if ($chosen === null) {
                    $skipped[] = ['item_id' => $itemId, 'title' => $title, 'reason' => 'manual choice dua #'.$override.' did not meet the Arabic threshold'];

                    continue;
                }
            }

            $results[] = [
                'item_id' => $itemId,
                'category_id' => (int) $item->category_id,
                'title' => $title,
                'dua_id' => $chosen['dua_id'],
                'dua_name' => $chosen['name'],
                'percent' => $chosen['match']['percent'],
                'score' => $chosen['score'],
                'status' => $dryRun ? 'would_replace' : 'pending',
            ];
        }

        if (! $dryRun) {
            foreach ($results as &$result) {
                try {
                    $outcome = $this->replaceItemWithLines((int) $result['dua_id'], (int) $result['item_id']);
                    $result['status'] = $outcome['status'];
                    $result['inserted'] = (int) ($outcome['inserted'] ?? 0);
                    $result['first_item_id'] = $outcome['first_item_id'] ?? null;
                } catch (\Throwable $e) {
                    $result['status'] = 'error';
                    $result['error'] = $e->getMessage();
                }
            }
            unset($result);
        }

        $replaced = count(array_filter($results, fn (array $r): bool => in_array($r['status'], ['would_replace', 'replaced'], true)));
        $errors = count(array_filter($results, fn (array $r): bool => $r['status'] === 'error'));

        return [
            'dry_run' => $dryRun,
            'min_percent' => $minPercent,
            'mapped_items' => count($byItem),
            'replaced' => $replaced,
            'errors' => $errors,
            'skipped' => count($skipped),
            'items' => $results,
            'skipped_items' => $skipped,
        ];
    }

    /**
     * @return array{0:?string,1:?string,2:?string,3:?string}
     */
    public function normalizeLineFields(?string $arabic, ?string $translation, ?string $transliteration, ?string $english): array
    {
        $ar = $this->cleanValue($arabic);
        $tr = $this->cleanValue($translation);
        $tl = $this->cleanValue($transliteration);
        $en = $this->cleanValue($english);
        if ($ar !== null || $tr !== null || $tl !== null) {
            $en = null;
        }

        return [$ar, $tr, $tl, $en];
    }

    /**
     * @return array{0:?string,1:?string,2:?string,3:?string}
     */
    public function lineFields(array|object $line): array
    {
        return $this->normalizeLineFields(
            $this->value($line, 'cont_ar'),
            $this->value($line, 'cont_trans'),
            $this->value($line, 'cont_translit'),
            $this->value($line, 'cont_action')
        );
    }

    /**
     * @return array{0:?string,1:?string,2:?string,3:?string}
     */
    public function rowFields(array|object $row): array
    {
        return $this->normalizeLineFields(
            $this->value($row, 'arabic'),
            $this->value($row, 'translation'),
            $this->value($row, 'transliteration'),
            $this->value($row, 'english')
        );
    }

    /**
     * Normalize HTML/Arabic/Gujarati text for content matching.
     */
    public function normalizeText(?string $text): string
    {
        $text = (string) ($text ?? '');
        $text = preg_replace('#<(style|script)\b[^>]*>.*?</\1>#is', ' ', $text) ?? $text;
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[\x{0610}-\x{061A}\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}\x{0640}]/u', '', $text) ?? $text;
        $text = str_replace(['أ', 'إ', 'آ', 'ٱ', 'ى', 'ة', 'ؤ', 'ئ'], ['ا', 'ا', 'ا', 'ا', 'ي', 'ه', 'و', 'ي'], $text);
        $text = mb_strtolower($text, 'UTF-8');
        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text) ?? $text;

        return trim((string) (preg_replace('/\s+/u', ' ', $text) ?? $text));
    }

    private function placeNewDua(object $change, int $parentId): void
    {
        $db = CmsService::db();
        $meta = json_decode((string) ($change->meta ?? '{}'), true);
        if (! is_array($meta)) {
            $meta = [];
        }

        $duaId = (int) $change->dua_id;
        $dua = $db->table('majmuo_duas')->where('dua_id', $duaId)->first();
        $name = trim((string) ($meta['dua_name_guj'] ?? $dua->dua_name_guj ?? $dua->dua_name ?? ''));
        if ($name === '') {
            $name = 'Dua '.$duaId;
        }
        $englishName = trim((string) ($meta['dua_name'] ?? $dua->dua_name ?? $name));
        $parent = $db->table('categories')->where('id', $parentId)->first();
        if (! $parent) {
            throw new \RuntimeException('Placement category #'.$parentId.' does not exist.');
        }

        $lines = $db->table('majmuo_dualines')
            ->where('dua_id', $duaId)
            ->orderBy('cont_lineno')
            ->orderBy('cont_id')
            ->get()
            ->filter(fn ($line) => $this->lineIsActive($line))
            ->values();

        if ($lines->isEmpty()) {
            throw new \RuntimeException('Majmuo dua #'.$duaId.' has no active lines to place.');
        }

        $hasTransliteration = false;
        foreach ($lines as $line) {
            [$ar, $tr, $tl] = $this->lineFields($line);
            if ($tl !== null) {
                $hasTransliteration = true;
                break;
            }
        }

        $categoryId = 0;
        $firstItemId = null;
        $count = 0;

        $db->transaction(function () use ($db, $parentId, $parent, $name, $englishName, $lines, $hasTransliteration, $dua, $duaId, $meta, &$categoryId, &$firstItemId, &$count) {
            $categoryId = CmsService::insertCategory([
                'parent_id' => $parentId,
                'sequence' => 0,
                'lang_name' => $name,
                'english_name' => $englishName !== '' ? $englishName : $name,
                'audio_url' => null,
                'video_url' => null,
                'duas_url' => null,
                'local_audio_url' => null,
                'local_video_url' => null,
                'is_trans' => $hasTransliteration ? 1 : 0,
                'related1' => null,
                'related2' => null,
                'notify_hijri_date' => null,
                'label1' => null,
                'label2' => null,
                'is_last_level' => 1,
                'language_code' => $parent->language_code ?? 'gu',
                'content_source_id' => null,
            ]);
            CmsService::syncCategoryType($parentId);

            foreach ($lines as $index => $line) {
                [$ar, $tr, $tl, $en] = $this->lineFields($line);
                $sequence = 2 + $index;
                $itemId = $db->table('items')->insertGetId([
                    'category_id' => $categoryId,
                    'sequence' => $sequence,
                    'language_title' => $name,
                    'arabic' => $ar,
                    'translation' => $tr,
                    'transliteration' => $tl,
                    'is_visible' => 1,
                    'english' => $en,
                    'is_line_by_line' => 1,
                    'majmuo_cont_id' => (int) $line->cont_id,
                ]);
                if ($firstItemId === null) {
                    $firstItemId = (int) $itemId;
                }
                $count++;
            }

            $db->table('majmuo_local_map')->updateOrInsert(
                ['dua_id' => $duaId],
                [
                    'dua_name' => (string) ($dua->dua_name ?? ($meta['dua_name'] ?? '')),
                    'dua_name_guj' => (string) ($dua->dua_name_guj ?? ($meta['dua_name_guj'] ?? '')),
                    'local_category_id' => $categoryId,
                    'local_item_id' => $firstItemId,
                    'local_title' => $name,
                    'score' => null,
                    'matched_lines' => $count,
                    'matchable_lines' => $count,
                    'status' => 'manual',
                ]
            );
            $this->clearPendingLineChanges($duaId);
        });

        $this->applyCategoryExtras($categoryId, $duaId);

        CmsService::log(
            'majmuo_placed_new_dua',
            'categories',
            $categoryId,
            'Placed new Majmuo dua #'.$duaId.' as category #'.$categoryId.' ('.$count.' line(s))',
            ['dua_id' => $duaId, 'category_id' => $categoryId, 'lines' => $count]
        );
    }

    private function upsertDua(array $meta): void
    {
        $duaId = (int) $meta['dua_id'];
        CmsService::db()->table('majmuo_duas')->updateOrInsert(
            ['dua_id' => $duaId],
            [
                'cat_id' => isset($meta['cat_id']) ? (int) $meta['cat_id'] : 0,
                'sr_no' => isset($meta['sr_no']) ? (int) $meta['sr_no'] : 0,
                'dua_name' => (string) ($meta['dua_name'] ?? ''),
                'dua_name_guj' => (string) ($meta['dua_name_guj'] ?? ''),
                'dua_name_ar' => (string) ($meta['dua_name_ar'] ?? ''),
                'dua_reference' => (string) ($meta['dua_reference'] ?? ''),
                'dua_video' => (string) ($meta['dua_video'] ?? ''),
                'dua_pdf' => (string) ($meta['dua_pdf'] ?? ''),
                'dua_tags' => (string) ($meta['dua_tags'] ?? ''),
                'dua_audio' => (string) ($meta['dua_audio'] ?? ''),
                'dua_days' => (string) ($meta['dua_days'] ?? ''),
                'dua_dates' => (string) ($meta['dua_dates'] ?? ''),
                'dua_time' => (string) ($meta['dua_time'] ?? ''),
                'dua_status' => (int) ($meta['dua_status'] ?? 1),
                'thumb' => (string) ($meta['thumb'] ?? ''),
                'created_on' => $meta['created_on'] ?? null,
                'modified_on' => $meta['modified_on'] ?? null,
            ]
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $freshLines
     */
    private function upsertLines(int $duaId, array $freshLines): void
    {
        $db = CmsService::db();

        $existingIds = $db->table('majmuo_dualines')
            ->where('dua_id', $duaId)
            ->pluck('cont_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $newIds = [];
        foreach ($freshLines as $line) {
            if (! is_array($line) || ! isset($line['cont_id'])) {
                continue;
            }
            $contId = (int) $line['cont_id'];
            $newIds[] = $contId;

            $db->table('majmuo_dualines')->updateOrInsert(
                ['cont_id' => $contId],
                [
                    'dua_id' => $duaId,
                    'cont_lineno' => isset($line['cont_lineno']) ? (int) $line['cont_lineno'] : 0,
                    'cont_action' => (string) ($line['cont_action'] ?? ''),
                    'cont_ar' => (string) ($line['cont_ar'] ?? ''),
                    'cont_trans' => (string) ($line['cont_trans'] ?? ''),
                    'cont_translit' => (string) ($line['cont_translit'] ?? ''),
                    'cont_ref' => (string) ($line['cont_ref'] ?? ''),
                    'created_on' => $line['created_on'] ?? null,
                    'modified_on' => $line['modified_on'] ?? null,
                    'cont_status' => array_key_exists('cont_status', $line) && $line['cont_status'] !== null ? (int) $line['cont_status'] : 1,
                ]
            );
        }

        $toDelete = array_values(array_diff($existingIds, $newIds));
        if ($toDelete !== []) {
            $db->table('majmuo_dualines')->where('dua_id', $duaId)->whereIn('cont_id', $toDelete)->delete();
        }
    }

    private function upsertMap(
        object $dua,
        ?int $categoryId,
        ?int $itemId,
        ?string $title,
        ?float $score,
        int $matchedLines,
        int $matchableLines,
        string $status
    ): void {
        CmsService::db()->table('majmuo_local_map')->updateOrInsert(
            ['dua_id' => (int) $dua->dua_id],
            [
                'dua_name' => (string) ($dua->dua_name ?? ''),
                'dua_name_guj' => (string) ($dua->dua_name_guj ?? ''),
                'local_category_id' => $categoryId,
                'local_item_id' => $itemId,
                'local_title' => $title,
                'score' => $score,
                'matched_lines' => $matchedLines,
                'matchable_lines' => $matchableLines,
                'status' => $status,
            ]
        );
    }

    /**
     * A row is editable/deletable by line pending actions only when it is a
     * line-by-line row or linked to a Majmuo mirror line. Legacy HTML blob
     * rows (even at sequence >= 2) stay protected.
     */
    private function isLineRow(object $row): bool
    {
        return (int) ($row->is_line_by_line ?? 0) === 1 || ($row->majmuo_cont_id ?? null) !== null;
    }

    /**
     * Empty categories and line-by-line categories accept line rows; legacy
     * categories with only HTML blob rows are refused.
     */
    private function categorySupportsLineRows(int $categoryId): bool
    {
        $db = CmsService::db();
        if (! $db->table('items')->where('category_id', $categoryId)->exists()) {
            return true;
        }

        return $db->table('items')
            ->where('category_id', $categoryId)
            ->where(function ($query) {
                $query->where('is_line_by_line', 1)->orWhereNotNull('majmuo_cont_id');
            })
            ->exists();
    }

    /**
     * Drop queued line-level diffs for a dua when its local mapping changes or
     * its new dua is placed. Applied/rejected history rows are preserved.
     */
    private function clearPendingLineChanges(int $duaId): void
    {
        CmsService::db()->table('majmuo_pending_changes')
            ->where('dua_id', $duaId)
            ->whereIn('change_type', ['add', 'update', 'delete'])
            ->where('status', 'pending')
            ->delete();
    }

    private function refreshEventAamalsIfNeeded(): void
    {
        try {
            if (CmsService::db()->table('majmuo_events')->exists()) {
                $this->buildEventsAamalList(false);
            }
        } catch (\Throwable $e) {
            // Derived event linkage must never break mapping or apply operations.
        }
    }

    private function metaDiffers(array|object|null $old, array $fresh): bool
    {
        if ($old === null) {
            return true;
        }

        foreach (self::DUA_META_FIELDS as $field) {
            $oldValue = (string) ($this->value($old, $field) ?? '');
            $freshValue = (string) ($fresh[$field] ?? '');
            if ($oldValue !== $freshValue) {
                return true;
            }
        }

        return false;
    }

    private function lineIsActive(array|object $line): bool
    {
        $status = $this->value($line, 'cont_status');
        if ($status === null || $status === '') {
            return true;
        }

        return (int) $status === 1;
    }

    private function value(array|object $row, string $key): mixed
    {
        if (is_array($row)) {
            return $row[$key] ?? null;
        }

        return $row->{$key} ?? null;
    }

    private function cleanValue(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    private function categoryTitle(object $cat): string
    {
        return (string) (($cat->english_name ?? '') !== '' ? $cat->english_name : ($cat->lang_name ?? ''));
    }

    /**
     * @return array<int, string>
     */
    private function tokens(string $normalized): array
    {
        $words = preg_split('/\s+/u', $normalized, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $seen = [];
        foreach ($words as $word) {
            if (mb_strlen($word, 'UTF-8') >= 2) {
                $seen[$word] = true;
            }
        }

        return array_keys($seen);
    }
}
