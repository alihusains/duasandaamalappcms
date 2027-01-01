<?php

namespace Tests\Feature;

use App\Services\MajmuoService;

class MajmuoCategoryImportTest extends MajmuoTestCase
{
    private function seedMirrorCat(int $catId, string $name, string $english, int $parentId): void
    {
        $this->ensureSchema();

        $this->dna()->table('majmuo_categories')->insert([
            'cat_id' => $catId,
            'cat_name' => $name,
            'cat_name_en' => $english,
            'cat_parent' => $parentId,
            'cat_srno' => $catId,
            'cat_status' => 1,
        ]);
    }

    private function seedMirrorDua(int $duaId, int $catId, int $lineCount = 2): void
    {
        $this->ensureSchema();

        $this->dna()->table('majmuo_duas')->insert($this->duaRow($duaId, [
            'cat_id' => $catId,
            'dua_name' => 'Dua '.$duaId,
            'dua_name_guj' => 'દુઆ '.$duaId,
        ]));

        for ($i = 1; $i <= $lineCount; $i++) {
            $this->dna()->table('majmuo_dualines')->insert($this->lineRow($duaId, $duaId * 100 + $i));
        }
    }

    private function seedImportTree(): void
    {
        // majmuo: ઝિયારત (10) -> કરબલા (11) with two duas
        $this->seedMirrorCat(10, 'ઝિયારત', 'Ziyarat', 0);
        $this->seedMirrorCat(11, 'કરબલા', 'Karbala', 10);
        $this->seedMirrorDua(500, 11);
        $this->seedMirrorDua(501, 11);
    }

    public function test_import_copies_majmuo_subtree_with_contents(): void
    {
        $this->seedCategory(1);
        $this->seedImportTree();

        $result = app(MajmuoService::class)->importMajmuoCategory(10, 1, 7, 'Editor');

        // root + descendant folder + one category per dua = 4 categories
        $this->assertSame(4, $result['category_count']);
        $this->assertSame(4, $result['item_count']);

        $root = $this->dna()->table('categories')->where('id', $result['root_category_id'])->first();
        $this->assertSame('ઝિયારત', $root->lang_name);
        $this->assertSame('Ziyarat', $root->english_name);
        $this->assertSame(1, (int) $root->parent_id);

        $karbala = $this->dna()->table('categories')->where('lang_name', 'કરબલા')->first();
        $this->assertNotNull($karbala);
        $this->assertSame((int) $root->id, (int) $karbala->parent_id);

        foreach ([500, 501] as $duaId) {
            $duaCategory = $this->dna()->table('categories')->where('lang_name', 'દુઆ '.$duaId)->first();
            $this->assertNotNull($duaCategory);
            $this->assertSame((int) $karbala->id, (int) $duaCategory->parent_id);
            $this->assertSame(2, $this->dna()->table('items')->where('category_id', $duaCategory->id)->count());
        }

        $import = $this->dna()->table('majmuo_category_imports')->first();
        $this->assertNotNull($import);
        $this->assertSame(10, (int) $import->majmuo_cat_id);
        $this->assertSame((int) $root->id, (int) $import->local_category_id);
        $this->assertSame('Editor', $import->user_name);
        $this->assertCount(4, json_decode((string) $import->created_ids, true));

        // Duas are mapped so duplicate detection knows they are in the app.
        $this->assertNotNull($this->dna()->table('majmuo_local_map')->where('dua_id', 500)->value('local_category_id'));
    }

