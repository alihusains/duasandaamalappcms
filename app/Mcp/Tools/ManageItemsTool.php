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

#[Name('manage_items')]
#[Description('Manage CMS items (lines of duas/ziarats) in a category. Actions: list (category_id optional, search, include_hidden, limit), get (item_id), create (category_id + fields + optional position end/above/below and anchor_id), insert (item_id, direction above/below - adds a blank line), update (item_id + fields to change), delete (item_id), move (item_id, direction up/down), toggle_visibility (item_id), reorder (category_id, ids in new order), bulk_add (category_id, lines: one per line, fields separated by TAB or ||| in order language_title, arabic, translation, transliteration, english).')]
class ManageItemsTool extends Tool
{
    private const FIELDS = ['language_title', 'arabic', 'translation', 'transliteration', 'english'];

    public function handle(Request $request): Response|ResponseFactory
    {
        $action = (string) $request->get('action', 'list');

        return match ($action) {
            'list' => $this->listItems($request),
            'get' => $this->getItem($request),
            'create' => $this->createItem($request),
            'insert' => $this->insertItem($request),
            'update' => $this->updateItem($request),
            'delete' => $this->deleteItem($request),
            'move' => $this->moveItem($request),
            'toggle_visibility' => $this->toggleVisibility($request),
            'reorder' => $this->reorderItems($request),
            'bulk_add' => $this->bulkAdd($request),
            default => Response::error('Unknown action. Use: list, get, create, insert, update, delete, move, toggle_visibility, reorder, bulk_add.'),
        };
    }

    private function listItems(Request $request): ResponseFactory
    {
        $data = $request->validate([
            'category_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:255'],
            'include_hidden' => ['nullable', 'boolean'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $search = trim((string) ($data['search'] ?? ''));
        $limit = (int) ($data['limit'] ?? 100);

        $items = CmsService::db()->table('items')
            ->when(! empty($data['category_id']), fn ($q) => $q->where('category_id', $data['category_id']))
            ->when(! (bool) ($data['include_hidden'] ?? false), fn ($q) => $q->where('is_visible', 1))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where(function ($inner) use ($like) {
                    foreach (self::FIELDS as $field) {
                        $inner->orWhere($field, 'like', $like);
                    }
                });
            })
            ->orderBy('category_id')
            ->orderBy('sequence')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $items = $items->map(fn ($i) => $this->formatItem($i))->all();

        return Response::structured(['items' => $items, 'count' => count($items)]);
    }

    private function getItem(Request $request): Response|ResponseFactory
    {
        $data = $request->validate(['item_id' => ['required', 'integer']]);
        $item = CmsService::db()->table('items')->where('id', $data['item_id'])->first();

        return $item
            ? Response::structured(['item' => $this->formatItem($item)])
            : Response::error('Item not found.');
    }

    private function createItem(Request $request): Response|ResponseFactory
    {
        $data = $request->validate(array_merge($this->fieldRules(), [
            'category_id' => ['required', 'integer'],
            'position' => ['nullable', 'in:end,above,below'],
            'anchor_id' => ['nullable', 'integer'],
        ]));

        $cat = CmsService::db()->table('categories')->where('id', $data['category_id'])->first();
        if (! $cat) {
            return Response::error('Category not found.');
        }

        $position = $data['position'] ?? 'end';
        $anchorId = isset($data['anchor_id']) ? (int) $data['anchor_id'] : null;
        if (in_array($position, ['above', 'below'], true) && ! $anchorId) {
            return Response::error('anchor_id is required when position is above or below.');
        }
        if ($anchorId) {
            $anchor = CmsService::db()->table('items')->where('id', $anchorId)->first();
            if (! $anchor || (int) $anchor->category_id !== (int) $cat->id) {
                return Response::error('anchor_id must be an item in the same category.');
            }
        }

        $payload = $this->payload($data);
        $newId = CmsService::insertItem(
            (int) $cat->id,
            $payload,
            $position === 'above' ? $anchorId : null,
            $position === 'below' ? $anchorId : null
        );

        CmsService::log('created', 'items', $newId, 'Added item in "'.$cat->lang_name.'"'.($anchorId ? " ($position #$anchorId)" : ''), $payload);

        return Response::structured([
            'message' => 'Item created.',
            'item' => $this->formatItem(CmsService::db()->table('items')->where('id', $newId)->first()),
        ]);
    }

