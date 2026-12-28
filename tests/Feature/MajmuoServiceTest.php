<?php

namespace Tests\Feature;

use App\Services\MajmuoService;

class MajmuoServiceTest extends MajmuoTestCase
{
    public function test_ensure_schema_is_idempotent_and_adds_mirror_tables_and_columns(): void
    {
        $service = new MajmuoService(new FakeMajmuoApi);
        $service->ensureSchema();
        $service->ensureSchema();

        $tables = collect($this->dna()->select("SELECT name FROM sqlite_master WHERE type = 'table'"))
            ->pluck('name')
            ->all();

        foreach ([
            'majmuo_duas', 'majmuo_dualines', 'majmuo_local_map', 'majmuo_pending_changes',
            'majmuo_sync_state', 'majmuo_events', 'events_aamal_list',
        ] as $expected) {
            $this->assertContains($expected, $tables);
        }

        $columns = collect($this->dna()->select("PRAGMA table_info('items')"))
            ->pluck('name')
            ->all();
        $this->assertContains('is_line_by_line', $columns);
        $this->assertContains('majmuo_cont_id', $columns);
    }

    public function test_sync_dry_run_does_not_write_mirror_state_or_pending(): void
    {
        $this->seedCategory(1);

        $api = new FakeMajmuoApi;
        $api->duas = [$this->duaRow(1)];
        $api->lines = [1 => [$this->lineRow(1, 101)]];

        $stats = (new MajmuoService($api))->sync(false, true);

        $this->assertSame('incremental', $stats['mode']);
        $this->assertTrue($stats['dry_run']);
        $this->assertSame(1, $stats['touched']);
        $this->assertSame(1, $stats['new']);
        $this->assertSame(1, $stats['new_duas']);
        $this->assertSame(0, $stats['pending']);

        $this->assertSame(0, $this->dna()->table('majmuo_duas')->count());
        $this->assertSame(0, $this->dna()->table('majmuo_dualines')->count());
        $this->assertSame(0, $this->dna()->table('majmuo_pending_changes')->count());
        $this->assertSame(0, $this->dna()->table('majmuo_sync_state')->count());
    }

