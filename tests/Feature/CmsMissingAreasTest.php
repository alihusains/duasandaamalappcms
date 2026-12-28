<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CmsMissingAreasTest extends TestCase
{
    use RefreshDatabase;

    private function useTestDnaDatabase(): void
    {
        config()->set('database.connections.dna.database', database_path('../tests/fixtures/cms-test.sqlite'));
        DB::purge('dna');
    }

    public function test_authenticated_editor_can_create_and_delete_quran_menu_item(): void
    {
        $this->useTestDnaDatabase();
        $editor = User::factory()->create(['role' => 'editor']);

        $response = $this->actingAs($editor)->post(route('admin.cms.quran-menu.store'), [
            'sequence' => 99,
            'slug' => 'test-menu-item',
            'title_en' => 'Test Menu Item',
            'title_gu' => 'પરીક્ષણ',
            'node_type' => 'item',
            'target_type' => 'category',
            'target_id' => 281,
            'content_status' => 'ready',
            'is_visible' => 1,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('quran_menu', [
            'slug' => 'test-menu-item',
            'title_en' => 'Test Menu Item',
        ], 'dna');

        $id = DB::connection('dna')->table('quran_menu')->where('slug', 'test-menu-item')->value('id');
        $this->actingAs($editor)->delete(route('admin.cms.quran-menu.destroy', $id))->assertRedirect();

        $this->assertDatabaseMissing('quran_menu', ['slug' => 'test-menu-item'], 'dna');
    }

    public function test_unauthenticated_user_cannot_open_media_cms(): void
    {
        $this->useTestDnaDatabase();

        $this->get(route('admin.cms.media.index'))->assertRedirect(route('login'));
    }
}
