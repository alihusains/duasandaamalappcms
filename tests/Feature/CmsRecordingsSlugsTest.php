<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\CmsService;
use App\Services\PlaylistService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CmsRecordingsSlugsTest extends TestCase
{
    use RefreshDatabase;

    protected string $dnaPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dnaPath = database_path('recordings-slugs-test-'.bin2hex(random_bytes(6)).'.sqlite');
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

    private function createDnaSchema(): void
    {
        $pdo = new \PDO('sqlite:'.$this->dnaPath);
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE categories (
            id INTEGER PRIMARY KEY, parent_id INTEGER, sequence INTEGER DEFAULT 0,
            lang_name TEXT, english_name TEXT, audio_url TEXT, video_url TEXT,
            duas_url TEXT, local_audio_url TEXT, local_video_url TEXT,
            is_trans INTEGER DEFAULT 0, related1 INTEGER, related2 INTEGER,
            notify_hijri_date TEXT, label1 TEXT, label2 TEXT,
            is_last_level INTEGER DEFAULT 0, language_code TEXT DEFAULT \'gu\',
            content_source_id INTEGER DEFAULT NULL
        )');
        $pdo->exec('CREATE TABLE media_creators (id INTEGER PRIMARY KEY, creator_type TEXT, name_en TEXT, creator_sequence INTEGER DEFAULT 0)');
        $pdo->exec('CREATE TABLE media_assets (id INTEGER PRIMARY KEY, media_type TEXT, title TEXT, creator_id INTEGER, sequence INTEGER DEFAULT 0)');
        $pdo->exec('CREATE TABLE media_files (id INTEGER PRIMARY KEY, asset_id INTEGER, source_url TEXT, is_primary INTEGER DEFAULT 1)');
        $pdo->exec('CREATE TABLE media_links (id INTEGER PRIMARY KEY, asset_id INTEGER, owner_type TEXT, owner_id INTEGER, sequence INTEGER DEFAULT 0)');
        $pdo->exec('CREATE TABLE languages (id INTEGER PRIMARY KEY, code TEXT, name TEXT, is_rtl INTEGER DEFAULT 0)');

        $pdo->exec("INSERT INTO languages (id, code, name, is_rtl) VALUES (1, 'gu', 'Gujarati', 0)");
        $pdo->exec("INSERT INTO categories (id, lang_name, english_name, audio_url, is_last_level, language_code)
            VALUES (120, 'ઝિયારતે આશુરા', 'Ziyarat Ashura', 'https://example.test/ali-fani.mp3', 1, 'gu')");
        $pdo->exec("INSERT INTO categories (id, lang_name, english_name, audio_url, is_last_level, language_code)
            VALUES (121, 'ઝિયારતે અમીનુલ્લાહ', 'Ziyarat Aminullah', NULL, 1, 'gu')");
        $pdo = null;
    }

    private function editor(): User
    {
        return User::create([
            'name' => 'Editor',
            'email' => 'editor-'.bin2hex(random_bytes(5)).'@example.test',
            'password' => 'secret-password',
            'status' => 1,
            'role' => 'editor',
        ]);
    }

    public function test_editor_can_add_extra_recording_for_a_category(): void
    {
        $editor = $this->editor();

        $this->actingAs($editor)->get(route('admin.cms.recordings.index'))->assertOk();

        $this->actingAs($editor)->post(route('admin.cms.recordings.store'), [
            'category_id' => 120,
            'label' => 'Urdu style',
            'reciter' => 'ShakerNejad',
            'audio_url' => 'https://example.test/shaker-nejad.mp3',
            'is_visible' => 1,
            'is_primary' => 0,
        ])->assertRedirect();

        $this->assertDatabaseHas('category_recordings', [
            'category_id' => 120,
            'reciter' => 'ShakerNejad',
            'audio_url' => 'https://example.test/shaker-nejad.mp3',
        ], 'dna');

        $candidates = app(PlaylistService::class)->audioCandidates('category', 120);
        $this->assertContains('https://example.test/shaker-nejad.mp3', array_column($candidates, 'audio_url'));
        $this->assertContains('ShakerNejad', array_column($candidates, 'reciter'));

        $id = (int) CmsService::db()->table('category_recordings')->value('id');
        $this->actingAs($editor)->put(route('admin.cms.recordings.update', $id), [
            'category_id' => 120,
            'reciter' => 'Ali Fani',
            'audio_url' => 'https://example.test/ali-fani-2.mp3',
            'is_visible' => 1,
            'is_primary' => 1,
        ])->assertRedirect();
        $this->assertDatabaseHas('category_recordings', ['id' => $id, 'reciter' => 'Ali Fani', 'is_primary' => 1], 'dna');

        $this->actingAs($editor)->delete(route('admin.cms.recordings.destroy', $id))->assertRedirect();
        $this->assertDatabaseMissing('category_recordings', ['id' => $id], 'dna');
    }

    public function test_editor_can_set_slugs_and_old_slug_is_retired(): void
    {
        $editor = $this->editor();

        $this->actingAs($editor)->put(route('admin.cms.slugs.update', 120), ['slug' => 'ziyarat-ashura'])->assertRedirect();
        $this->assertSame('ziyarat-ashura', CmsService::db()->table('categories')->where('id', 120)->value('slug'));

        $this->actingAs($editor)->put(route('admin.cms.slugs.update', 120), ['slug' => 'ziyarat-ashura-new'])->assertRedirect();
        $this->assertSame('ziyarat-ashura-new', CmsService::db()->table('categories')->where('id', 120)->value('slug'));
        $this->assertDatabaseHas('retired_slugs', ['slug' => 'ziyarat-ashura', 'category_id' => 120], 'dna');

        // Duplicate slug on another category is rejected.
        $this->actingAs($editor)->put(route('admin.cms.slugs.update', 121), ['slug' => 'ziyarat-ashura-new'])
            ->assertSessionHasErrors('slug');
        $this->assertNull(CmsService::db()->table('categories')->where('id', 121)->value('slug'));

        // Retired slug add + delete.
        $this->actingAs($editor)->post(route('admin.cms.slugs.retired.store'), [
            'slug' => 'legacy-ashura',
            'category_id' => 120,
        ])->assertRedirect();
        $this->assertDatabaseHas('retired_slugs', ['slug' => 'legacy-ashura', 'category_id' => 120], 'dna');

        $this->actingAs($editor)->delete(route('admin.cms.slugs.retired.destroy', 'legacy-ashura'))->assertRedirect();
        $this->assertDatabaseMissing('retired_slugs', ['slug' => 'legacy-ashura'], 'dna');

        $this->actingAs($editor)->get(route('admin.cms.slugs.index'))->assertOk();
    }

    public function test_unauthenticated_user_cannot_open_recordings_or_slugs(): void
    {
        $this->get(route('admin.cms.recordings.index'))->assertRedirect(route('login'));
        $this->get(route('admin.cms.slugs.index'))->assertRedirect(route('login'));
    }
}
