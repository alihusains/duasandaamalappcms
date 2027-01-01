<?php

namespace Tests\Feature;

use App\Services\MajmuoService;

class MajmuoPlaceTest extends MajmuoTestCase
{
    private function seedNewDua(int $duaId, int $lineCount = 2, ?int $categoryId = null, bool $longLines = false): int
    {
        $this->ensureSchema();

        $this->dna()->table('majmuo_duas')->insert($this->duaRow($duaId, [
            'dua_name' => 'Nade Ali',
            'dua_name_guj' => 'નાદે અલી',
        ]));

        for ($i = 1; $i <= $lineCount; $i++) {
            $row = $this->lineRow($duaId, $duaId * 100 + $i);
            if ($longLines) {
                $row['cont_ar'] = str_repeat('كلمة ', 20).' '.$duaId.'-'.$i;
            }
            $this->dna()->table('majmuo_dualines')->insert($row);
        }

        $this->dna()->table('majmuo_pending_changes')->insert([
            'category_id' => $categoryId,
            'dua_id' => $duaId,
            'cont_id' => null,
            'change_type' => 'new_dua',
            'meta' => json_encode([
                'dua_name' => 'Nade Ali',
                'dua_name_guj' => 'નાદે અલી',
                'lines' => $lineCount,
            ], JSON_UNESCAPED_UNICODE),
            'status' => 'pending',
            'batch_id' => 'TESTBATCH',
            'created_at' => now()->toDateTimeString(),
        ]);

        return (int) $this->dna()->table('majmuo_pending_changes')->where('dua_id', $duaId)->value('id');
    }

    public function test_place_page_lists_only_new_dua_rows(): void
    {
        $this->seedCategory(1);
        $this->seedCategory(2, ['parent_id' => 1]);
        $pendingId = $this->seedNewDua(90);

        $this->dna()->table('majmuo_pending_changes')->insert([
            'category_id' => 2,
            'dua_id' => 91,
            'cont_id' => 9101,
            'change_type' => 'update',
            'current_row_id' => 1,
            'old_arabic' => 'Old',
            'new_arabic' => 'New',
            'status' => 'pending',
            'batch_id' => 'TESTBATCH',
            'created_at' => now()->toDateTimeString(),
        ]);

        $this->actingAs($this->editor())
            ->get(route('admin.cms.majmuo.place'))
            ->assertOk()
            ->assertSee('Add to DNA App')
            ->assertSee('નાદે અલી')
            ->assertSee('Add to DNA app')
            ->assertDontSee('Old');

        $this->assertNotNull($pendingId);
    }

    public function test_place_modal_browser_shows_folders_and_place_button(): void
    {
        $this->seedCategory(1, ['lang_name' => 'દુઆઓ', 'english_name' => 'Duas']);
        $this->seedCategory(2, ['parent_id' => 1, 'lang_name' => 'તાકીબાત', 'english_name' => 'Taqibat']);
        $pendingId = $this->seedNewDua(90);

        $this->actingAs($this->editor())
            ->get(route('admin.cms.majmuo.place', ['pending' => $pendingId, 'cat' => 1]))
            ->assertOk()
            ->assertSee('placeModal')
            ->assertSee('Place here')
            ->assertSee('તાકીબાત')
            ->assertSee('દુઆઓ');
    }

    public function test_place_confirm_places_new_dua_under_chosen_folder(): void
    {
        $this->seedCategory(1);
        $this->seedCategory(2, ['parent_id' => 1]);
        $pendingId = $this->seedNewDua(90);

        $this->actingAs($this->editor())
            ->post(route('admin.cms.majmuo.place.confirm'), [
                'pending_id' => $pendingId,
                'category_id' => 2,
            ])
            ->assertRedirect(route('admin.cms.majmuo.place'))
            ->assertSessionHas('success');

        $this->assertSame('applied', $this->dna()->table('majmuo_pending_changes')->where('id', $pendingId)->value('status'));

        $newCategory = $this->dna()->table('categories')->where('parent_id', 2)->first();
        $this->assertNotNull($newCategory);
        $this->assertSame('નાદે અલી', $newCategory->lang_name);

        $itemCount = $this->dna()->table('items')->where('category_id', $newCategory->id)->count();
        $this->assertSame(2, $itemCount);

        $this->assertNotNull($this->dna()->table('majmuo_local_map')->where('dua_id', 90)->value('local_category_id'));
    }

    public function test_place_confirm_rejects_dua_without_content(): void
    {
        $this->seedCategory(1);
        $pendingId = $this->seedNewDua(90, lineCount: 0);

        $this->actingAs($this->editor())
            ->post(route('admin.cms.majmuo.place.confirm'), [
                'pending_id' => $pendingId,
                'category_id' => 1,
            ])
            ->assertRedirect(route('admin.cms.majmuo.place'))
            ->assertSessionHas('error');

        $this->assertSame('pending', $this->dna()->table('majmuo_pending_changes')->where('id', $pendingId)->value('status'));
    }

