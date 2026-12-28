<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MajmuoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

abstract class MajmuoTestCase extends TestCase
{
    use RefreshDatabase;

    protected string $dnaPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dnaPath = database_path('majmuo-test-'.bin2hex(random_bytes(6)).'.sqlite');
        @unlink($this->dnaPath);

        $this->createDnaSchema();

        config()->set('database.connections.dna.database', $this->dnaPath);
        DB::purge('dna');
    }

    protected function tearDown(): void
    {
        DB::purge('dna');
        @unlink($this->dnaPath);

        parent::tearDown();
    }

    protected function createDnaSchema(): void
    {
        $pdo = new \PDO('sqlite:'.$this->dnaPath);
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE categories (
            id INTEGER PRIMARY KEY,
            parent_id INTEGER,
            sequence INTEGER DEFAULT 0,
            lang_name TEXT,
            english_name TEXT,
            audio_url TEXT,
            video_url TEXT,
            duas_url TEXT,
            local_audio_url TEXT,
            local_video_url TEXT,
            is_trans INTEGER DEFAULT 0,
            related1 INTEGER,
            related2 INTEGER,
            notify_hijri_date TEXT,
            label1 TEXT,
            label2 TEXT,
            is_last_level INTEGER DEFAULT 0,
            language_code TEXT DEFAULT \'gu\',
            content_source_id INTEGER DEFAULT NULL
        )');
        $pdo->exec('CREATE TABLE items (
            id INTEGER PRIMARY KEY,
            category_id INTEGER NOT NULL,
            sequence INTEGER DEFAULT 0,
            language_title TEXT,
            arabic TEXT,
            translation TEXT,
            transliteration TEXT,
            is_visible INTEGER DEFAULT 1,
            english TEXT
        )');
        $pdo->exec('CREATE TABLE events (
            id INTEGER PRIMARY KEY,
            event_group_id INTEGER NOT NULL,
            hijri_date TEXT,
            date_long TEXT,
            color TEXT,
            event_type TEXT,
            deeplink_id TEXT,
            deeplink_id_text TEXT,
            link_type TEXT,
            sequence INTEGER DEFAULT 0,
            language_code TEXT NOT NULL DEFAULT \'gu\',
            title TEXT,
            description TEXT,
            is_visible INTEGER DEFAULT 1
        )');
        $pdo->exec('CREATE TABLE languages (id INTEGER PRIMARY KEY, code TEXT, name TEXT)');
        $pdo->exec('CREATE TABLE quran (id INTEGER PRIMARY KEY, sura_id INTEGER, ayat_id INTEGER, arabic TEXT)');
        $pdo = null;
    }

    protected function dna()
    {
        return DB::connection('dna');
    }

    protected function ensureSchema(): void
    {
        (new MajmuoService(new FakeMajmuoApi))->ensureSchema();
    }

    protected function seedCategory(int $id, array $overrides = []): void
    {
        $this->dna()->table('categories')->insert(array_merge([
            'id' => $id,
            'parent_id' => null,
            'sequence' => 0,
            'lang_name' => 'Category '.$id,
            'english_name' => 'Category '.$id,
            'audio_url' => null,
            'video_url' => null,
            'duas_url' => null,
            'local_audio_url' => null,
            'local_video_url' => null,
            'is_trans' => 0,
            'related1' => null,
            'related2' => null,
            'notify_hijri_date' => null,
            'label1' => null,
            'label2' => null,
            'is_last_level' => 0,
            'language_code' => 'gu',
            'content_source_id' => null,
        ], $overrides));
    }

    protected function seedItem(int $categoryId, int $sequence, array $overrides = []): int
    {
        return (int) $this->dna()->table('items')->insertGetId(array_merge([
            'category_id' => $categoryId,
            'sequence' => $sequence,
            'language_title' => null,
            'arabic' => null,
            'translation' => null,
            'transliteration' => null,
            'is_visible' => 1,
            'english' => null,
        ], $overrides));
    }

    protected function seedMap(int $duaId, int $categoryId, string $status = 'manual'): void
    {
        $this->dna()->table('majmuo_local_map')->updateOrInsert(
            ['dua_id' => $duaId],
            [
                'dua_name' => 'Dua '.$duaId,
                'dua_name_guj' => 'દુઆ '.$duaId,
                'local_category_id' => $categoryId,
                'local_item_id' => null,
                'local_title' => 'Category '.$categoryId,
                'score' => $status === 'manual' ? 1 : 0.8,
                'matched_lines' => 1,
                'matchable_lines' => 1,
                'status' => $status,
            ]
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function duaRow(int $duaId, array $overrides = []): array
    {
        return array_merge([
            'dua_id' => $duaId,
            'cat_id' => 1,
            'sr_no' => $duaId,
            'dua_name' => 'Dua '.$duaId,
            'dua_name_guj' => 'દુઆ '.$duaId,
            'dua_name_ar' => 'دعاء '.$duaId,
            'dua_reference' => '',
            'dua_video' => '',
            'dua_pdf' => '',
            'dua_tags' => '',
            'dua_audio' => '',
            'dua_days' => '',
            'dua_dates' => '',
            'dua_time' => '',
            'dua_status' => 1,
            'thumb' => '',
            'created_on' => '2026-01-01 00:00:00',
            'modified_on' => '2026-01-01 00:00:00',
        ], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    protected function lineRow(int $duaId, int $contId, array $overrides = []): array
    {
        return array_merge([
            'cont_id' => $contId,
            'dua_id' => $duaId,
            'cont_lineno' => 1,
            'cont_action' => '',
            'cont_ar' => 'عربي '.$contId,
            'cont_trans' => 'ગુજરાતી '.$contId,
            'cont_translit' => '',
            'cont_ref' => '',
            'created_on' => '2026-01-01 00:00:00',
            'modified_on' => '2026-01-01 00:00:00',
            'cont_status' => 1,
        ], $overrides);
    }

    protected function editor(): User
    {
        return User::factory()->create(['role' => 'editor']);
    }
}