    public function test_line_sync_queues_updates_adds_and_deletes_until_reviewed_and_applied(): void
    {
        $this->seedCategory(1);
        $this->seedCategory(2, ['parent_id' => 1]);
        $this->ensureSchema();

        $item101 = $this->seedItem(2, 2, [
            'is_line_by_line' => 1,
            'majmuo_cont_id' => 101,
            'language_title' => 'Existing Dua',
            'arabic' => 'Old Arabic 101',
            'translation' => 'Old gu 101',
        ]);
        $item102 = $this->seedItem(2, 3, [
            'is_line_by_line' => 1,
            'majmuo_cont_id' => 102,
            'language_title' => 'Existing Dua',
            'arabic' => 'Arabic 102',
            'translation' => 'Gu 102',
        ]);
        $this->seedMap(1, 2);

        $api = new FakeMajmuoApi;
        $api->duas = [$this->duaRow(1)];
        $api->lines = [1 => [
            $this->lineRow(1, 101, [
                'cont_ar' => 'New Arabic 101',
                'cont_trans' => 'New gu 101',
                'cont_translit' => 'New translit 101',
            ]),
            $this->lineRow(1, 103, [
                'cont_action' => 'Read 3 times',
                'cont_ar' => '',
                'cont_trans' => '',
                'cont_translit' => '',
            ]),
        ]];

        $service = new MajmuoService($api);
        $stats = $service->sync();

        $this->assertSame(1, $stats['touched']);
        $this->assertSame(3, $stats['pending']);
        $this->assertSame(1, $stats['new_duas']);

        // Approved/local content is untouched by sync itself.
        $this->assertSame('Old Arabic 101', $this->dna()->table('items')->where('id', $item101)->value('arabic'));
        $this->assertTrue($this->dna()->table('items')->where('id', $item102)->exists());

        $lineChanges = $this->dna()->table('majmuo_pending_changes')
            ->where('category_id', 2)
            ->whereIn('change_type', ['add', 'update', 'delete'])
            ->where('status', 'pending')
            ->get();
        $this->assertCount(3, $lineChanges);
        $byType = $lineChanges->keyBy('change_type');
        $this->assertSame($item101, (int) $byType['update']->current_row_id);
        $this->assertNull($byType['update']->new_english);
        $this->assertSame(103, (int) $byType['add']->cont_id);
        $this->assertSame($item102, (int) $byType['delete']->current_row_id);
        $newDua = $this->dna()->table('majmuo_pending_changes')->where('change_type', 'new_dua')->first();
        $this->assertNotNull($newDua);

        $ids = $byType->pluck('id')->map(fn ($id) => (int) $id)->all();
        $result = $service->applyPending($ids);

        $this->assertSame(3, $result['applied']);
        $this->assertSame(0, $result['skipped']);
        $this->assertSame([], $result['errors']);

        $updated = $this->dna()->table('items')->where('id', $item101)->first();
        $this->assertSame('New Arabic 101', $updated->arabic);
        $this->assertSame('New gu 101', $updated->translation);
        $this->assertSame('New translit 101', $updated->transliteration);
        $this->assertNull($updated->english);

        $this->assertFalse($this->dna()->table('items')->where('id', $item102)->exists());

        $added = $this->dna()->table('items')->where('majmuo_cont_id', 103)->first();
        $this->assertNotNull($added);
        $this->assertSame(2, (int) $added->category_id);
        $this->assertSame(4, (int) $added->sequence);
        $this->assertSame(1, (int) $added->is_line_by_line);
        $this->assertNull($added->arabic);
        $this->assertSame('Read 3 times', $added->english);

        // Already applied rows are not applied twice.
        $this->assertSame(0, $service->applyPending([(int) $byType['update']->id])['applied']);

        // New-dua rows require an explicit placement category.
        $skipped = $service->applyPending([(int) $newDua->id]);
        $this->assertSame(0, $skipped['applied']);
        $this->assertSame(1, $skipped['skipped']);

        $this->assertSame(1, $service->rejectPending([(int) $newDua->id]));
        $this->assertSame('rejected', $this->dna()->table('majmuo_pending_changes')->where('id', $newDua->id)->value('status'));
    }

    public function test_legacy_blob_categories_are_protected_from_automatic_and_manual_line_changes(): void
    {
        $this->seedCategory(1);
        $this->seedCategory(5, ['parent_id' => 1, 'is_last_level' => 1]);
        $this->ensureSchema();

        $blobId = $this->seedItem(5, 1, [
            'language_title' => 'Legacy Blob',
            'arabic' => '<p>Legacy HTML blob</p>',
            'translation' => 'જૂનું ભાષાંતર',
            'is_line_by_line' => 0,
        ]);
        $this->seedMap(2, 5);

        $api = new FakeMajmuoApi;
        $api->duas = [$this->duaRow(2)];
        $api->lines = [2 => [$this->lineRow(2, 201), $this->lineRow(2, 202)]];

        $service = new MajmuoService($api);
        $stats = $service->sync();

        $this->assertGreaterThanOrEqual(1, $stats['skipped']);
        $this->assertSame(0, $this->dna()->table('majmuo_pending_changes')
            ->whereIn('change_type', ['add', 'update', 'delete'])
            ->count());
        $this->assertSame('<p>Legacy HTML blob</p>', $this->dna()->table('items')->where('id', $blobId)->value('arabic'));

        $updateId = $this->dna()->table('majmuo_pending_changes')->insertGetId([
            'category_id' => 5,
            'dua_id' => 2,
            'cont_id' => 201,
            'change_type' => 'update',
            'current_row_id' => $blobId,
            'new_arabic' => 'Hacked',
            'new_translation' => 'Hacked',
            'status' => 'pending',
            'created_at' => now()->toDateTimeString(),
        ]);
        $deleteId = $this->dna()->table('majmuo_pending_changes')->insertGetId([
            'category_id' => 5,
            'dua_id' => 2,
            'cont_id' => 201,
            'change_type' => 'delete',
            'current_row_id' => $blobId,
            'status' => 'pending',
            'created_at' => now()->toDateTimeString(),
        ]);
        $addId = $this->dna()->table('majmuo_pending_changes')->insertGetId([
            'category_id' => 5,
            'dua_id' => 2,
            'cont_id' => 203,
            'change_type' => 'add',
            'new_arabic' => 'new line',
            'new_translation' => 'new line gu',
            'status' => 'pending',
            'created_at' => now()->toDateTimeString(),
        ]);

        $result = $service->applyPending([$updateId, $deleteId, $addId]);

        $this->assertSame(0, $result['applied']);
        $this->assertCount(3, $result['errors']);
        $this->assertStringContainsString('protected local row', $result['errors'][0]);
        $this->assertStringContainsString('legacy blob category', implode(' ', $result['errors']));

        $this->assertSame(1, $this->dna()->table('items')->where('category_id', 5)->count());
        $blob = $this->dna()->table('items')->where('id', $blobId)->first();
        $this->assertSame('<p>Legacy HTML blob</p>', $blob->arabic);
        $this->assertSame('જૂનું ભાષાંતર', $blob->translation);
    }