    public function test_audit_marks_duplicate_duas_as_already_added(): void
    {
        $this->seedCategory(1);
        $this->seedNewDua(90, lineCount: 3);

        // Dua 90: one of its lines is linked to an existing item.
        $firstContId = $this->dna()->table('majmuo_dualines')->where('dua_id', 90)->orderBy('cont_id')->value('cont_id');
        $this->seedItem(1, 2, ['majmuo_cont_id' => $firstContId, 'is_line_by_line' => 1, 'arabic' => 'x']);

        // Dua 91: its content lives inside one legacy HTML blob item.
        $this->seedNewDua(91, lineCount: 3, longLines: true);
        $blobLines = [];
        foreach ($this->dna()->table('majmuo_dualines')->where('dua_id', 91)->get() as $line) {
            $blobLines[] = $line->cont_ar;
        }
        $this->seedItem(1, 3, ['arabic' => '<p>'.implode('</p><p>', $blobLines).'</p>']);

        // Dua 92: content not present anywhere in the app.
        $this->seedNewDua(92, lineCount: 2);

        $stats = app(MajmuoService::class)->auditPlacedDuas();

        $this->assertSame(3, $stats['audited']);
        $this->assertSame(2, $stats['in_app']);
        $this->assertSame(1, $stats['not_added']);

        $audit = $this->dna()->table('majmuo_place_audit')->get()->keyBy('dua_id');
        $this->assertSame(1, (int) $audit[90]->in_app);
        $this->assertSame('line_already_in_app', $audit[90]->reason);
        $this->assertSame(1, (int) $audit[91]->in_app);
        $this->assertSame('legacy_blob_contains_content', $audit[91]->reason);
        $this->assertSame(0, (int) $audit[92]->in_app);
    }

    public function test_place_page_can_filter_already_added_section(): void
    {
        $this->seedCategory(1);
        $pendingId = $this->seedNewDua(90);
        $this->dna()->table('majmuo_place_audit')->insert([
            'dua_id' => 90,
            'in_app' => 1,
            'reason' => 'mapped_local_category',
            'checked_at' => now()->toDateTimeString(),
        ]);

        $this->actingAs($this->editor())
            ->get(route('admin.cms.majmuo.place'))
            ->assertOk()
            ->assertDontSee('નાદે અલી');

        $this->actingAs($this->editor())
            ->get(route('admin.cms.majmuo.place', ['section' => 'in_app']))
            ->assertOk()
            ->assertSee('નાદે અલી')
            ->assertSee('Already added')
            ->assertSee('Content already mapped to a category');

        $this->assertNotNull($pendingId);
    }

    public function test_place_page_shows_preview_button_on_cards(): void
    {
        $this->seedCategory(1);
        $this->seedNewDua(90);

        $this->actingAs($this->editor())
            ->get(route('admin.cms.majmuo.place'))
            ->assertOk()
            ->assertSee('> Preview', false);
    }

    public function test_place_folder_creates_category_under_current_folder(): void
    {
        $this->seedCategory(1);
        $this->seedCategory(2, ['parent_id' => 1]);
        $pendingId = $this->seedNewDua(90);

        $this->actingAs($this->editor())
            ->post(route('admin.cms.majmuo.place.folder'), [
                'pending_id' => $pendingId,
                'parent_id' => 2,
                'lang_name' => 'નમাজની દુઆઓ',
                'english_name' => 'Nama duas',
            ])
            ->assertRedirectContains('pending='.$pendingId)
            ->assertRedirectContains('cat=')
            ->assertSessionHas('success');

        $folder = $this->dna()->table('categories')->where('lang_name', 'નમাজની દુઆઓ')->first();
        $this->assertNotNull($folder);
        $this->assertSame(2, (int) $folder->parent_id);
        $this->assertSame('Nama duas', $folder->english_name);
        $this->assertSame('gu', $folder->language_code);
    }

    public function test_place_folder_rejects_applied_pending_and_missing_parent(): void
    {
        $this->seedCategory(1);
        $pendingId = $this->seedNewDua(90);

        $this->dna()->table('majmuo_pending_changes')->where('id', $pendingId)->update(['status' => 'applied']);

        $this->actingAs($this->editor())
            ->post(route('admin.cms.majmuo.place.folder'), ['pending_id' => $pendingId, 'parent_id' => 1, 'lang_name' => 'X'])
            ->assertRedirect(route('admin.cms.majmuo.place'))
            ->assertSessionHas('error');

        $this->dna()->table('majmuo_pending_changes')->where('id', $pendingId)->update(['status' => 'pending']);

        $this->actingAs($this->editor())
            ->post(route('admin.cms.majmuo.place.folder'), ['pending_id' => $pendingId, 'parent_id' => 999, 'lang_name' => 'X'])
            ->assertRedirect(route('admin.cms.majmuo.place', ['pending' => $pendingId]))
            ->assertSessionHas('error');

        $this->assertSame(1, $this->dna()->table('categories')->count());
    }

