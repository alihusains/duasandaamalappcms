<?php

namespace Tests\Feature;

use App\Mcp\Servers\AdminServer;
use App\Mcp\Tools\ManageMajmuoTool;
use Illuminate\Support\Facades\Http;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;

class MajmuoUiTest extends MajmuoTestCase
{
    private function seedMirrorAndPending(): void
    {
        $this->seedCategory(1);
        $this->seedCategory(2, ['parent_id' => 1]);
        $this->ensureSchema();

        $this->seedItem(2, 2, [
            'is_line_by_line' => 1,
            'majmuo_cont_id' => 4201,
            'language_title' => 'Existing Dua',
            'arabic' => 'Old Arabic',
            'translation' => 'Old gu',
        ]);
        $this->seedMap(42, 2, 'matched');

        $this->dna()->table('majmuo_duas')->insert($this->duaRow(42, [
            'dua_name' => 'Mirror Dua',
            'dua_name_guj' => 'મિરર દુઆ',
            'dua_dates' => '10-1,0-0',
        ]));
        $this->dna()->table('majmuo_dualines')->insert($this->lineRow(42, 4201, [
            'cont_ar' => 'Mirror Arabic',
            'cont_trans' => 'મિરર ગુજરાતી',
        ]));
        $this->dna()->table('majmuo_pending_changes')->insert([
            'category_id' => 2,
            'dua_id' => 42,
            'cont_id' => 4201,
            'change_type' => 'update',
            'current_row_id' => 1,
            'old_arabic' => 'Old Arabic',
            'new_arabic' => 'New Arabic',
            'old_translation' => 'Old gu',
            'new_translation' => 'New gu',
            'status' => 'pending',
            'batch_id' => 'TESTBATCH',
            'created_at' => now()->toDateTimeString(),
        ]);
        $this->dna()->table('majmuo_events')->insert([
            'ev_id' => 7,
            'ev_day' => 10,
            'ev_month' => 1,
            'ev_title' => 'Event One',
            'ev_desc' => '<p>Event description</p>',
            'ev_type' => 'holy',
        ]);
        $this->dna()->table('events_aamal_list')->insert([
            'ev_id' => 7,
            'event_day' => 10,
            'event_month' => 1,
            'date_key' => '10-1',
            'scope' => 'day',
            'priority' => 1,
            'dua_id' => 42,
            'local_category_id' => 2,
            'lineno' => 1,
            'status' => 1,
            'created_at' => now()->toDateTimeString(),
        ]);
    }

    public function test_majmuo_pages_and_export_landing_render_for_editor(): void
    {
        $this->seedMirrorAndPending();
        $editor = $this->editor();

        $this->actingAs($editor)->get(route('admin.cms.export'))
            ->assertOk()
            ->assertSee('Client Facing')
            ->assertSee('Full CMS Backup')
            ->assertSee('Download Client Facing Export');

        $this->actingAs($editor)->get(route('admin.cms.majmuo.index'))
            ->assertOk()
            ->assertSee('Majmuo Sync')
            ->assertSee('Sync actions');

        $this->actingAs($editor)->get(route('admin.cms.majmuo.mappings'))
            ->assertOk()
            ->assertSee('Dua mappings')
            ->assertSee('Mirror Dua');

        $this->actingAs($editor)->get(route('admin.cms.majmuo.duas.show', 42))
            ->assertOk()
            ->assertSee('Dua #42')
            ->assertSee('Mirror Arabic');

        $this->actingAs($editor)->get(route('admin.cms.majmuo.pending'))
            ->assertOk()
            ->assertSee('Pending review queue')
            ->assertSee('New Arabic');

        $this->actingAs($editor)->get(route('admin.cms.majmuo.events'))
            ->assertOk()
            ->assertSee('Mirror events')
            ->assertSee('Event One');

        $this->actingAs($editor)->get(route('admin.cms.majmuo.history'))
            ->assertOk()
            ->assertSee('Pending change history');
    }

    public function test_majmuo_routes_require_authentication(): void
    {
        $this->ensureSchema();

        $this->get(route('admin.cms.majmuo.index'))->assertRedirect(route('login'));
        $this->get(route('admin.cms.export'))->assertRedirect(route('login'));
        $this->get(route('admin.cms.majmuo.pending'))->assertRedirect(route('login'));
    }

