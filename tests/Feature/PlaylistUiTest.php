<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\CmsService;
use App\Services\PlaylistService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PlaylistUiTest extends TestCase
{
    use RefreshDatabase;

    protected string $dnaPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dnaPath = database_path('playlist-test-'.bin2hex(random_bytes(6)).'.sqlite');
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
        $pdo->exec('CREATE TABLE quran (
            ayat_id INTEGER PRIMARY KEY, sura_id INTEGER, ayat_no INTEGER,
            arabic TEXT, sura_name_guj TEXT, sura_name_en TEXT, audio_url TEXT
        )');
        $pdo->exec('CREATE TABLE media_creators (
            id INTEGER PRIMARY KEY, creator_type TEXT, name_en TEXT, name_ar TEXT,
            name_guj TEXT, name_ur TEXT, slug TEXT, bio TEXT, image_url TEXT,
            sequence INTEGER DEFAULT 0, is_visible INTEGER DEFAULT 1
        )');
        $pdo->exec('CREATE TABLE media_assets (
            id INTEGER PRIMARY KEY, media_type TEXT, title TEXT, title_en TEXT,
            language_code TEXT, creator_id INTEGER, recording_scope TEXT, style TEXT,
            duration_ms INTEGER, is_downloadable INTEGER, is_visible INTEGER, sequence INTEGER DEFAULT 0
        )');
        $pdo->exec('CREATE TABLE media_files (
            id INTEGER PRIMARY KEY, asset_id INTEGER, source_url TEXT, is_primary INTEGER DEFAULT 1
        )');
        $pdo->exec('CREATE TABLE media_links (
            id INTEGER PRIMARY KEY, asset_id INTEGER, owner_type TEXT, owner_id INTEGER,
            role TEXT, sequence INTEGER DEFAULT 0
        )');
        $pdo->exec('CREATE TABLE languages (id INTEGER PRIMARY KEY, code TEXT, name TEXT, is_rtl INTEGER DEFAULT 0)');

        $pdo->exec("INSERT INTO languages (id, code, name, is_rtl) VALUES (1, 'gu', 'Gujarati', 0)");
        $pdo->exec("INSERT INTO categories (id, lang_name, english_name, audio_url, is_last_level, language_code)
            VALUES (120, 'ઝિયારતે આશુરા', 'Ziyarat Ashura', 'https://example.test/ali-fani.mp3', 1, 'gu')");
        $pdo->exec("INSERT INTO media_creators (id, creator_type, name_en) VALUES (1, 'reciter', 'ShakerNejad')");
        $pdo->exec("INSERT INTO media_assets (id, media_type, title, creator_id) VALUES (1, 'audio', 'Ziyarat Ashura', 1)");
        $pdo->exec("INSERT INTO media_files (id, asset_id, source_url, is_primary) VALUES (1, 1, 'https://example.test/shaker-nejad.mp3', 1)");
        $pdo->exec("INSERT INTO media_links (id, asset_id, owner_type, owner_id, role, sequence) VALUES (1, 1, 'category', 120, 'primary', 0)");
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

    public function test_editor_can_manage_playlist_and_multiple_recordings_for_one_content(): void
    {
        $editor = $this->editor();

        $this->actingAs($editor)->get(route('admin.cms.playlists.index'))->assertOk();

        $this->actingAs($editor)->post(route('admin.cms.playlists.store'), [
            'title' => 'પરીક્ષણ પ્લેલિસ્ટ',
            'title_en' => 'Test Playlist',
            'slug' => 'test-playlist',
            'language_code' => 'gu',
            'is_visible' => 1,
        ])->assertRedirect();

        $playlistId = (int) CmsService::db()->table('playlists')->where('slug', 'test-playlist')->value('id');
        $this->assertGreaterThan(0, $playlistId);

        $this->actingAs($editor)->get(route('admin.cms.playlists.show', $playlistId))->assertOk();

        // Same content (category 120) with two different artists' recordings.
        foreach ([
            ['https://example.test/ali-fani.mp3', 'Ali Fani'],
            ['https://example.test/shaker-nejad.mp3', 'ShakerNejad'],
        ] as [$url, $reciter]) {
            $this->actingAs($editor)->post(route('admin.cms.playlists.items.store', $playlistId), [
                'source_type' => 'category',
                'source_id' => '120',
                'title' => 'ઝિયારતે આશુરા',
                'title_en' => 'Ziyarat Ashura',
                'audio_url' => $url,
                'reciter' => $reciter,
                'is_visible' => 1,
            ])->assertRedirect();
        }

        $items = CmsService::db()->table('playlist_items')->where('playlist_id', $playlistId)->orderBy('sequence')->get();
        $this->assertCount(2, $items);
        $this->assertSame(['Ali Fani', 'ShakerNejad'], $items->pluck('reciter')->all());
        $this->assertSame([1, 2], $items->pluck('sequence')->map(fn ($v) => (int) $v)->all());

        // Move the second track up and confirm the order swapped.
        $this->actingAs($editor)->post(route('admin.cms.playlists.items.move', [$playlistId, $items[1]->id]), [
            'direction' => 'up',
        ])->assertRedirect();

        $this->assertSame(
            'ShakerNejad',
            CmsService::db()->table('playlist_items')->where('playlist_id', $playlistId)->orderBy('sequence')->value('reciter')
        );

        // Update and delete one track.
        $this->actingAs($editor)->put(route('admin.cms.playlists.items.update', [$playlistId, $items[0]->id]), [
            'source_type' => 'category',
            'source_id' => '120',
            'title' => 'ઝિયારતે આશુરા',
            'title_en' => 'Ziyarat Ashura (Ali Fani)',
            'audio_url' => 'https://example.test/ali-fani.mp3',
            'reciter' => 'Ali Fani',
            'is_visible' => 1,
        ])->assertRedirect();

        $this->actingAs($editor)->delete(route('admin.cms.playlists.items.destroy', [$playlistId, $items[0]->id]))->assertRedirect();
        $this->assertSame(1, CmsService::db()->table('playlist_items')->where('playlist_id', $playlistId)->count());
    }

    public function test_audio_candidates_returns_category_and_media_recordings(): void
    {
        $candidates = app(PlaylistService::class)->audioCandidates('category', 120);

        $this->assertCount(2, $candidates);
        $this->assertSame('https://example.test/ali-fani.mp3', $candidates[0]['audio_url']);
        $this->assertSame('https://example.test/shaker-nejad.mp3', $candidates[1]['audio_url']);
        $this->assertSame('ShakerNejad', $candidates[1]['reciter']);
    }

    public function test_seed_starters_is_idempotent(): void
    {
        $first = app(PlaylistService::class)->seedStarters();
        $this->assertSame(7, $first['created']);
        // Category 120 in Morning, plus the five explicit Ramazan audio tracks.
        $this->assertSame(6, $first['items']);

        $second = app(PlaylistService::class)->seedStarters();
        $this->assertSame(0, $second['created']);
        $this->assertSame(7, $second['skipped']);
    }

    public function test_unauthenticated_user_cannot_open_playlists(): void
    {
        $this->get(route('admin.cms.playlists.index'))->assertRedirect(route('login'));
    }
}