    private function insertItem(Request $request): Response|ResponseFactory
    {
        $data = $request->validate([
            'item_id' => ['required', 'integer'],
            'direction' => ['required', 'in:above,below'],
        ]);

        $existing = CmsService::db()->table('items')->where('id', $data['item_id'])->first();
        if (! $existing) {
            return Response::error('Item not found.');
        }

        $newId = CmsService::insertItem(
            (int) $existing->category_id,
            [],
            $data['direction'] === 'above' ? (int) $existing->id : null,
            $data['direction'] === 'below' ? (int) $existing->id : null
        );

        CmsService::log('created', 'items', $newId, 'Inserted blank line '.$data['direction'].' item #'.$existing->id, [
            'anchor_id' => (int) $existing->id,
            'direction' => $data['direction'],
        ]);

        return Response::structured([
            'message' => 'Blank line added '.$data['direction'].' item #'.$existing->id.'. Use update to fill it.',
            'item' => $this->formatItem(CmsService::db()->table('items')->where('id', $newId)->first()),
        ]);
    }

    private function updateItem(Request $request): Response|ResponseFactory
    {
        $data = $request->validate(array_merge([
            'item_id' => ['required', 'integer'],
        ], array_map(fn ($rule) => array_merge(['sometimes'], $rule), $this->fieldRules())));

        $db = CmsService::db();
        $existing = $db->table('items')->where('id', $data['item_id'])->first();
        if (! $existing) {
            return Response::error('Item not found.');
        }

        $merged = (array) $existing;
        foreach (array_merge(self::FIELDS, ['is_visible']) as $field) {
            if (array_key_exists($field, $data)) {
                $merged[$field] = $data[$field];
            }
        }

        $payload = $this->payload($merged);
        $db->table('items')->where('id', $existing->id)->update($payload);

        CmsService::log('updated', 'items', $existing->id, 'Updated item #'.$existing->id.' in category #'.$existing->category_id, $payload);

        return Response::structured([
            'message' => 'Item updated.',
            'item' => $this->formatItem($db->table('items')->where('id', $existing->id)->first()),
        ]);
    }

    private function deleteItem(Request $request): Response|ResponseFactory
    {
        $data = $request->validate(['item_id' => ['required', 'integer']]);
        $db = CmsService::db();
        $existing = $db->table('items')->where('id', $data['item_id'])->first();
        if (! $existing) {
            return Response::error('Item not found.');
        }

        $db->table('items')->where('id', $existing->id)->delete();
        CmsService::renumberItems((int) $existing->category_id);
        CmsService::log('deleted', 'items', $existing->id, 'Deleted item #'.$existing->id.' from category #'.$existing->category_id);

        return Response::structured([
            'message' => 'Item deleted.',
            'item_id' => (int) $existing->id,
            'category_id' => (int) $existing->category_id,
        ]);
    }

    private function moveItem(Request $request): Response|ResponseFactory
    {
        $data = $request->validate([
            'item_id' => ['required', 'integer'],
            'direction' => ['required', 'in:up,down'],
        ]);

        $existing = CmsService::db()->table('items')->where('id', $data['item_id'])->first();
        if (! $existing) {
            return Response::error('Item not found.');
        }

        CmsService::moveItem((int) $existing->id, $data['direction']);
        CmsService::log('moved', 'items', $existing->id, 'Moved item #'.$existing->id.' '.$data['direction'], [
            'category_id' => (int) $existing->category_id,
            'direction' => $data['direction'],
        ]);

        return Response::structured([
            'message' => 'Item moved '.$data['direction'].'.',
            'item' => $this->formatItem(CmsService::db()->table('items')->where('id', $existing->id)->first()),
        ]);
    }

    private function toggleVisibility(Request $request): Response|ResponseFactory
    {
        $data = $request->validate(['item_id' => ['required', 'integer']]);
        $db = CmsService::db();
        $existing = $db->table('items')->where('id', $data['item_id'])->first();
        if (! $existing) {
            return Response::error('Item not found.');
        }

        $newValue = (int) $existing->is_visible === 1 ? 0 : 1;
        $db->table('items')->where('id', $existing->id)->update(['is_visible' => $newValue]);
        CmsService::log('updated', 'items', $existing->id, ($newValue ? 'Shown' : 'Hidden').' item #'.$existing->id, ['is_visible' => $newValue]);

        return Response::structured([
            'message' => $newValue ? 'Item is now visible.' : 'Item is now hidden.',
            'item' => $this->formatItem($db->table('items')->where('id', $existing->id)->first()),
        ]);
    }

    private function reorderItems(Request $request): Response|ResponseFactory
    {
        $data = $request->validate([
            'category_id' => ['required', 'integer'],
            'ids' => ['required', 'array'],
            'ids.*' => ['integer'],
        ]);

        $db = CmsService::db();
        $cat = $db->table('categories')->where('id', $data['category_id'])->first();
        if (! $cat) {
            return Response::error('Category not found.');
        }

        $validIds = $db->table('items')
            ->where('category_id', $cat->id)
            ->whereIn('id', $data['ids'])
            ->pluck('id')->map(fn ($id) => (int) $id)->all();

        $ordered = array_values(array_filter(array_map('intval', $data['ids']), fn ($id) => in_array($id, $validIds, true)));
        foreach ($ordered as $index => $id) {
            $db->table('items')->where('id', $id)->update(['sequence' => $index + 1]);
        }
        CmsService::renumberItems((int) $cat->id);

        CmsService::log('reordered', 'items', null, 'Reordered '.count($ordered).' item(s) in category #'.$cat->id, ['ids' => $ordered]);

        return Response::structured([
            'message' => 'Item order updated.',
            'category_id' => (int) $cat->id,
            'ids' => $ordered,
        ]);
    }

