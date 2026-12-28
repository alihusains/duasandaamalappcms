<?php

namespace Tests\Feature;

class ReviewUiTest extends MajmuoTestCase
{
    public function test_review_app_page_renders_with_category_tree(): void
    {
        $this->seedCategory(1, ['lang_name' => 'આમાલ', 'english_name' => 'Aamal']);
        $this->seedCategory(2, ['parent_id' => 1, 'lang_name' => 'દુઆ', 'english_name' => 'Dua', 'is_last_level' => 1]);
        $this->ensureSchema();
        $this->seedItem(2, 1, ['arabic' => 'Old Arabic']);

        $this->actingAs($this->editor())
            ->get(route('admin.cms.review.app'))
            ->assertOk()
            ->assertSee('duas-review-app')
            ->assertSee('window.DATA')
            ->assertSee('Aamal')
            ->assertSee('Review App');
    }

    public function test_review_sql_endpoint_reads_and_writes_items(): void
    {
        $this->seedCategory(1);
        $this->ensureSchema();
        $itemId = $this->seedItem(1, 1, ['arabic' => 'Old Arabic']);

        $editor = $this->editor();

        $this->actingAs($editor)
            ->postJson(route('admin.cms.review.sql'), [
                'sql' => 'SELECT arabic FROM items WHERE id=?',
                'args' => [$itemId],
            ])
            ->assertOk()
            ->assertJsonPath('rows.0.arabic', 'Old Arabic');

        $this->actingAs($editor)
            ->postJson(route('admin.cms.review.sql'), [
                'sql' => 'UPDATE items SET arabic=? WHERE id=?',
                'args' => ['New Arabic', $itemId],
            ])
            ->assertOk()
            ->assertJsonPath('rows', []);

        $this->assertSame('New Arabic', $this->dna()->table('items')->where('id', $itemId)->value('arabic'));
    }

    public function test_review_sql_endpoint_supports_batch_statements(): void
    {
        $this->seedCategory(1);
        $this->ensureSchema();
        $this->seedItem(1, 1);

        $this->actingAs($this->editor())
            ->postJson(route('admin.cms.review.sql'), [
                'stmts' => [
                    ['sql' => 'SELECT COUNT(*) AS c FROM items', 'args' => []],
                    ['sql' => 'UPDATE items SET sequence=? WHERE id=1', 'args' => [5]],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('rows.0.c', 1);

        $this->assertSame(5, (int) $this->dna()->table('items')->where('id', 1)->value('sequence'));
    }

    public function test_majmuo_pages_link_to_the_review_app(): void
    {
        $this->seedCategory(1);
        $this->ensureSchema();

        $this->actingAs($this->editor())
            ->get(route('admin.cms.majmuo.pending'))
            ->assertOk()
            ->assertSee('Review App');
    }
}