    public function test_second_import_of_same_majmuo_folder_is_blocked(): void
    {
        $this->seedCategory(1);
        $this->seedImportTree();

        app(MajmuoService::class)->importMajmuoCategory(10, 1);

        $before = $this->dna()->table('categories')->count();

        $this->actingAs($this->editor())
            ->post(route('admin.cms.majmuo.categories.import'), [
                'majmuo_cat_id' => 10,
                'local_category_id' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame($before, $this->dna()->table('categories')->count());
    }

    public function test_import_creates_folder_at_app_root(): void
    {
        $this->seedImportTree();

        $result = app(MajmuoService::class)->importMajmuoCategory(10, 0);

        $root = $this->dna()->table('categories')->where('id', $result['root_category_id'])->first();
        $this->assertNull($root->parent_id);
        $this->assertSame('gu', $root->language_code);
    }

    public function test_revert_removes_created_folders_and_allows_reimport(): void
    {
        $this->seedCategory(1);
        $this->seedImportTree();

        $import = app(MajmuoService::class)->importMajmuoCategory(10, 1);
        $importId = (int) $this->dna()->table('majmuo_category_imports')->value('id');
        $before = $this->dna()->table('categories')->count();

        $result = app(MajmuoService::class)->revertMajmuoCategoryImport($importId);

        $this->assertSame(4, $result['deleted']);
        $this->assertSame($before - 4, $this->dna()->table('categories')->count());
        $this->assertNotNull($this->dna()->table('majmuo_category_imports')->where('id', $importId)->value('reverted_at'));

        // Re-import works after revert.
        $again = app(MajmuoService::class)->importMajmuoCategory(10, 1);
        $this->assertSame(4, $again['category_count']);
    }

    public function test_revert_is_blocked_when_content_was_added_inside(): void
    {
        $this->seedCategory(1);
        $this->seedImportTree();

        $result = app(MajmuoService::class)->importMajmuoCategory(10, 1);
        $importId = (int) $this->dna()->table('majmuo_category_imports')->value('id');

        $newSubCategory = $this->dna()->table('categories')
            ->whereIn('parent_id', $result['created_ids'])
            ->where('lang_name', 'like', 'દુઆ %')
            ->first();
        $this->seedItem((int) $newSubCategory->id, 9, ['arabic' => 'manual edit']);

        $this->expectException(\RuntimeException::class);
        app(MajmuoService::class)->revertMajmuoCategoryImport($importId);
    }

    public function test_import_inserts_at_the_drop_position(): void
    {
        $this->seedCategory(1);
        $this->seedCategory(2, ['parent_id' => 1, 'sequence' => 1]);
        $this->seedCategory(3, ['parent_id' => 1, 'sequence' => 2]);
        $this->seedImportTree();

        // Insert the majmuo root before category 3.
        $result = app(MajmuoService::class)->importMajmuoCategory(10, 1, null, null, 3);

        $root = $this->dna()->table('categories')->where('id', $result['root_category_id'])->first();
        $this->assertSame(2, (int) $root->sequence);
        $this->assertSame(1, (int) $this->dna()->table('categories')->where('id', 2)->value('sequence'));
        $this->assertSame(3, (int) $this->dna()->table('categories')->where('id', 3)->value('sequence'));
    }

    public function test_import_without_position_appends_at_end(): void
    {
        $this->seedCategory(1);
        $this->seedCategory(2, ['parent_id' => 1, 'sequence' => 1]);
        $this->seedCategory(3, ['parent_id' => 1, 'sequence' => 2]);
        $this->seedImportTree();

        $result = app(MajmuoService::class)->importMajmuoCategory(10, 1);

        $root = $this->dna()->table('categories')->where('id', $result['root_category_id'])->first();
        $this->assertSame(3, (int) $root->sequence);
    }

    public function test_reorder_endpoint_rewrites_sibling_sequences(): void
    {
        $this->seedCategory(1);
        $this->seedCategory(2, ['parent_id' => 1, 'sequence' => 1]);
        $this->seedCategory(3, ['parent_id' => 1, 'sequence' => 2]);
        $this->seedCategory(4, ['parent_id' => 2, 'sequence' => 1]);

        $this->actingAs($this->editor())
            ->post(route('admin.cms.majmuo.categories.reorder'), ['order' => [3, 2], 'lc' => 1])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(1, (int) $this->dna()->table('categories')->where('id', 3)->value('sequence'));
        $this->assertSame(2, (int) $this->dna()->table('categories')->where('id', 2)->value('sequence'));
        // Siblings of another folder stay untouched.
        $this->assertSame(1, (int) $this->dna()->table('categories')->where('id', 4)->value('sequence'));
    }

    public function test_catnav_page_renders_both_panes_with_added_marks(): void
    {
        $this->seedCategory(1, ['lang_name' => 'દુઆઓ', 'english_name' => 'Duas']);
        $this->seedImportTree();
        app(MajmuoService::class)->importMajmuoCategory(10, 1);

        $this->actingAs($this->editor())
            ->get(route('admin.cms.majmuo.categories'))
            ->assertOk()
            ->assertSee('Majmuo Categories')
            ->assertSee('catMajmuoList')
            ->assertSee('catLocalList')
            ->assertSee('ઝિયારત')
            ->assertSee('દુઆઓ')
            ->assertSee('Add at end of')
            ->assertSee('Added');

        $this->actingAs($this->editor())
            ->get(route('admin.cms.majmuo.categories', ['ml' => 10]))
            ->assertOk()
            ->assertSee('કરબલા');

        $this->actingAs($this->editor())
            ->get(route('admin.cms.majmuo.categories.moves'))
            ->assertOk()
            ->assertSee('Move history')
            ->assertSee('ઝિયારત')
            ->assertSee('Revert');
    }
}