    public function test_place_modal_offers_new_folder_form(): void
    {
        $this->seedCategory(1);
        $pendingId = $this->seedNewDua(90);

        $this->actingAs($this->editor())
            ->get(route('admin.cms.majmuo.place', ['pending' => $pendingId, 'cat' => 1]))
            ->assertOk()
            ->assertSee('newFolderToggle')
            ->assertSee('New folder')
            ->assertSee('Create folder');
    }

    public function test_place_cards_show_majmuo_category_path(): void
    {
        $this->seedCategory(1);
        $this->seedNewDua(90);

        $this->dna()->table('majmuo_duas')->where('dua_id', 90)->update(['cat_id' => 6]);
        $this->dna()->table('majmuo_categories')->insert([
            ['cat_id' => 5, 'cat_name' => 'ઝિયારત', 'cat_name_en' => 'Ziyarat', 'cat_parent' => 0, 'cat_srno' => 5, 'cat_status' => 1],
            ['cat_id' => 6, 'cat_name' => 'મજલિસ', 'cat_name_en' => 'Majlis', 'cat_parent' => 5, 'cat_srno' => 6, 'cat_status' => 1],
        ]);

        $this->actingAs($this->editor())
            ->get(route('admin.cms.majmuo.place'))
            ->assertOk()
            ->assertSee('ઝિયારત')
            ->assertSee('Ziyarat')
            ->assertSee('મજલિસ');
    }

    public function test_preview_modal_shows_meta_category_audio_and_content(): void
    {
        $this->seedCategory(1);
        $pendingId = $this->seedNewDua(90);
        $this->seedMap(90, 1);

        $this->dna()->table('majmuo_duas')->where('dua_id', 90)->update([
            'cat_id' => 6,
            'dua_audio' => json_encode(['ar' => '90_ar.mp3']),
            'dua_tags' => 'Random',
        ]);

        $this->dna()->table('majmuo_categories')->insert([
            ['cat_id' => 5, 'cat_name' => 'ઝિયારત', 'cat_name_en' => 'Ziyarat', 'cat_parent' => 0, 'cat_srno' => 5, 'cat_status' => 1],
            ['cat_id' => 6, 'cat_name' => 'મજલિસ', 'cat_name_en' => 'Majlis', 'cat_parent' => 5, 'cat_srno' => 6, 'cat_status' => 1],
        ]);

        $this->actingAs($this->editor())
            ->get(route('admin.cms.majmuo.place', ['preview' => $pendingId]))
            ->assertOk()
            ->assertSee('previewModal')
            ->assertSee('Majmuo dua #90')
            ->assertSee('https://majmuo.com/data/audio/90_ar.mp3', false)
            ->assertSee('ઝિયારત')
            ->assertSee('મજલિસ')
            ->assertSee('Mapped to a category')
            ->assertSee('عربي 9001')
            ->assertSee('Not added yet');
    }

    public function test_preview_ignores_applied_and_missing_rows(): void
    {
        $this->seedCategory(1);
        $pendingId = $this->seedNewDua(90);

        $this->dna()->table('majmuo_pending_changes')->where('id', $pendingId)->update(['status' => 'applied']);

        $this->actingAs($this->editor())
            ->get(route('admin.cms.majmuo.place', ['preview' => $pendingId]))
            ->assertOk()
            ->assertDontSee('previewModal');

        $this->actingAs($this->editor())
            ->get(route('admin.cms.majmuo.place', ['preview' => 999999]))
            ->assertOk()
            ->assertDontSee('previewModal');
    }

    public function test_place_confirm_does_not_duplicate_when_applied_twice(): void
    {
        $this->seedCategory(1);
        $this->seedCategory(2, ['parent_id' => 1]);
        $pendingId = $this->seedNewDua(90);

        $this->actingAs($this->editor())->post(route('admin.cms.majmuo.place.confirm'), [
            'pending_id' => $pendingId,
            'category_id' => 2,
        ]);

        $this->actingAs($this->editor())
            ->post(route('admin.cms.majmuo.place.confirm'), [
                'pending_id' => $pendingId,
                'category_id' => 2,
            ])
            ->assertRedirect(route('admin.cms.majmuo.place'))
            ->assertSessionHas('error');

        $this->assertSame(1, $this->dna()->table('categories')->where('parent_id', 2)->count());
    }
}