    public function test_new_dua_placement_creates_line_category_and_manual_mapping(): void
    {
        $this->seedCategory(1, ['english_name' => 'Root', 'is_last_level' => 1]);

        $api = new FakeMajmuoApi;
        $api->duas = [$this->duaRow(3, [
            'dua_name' => 'New Dua En',
            'dua_name_guj' => 'નવી દુઆ',
        ])];
        $api->lines = [3 => [
            $this->lineRow(3, 301),
            $this->lineRow(3, 302, ['cont_translit' => 'Translit 302']),
            $this->lineRow(3, 303, ['cont_status' => 0]),
        ]];

        $service = new MajmuoService($api);
        $service->sync();

        $pending = $this->dna()->table('majmuo_pending_changes')
            ->where('dua_id', 3)
            ->where('change_type', 'new_dua')
            ->first();
        $this->assertNotNull($pending);

        $skipped = $service->applyPending([(int) $pending->id]);
        $this->assertSame(1, $skipped['skipped']);
        $this->assertSame(1, $this->dna()->table('categories')->count());

        $result = $service->applyPending([(int) $pending->id], 1);
        $this->assertSame(1, $result['applied']);
        $this->assertSame([], $result['errors']);

        $newCat = $this->dna()->table('categories')->where('parent_id', 1)->first();
        $this->assertNotNull($newCat);
        $this->assertSame('નવી દુઆ', $newCat->lang_name);
        $this->assertSame('New Dua En', $newCat->english_name);
        $this->assertSame(1, (int) $newCat->is_last_level);
        $this->assertSame(1, (int) $newCat->is_trans);
        $this->assertSame(0, (int) $this->dna()->table('categories')->where('id', 1)->value('is_last_level'));

        $items = $this->dna()->table('items')->where('category_id', $newCat->id)->orderBy('sequence')->get();
        $this->assertCount(2, $items);
        $this->assertSame([2, 3], $items->pluck('sequence')->map(fn ($v) => (int) $v)->all());
        $this->assertSame([301, 302], $items->pluck('majmuo_cont_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame([1, 1], $items->pluck('is_line_by_line')->map(fn ($v) => (int) $v)->all());
        $this->assertNull($items[0]->english);
        $this->assertNull($items[1]->english);
        $this->assertSame('Translit 302', $items[1]->transliteration);

        $map = $this->dna()->table('majmuo_local_map')->where('dua_id', 3)->first();
        $this->assertNotNull($map);
        $this->assertSame((int) $newCat->id, (int) $map->local_category_id);
        $this->assertSame('manual', $map->status);
        $this->assertSame(2, (int) $map->matched_lines);

        $this->assertSame('applied', $this->dna()->table('majmuo_pending_changes')->where('id', $pending->id)->value('status'));
    }

    public function test_removed_upstream_dua_is_queued_once_and_apply_keeps_local_content(): void
    {
        $this->seedCategory(1);
        $this->seedCategory(7, ['parent_id' => 1]);
        $this->ensureSchema();
        $localItem = $this->seedItem(7, 1, [
            'language_title' => 'Keep Me',
            'arabic' => 'Local content',
            'is_line_by_line' => 0,
        ]);
        $this->seedMap(2, 7);

        $api = new FakeMajmuoApi;
        $api->duas = [$this->duaRow(1), $this->duaRow(2)];
        $api->lines = [
            1 => [$this->lineRow(1, 101)],
            2 => [$this->lineRow(2, 201)],
        ];

        $service = new MajmuoService($api);
        $service->sync();
        $this->assertTrue($this->dna()->table('majmuo_duas')->where('dua_id', 2)->exists());

        $api->duas = [$this->duaRow(1)];
        $stats = $service->sync();

        $this->assertSame(1, $stats['removed']);
        $this->assertSame(1, $stats['removed_pending']);

        $this->assertFalse($this->dna()->table('majmuo_duas')->where('dua_id', 2)->exists());
        $this->assertSame(0, $this->dna()->table('majmuo_dualines')->where('dua_id', 2)->count());

        $pending = $this->dna()->table('majmuo_pending_changes')
            ->where('dua_id', 2)
            ->where('change_type', 'remove_dua')
            ->first();
        $this->assertNotNull($pending);
        $this->assertSame(7, (int) $pending->category_id);
        $meta = json_decode((string) $pending->meta, true);
        $this->assertSame('Dua 2', $meta['dua_name']);

        $this->assertTrue($this->dna()->table('items')->where('id', $localItem)->exists());

        $result = $service->applyPending([(int) $pending->id]);
        $this->assertSame(1, $result['applied']);
        $this->assertSame('applied', $this->dna()->table('majmuo_pending_changes')->where('id', $pending->id)->value('status'));
        $this->assertTrue($this->dna()->table('items')->where('id', $localItem)->exists());

        // A later sync does not queue remove_dua forever.
        $again = $service->sync();
        $this->assertSame(0, $again['removed_pending']);
        $this->assertSame(1, $this->dna()->table('majmuo_pending_changes')
            ->where('dua_id', 2)
            ->where('change_type', 'remove_dua')
            ->count());
    }

    public function test_events_sync_builds_aamal_list_with_day_month_global_priority(): void
    {
        $this->seedCategory(1);
        $this->seedCategory(30, ['parent_id' => 1]);

        $api = new FakeMajmuoApi;
        $api->duas = [
            $this->duaRow(10, ['dua_dates' => '10-1,0-1,0-0']),
            $this->duaRow(11, ['dua_dates' => '0-2,0-0']),
            $this->duaRow(12, ['dua_dates' => '0-0']),
        ];
        $api->lines = [
            10 => [$this->lineRow(10, 1010)],
            11 => [$this->lineRow(11, 1011)],
            12 => [$this->lineRow(12, 1012)],
        ];
        $api->eventsByMonth = [
            1 => [['ev_id' => 1, 'ev_day' => 10, 'ev_month' => 1, 'ev_title' => 'Event One', 'ev_desc' => '<p>Desc 1</p>', 'ev_type' => 'holy']],
            2 => [['ev_id' => 2, 'ev_day' => 5, 'ev_month' => 2, 'ev_title' => 'Event Two', 'ev_desc' => '<p>Desc 2</p>', 'ev_type' => 'occasion']],
        ];

        $service = new MajmuoService($api);
        $service->sync();
        $service->mapDua(10, 30);

        $dry = $service->syncEvents(true);
        $this->assertSame(2, $dry['fetched']);
        $this->assertSame(12, $dry['months_ok']);
        $this->assertSame(0, $dry['months_failed']);
        $this->assertSame(6, $dry['aamal']['rows']);
        $this->assertSame(0, $this->dna()->table('majmuo_events')->count());
        $this->assertSame(0, $this->dna()->table('events_aamal_list')->count());

        $stats = $service->syncEvents(false);
        $this->assertSame(2, $stats['fetched']);
        $this->assertSame(6, $stats['aamal']['rows']);
        $this->assertSame(2, $stats['aamal']['total_events']);
        $this->assertSame(2, $this->dna()->table('majmuo_events')->count());
        $this->assertSame(6, $this->dna()->table('events_aamal_list')->count());

        $day = $this->dna()->table('events_aamal_list')->where('ev_id', 1)->where('dua_id', 10)->first();
        $this->assertSame('day', $day->scope);
        $this->assertSame(1, (int) $day->priority);
        $this->assertSame('10-1', $day->date_key);
        $this->assertSame(30, (int) $day->local_category_id);

        $month = $this->dna()->table('events_aamal_list')->where('ev_id', 2)->where('dua_id', 11)->first();
        $this->assertSame('month', $month->scope);
        $this->assertSame(2, (int) $month->priority);
        $this->assertSame('0-2', $month->date_key);

        $global = $this->dna()->table('events_aamal_list')->where('ev_id', 1)->where('dua_id', 11)->first();
        $this->assertSame('global', $global->scope);
        $this->assertSame(3, (int) $global->priority);
        $this->assertSame('0-0', $global->date_key);

        $globalDua10 = $this->dna()->table('events_aamal_list')->where('ev_id', 2)->where('dua_id', 10)->first();
        $this->assertSame('global', $globalDua10->scope);
        $this->assertSame(3, (int) $globalDua10->priority);

        // Mapping changes refresh event-aamal links immediately.
        $service->mapDua(10, null);
        $this->assertNull($this->dna()->table('events_aamal_list')->where('dua_id', 10)->value('local_category_id'));
    }

    public function test_auto_map_matches_content_and_preserves_manual_mappings(): void
    {
        $this->seedCategory(40, ['english_name' => 'Bismillah']);
        $this->ensureSchema();
        $this->seedItem(40, 1, [
            'arabic' => 'بسم الله',
            'translation' => 'બિસ્મિલ્લાહ',
            'is_line_by_line' => 1,
        ]);

        $api = new FakeMajmuoApi;
        $api->duas = [$this->duaRow(50)];
        $api->lines = [50 => [
            $this->lineRow(50, 501, [
                'cont_ar' => 'بسم الله',
                'cont_trans' => 'બિસ્મિલ્લાહ',
            ]),
        ]];

        $service = new MajmuoService($api);
        $service->sync();

        $stats = $service->mapDuas();
        $this->assertSame(1, $stats['matched']);
        $this->assertSame(0, $stats['preserved_manual']);

        $map = $this->dna()->table('majmuo_local_map')->where('dua_id', 50)->first();
        $this->assertSame(40, (int) $map->local_category_id);
        $this->assertSame('matched', $map->status);
        $this->assertGreaterThanOrEqual(0.5, (float) $map->score);

        $this->seedCategory(41, ['english_name' => 'Manual Target']);
        $service->mapDua(50, 41);

        $second = $service->mapDuas();
        $this->assertSame(1, $second['preserved_manual']);
        $this->assertSame(0, $second['matched']);

        $map = $this->dna()->table('majmuo_local_map')->where('dua_id', 50)->first();
        $this->assertSame(41, (int) $map->local_category_id);
        $this->assertSame('manual', $map->status);
    }

    public function test_map_dua_rejects_missing_mirror_dua_or_category(): void
    {
        $this->ensureSchema();
        $service = new MajmuoService(new FakeMajmuoApi);

        try {
            $service->mapDua(999, null);
            $this->fail('Expected missing mirror dua to fail.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('is not in the mirror yet', $e->getMessage());
        }

        $this->dna()->table('majmuo_duas')->insert($this->duaRow(5));
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('does not exist');
        $service->mapDua(5, 9999);
    }
}
