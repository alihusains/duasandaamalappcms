<?php

namespace App\Mcp\Tools;

use App\Services\CmsService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('manage_categories')]
#[Description('Manage CMS categories (dua/ziarat/folder sections) in dna_gu_final.sqlite. Actions: list (language_code, parent_id: -1 all, 0 root, >0 children of that id; search; limit), get (category_id, include_items, include_children), create (lang_name, language_code, parent_id and optional fields; optional before_id/after_id), update (category_id + fields to change), delete (category_id - deletes sub-categories and items), move (category_id, direction up/down), reorder (ids of siblings in new order).')]
class ManageCategoriesTool extends Tool
{
    public function handle(Request $request): Response|ResponseFactory
    {
        $action = (string) $request->get('action', 'list');

        return match ($action) {
            'list' => $this->listCategories($request),
            'get' => $this->getCategory($request),
            'create' => $this->createCategory($request),
            'update' => $this->updateCategory($request),
            'delete' => $this->deleteCategory($request),
            'move' => $this->moveCategory($request),
            'reorder' => $this->reorderCategories($request),
            default => Response::error('Unknown action. Use: list, get, create, update, delete, move, reorder.'),
        };
    }

    private function listCategories(Request $request): ResponseFactory
    {
        $data = $request->validate([
            'language_code' => ['nullable', 'string', 'max:10'],
            'parent_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:255'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $db = CmsService::db();
        $parentId = array_key_exists('parent_id', $data) && $data['parent_id'] !== null ? (int) $data['parent_id'] : -1;
        $search = trim((string) ($data['search'] ?? ''));
        $limit = (int) ($data['limit'] ?? 100);

        $rows = $db->table('categories')
            ->when(! empty($data['language_code']), fn ($q) => $q->where('language_code', $data['language_code']))
            ->when($parentId === 0, fn ($q) => $q->whereNull('parent_id'))
            ->when($parentId > 0, fn ($q) => $q->where('parent_id', $parentId))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where(function ($inner) use ($like) {
                    $inner->where('lang_name', 'like', $like)
                        ->orWhere('english_name', 'like', $like)
                        ->orWhere('id', $like);
                });
            })
            ->orderByRaw('COALESCE(parent_id, 0)')
            ->orderBy('sequence')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $ids = $rows->pluck('id')->all();
        $itemCounts = empty($ids) ? [] : $db->table('items')
            ->whereIn('category_id', $ids)
            ->selectRaw('category_id, COUNT(*) as total')
            ->groupBy('category_id')
            ->pluck('total', 'category_id')->all();

        $categories = $rows->map(fn ($c) => [
            'id' => (int) $c->id,
            'parent_id' => $c->parent_id !== null ? (int) $c->parent_id : null,
            'sequence' => (int) $c->sequence,
            'lang_name' => $c->lang_name,
            'english_name' => $c->english_name,
            'language_code' => $c->language_code,
            'is_last_level' => (int) $c->is_last_level,
            'is_trans' => (int) $c->is_trans,
            'item_count' => (int) ($itemCounts[$c->id] ?? 0),
        ])->all();

        return Response::structured(['categories' => $categories, 'count' => count($categories)]);
    }

    private function getCategory(Request $request): Response|ResponseFactory
    {
        $data = $request->validate([
            'category_id' => ['required', 'integer'],
            'include_items' => ['nullable', 'boolean'],
            'include_children' => ['nullable', 'boolean'],
        ]);

        $db = CmsService::db();
        $cat = $db->table('categories')->where('id', $data['category_id'])->first();
        if (! $cat) {
            return Response::error('Category not found.');
        }

        $result = [
            'category' => (array) $cat,
            'path' => array_map(fn ($c) => ['id' => (int) $c->id, 'lang_name' => $c->lang_name, 'parent_id' => $c->parent_id], CmsService::categoryPath((int) $cat->id)),
        ];

        if ((bool) ($data['include_children'] ?? true)) {
            $result['children'] = $db->table('categories')
                ->where('parent_id', $cat->id)
                ->orderBy('sequence')->orderBy('id')->get()
                ->map(fn ($c) => [
                    'id' => (int) $c->id,
                    'lang_name' => $c->lang_name,
                    'english_name' => $c->english_name,
                    'sequence' => (int) $c->sequence,
                    'language_code' => $c->language_code,
                ])->all();
        }

        if ((bool) ($data['include_items'] ?? true)) {
            $result['items'] = $db->table('items')
                ->where('category_id', $cat->id)
                ->orderBy('sequence')->orderBy('id')->get()
                ->map(fn ($i) => $this->formatItem($i))->all();
        }

        return Response::structured($result);
    }