    private function bulkAdd(Request $request): Response|ResponseFactory
    {
        $data = $request->validate([
            'category_id' => ['required', 'integer'],
            'lines' => ['required', 'string'],
        ]);

        $cat = CmsService::db()->table('categories')->where('id', $data['category_id'])->first();
        if (! $cat) {
            return Response::error('Category not found.');
        }

        $rawLines = preg_split("/\r\n|\n|\r/", $data['lines']);
        $addedIds = [];

        foreach ($rawLines as $line) {
            if (trim($line) === '') {
                continue;
            }

            if (str_contains($line, "\t")) {
                $parts = explode("\t", $line);
            } elseif (str_contains($line, '|||')) {
                $parts = array_map('trim', explode('|||', $line));
            } else {
                $parts = [$line];
            }

            $parts = array_pad($parts, 5, null);
            $clean = fn ($value) => ($value === null || $value === '') ? null : $value;

            $addedIds[] = CmsService::insertItem((int) $cat->id, [
                'language_title' => $clean($parts[0]),
                'arabic' => $clean($parts[1]),
                'translation' => $clean($parts[2]),
                'transliteration' => $clean($parts[3]),
                'english' => $clean($parts[4]),
                'is_visible' => 1,
            ]);
        }

        CmsService::log('created', 'items', null, 'Bulk added '.count($addedIds).' item(s) to "'.$cat->lang_name.'"', ['count' => count($addedIds)]);

        return Response::structured([
            'message' => count($addedIds).' line(s) added.',
            'count' => count($addedIds),
            'item_ids' => $addedIds,
        ]);
    }

    private function fieldRules(): array
    {
        return [
            'language_title' => ['nullable', 'string', 'max:500'],
            'arabic' => ['nullable', 'string'],
            'translation' => ['nullable', 'string'],
            'transliteration' => ['nullable', 'string'],
            'english' => ['nullable', 'string'],
            'is_visible' => ['nullable', 'in:0,1'],
        ];
    }

    private function payload(array $data): array
    {
        $clean = fn ($value) => ($value === null || $value === '') ? null : $value;

        return [
            'language_title' => $clean($data['language_title'] ?? null),
            'arabic' => $clean($data['arabic'] ?? null),
            'translation' => $clean($data['translation'] ?? null),
            'transliteration' => $clean($data['transliteration'] ?? null),
            'english' => $clean($data['english'] ?? null),
            'is_visible' => (int) ($data['is_visible'] ?? 1),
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
            'action' => $schema->string()->enum(['list', 'get', 'create', 'insert', 'update', 'delete', 'move', 'toggle_visibility', 'reorder', 'bulk_add'])->description('Action to run.')->required(),
            'item_id' => $schema->integer()->description('Item id for get, insert, update, delete, move, toggle_visibility.'),
            'category_id' => $schema->integer()->description('Category id (required for create, reorder, bulk_add; optional filter for list).'),
            'anchor_id' => $schema->integer()->description('Existing item id in the same category for position above/below (create).'),
            'position' => $schema->string()->enum(['end', 'above', 'below'])->description('Where to insert the new item (default end).'),
            'direction' => $schema->string()->enum(['above', 'below', 'up', 'down'])->description('Direction for insert (above/below) or move (up/down).'),
            'language_title' => $schema->string()->description('Title shown in the content language.'),
            'arabic' => $schema->string()->description('Arabic text.'),
            'translation' => $schema->string()->description('Translation text.'),
            'transliteration' => $schema->string()->description('Transliteration text.'),
            'english' => $schema->string()->description('English text.'),
            'is_visible' => $schema->integer()->enum([0, 1])->description('1 = visible, 0 = hidden.'),
            'search' => $schema->string()->description('Search in item text fields (list).'),
            'include_hidden' => $schema->boolean()->description('Include hidden items in list (default false).'),
            'limit' => $schema->integer()->description('Max rows for list, default 100, max 500.'),
            'ids' => $schema->array()->items($schema->integer())->description('Item ids of the category in new order (reorder).'),
            'lines' => $schema->string()->description('Bulk lines, one per line. Fields separated by TAB or |||: language_title, arabic, translation, transliteration, english.'),
        ];
    }
}