    public function test_controller_actions_apply_reject_map_and_sync_via_http(): void
    {
        $this->seedMirrorAndPending();
        $editor = $this->editor();

        $applyId = $this->dna()->table('majmuo_pending_changes')->insertGetId([
            'category_id' => 2,
            'dua_id' => 42,
            'cont_id' => 4201,
            'change_type' => 'update',
            'current_row_id' => 1,
            'new_arabic' => 'Applied Arabic',
            'new_translation' => 'Applied gu',
            'new_english' => 'ignored because content exists',
            'status' => 'pending',
            'created_at' => now()->toDateTimeString(),
        ]);
        $rejectId = $this->dna()->table('majmuo_pending_changes')->insertGetId([
            'category_id' => 2,
            'dua_id' => 42,
            'cont_id' => 4201,
            'change_type' => 'update',
            'current_row_id' => 1,
            'new_arabic' => 'Rejected Arabic',
            'new_translation' => 'Rejected gu',
            'status' => 'pending',
            'created_at' => now()->toDateTimeString(),
        ]);

        $this->actingAs($editor)->post(route('admin.cms.majmuo.pending.apply'), [
            'ids' => [$applyId],
        ])->assertRedirect();

        $this->assertSame('applied', $this->dna()->table('majmuo_pending_changes')->where('id', $applyId)->value('status'));
        $this->assertSame('Applied Arabic', $this->dna()->table('items')->where('id', 1)->value('arabic'));

        $this->actingAs($editor)->post(route('admin.cms.majmuo.pending.reject'), [
            'ids' => [$rejectId],
        ])->assertRedirect();

        $this->assertSame('rejected', $this->dna()->table('majmuo_pending_changes')->where('id', $rejectId)->value('status'));
        $this->assertSame('Applied Arabic', $this->dna()->table('items')->where('id', 1)->value('arabic'));

        $this->actingAs($editor)->post(route('admin.cms.majmuo.mappings.update', 42), [
            'category_id' => 1,
        ])->assertRedirect();
        $this->assertSame(1, (int) $this->dna()->table('majmuo_local_map')->where('dua_id', 42)->value('local_category_id'));
        $this->assertSame('manual', $this->dna()->table('majmuo_local_map')->where('dua_id', 42)->value('status'));

        $this->actingAs($editor)->post(route('admin.cms.majmuo.mappings.update', 42), [
            'category_id' => null,
        ])->assertRedirect();
        $this->assertFalse($this->dna()->table('majmuo_local_map')->where('dua_id', 42)->exists());

        $this->actingAs($editor)->post(route('admin.cms.majmuo.map'))->assertRedirect(route('admin.cms.majmuo.mappings'));

        Http::fake([
            'https://majmuo.com/webservices/duas.php' => Http::response(['status' => 'Success', 'response' => []], 200),
            'https://majmuo.com/webservices/events.php*' => Http::response(['status' => 'Success', 'response' => []], 200),
        ]);

        $this->actingAs($editor)->post(route('admin.cms.majmuo.sync'), [
            'dry_run' => 1,
        ])->assertRedirect(route('admin.cms.majmuo.index'))->assertSessionHas('success');

        $this->actingAs($editor)->post(route('admin.cms.majmuo.events.sync'), [
            'dry_run' => 1,
        ])->assertRedirect(route('admin.cms.majmuo.index'))->assertSessionHas('success');

        $this->actingAs($editor)->post(route('admin.cms.majmuo.events.aamal'))
            ->assertRedirect(route('admin.cms.majmuo.events'))
            ->assertSessionHas('success');
    }

