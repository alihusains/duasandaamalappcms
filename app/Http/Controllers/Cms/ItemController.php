<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Services\CmsService;
use Illuminate\Http\Request;

class ItemController extends Controller
{
    private function rules(): array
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

    public function store(Request $request, int $category)
    {
        $cat = CmsService::db()->table('categories')->where('id', $category)->first();
        abort_if(! $cat, 404);

        $data = $request->validate(array_merge($this->rules(), [
            'position' => ['nullable', 'in:end,above,below'],
            'anchor_id' => ['nullable', 'integer'],
        ]));

        $payload = $this->payload($data);
        $position = $data['position'] ?? 'end';
        $anchorId = $data['anchor_id'] ?? null;

        $beforeId = $position === 'above' ? $anchorId : null;
        $afterId = $position === 'below' ? $anchorId : null;

        $newId = CmsService::insertItem($category, $payload, $beforeId, $afterId);
        CmsService::log('created', 'items', $newId, 'Added item in "'.$cat->lang_name.'"'.($anchorId ? " ($position #$anchorId)" : ''), $payload);

        if ($request->boolean('open_editor')) {
            return redirect()->route('admin.cms.categories.show', $category)
                ->with('success', 'Line added. Edit the content now.')
                ->with('edit_item', $newId);
        }

        return redirect()->route('admin.cms.categories.show', $category)
            ->with('success', 'Item added successfully.');
    }

    public function insert(Request $request, int $item)
    {
        $existing = CmsService::db()->table('items')->where('id', $item)->first();
        abort_if(! $existing, 404);

        $data = $request->validate(['direction' => ['required', 'in:above,below']]);

        $newId = CmsService::insertItem(
            (int) $existing->category_id,
            [],
            $data['direction'] === 'above' ? $item : null,
            $data['direction'] === 'below' ? $item : null
        );

        CmsService::log('created', 'items', $newId, 'Inserted blank line '.$data['direction'].' item #'.$item, [
            'anchor_id' => $item,
            'direction' => $data['direction'],
        ]);

        return redirect()->route('admin.cms.categories.show', $existing->category_id)
            ->with('success', 'Blank line added '.$data['direction'].' item #'.$item.'.')
            ->with('edit_item', $newId);
    }

    public function update(Request $request, int $item)
    {
        $existing = CmsService::db()->table('items')->where('id', $item)->first();
        abort_if(! $existing, 404);

        $data = $request->validate($this->rules());
        $payload = $this->payload($data);

        CmsService::db()->table('items')->where('id', $item)->update($payload);
        CmsService::log('updated', 'items', $item, 'Updated item #'.$item.' in category #'.$existing->category_id, $payload);

        return back()->with('success', 'Item updated successfully.');
    }

    public function destroy(int $item)
    {
        $existing = CmsService::db()->table('items')->where('id', $item)->first();
        abort_if(! $existing, 404);

        CmsService::db()->table('items')->where('id', $item)->delete();
        CmsService::renumberItems((int) $existing->category_id);
        CmsService::log('deleted', 'items', $item, 'Deleted item #'.$item.' from category #'.$existing->category_id);

        return back()->with('success', 'Item deleted successfully.');
    }

    public function move(Request $request, int $item)
    {
        $existing = CmsService::db()->table('items')->where('id', $item)->first();
        abort_if(! $existing, 404);

        $data = $request->validate(['direction' => ['required', 'in:up,down']]);
        CmsService::moveItem($item, $data['direction']);
        CmsService::log('moved', 'items', $item, 'Moved item #'.$item.' '.$data['direction'], [
            'category_id' => $existing->category_id,
            'direction' => $data['direction'],
        ]);

        return back()->with('success', 'Item order updated.');
    }

    public function toggleVisible(int $item)
    {
        $existing = CmsService::db()->table('items')->where('id', $item)->first();
        abort_if(! $existing, 404);

        $newValue = (int) $existing->is_visible === 1 ? 0 : 1;
        CmsService::db()->table('items')->where('id', $item)->update(['is_visible' => $newValue]);
        CmsService::log('updated', 'items', $item, ($newValue ? 'Shown' : 'Hidden').' item #'.$item, ['is_visible' => $newValue]);

        return back()->with('success', $newValue ? 'Item is now visible.' : 'Item is now hidden.');
    }