    private function createCategory(Request $request): Response|ResponseFactory
    {
        $data = $this->validatePayload($request, true);
        $payload = $this->payload($data);
        $payload['sequence'] = 0;

        $beforeId = $data['before_id'] ?? null;
        $afterId = $data['after_id'] ?? null;

        $newId = CmsService::insertCategory($payload, $beforeId ? (int) $beforeId : null, $afterId ? (int) $afterId : null);
        CmsService::syncCategoryType($newId);
        if ($payload['parent_id']) {
            CmsService::syncCategoryType((int) $payload['parent_id']);
        }
        CmsService::log('created', 'categories', $newId, 'Added category "'.$payload['lang_name'].'"', $payload);

        $category = CmsService::db()->table('categories')->where('id', $newId)->first();

        return Response::structured(['message' => 'Category created.', 'category' => (array) $category]);
    }

    private function updateCategory(Request $request): Response|ResponseFactory
    {
        $data = $request->validate([
            'category_id' => ['required', 'integer'],
        ]);

        $db = CmsService::db();
        $existing = $db->table('categories')->where('id', $data['category_id'])->first();
        if (! $existing) {
            return Response::error('Category not found.');
        }

        $input = $this->validatePayload($request, false);
        $base = (array) $existing;

        // Apply provided fields over the existing row, then clean and validate the full payload.
        $merged = $base;
        foreach (array_merge(array_keys($this->fieldRules()), ['parent_id', 'sequence']) as $key) {
            if (array_key_exists($key, $input)) {
                $merged[$key] = $input[$key];
            }
        }
        $merged['lang_name'] = $input['lang_name'] ?? $existing->lang_name;
        $merged['language_code'] = $input['language_code'] ?? $existing->language_code;

        $payload = $this->payload($merged);
        $payload['sequence'] = array_key_exists('sequence', $input) && $input['sequence'] !== null
            ? (int) $input['sequence']
            : $existing->sequence;

        // Never allow a category to become its own parent or move under a descendant.
        if ($payload['parent_id'] === (int) $existing->id || in_array($payload['parent_id'], CmsService::descendants((int) $existing->id), true)) {
            $payload['parent_id'] = $existing->parent_id;
        }

        $oldParent = $existing->parent_id;
        $db->table('categories')->where('id', $existing->id)->update($payload);

        CmsService::renumberCategories($oldParent);
        CmsService::renumberCategories($payload['parent_id']);
        CmsService::syncCategoryType((int) $existing->id);
        if ($oldParent) {
            CmsService::syncCategoryType((int) $oldParent);
        }
        if ($payload['parent_id']) {
            CmsService::syncCategoryType((int) $payload['parent_id']);
        }

        CmsService::log('updated', 'categories', $existing->id, 'Updated category "'.$payload['lang_name'].'"', $payload);

        return Response::structured([
            'message' => 'Category updated.',
            'category' => (array) $db->table('categories')->where('id', $existing->id)->first(),
        ]);
    }

    private function deleteCategory(Request $request): Response|ResponseFactory
    {
        $data = $request->validate(['category_id' => ['required', 'integer']]);
        $db = CmsService::db();
        $existing = $db->table('categories')->where('id', $data['category_id'])->first();
        if (! $existing) {
            return Response::error('Category not found.');
        }

        $descendants = CmsService::descendants((int) $existing->id);
        $ids = array_merge([(int) $existing->id], $descendants);
        $itemsDeleted = $db->table('items')->whereIn('category_id', $ids)->count();

        $db->table('items')->whereIn('category_id', $ids)->delete();
        $db->table('categories')->whereIn('id', $ids)->delete();
        CmsService::renumberCategories($existing->parent_id);
        if ($existing->parent_id) {
            CmsService::syncCategoryType((int) $existing->parent_id);
        }

        CmsService::log('deleted', 'categories', $existing->id, 'Deleted category "'.$existing->lang_name.'" with '.count($descendants).' sub-category(ies) and '.$itemsDeleted.' item(s)', ['ids' => $ids]);

        return Response::structured([
            'message' => 'Category deleted.',
            'category_id' => (int) $existing->id,
            'deleted_category_ids' => $ids,
            'deleted_items' => $itemsDeleted,
        ]);
    }

