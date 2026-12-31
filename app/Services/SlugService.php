<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

/**
 * Permanent slugs for categories plus a retired-slug redirect table.
 */
class SlugService
{
    public const SLUG_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    public function ensureSchema(): void
    {
        $db = CmsService::db();

        $columns = collect($db->select("PRAGMA table_info('categories')"))->pluck('name')->all();
        if ($columns !== [] && ! in_array('slug', $columns, true)) {
            $db->statement('ALTER TABLE categories ADD COLUMN slug TEXT');
        }

        $db->statement('CREATE UNIQUE INDEX IF NOT EXISTS idx_categories_slug ON categories (slug)');

        $db->statement('CREATE TABLE IF NOT EXISTS retired_slugs (
            slug TEXT PRIMARY KEY,
            category_id INTEGER NOT NULL,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP
        )');

        $db->statement('CREATE INDEX IF NOT EXISTS idx_retired_slugs_category ON retired_slugs (category_id)');
    }

    /**
     * Set a category's slug and remember its previous slug in retired_slugs.
     */
    public function setSlug(int $categoryId, string $slug): array
    {
        $this->ensureSchema();
        $db = CmsService::db();

        $category = $db->table('categories')->where('id', $categoryId)->first();
        if (! $category) {
            throw ValidationException::withMessages(['slug' => 'Category not found.']);
        }

        $slug = trim($slug);
        if (! preg_match(self::SLUG_PATTERN, $slug)) {
            throw ValidationException::withMessages(['slug' => 'Use lowercase letters, numbers and single hyphens only.']);
        }

        if ($db->table('categories')->where('slug', $slug)->where('id', '!=', $categoryId)->exists()) {
            throw ValidationException::withMessages(['slug' => 'This slug is already used by another category.']);
        }

        $retiredOwner = $db->table('retired_slugs')->where('slug', $slug)->value('category_id');
        if ($retiredOwner !== null && (int) $retiredOwner !== $categoryId) {
            throw ValidationException::withMessages(['slug' => 'This slug is retired for another category.']);
        }

        $oldSlug = trim((string) ($category->slug ?? ''));

        $db->transaction(function () use ($db, $categoryId, $slug, $oldSlug): void {
            if ($oldSlug !== '' && $oldSlug !== $slug) {
                $db->table('retired_slugs')->updateOrInsert(
                    ['slug' => $oldSlug],
                    ['category_id' => $categoryId, 'created_at' => now()->toDateTimeString()]
                );
            }

            $db->table('retired_slugs')->where('slug', $slug)->where('category_id', $categoryId)->delete();
            $db->table('categories')->where('id', $categoryId)->update(['slug' => $slug]);
        });

        return ['category_id' => $categoryId, 'old' => $oldSlug, 'new' => $slug];
    }

    public function addRetiredSlug(string $slug, int $categoryId): void
    {
        $this->ensureSchema();
        $db = CmsService::db();

        $slug = trim($slug);
        if (! preg_match(self::SLUG_PATTERN, $slug)) {
            throw ValidationException::withMessages(['retired_slug' => 'Use lowercase letters, numbers and single hyphens only.']);
        }

        if (! $db->table('categories')->where('id', $categoryId)->exists()) {
            throw ValidationException::withMessages(['retired_category_id' => 'Category not found.']);
        }

        if ($db->table('categories')->where('slug', $slug)->exists()) {
            throw ValidationException::withMessages(['retired_slug' => 'This slug is currently active on a category.']);
        }

        $db->table('retired_slugs')->updateOrInsert(
            ['slug' => $slug],
            ['category_id' => $categoryId, 'created_at' => now()->toDateTimeString()]
        );
    }
}