    public function reorder(Request $request, int $category)
    {
        $data = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer'],
        ]);

        $db = CmsService::db();
        // Only accept items that belong to this category.
        $validIds = $db->table('items')
            ->where('category_id', $category)
            ->whereIn('id', $data['ids'])
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $ordered = array_values(array_filter(array_map('intval', $data['ids']), fn ($id) => in_array($id, $validIds, true)));

        foreach ($ordered as $index => $id) {
            $db->table('items')->where('id', $id)->update(['sequence' => $index + 1]);
        }
        CmsService::renumberItems($category);

        CmsService::log('reordered', 'items', null, 'Reordered '.count($ordered).' item(s) in category #'.$category, ['ids' => $ordered]);

        return response()->json(['status' => true]);
    }

    /**
     * Save the full content grid of a category in one request.
     * Rows keep their order; rows without id are inserted; deleted_ids are removed.
     */
    public function batchSave(Request $request, int $category)
    {
        $cat = CmsService::db()->table('categories')->where('id', $category)->first();
        abort_if(! $cat, 404);

        $data = $request->validate([
            'rows' => ['nullable', 'array'],
            'rows.*.id' => ['nullable', 'integer'],
            'rows.*.language_title' => ['nullable', 'string', 'max:500'],
            'rows.*.arabic' => ['nullable', 'string'],
            'rows.*.translation' => ['nullable', 'string'],
            'rows.*.transliteration' => ['nullable', 'string'],
            'rows.*.english' => ['nullable', 'string'],
            'rows.*.is_visible' => ['nullable', 'in:0,1'],
            'deleted_ids' => ['nullable', 'array'],
            'deleted_ids.*' => ['integer'],
        ]);

        $db = CmsService::db();
        $existingIds = $db->table('items')
            ->where('category_id', $cat->id)
            ->pluck('id')->map(fn ($id) => (int) $id)->all();

        $deletedIds = array_values(array_intersect(array_map('intval', $data['deleted_ids'] ?? []), $existingIds));
        $rows = $data['rows'] ?? [];

        $clean = fn ($value) => ($value === null || trim((string) $value) === '') ? null : (string) $value;
        $hasTransliteration = false;

        $db->transaction(function () use ($db, $cat, $rows, $deletedIds, $existingIds, $clean, &$hasTransliteration) {
            if (! empty($deletedIds)) {
                $db->table('items')->where('category_id', $cat->id)->whereIn('id', $deletedIds)->delete();
            }

            $sequence = 0;
            foreach ($rows as $row) {
                $payload = [
                    'language_title' => $clean($row['language_title'] ?? null),
                    'arabic' => $clean($row['arabic'] ?? null),
                    'translation' => $clean($row['translation'] ?? null),
                    'transliteration' => $clean($row['transliteration'] ?? null),
                    'english' => $clean($row['english'] ?? null),
                    'is_visible' => (int) ($row['is_visible'] ?? 1),
                ];

                $rowId = isset($row['id']) ? (int) $row['id'] : null;
                $isNew = ! $rowId || ! in_array($rowId, $existingIds, true);

                // Skip brand new empty rows (for example an unused Add Row click).
                if ($isNew && $payload['language_title'] === null && $payload['arabic'] === null
                    && $payload['translation'] === null && $payload['transliteration'] === null
                    && $payload['english'] === null) {
                    continue;
                }

                $sequence++;
                $payload['sequence'] = $sequence;

                if ($payload['transliteration'] !== null) {
                    $hasTransliteration = true;
                }

                if ($isNew) {
                    $payload['category_id'] = (int) $cat->id;
                    $db->table('items')->insertGetId($payload);
                } else {
                    $db->table('items')->where('id', $rowId)->where('category_id', $cat->id)->update($payload);
                }
            }
        });

        CmsService::renumberItems((int) $cat->id);

        $db->table('categories')->where('id', $cat->id)->update(['is_trans' => $hasTransliteration ? 1 : 0]);

        CmsService::log('updated', 'items', null, 'Saved content for "'.$cat->lang_name.'" ('.count($rows).' row(s), '.count($deletedIds).' deleted)', [
            'rows' => count($rows),
            'deleted_ids' => $deletedIds,
        ]);

        $savedRows = $db->table('items')
            ->where('category_id', $cat->id)
            ->orderBy('sequence')->orderBy('id')->get()
            ->map(fn ($i) => [
                'id' => (int) $i->id,
                'sequence' => (int) $i->sequence,
                'language_title' => $i->language_title,
                'arabic' => $i->arabic,
                'translation' => $i->translation,
                'transliteration' => $i->transliteration,
                'english' => $i->english,
                'is_visible' => (int) $i->is_visible,
            ])->all();

        if ($request->expectsJson()) {
            return response()->json([
                'status' => true,
                'message' => 'Content saved.',
                'rows' => $savedRows,
                'is_trans' => $hasTransliteration ? 1 : 0,
                'count' => count($savedRows),
            ]);
        }

        return back()->with('success', 'Content saved.');
    }

    public function bulkStore(Request $request, int $category)
    {
        $cat = CmsService::db()->table('categories')->where('id', $category)->first();
        abort_if(! $cat, 404);

        $data = $request->validate([
            'lines' => ['required', 'string'],
        ]);

        $rawLines = preg_split("/\r\n|\n|\r/", $data['lines']);
        $added = 0;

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
            CmsService::insertItem($category, [
                'language_title' => $parts[0] !== '' ? $parts[0] : null,
                'arabic' => $parts[1] !== null && $parts[1] !== '' ? $parts[1] : null,
                'translation' => $parts[2] !== null && $parts[2] !== '' ? $parts[2] : null,
                'transliteration' => $parts[3] !== null && $parts[3] !== '' ? $parts[3] : null,
                'english' => $parts[4] !== null && $parts[4] !== '' ? $parts[4] : null,
                'is_visible' => 1,
            ]);
            $added++;
        }

        CmsService::log('created', 'items', null, 'Bulk added '.$added.' item(s) to "'.$cat->lang_name.'"', ['count' => $added]);

        return redirect()->route('admin.cms.categories.show', $category)
            ->with('success', $added.' line(s) added.');
    }
}
