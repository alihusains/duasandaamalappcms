<?php

namespace Tests\Feature;

use App\Services\MajmuoService;

class MajmuoDateFeaturesTest extends MajmuoTestCase
{
    public function test_build_events_aamal_list_adds_weekday_rows_from_dua_days(): void
    {
        $this->ensureSchema();
        $this->seedCategory(30);
        $this->dna()->table('majmuo_duas')->insert($this->duaRow(7, [
            'dua_days' => 'Thursday,Tuesday',
            'dua_dates' => '',
        ]));
        $this->seedMap(7, 30);

        (new MajmuoService(new FakeMajmuoApi))->buildEventsAamalList();

        $rows = $this->dna()->table('events_aamal_list')->where('scope', 'weekday')->get();
        $this->assertCount(2, $rows);

        foreach ($rows as $row) {
            $this->assertSame(0, (int) $row->ev_id);
            $this->assertSame(4, (int) $row->priority);
            $this->assertSame(30, (int) $row->local_category_id);
            $this->assertSame(1, (int) $row->lineno);
        }

        $this->assertSame(['Thursday', 'Tuesday'], $rows->pluck('date_key')->sort()->values()->all());
    }

    public function test_events_aamal_list_schema_repair_allows_multiple_date_keys_per_event_dua(): void
    {
        $this->dna()->statement('CREATE TABLE events_aamal_list (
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
            UNIQUE(ev_id, dua_id)
        )');

        (new MajmuoService(new FakeMajmuoApi))->ensureSchema();

        $sql = (string) ($this->dna()->selectOne("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'events_aamal_list'")->sql ?? '');
        $this->assertStringContainsString('UNIQUE(ev_id, dua_id, date_key)', $sql);
    }

    public function test_apply_category_extras_fills_missing_media_and_english_name(): void
    {
        $this->ensureSchema();
        $this->seedCategory(120, [
            'lang_name' => 'ઝિયારતે આશુરા',
            'english_name' => 'ઝિયારતે આશુરા',
        ]);
        $this->dna()->table('majmuo_duas')->insert($this->duaRow(3632, [
            'dua_name' => 'ZIYARAT E AASHURA',
            'dua_audio' => '{"ar":"3632_ar.mp3"}',
            'dua_video' => 'https://www.youtube.com/watch?v=JruzPbKIMdE',
        ]));

        $result = (new MajmuoService(new FakeMajmuoApi))->applyCategoryExtras(120, 3632);

        $this->assertSame('ZIYARAT E AASHURA', $result['english']);
        $this->assertSame('https://majmuo.com/data/audio/3632_ar.mp3', $result['media']['audio_url']);
        $this->assertSame('https://www.youtube.com/watch?v=JruzPbKIMdE', $result['media']['video_url']);

        $category = $this->dna()->table('categories')->where('id', 120)->first();
        $this->assertSame('https://majmuo.com/data/audio/3632_ar.mp3', $category->audio_url);
        $this->assertSame('https://www.youtube.com/watch?v=JruzPbKIMdE', $category->video_url);
        $this->assertSame('ZIYARAT E AASHURA', $category->english_name);
    }

    public function test_apply_category_extras_keeps_existing_media_and_english_name(): void
    {
        $this->ensureSchema();
        $this->seedCategory(120, [
            'lang_name' => 'ઝિયારતે આશુરા',
            'english_name' => 'ZIYARAT E AASHURA',
            'audio_url' => 'https://cdn.example/existing.mp3',
            'video_url' => 'https://cdn.example/existing.mp4',
        ]);
        $this->dna()->table('majmuo_duas')->insert($this->duaRow(3632, [
            'dua_name' => 'ZIYARAT E AASHURA',
            'dua_audio' => '{"ar":"3632_ar.mp3"}',
            'dua_video' => 'https://www.youtube.com/watch?v=JruzPbKIMdE',
        ]));

        $result = (new MajmuoService(new FakeMajmuoApi))->applyCategoryExtras(120, 3632);

        $this->assertSame([], $result['media']);
        $this->assertNull($result['english']);

        $category = $this->dna()->table('categories')->where('id', 120)->first();
        $this->assertSame('https://cdn.example/existing.mp3', $category->audio_url);
        $this->assertSame('https://cdn.example/existing.mp4', $category->video_url);
        $this->assertSame('ZIYARAT E AASHURA', $category->english_name);
    }

    public function test_replace_item_with_lines_fills_extras_from_mapped_dua(): void
    {
        $this->ensureSchema();
        $this->seedCategory(120, [
            'lang_name' => 'ઝિયારતે આશુરા',
            'english_name' => 'ઝિયારતે આશુરા',
        ]);
        $this->dna()->table('majmuo_duas')->insert($this->duaRow(3632, [
            'dua_name' => 'ZIYARAT E AASHURA',
            'dua_audio' => '{"ar":"3632_ar.mp3"}',
        ]));
        $this->dna()->table('majmuo_dualines')->insert($this->lineRow(3632, 115203));
        $this->seedMap(3632, 120);

        $itemId = $this->seedItem(120, 0, [
            'language_title' => 'ઝિયારતે આશુરા',
            'arabic' => '<p>old html blob</p>',
        ]);
        $this->dna()->table('majmuo_local_map')->where('dua_id', 3632)->update(['local_item_id' => $itemId]);

        $result = (new MajmuoService(new FakeMajmuoApi))->replaceItemWithLines(3632, $itemId);
        $this->assertSame('replaced', $result['status']);

        $category = $this->dna()->table('categories')->where('id', 120)->first();
        $this->assertSame('https://majmuo.com/data/audio/3632_ar.mp3', $category->audio_url);
        $this->assertSame('ZIYARAT E AASHURA', $category->english_name);

        $firstRow = $this->dna()->table('items')->where('id', $result['first_item_id'])->first();
        $this->assertSame(1, (int) $firstRow->is_line_by_line);
        $this->assertNull($this->dna()->table('items')->where('id', $itemId)->first());
    }
}