    public function test_client_facing_and_full_exports_with_majmuo_schema_and_data(): void
    {
        $this->seedCategory(1, ['english_name' => 'Export Root']);
        $this->ensureSchema();
        $this->seedItem(1, 1, [
            'language_title' => 'Export Item',
            'arabic' => 'عربي',
            'translation' => 'ગુજરાતી',
            'is_line_by_line' => 1,
            'majmuo_cont_id' => 9001,
        ]);
        $this->dna()->table('majmuo_duas')->insert($this->duaRow(9));
        $this->dna()->table('majmuo_dualines')->insert($this->lineRow(9, 9001));
        $this->dna()->table('majmuo_pending_changes')->insert([
            'dua_id' => 9,
            'change_type' => 'new_dua',
            'status' => 'pending',
            'created_at' => now()->toDateTimeString(),
        ]);
        $this->dna()->table('majmuo_events')->insert([
            'ev_id' => 9, 'ev_day' => 1, 'ev_month' => 1, 'ev_title' => 'Export Event',
        ]);
        $this->dna()->table('events_aamal_list')->insert([
            'ev_id' => 9,
            'event_day' => 1,
            'event_month' => 1,
            'date_key' => '1-1',
            'scope' => 'day',
            'priority' => 1,
            'dua_id' => 9,
            'lineno' => 1,
            'status' => 1,
            'created_at' => now()->toDateTimeString(),
        ]);
        $this->dna()->table('quran')->insert([
            'id' => 1, 'sura_id' => 1, 'ayat_id' => 1, 'arabic' => 'بِسْمِ اللَّهِ',
        ]);

        $editor = $this->editor();

        $clientResponse = $this->actingAs($editor)->get(route('admin.cms.export.client-facing'));
        $clientResponse->assertOk();
        $clientPath = $clientResponse->baseResponse->getFile()->getPathname();
        $this->assertTrue(is_file($clientPath));

        $client = new \PDO('sqlite:'.$clientPath);
        $tables = $client->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($tables as $table) {
            $this->assertStringStartsNotWith('majmuo_', $table);
        }
        $this->assertNotContains('events_aamal_list', $tables);
        $this->assertContains('categories', $tables);
        $this->assertContains('items', $tables);
        $this->assertContains('quran', $tables);
        $this->assertSame(1, (int) $client->query('SELECT COUNT(*) FROM categories')->fetchColumn());
        $this->assertSame(1, (int) $client->query('SELECT COUNT(*) FROM items')->fetchColumn());
        $this->assertSame(1, (int) $client->query('SELECT COUNT(*) FROM quran')->fetchColumn());

        $itemColumns = array_column($client->query("PRAGMA table_info('items')")->fetchAll(\PDO::FETCH_ASSOC), 'name');
        $this->assertNotContains('is_line_by_line', $itemColumns);
        $this->assertNotContains('majmuo_cont_id', $itemColumns);

        $indexes = $client->query("SELECT name FROM sqlite_master WHERE type = 'index' AND name NOT LIKE 'sqlite_%'")->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($indexes as $index) {
            $this->assertStringStartsNotWith('majmuo_', $index);
            $this->assertStringStartsNotWith('idx_it_', $index);
        }
        $client = null;
        @unlink($clientPath);

        $fullResponse = $this->actingAs($editor)->get(route('admin.cms.export.full'));
        $fullResponse->assertOk();
        $fullPath = $fullResponse->baseResponse->getFile()->getPathname();
        $this->assertTrue(is_file($fullPath));

        $full = new \PDO('sqlite:'.$fullPath);
        $fullTables = $full->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(\PDO::FETCH_COLUMN);
        $this->assertContains('majmuo_duas', $fullTables);
        $this->assertContains('majmuo_pending_changes', $fullTables);
        $this->assertContains('events_aamal_list', $fullTables);
        $fullItemColumns = array_column($full->query("PRAGMA table_info('items')")->fetchAll(\PDO::FETCH_ASSOC), 'name');
        $this->assertContains('is_line_by_line', $fullItemColumns);
        $this->assertContains('majmuo_cont_id', $fullItemColumns);
        $full = null;
        @unlink($fullPath);
    }

    public function test_console_command_syncs_and_mcp_tool_reports_and_reviews(): void
    {
        $this->seedCategory(1);

        Http::fake([
            'https://majmuo.com/webservices/duas.php' => Http::response([
                'status' => 'Success',
                'response' => [$this->duaRow(77, ['dua_name' => 'Command Dua'])],
            ], 200),
            'https://majmuo.com/webservices/dua.php*' => Http::response([
                'status' => 'Success',
                'response' => [$this->lineRow(77, 7701)],
            ], 200),
            'https://majmuo.com/webservices/events.php*' => Http::response([
                'status' => 'Success',
                'response' => [],
            ], 200),
        ]);

        $this->artisan('majmuo:sync', ['--dry-run' => true])
            ->expectsOutputToContain('Majmuo dry run')
            ->assertSuccessful();

        $this->assertSame(0, $this->dna()->table('majmuo_duas')->count());

        $this->artisan('majmuo:sync')
            ->expectsOutputToContain('Majmuo sync complete')
            ->assertSuccessful();

        $this->assertSame(1, $this->dna()->table('majmuo_duas')->where('dua_id', 77)->count());
        $this->assertSame(1, $this->dna()->table('majmuo_dualines')->where('dua_id', 77)->count());
        $this->assertSame(1, $this->dna()->table('majmuo_pending_changes')->where('change_type', 'new_dua')->count());

        $tool = new ManageMajmuoTool;

        $status = $tool->handle(new Request(['action' => 'status']));
        $this->assertInstanceOf(ResponseFactory::class, $status);
        $statusData = $status->getStructuredContent();
        $this->assertSame(1, $statusData['mirror_duas']);
        $this->assertSame(1, $statusData['pending_total']);

        $pending = $tool->handle(new Request(['action' => 'list_pending']));
        $this->assertInstanceOf(ResponseFactory::class, $pending);
        $pendingData = $pending->getStructuredContent();
        $this->assertSame(1, $pendingData['count']);
        $this->assertSame('Command Dua', $pendingData['pending'][0]['meta']['dua_name']);

        $pendingId = (int) $this->dna()->table('majmuo_pending_changes')->value('id');
        $rejected = $tool->handle(new Request(['action' => 'reject_pending', 'ids' => [$pendingId]]));
        $this->assertInstanceOf(ResponseFactory::class, $rejected);
        $this->assertSame(1, $rejected->getStructuredContent()['rejected']);

        $defaults = (new \ReflectionClass(AdminServer::class))->getDefaultProperties();
        $this->assertContains(ManageMajmuoTool::class, $defaults['tools']);
    }
}
