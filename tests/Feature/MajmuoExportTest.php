<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MajmuoExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_facing_export_excludes_majmuo_tables_and_sync_columns(): void
    {
        $source = database_path('majmuo-export-source.sqlite');
        @unlink($source);
        $pdo = new \PDO('sqlite:'.$source);
        $pdo->exec('CREATE TABLE items (id INTEGER PRIMARY KEY, category_id INTEGER, sequence INTEGER, language_title TEXT, arabic TEXT, translation TEXT, transliteration TEXT, english TEXT, is_visible INTEGER, is_line_by_line INTEGER, majmuo_cont_id INTEGER)');
        $pdo->exec('CREATE TABLE majmuo_duas (dua_id INTEGER PRIMARY KEY, dua_name TEXT)');
        $pdo->exec('CREATE TABLE majmuo_pending_changes (id INTEGER PRIMARY KEY, status TEXT)');

        config()->set('database.connections.dna.database', $source);
        DB::purge('dna');

        $editor = User::factory()->create(['role' => 'editor']);

        $response = $this->actingAs($editor)->get(route('admin.cms.export.client-facing'));

        $response->assertOk();
        $download = $response->baseResponse;
        $this->assertTrue(is_file($download->getFile()->getPathname()));

        $export = new \PDO('sqlite:'.$download->getFile()->getPathname());
        $tables = $export->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(\PDO::FETCH_COLUMN);
        $this->assertNotContains('majmuo_duas', $tables);
        $this->assertNotContains('majmuo_pending_changes', $tables);

        $columns = $export->query('PRAGMA table_info(items)')->fetchAll(\PDO::FETCH_ASSOC);
        $names = array_column($columns, 'name');
        $this->assertNotContains('is_line_by_line', $names);
        $this->assertNotContains('majmuo_cont_id', $names);

        $pdo = null;
        $export = null;
        @unlink($source);
    }
}
