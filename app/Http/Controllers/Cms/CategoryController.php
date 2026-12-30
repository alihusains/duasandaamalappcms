<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Services\CmsService;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    private function rules(): array
    {
        return [
            'parent_id' => ['nullable', 'integer'],
            'sequence' => ['nullable', 'integer', 'min:0'],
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

    /**
     * Recompute is_last_level so a category is a Content Leaf only when it has
     * content lines and no sub-categories, and a Folder when it has children.
     */
    private function syncNodeTypes($categories, array &$itemCounts, array &$childCounts): void
    {
        $db = CmsService::db();
        $changed = false;

        foreach ($categories as $cat) {
            $itemCount = (int) ($itemCounts[$cat->id] ?? 0);
            $childCount = (int) ($childCounts[$cat->id] ?? 0);
            $flag = (int) $cat->is_last_level === 1 ? 1 : 0;

            if ($itemCount > 0 && $childCount === 0) {
                $expected = 1;
            } elseif ($childCount > 0) {
                $expected = 0;
            } else {
                $expected = $flag; // empty node keeps its current type
            }

            if ($expected !== $flag) {
                $db->table('categories')->where('id', $cat->id)->update(['is_last_level' => $expected]);
                $cat->is_last_level = $expected;
                $changed = true;
            }
        }

        if ($changed) {
            CmsService::renumberCategories(null);
        }
    }

    public function index(Request $request)
    {
        $db = CmsService::db();
        $languages = CmsService::languages();
        $defaultLang = $languages->firstWhere('code', 'gu') ? 'gu' : ($languages->first()->code ?? 'gu');
        $lang = (string) $request->query('lang', $defaultLang);
        $parentId = $request->query('parent');
        $search = trim((string) $request->query('q', ''));

        $currentCategory = null;
        $breadcrumbs = [];
        $duaResults = collect();

        if ($search !== '') {
            $like = '%'.$search.'%';
            $isNumeric = ctype_digit($search);

            $categories = $db->table('categories')
                ->where(function ($query) use ($like, $isNumeric, $search) {
                    $query->where('lang_name', 'like', $like)
                        ->orWhere('english_name', 'like', $like);
                    if ($isNumeric) {
                        $query->orWhere('id', (int) $search);
                    }
                })
                ->orderBy('id')
                ->limit(100)
                ->get();

            $matchedItems = $db->table('items')
                ->where(function ($query) use ($like, $isNumeric, $search) {
                    $query->where('language_title', 'like', $like)
                        ->orWhere('english', 'like', $like)
                        ->orWhere('translation', 'like', $like);
                    if ($isNumeric) {
                        $query->orWhere('id', (int) $search);
                    }
                })
                ->orderBy('id')
                ->limit(100)
                ->get();

            $itemCategoryIds = $matchedItems->pluck('category_id')->unique()->all();
            $itemCategories = empty($itemCategoryIds) ? collect() : $db->table('categories')
                ->whereIn('id', $itemCategoryIds)
                ->get(['id', 'lang_name', 'english_name', 'language_code'])
                ->keyBy('id');

            $duaResults = $matchedItems->map(function ($item) use ($itemCategories) {
                $item->category = $itemCategories->get($item->category_id);

                return $item;
            });
        } elseif ($parentId !== null && $parentId !== '') {
            $currentCategory = $db->table('categories')->where('id', (int) $parentId)->first();
            abort_if(! $currentCategory, 404);
            $lang = $currentCategory->language_code ?: $lang;
            $breadcrumbs = CmsService::categoryPath((int) $currentCategory->id);
            $categories = $db->table('categories')
                ->where('parent_id', $currentCategory->id)
                ->orderBy('sequence')
                ->orderBy('id')
                ->get();
        } else {
            $categories = $db->table('categories')
                ->where('language_code', $lang)
                ->whereNull('parent_id')
                ->orderBy('sequence')
                ->orderBy('id')
                ->get();
        }

        $ids = $categories->pluck('id')->all();

        $itemCounts = empty($ids) ? [] : $db->table('items')
            ->whereIn('category_id', $ids)
            ->selectRaw('category_id, COUNT(*) as total')
            ->groupBy('category_id')
            ->pluck('total', 'category_id')
            ->all();

        $childCounts = empty($ids) ? [] : $db->table('categories')
            ->whereIn('parent_id', $ids)
            ->selectRaw('parent_id, COUNT(*) as total')
            ->groupBy('parent_id')
            ->pluck('total', 'parent_id')
            ->all();

        $this->syncNodeTypes($categories, $itemCounts, $childCounts);

        $menuTargets = $db->table('quran_menu')
            ->whereIn('target_id', $categories->pluck('id')->all())
            ->get()
            ->keyBy('target_id');

        $quranStats = [
            'surahs' => (int) $db->table('quran')->distinct()->count('sura_id'),
            'juzs' => (int) $db->table('quran')->whereNotNull('juz_no')->distinct()->count('juz_no'),
            'pages' => (int) $db->table('quran')->whereNotNull('page_no')->distinct()->count('page_no'),
            'rukus' => (int) $db->table('quran')->whereNotNull('ruku_no')->distinct()->count('ruku_no'),
        ];

        // Categories for the parent dropdown (all languages).
        $allCategories = $db->table('categories')
            ->orderByRaw('COALESCE(parent_id, 0)')
            ->orderBy('sequence')
            ->orderBy('id')
            ->get(['id', 'parent_id', 'lang_name', 'language_code']);

        return view('cms.categories.index', compact('languages', 'lang', 'categories', 'currentCategory', 'breadcrumbs', 'itemCounts', 'childCounts', 'allCategories', 'menuTargets', 'quranStats', 'search', 'duaResults'));
    }

    public function show(int $category)
    {
        $db = CmsService::db();
        $cat = $db->table('categories')->where('id', $category)->first();
        abort_if(! $cat, 404);

        $children = $db->table('categories')
            ->where('parent_id', $category)
            ->orderBy('sequence')
            ->orderBy('id')
            ->get();

        $items = $db->table('items')
            ->where('category_id', $category)
            ->orderBy('sequence')
            ->orderBy('id')
            ->get();

        $path = CmsService::categoryPath($category);
        $languages = CmsService::languages();

        $childIds = $children->pluck('id')->all();
        $childItemCounts = empty($childIds) ? [] : $db->table('items')
            ->whereIn('category_id', $childIds)
            ->selectRaw('category_id, COUNT(*) as total')
            ->groupBy('category_id')
            ->pluck('total', 'category_id')
            ->all();

        $allCategories = $db->table('categories')
            ->orderByRaw('COALESCE(parent_id, 0)')
            ->orderBy('sequence')
            ->orderBy('id')
            ->get(['id', 'parent_id', 'lang_name', 'language_code']);

        $childIds = $children->pluck('id')->all();
        $menuTargets = $db->table('quran_menu')
            ->whereIn('target_id', $children->pluck('id')->all())
            ->get()
            ->keyBy('target_id');
        $quranStats = [
            'surahs' => (int) $db->table('quran')->distinct()->count('sura_id'),
            'juzs' => (int) $db->table('quran')->whereNotNull('juz_no')->distinct()->count('juz_no'),
            'pages' => (int) $db->table('quran')->whereNotNull('page_no')->distinct()->count('page_no'),
            'rukus' => (int) $db->table('quran')->whereNotNull('ruku_no')->distinct()->count('ruku_no'),
        ];

        $grandChildCounts = empty($childIds) ? [] : $db->table('categories')
            ->whereIn('parent_id', $childIds)
            ->selectRaw('parent_id, COUNT(*) as total')
            ->groupBy('parent_id')
            ->pluck('total', 'parent_id')
            ->all();

        $catItemCounts = [$category => $items->count()];
        $catChildCounts = [$category => $children->count()];
        $nodes = collect([$cat])->merge($children);
        $this->syncNodeTypes($nodes, $catItemCounts, $catChildCounts);
        $items = $db->table('items')->where('category_id', $category)->orderBy('sequence')->orderBy('id')->get();

        return view('cms.categories.show', compact(
            'cat', 'children', 'items', 'path', 'languages', 'childItemCounts', 'grandChildCounts', 'allCategories', 'menuTargets', 'quranStats'
        ));
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules());
        $payload = $this->payload($data);
        $payload['sequence'] = 0; // insertCategory renumbers siblings

        $newId = CmsService::insertCategory($payload);
        CmsService::syncCategoryType($newId);
        if ($payload['parent_id']) {
            CmsService::syncCategoryType((int) $payload['parent_id']);
        }
        CmsService::log('created', 'categories', $newId, 'Added category "'.$payload['lang_name'].'"', $payload);

        $redirect = $request->filled('redirect_to')
            ? redirect()->to($request->input('redirect_to'))
            : ($payload['parent_id']
                ? redirect()->route('admin.cms.categories.show', $payload['parent_id'])
                : redirect()->route('admin.cms.categories.index', ['lang' => $payload['language_code']]));

        return $redirect->with('success', 'Category created successfully.');
    }

    public function update(Request $request, int $category)
    {
        $db = CmsService::db();
        $existing = $db->table('categories')->where('id', $category)->first();
        abort_if(! $existing, 404);

        $data = $request->validate($this->rules());
        $payload = $this->payload($data);
        $payload['sequence'] = $data['sequence'] ?? $existing->sequence;

        // Never allow a category to become its own parent or move under a descendant.
        if ($payload['parent_id'] === $category || in_array($payload['parent_id'], CmsService::descendants($category), true)) {
            $payload['parent_id'] = $existing->parent_id;
        }

        $oldParent = $existing->parent_id;
        $db->table('categories')->where('id', $category)->update($payload);

        CmsService::renumberCategories($oldParent);
        CmsService::renumberCategories($payload['parent_id']);
        CmsService::syncCategoryType($category);
        if ($oldParent) {
            CmsService::syncCategoryType((int) $oldParent);
        }
        if ($payload['parent_id']) {
            CmsService::syncCategoryType((int) $payload['parent_id']);
        }

        CmsService::log('updated', 'categories', $category, 'Updated category "'.$payload['lang_name'].'"', $payload);

        if ($request->expectsJson()) {
            return response()->json([
                'status' => true,
                'message' => 'Category updated successfully.',
                'category' => (array) $db->table('categories')->where('id', $category)->first(),
            ]);
        }

        return back()->with('success', 'Category updated successfully.');
    }

    public function destroy(int $category)
    {
        $db = CmsService::db();
        $existing = $db->table('categories')->where('id', $category)->first();
        abort_if(! $existing, 404);

        $descendants = CmsService::descendants($category);
        $ids = array_merge([$category], $descendants);

        $itemsDeleted = $db->table('items')->whereIn('category_id', $ids)->count();
        $db->table('items')->whereIn('category_id', $ids)->delete();
        $db->table('categories')->whereIn('id', $ids)->delete();
        CmsService::renumberCategories($existing->parent_id);
        if ($existing->parent_id) {
            CmsService::syncCategoryType((int) $existing->parent_id);
        }

        CmsService::log('deleted', 'categories', $category, 'Deleted category "'.$existing->lang_name.'" with '.count($descendants).' sub-category(ies) and '.$itemsDeleted.' item(s)', [
            'ids' => $ids,
        ]);

        if ($existing->parent_id) {
            return redirect()->route('admin.cms.categories.show', $existing->parent_id)
                ->with('success', 'Category deleted.');
        }

        return redirect()->route('admin.cms.categories.index', ['lang' => $existing->language_code])
            ->with('success', 'Category deleted.');
    }

    public function move(Request $request, int $category)
    {
        $data = $request->validate(['direction' => ['required', 'in:up,down']]);
        $cat = CmsService::db()->table('categories')->where('id', $category)->first();
        abort_if(! $cat, 404);

        CmsService::moveCategory($category, $data['direction']);
        CmsService::log('moved', 'categories', $category, 'Moved category "'.$cat->lang_name.'" '.$data['direction'], [
            'direction' => $data['direction'],
        ]);

        return back()->with('success', 'Category order updated.');
    }

    public function reorder(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer'],
        ]);

        // Only reorder siblings that share the same parent.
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

        return response()->json(['status' => true]);
    }
}