    private function moveCategory(Request $request): Response|ResponseFactory
    {
        $data = $request->validate([
            'category_id' => ['required', 'integer'],
            'direction' => ['required', 'in:up,down'],
        ]);

        $cat = CmsService::db()->table('categories')->where('id', $data['category_id'])->first();
        if (! $cat) {
            return Response::error('Category not found.');
        }

        CmsService::moveCategory((int) $cat->id, $data['direction']);
        CmsService::log('moved', 'categories', $cat->id, 'Moved category "'.$cat->lang_name.'" '.$data['direction'], ['direction' => $data['direction']]);

        return Response::structured([
            'message' => 'Category moved '.$data['direction'].'.',
            'category' => (array) CmsService::db()->table('categories')->where('id', $cat->id)->first(),
        ]);
    }

    private function reorderCategories(Request $request): ResponseFactory
    {
        $data = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer'],
        ]);

        $db = CmsService::db();
        $rows = $db->table('categories')->whereIn('id', $data['ids'])->get(['id', 'parent_id']);
        $byParent = [];
        foreach ($data['ids'] as $id) {
            $row = $rows->firstWhere('id', (int) $id);
            if ($row) {
                $key = $row->parent_id === null ? 'root' : (string) $row->parent_id;
                $byParent[$key][] = (int) $id;
            }
        }

        foreach ($byParent as $ids) {
            foreach ($ids as $index => $id) {
                $db->table('categories')->where('id', $id)->update(['sequence' => $index + 1]);
            }
        }

        CmsService::log('reordered', 'categories', null, 'Reordered '.count($data['ids']).' category(ies)', ['ids' => $data['ids']]);

        return Response::structured(['message' => 'Category order updated.', 'ids' => array_map('intval', $data['ids'])]);
    }

    private function fieldRules(): array
    {
        return [
            'lang_name' => ['required', 'string', 'max:255'],
            'english_name' => ['nullable', 'string', 'max:255'],
            'audio_url' => ['nullable', 'string', 'max:2048'],
            'video_url' => ['nullable', 'string', 'max:2048'],
            'duas_url' => ['nullable', 'string', 'max:2048'],
            'local_audio_url' => ['nullable', 'string', 'max:2048'],
            'local_video_url' => ['nullable', 'string', 'max:2048'],
            'is_trans' => ['nullable', 'in:0,1'],
            'related1' => ['nullable', 'integer'],
            'related2' => ['nullable', 'integer'],
            'notify_hijri_date' => ['nullable', 'string', 'max:255'],
            'label1' => ['nullable', 'string', 'max:255'],
            'label2' => ['nullable', 'string', 'max:255'],
            'is_last_level' => ['nullable', 'in:0,1'],
            'language_code' => ['required', 'string', 'max:10'],
            'content_source_id' => ['nullable', 'integer'],
        ];
    }

    private function validatePayload(Request $request, bool $creating): array
    {
        $rules = [];
        foreach ($this->fieldRules() as $field => $rule) {
            $rules[$field] = $creating || in_array($field, ['lang_name', 'language_code'], true)
                ? $rule
                : array_merge(['sometimes'], $rule);
        }
        if (! $creating) {
            // Required fields are optional on update (existing values are kept).
            $rules['lang_name'] = ['sometimes', 'string', 'max:255'];
            $rules['language_code'] = ['sometimes', 'string', 'max:10'];
        }
        $rules['parent_id'] = ['nullable', 'integer'];
        $rules['sequence'] = ['nullable', 'integer', 'min:0'];
        $rules['before_id'] = ['nullable', 'integer'];
        $rules['after_id'] = ['nullable', 'integer'];

        return $request->validate($rules);
    }

    private function payload(array $data): array
    {
        $nullable = fn ($key) => (isset($data[$key]) && $data[$key] !== '') ? $data[$key] : null;

        return [
            'parent_id' => ! empty($data['parent_id']) ? (int) $data['parent_id'] : null,
            'sequence' => (isset($data['sequence']) && $data['sequence'] !== '') ? (int) $data['sequence'] : 0,
            'lang_name' => $data['lang_name'],
            'english_name' => $nullable('english_name'),
            'audio_url' => $nullable('audio_url'),
            'video_url' => $nullable('video_url'),
            'duas_url' => $nullable('duas_url'),
            'local_audio_url' => $nullable('local_audio_url'),
            'local_video_url' => $nullable('local_video_url'),
            'is_trans' => (int) ($data['is_trans'] ?? 0),
            'related1' => ! empty($data['related1']) ? (int) $data['related1'] : null,
            'related2' => ! empty($data['related2']) ? (int) $data['related2'] : null,
            'notify_hijri_date' => $nullable('notify_hijri_date'),
            'label1' => $nullable('label1'),
            'label2' => $nullable('label2'),
            'is_last_level' => (int) ($data['is_last_level'] ?? 0),
            'language_code' => $data['language_code'],
            'content_source_id' => ! empty($data['content_source_id']) ? (int) $data['content_source_id'] : null,
        ];
    }

    private function formatItem($item): array
    {
        return [
            'id' => (int) $item->id,
            'category_id' => (int) $item->category_id,
            'sequence' => (int) $item->sequence,
            'language_title' => $item->language_title,
            'arabic' => $item->arabic,
            'translation' => $item->translation,
            'transliteration' => $item->transliteration,
            'english' => $item->english,
            'is_visible' => (int) $item->is_visible,
        ];
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()->enum(['list', 'get', 'create', 'update', 'delete', 'move', 'reorder'])->description('Action to run.')->required(),
            'category_id' => $schema->integer()->description('Category id for get, update, delete, move.'),
            'parent_id' => $schema->integer()->description('Parent category id. 0 or empty = root. For list: -1 or omit = all, 0 = roots, >0 = children of that id.'),
            'lang_name' => $schema->string()->description('Category name in the content language. Required for create.'),
            'english_name' => $schema->string()->description('English name.'),
            'language_code' => $schema->string()->description('Language code (for example gu, en). Required for create.'),
            'audio_url' => $schema->string()->description('Audio URL.'),
            'video_url' => $schema->string()->description('Video URL.'),
            'duas_url' => $schema->string()->description('Duas URL.'),
            'local_audio_url' => $schema->string()->description('Local audio path/URL.'),
            'local_video_url' => $schema->string()->description('Local video path/URL.'),
            'is_trans' => $schema->integer()->enum([0, 1])->description('Translation flag.'),
            'related1' => $schema->integer()->description('Related category id 1.'),
            'related2' => $schema->integer()->description('Related category id 2.'),
            'notify_hijri_date' => $schema->string()->description('Hijri date for notification.'),
            'label1' => $schema->string()->description('Label 1.'),
            'label2' => $schema->string()->description('Label 2.'),
            'is_last_level' => $schema->integer()->enum([0, 1])->description('Leaf category flag.'),
            'content_source_id' => $schema->integer()->description('Content source id.'),
            'sequence' => $schema->integer()->description('Sequence number (optional).'),
            'before_id' => $schema->integer()->description('Create before this sibling category id (create only).'),
            'after_id' => $schema->integer()->description('Create after this sibling category id (create only).'),
            'search' => $schema->string()->description('Search name or id (list).'),
            'limit' => $schema->integer()->description('Max rows for list, default 100, max 500.'),
            'include_items' => $schema->boolean()->description('Include items in get (default true).'),
            'include_children' => $schema->boolean()->description('Include children in get (default true).'),
            'direction' => $schema->string()->enum(['up', 'down'])->description('Move direction.'),
            'ids' => $schema->array()->items($schema->integer())->description('Sibling category ids in new order (reorder).'),
        ];
    }
}
