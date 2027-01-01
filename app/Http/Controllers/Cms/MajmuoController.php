<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Models\CmsHistory;
use App\Services\CmsService;
use App\Services\MajmuoApi;
use App\Services\MajmuoService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class MajmuoController extends Controller
{
    public function __construct(private MajmuoService $majmuo) {}

    public function index()
    {
        $stats = $this->majmuo->stats();
        $history = CmsHistory::query()
            ->where('action', 'like', 'majmuo_%')
            ->latest('id')
            ->limit(10)
            ->get();

        return view('cms.majmuo.index', compact('stats', 'history'));
    }

    public function sync(Request $request)
    {
        $data = $request->validate([
            'full' => ['nullable', 'boolean'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $full = (bool) ($data['full'] ?? false);
        $dryRun = (bool) ($data['dry_run'] ?? false);

        try {
            $stats = $this->majmuo->sync($full, $dryRun);
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', 'Majmuo sync failed: '.$e->getMessage());
        }

        $prefix = $dryRun ? 'Dry run complete' : 'Majmuo sync complete';

        return redirect()->route('admin.cms.majmuo.index')
            ->with('success', $prefix.' ('.$stats['mode'].'): '.$stats['touched'].' touched, '.$stats['pending'].' pending change(s), '.$stats['new_duas'].' new dua(s), '.$stats['failures'].' failure(s).')
            ->with('majmuo_result', $stats);
    }

    public function syncEvents(Request $request)
    {
        $data = $request->validate(['dry_run' => ['nullable', 'boolean']]);
        $dryRun = (bool) ($data['dry_run'] ?? false);

        try {
            $stats = $this->majmuo->syncEvents($dryRun);
        } catch (\Throwable $e) {
            return back()->with('error', 'Majmuo events sync failed: '.$e->getMessage());
        }

        $aamal = $stats['aamal'] ?? [];

        return redirect()->route('admin.cms.majmuo.index')
            ->with('success', ($dryRun ? 'Events dry run complete' : 'Majmuo events synced').': '.$stats['fetched'].' event(s), '.$stats['months_failed'].' failed month(s), '.($aamal['rows'] ?? 0).' event-aamal link(s).')
            ->with('majmuo_result', $stats);
    }

    public function rebuildAamal()
    {
        try {
            $stats = $this->majmuo->buildEventsAamalList(false);
        } catch (\Throwable $e) {
            return back()->with('error', 'Rebuilding event-aamal list failed: '.$e->getMessage());
        }

        return redirect()->route('admin.cms.majmuo.events')
            ->with('success', 'Rebuilt events_aamal_list: '.$stats['rows'].' row(s) covering '.$stats['covered_events'].' of '.$stats['total_events'].' event(s).')
            ->with('majmuo_result', $stats);
    }

    public function map()
    {
        try {
            $stats = $this->majmuo->mapDuas();
        } catch (\Throwable $e) {
            return back()->with('error', 'Majmuo mapping failed: '.$e->getMessage());
        }

        return redirect()->route('admin.cms.majmuo.mappings')
            ->with('success', 'Auto-mapping complete: '.$stats['matched'].' matched, '.$stats['partial'].' partial, '.$stats['unmatched'].' unmatched, '.$stats['no_content'].' no content, '.$stats['preserved_manual'].' manual preserved.')
            ->with('majmuo_result', $stats);
    }

    public function mappings(Request $request)
    {
        $this->majmuo->ensureSchema();
        $db = CmsService::db();

        $status = trim((string) $request->query('status', ''));
        $search = trim((string) $request->query('search', ''));

        if (! in_array($status, MajmuoService::MAP_STATUSES, true)) {
            $status = '';
        }

        $rows = $db->table('majmuo_duas as d')
            ->leftJoin('majmuo_local_map as m', 'm.dua_id', '=', 'd.dua_id')
            ->select([
                'd.dua_id', 'd.cat_id', 'd.sr_no', 'd.dua_name', 'd.dua_name_guj',
                'd.dua_dates', 'd.dua_days', 'd.dua_status',
                'm.local_category_id', 'm.local_item_id', 'm.local_title', 'm.score',
                'm.matched_lines', 'm.matchable_lines', 'm.status as map_status',
            ])
            ->when($status !== '', fn ($q) => $q->where('m.status', $status))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where(function ($inner) use ($like) {
                    $inner->where('d.dua_name', 'like', $like)
                        ->orWhere('d.dua_name_guj', 'like', $like)
                        ->orWhere('m.local_title', 'like', $like);
                });
                if (ctype_digit($search)) {
                    $q->orWhere('d.dua_id', (int) $search);
                }
            })
            ->orderBy('d.dua_id')
            ->paginate(30)
            ->withQueryString();

        $categoryLabels = $this->categoryLabels();
        $mappedIds = $rows->pluck('local_category_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        $contentModes = $this->contentModes($mappedIds);
        $stats = $this->majmuo->stats();

        return view('cms.majmuo.mappings', compact('rows', 'status', 'search', 'categoryLabels', 'contentModes', 'stats'));
    }

    public function updateMapping(Request $request, int $dua)
    {
        $data = $request->validate([
            'category_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $categoryId = isset($data['category_id']) && $data['category_id'] !== null ? (int) $data['category_id'] : null;

        try {
            $result = $this->majmuo->mapDua($dua, $categoryId);
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $message = $result['local_category_id']
            ? 'Majmuo dua #'.$dua.' mapped to local category #'.$result['local_category_id'].'.'
            : 'Majmuo dua #'.$dua.' unmapped.';

        return back()->with('success', $message);
    }

    public function showDua(int $dua)
    {
        $this->majmuo->ensureSchema();
        $db = CmsService::db();

        $row = $db->table('majmuo_duas')->where('dua_id', $dua)->first();
        abort_if(! $row, 404);

        $map = $db->table('majmuo_local_map')->where('dua_id', $dua)->first();
        $lines = $db->table('majmuo_dualines')
            ->where('dua_id', $dua)
            ->orderBy('cont_lineno')
            ->orderBy('cont_id')
            ->get();

        $pending = $db->table('majmuo_pending_changes')
            ->where('dua_id', $dua)
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $categoryLabels = $this->categoryLabels();
        $contentMode = $map && $map->local_category_id
            ? $this->majmuo->categoryContentMode((int) $map->local_category_id)
            : null;

        return view('cms.majmuo.dua-show', compact('row', 'map', 'lines', 'pending', 'categoryLabels', 'contentMode'));
    }

    public function pending(Request $request)
    {
        $this->majmuo->ensureSchema();
        $db = CmsService::db();

        $type = trim((string) $request->query('type', ''));
        if (! in_array($type, MajmuoService::PENDING_TYPES, true)) {
            $type = '';
        }
        $search = trim((string) $request->query('search', ''));

        $pending = $db->table('majmuo_pending_changes as p')
            ->leftJoin('majmuo_duas as d', 'd.dua_id', '=', 'p.dua_id')
            ->select(['p.*', 'd.dua_name', 'd.dua_name_guj'])
            ->where('p.status', 'pending')
            ->when($type !== '', fn ($q) => $q->where('p.change_type', $type))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where(function ($inner) use ($like) {
                    $inner->where('d.dua_name', 'like', $like)
                        ->orWhere('d.dua_name_guj', 'like', $like)
                        ->orWhere('p.new_arabic', 'like', $like)
                        ->orWhere('p.new_translation', 'like', $like)
                        ->orWhere('p.old_arabic', 'like', $like)
                        ->orWhere('p.meta', 'like', $like);
                });
            })
            ->orderByRaw('CASE WHEN p.category_id IS NULL THEN 1 ELSE 0 END')
            ->orderBy('p.category_id')
            ->orderBy('p.id')
            ->paginate(30)
            ->withQueryString();

        $categoryLabels = $this->categoryLabels();
        $stats = $this->majmuo->stats();

        return view('cms.majmuo.pending', compact('pending', 'categoryLabels', 'stats', 'type', 'search'));
    }

    public function applyPending(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
            'placement_category_id' => ['nullable', 'integer', 'min:1'],
            'placement_overrides' => ['nullable', 'array'],
            'placement_overrides.*' => ['nullable', 'integer', 'min:1'],
        ]);

        $ids = array_map('intval', $data['ids']);
        $placement = isset($data['placement_category_id']) && $data['placement_category_id'] !== null ? (int) $data['placement_category_id'] : null;
        $overrides = [];
        foreach ($data['placement_overrides'] ?? [] as $pendingId => $categoryId) {
            if ($categoryId !== null && $categoryId !== '') {
                $overrides[(int) $pendingId] = (int) $categoryId;
            }
        }

        try {
            $result = $this->majmuo->applyPending($ids, $placement, $overrides);
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', 'Applying pending changes failed: '.$e->getMessage());
        }

        $message = 'Applied '.$result['applied'].' pending change(s).';
        if ($result['skipped'] > 0) {
            $message .= ' Skipped '.$result['skipped'].' new dua(s) because no placement category was selected.';
        }

        $redirect = back()->with('success', $message);
        if ($result['errors'] !== []) {
            $redirect->with('error', implode(' ', $result['errors']));
        }

        return $redirect;
    }

    public function rejectPending(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $count = $this->majmuo->rejectPending(array_map('intval', $data['ids']));

        return back()->with('success', 'Rejected '.$count.' pending change(s).');
    }

    /**
     * Friendly "Add to DNA app" page: new duas as cards with a folder-style
     * category browser modal for placement.
     */
    public function place(Request $request)
    {
        $this->majmuo->ensureSchema();
        $db = CmsService::db();

        $section = (string) $request->query('section', 'new');
        if (! in_array($section, ['new', 'in_app', 'all'], true)) {
            $section = 'new';
        }

        $baseQuery = fn () => $db->table('majmuo_pending_changes as p')
            ->leftJoin('majmuo_duas as d', 'd.dua_id', '=', 'p.dua_id')
            ->leftJoin('majmuo_place_audit as a', 'a.dua_id', '=', 'p.dua_id')
            ->where('p.status', 'pending')
            ->where('p.change_type', 'new_dua');

        $counts = [
            'all' => (clone $baseQuery())->count(),
            'in_app' => (clone $baseQuery())->where('a.in_app', 1)->count(),
        ];
        $counts['new'] = $counts['all'] - $counts['in_app'];

        $newDuas = $baseQuery()
            ->select(['p.id', 'p.dua_id', 'p.category_id', 'p.meta', 'p.created_at', 'd.dua_name', 'd.dua_name_guj', 'a.in_app', 'a.reason'])
            ->when($section === 'new', fn ($q) => $q->where(fn ($inner) => $inner->whereNull('a.in_app')->orWhere('a.in_app', 0)))
            ->when($section === 'in_app', fn ($q) => $q->where('a.in_app', 1))
            ->orderBy('p.id')
            ->paginate(20)
            ->withQueryString();

        $lineCounts = $this->activeLineCounts($newDuas->pluck('dua_id')->all());
        $categoryPaths = $this->majmuoCategoryPaths($newDuas->pluck('dua_id')->all());

        $pendingId = (int) $request->query('pending', 0);
        $selected = null;
        if ($pendingId > 0) {
            $selected = $db->table('majmuo_pending_changes as p')
                ->leftJoin('majmuo_duas as d', 'd.dua_id', '=', 'p.dua_id')
                ->select(['p.id', 'p.dua_id', 'p.category_id', 'p.meta', 'd.dua_name', 'd.dua_name_guj'])
                ->where('p.id', $pendingId)
                ->where('p.status', 'pending')
                ->where('p.change_type', 'new_dua')
                ->first();
        }

        $preview = $this->placePreviewData($request);

        $catInput = $request->query('cat');
        $catId = $catInput !== null ? (int) $catInput : -1;
        if ($catId === -1) {
            $suggested = $selected ? (int) ($selected->category_id ?: 0) : 0;
            $catId = $suggested > 0 ? $suggested : 0;
        }
        if ($catId > 0 && ! $db->table('categories')->where('id', $catId)->exists()) {
            $catId = 0;
        }

        $categories = $db->table('categories')
            ->orderBy('sequence')
            ->orderBy('id')
            ->get(['id', 'parent_id', 'lang_name', 'english_name']);

        [$folders, $breadcrumb, $categoryIndex] = $this->placeFolderData($categories, $catId);

        $stats = $this->majmuo->stats();

        return view('cms.majmuo.place', compact(
            'newDuas', 'lineCounts', 'categoryPaths', 'selected', 'catId', 'folders', 'breadcrumb', 'categoryIndex', 'stats', 'section', 'counts', 'preview'
        ));
    }

    public function placeConfirm(Request $request)
    {
        $this->majmuo->ensureSchema();
        $db = CmsService::db();

        $data = $request->validate([
            'pending_id' => ['required', 'integer', 'min:1'],
            'category_id' => ['required', 'integer', 'min:1'],
        ]);

        $pendingId = (int) $data['pending_id'];
        $categoryId = (int) $data['category_id'];

        if (! $db->table('categories')->where('id', $categoryId)->exists()) {
            return redirect()->route('admin.cms.majmuo.place')
                ->with('error', 'That category no longer exists. Please pick another folder.');
        }

        $pending = $db->table('majmuo_pending_changes')
            ->where('id', $pendingId)
            ->where('change_type', 'new_dua')
            ->first();

        if (! $pending || $pending->status !== 'pending') {
            return redirect()->route('admin.cms.majmuo.place')
                ->with('error', 'This item was already added or rejected.');
        }

        $lineCount = $this->activeLineCounts([$pending->dua_id])[(int) $pending->dua_id] ?? 0;
        if ($lineCount === 0) {
            return redirect()->route('admin.cms.majmuo.place')
                ->with('error', 'This dua has no content yet. Run Sync again later.');
        }

        try {
            $result = $this->majmuo->applyPending([$pendingId], null, [$pendingId => $categoryId]);
        } catch (\Throwable $e) {
            return redirect()->route('admin.cms.majmuo.place')
                ->with('error', 'Adding to the DNA app failed: '.$e->getMessage());
        }

        if ($result['applied'] > 0) {
            return redirect()->route('admin.cms.majmuo.place')
                ->with('success', 'Added to the DNA app. You can review and edit it under Categories.');
        }

        return redirect()->route('admin.cms.majmuo.place')
            ->with('error', $result['errors'] !== [] ? implode(' ', $result['errors']) : 'Nothing was added. Please try another folder.');
    }

    /**
     * Active content line counts per dua id, matching MajmuoService::lineIsActive
     * semantics (null or empty cont_status counts as active).
     *
     * @param  array<int, int|string|null>  $duaIds
     * @return array<int, int>
     */
    private function activeLineCounts(array $duaIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $duaIds))));
        if ($ids === []) {
            return [];
        }

        $lines = CmsService::db()->table('majmuo_dualines')
            ->whereIn('dua_id', $ids)
            ->get(['dua_id', 'cont_status']);

        $counts = [];
        foreach ($lines as $line) {
            $status = $line->cont_status;
            if ($status === null || $status === '' || (int) $status === 1) {
                $counts[(int) $line->dua_id] = ($counts[(int) $line->dua_id] ?? 0) + 1;
            }
        }

        return $counts;
    }

    public function placeFolder(Request $request)
    {
        $this->majmuo->ensureSchema();
        $db = CmsService::db();

        $data = $request->validate([
            'pending_id' => ['required', 'integer', 'min:1'],
            'parent_id' => ['nullable', 'integer', 'min:0'],
            'lang_name' => ['required', 'string', 'max:190'],
            'english_name' => ['nullable', 'string', 'max:190'],
        ]);

        $pending = $db->table('majmuo_pending_changes')
            ->where('id', (int) $data['pending_id'])
            ->where('change_type', 'new_dua')
            ->first();

        if (! $pending || $pending->status !== 'pending') {
            return redirect()->route('admin.cms.majmuo.place')
                ->with('error', 'This item was already added or rejected.');
        }

        $parentId = (int) ($data['parent_id'] ?? 0);
        $parent = $parentId > 0 ? $db->table('categories')->where('id', $parentId)->first() : null;
        if ($parentId > 0 && ! $parent) {
            return redirect()->route('admin.cms.majmuo.place', ['pending' => $pending->id])
                ->with('error', 'That folder no longer exists. Please pick another folder.');
        }

        $langName = trim($data['lang_name']);
        $englishName = trim((string) ($data['english_name'] ?? ''));
        $fallbackName = 'Dua #'.$pending->dua_id;

        $categoryId = CmsService::insertCategory([
            'parent_id' => $parentId > 0 ? $parentId : null,
            'sequence' => 0,
            'lang_name' => $langName !== '' ? $langName : $fallbackName,
            'english_name' => $englishName !== '' ? $englishName : ($langName !== '' ? $langName : $fallbackName),
            'audio_url' => null,
            'video_url' => null,
            'duas_url' => null,
            'local_audio_url' => null,
            'local_video_url' => null,
            'is_trans' => 0,
            'related1' => null,
            'related2' => null,
            'notify_hijri_date' => null,
            'label1' => null,
            'label2' => null,
            'is_last_level' => 0,
            'language_code' => $parent->language_code ?? 'gu',
            'content_source_id' => null,
        ]);

        CmsService::log(
            'majmuo_folder_created',
            'categories',
            $categoryId,
            'Created folder "'.($langName !== '' ? $langName : $fallbackName).'" for majmuo dua #'.$pending->dua_id.' placement',
            ['parent_id' => $parentId > 0 ? $parentId : null]
        );

        return redirect()->route('admin.cms.majmuo.place', ['pending' => $pending->id, 'cat' => $categoryId])
            ->with('success', 'New folder created. Tap "Place here" to add this dua inside it.');
    }

    public function catNav(Request $request)
    {
        $this->majmuo->ensureSchema();
        $db = CmsService::db();

        $ml = max(0, (int) $request->query('ml', 0));
        $lc = max(0, (int) $request->query('lc', 0));

        if ($db->table('majmuo_categories')->count() === 0) {
            try {
                $this->majmuo->syncMirrorCategories();
            } catch (\Throwable) {
                // The left pane shows an empty state when the mirror is unavailable.
            }
        }

        $mirror = $db->table('majmuo_categories')->get(['cat_id', 'cat_name', 'cat_name_en', 'cat_parent']);
        $mirrorById = $mirror->keyBy('cat_id');
        if ($ml > 0 && ! $mirrorById->has($ml)) {
            $ml = 0;
        }

        $childrenOf = [];
        foreach ($mirror as $row) {
            $childrenOf[(int) ($row->cat_parent ?? 0)][] = $row;
        }

        $subtreeCount = function (int $id, int $depth = 0) use (&$subtreeCount, $childrenOf): int {
            if ($depth > 20) {
                return 0;
            }
            $total = 0;
            foreach ($childrenOf[$id] ?? [] as $child) {
                $total += 1 + $subtreeCount((int) $child->cat_id, $depth + 1);
            }

            return $total;
        };

        $duaCounts = $db->table('majmuo_duas')
            ->selectRaw('cat_id, COUNT(*) as total')
            ->groupBy('cat_id')
            ->pluck('total', 'cat_id');

        $majmuoFolders = collect($childrenOf[$ml] ?? [])->map(function (object $row) use ($childrenOf, $duaCounts, $subtreeCount): object {
            $row->child_count = count($childrenOf[(int) $row->cat_id] ?? []);
            $row->subtree_count = $subtreeCount((int) $row->cat_id);
            $row->dua_count = (int) ($duaCounts[(int) $row->cat_id] ?? 0);

            return $row;
        })->sortBy([['cat_srno', 'asc'], ['cat_id', 'asc']])->values();

        $majmuoBreadcrumb = [];
        $current = $ml;
        $guard = 0;
        while ($current > 0 && $mirrorById->has($current) && $guard < 50) {
            array_unshift($majmuoBreadcrumb, $mirrorById[$current]);
            $current = (int) ($mirrorById[$current]->cat_parent ?? 0);
            $guard++;
        }

        $addedMajmuoIds = $db->table('majmuo_category_imports')
            ->whereNull('reverted_at')
            ->pluck('majmuo_cat_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($lc > 0 && ! $db->table('categories')->where('id', $lc)->exists()) {
            $lc = 0;
        }

        $categories = $db->table('categories')
            ->orderBy('sequence')
            ->orderBy('id')
            ->get(['id', 'parent_id', 'lang_name', 'english_name']);

        [$folders, $breadcrumb] = $this->placeFolderData($categories, $lc);

        $stats = $this->majmuo->stats();

        return view('cms.majmuo.catnav', compact(
            'ml', 'lc', 'majmuoFolders', 'majmuoBreadcrumb', 'addedMajmuoIds', 'folders', 'breadcrumb', 'stats'
        ));
    }

    public function catImport(Request $request)
    {
        $this->majmuo->ensureSchema();

        $data = $request->validate([
            'majmuo_cat_id' => ['required', 'integer', 'min:1'],
            'local_category_id' => ['required', 'integer', 'min:0'],
            'before_category_id' => ['nullable', 'integer', 'min:1'],
            'ml' => ['nullable', 'integer', 'min:0'],
        ]);

        $ml = max(0, (int) ($data['ml'] ?? 0));
        $beforeId = ! empty($data['before_category_id']) ? (int) $data['before_category_id'] : null;
        $user = $request->user();

        try {
            $result = $this->majmuo->importMajmuoCategory(
                (int) $data['majmuo_cat_id'],
                (int) $data['local_category_id'],
                $user ? (int) $user->id : null,
                $user->name ?? null,
                $beforeId
            );
        } catch (\Throwable $e) {
            return redirect()->route('admin.cms.majmuo.categories', ['ml' => $ml, 'lc' => (int) $data['local_category_id']])
                ->with('error', $e->getMessage());
        }

        return redirect()->route('admin.cms.majmuo.categories', ['ml' => $ml, 'lc' => (int) $result['root_category_id']])
            ->with('success', 'Folder added with '.$result['item_count'].' item(s). It is now inside the folder you chose.');
    }

    public function catMoves()
    {
        $this->majmuo->ensureSchema();
        $db = CmsService::db();

        $moves = $db->table('majmuo_category_imports')->orderByDesc('id')->paginate(20);

        $mirrorById = $db->table('majmuo_categories')->get()->keyBy('cat_id');
        $categoryNames = $db->table('categories')->pluck('lang_name', 'id');

        foreach ($moves as $move) {
            $path = [];
            $current = (int) $move->majmuo_cat_id;
            $guard = 0;
            while ($current > 0 && $mirrorById->has($current) && $guard < 50) {
                $row = $mirrorById[$current];
                array_unshift($path, $row->cat_name ?: ($row->cat_name_en ?: '#'.$current));
                $current = (int) ($row->cat_parent ?? 0);
                $guard++;
            }
            $move->majmuo_path = implode(' › ', $path) ?: ('Majmuo #'.$move->majmuo_cat_id);
            $move->local_name = $categoryNames[(int) $move->local_category_id] ?? null;
        }

        $stats = $this->majmuo->stats();

        return view('cms.majmuo.catmoves', compact('moves', 'stats'));
    }

    public function catRevert(Request $request)
    {
        $this->majmuo->ensureSchema();

        $data = $request->validate(['id' => ['required', 'integer', 'min:1']]);

        try {
            $result = $this->majmuo->revertMajmuoCategoryImport((int) $data['id']);
        } catch (\Throwable $e) {
            return redirect()->route('admin.cms.majmuo.categories.moves')->with('error', $e->getMessage());
        }

        return redirect()->route('admin.cms.majmuo.categories.moves')
            ->with('success', 'Move reverted. Removed '.$result['deleted'].' folder(s) that were added by it.');
    }

    /**
     * Save the drag-sorted order of folders shown in the right pane of the
     * category navigator. Only siblings of the displayed folder are touched.
     */
    public function catReorder(Request $request)
    {
        $data = $request->validate([
            'order' => ['required', 'array', 'min:1'],
            'order.*' => ['integer', 'min:1'],
            'lc' => ['nullable', 'integer', 'min:0'],
        ]);

        $db = CmsService::db();
        $lc = max(0, (int) ($data['lc'] ?? 0));

        foreach (array_values($data['order']) as $index => $id) {
            $query = $db->table('categories')->where('id', (int) $id);
            if ($lc > 0) {
                $query->where('parent_id', $lc);
            } else {
                $query->whereNull('parent_id');
            }
            $query->update(['sequence' => $index + 1]);
        }

        CmsService::log(
            'category_reorder',
            'categories',
            $lc > 0 ? $lc : null,
            'Reordered folders inside '.($lc > 0 ? 'category #'.$lc : 'the app root').' ('.count($data['order']).' folder(s))'
        );

        return redirect()->route('admin.cms.majmuo.categories', ['lc' => $lc])
            ->with('success', 'Folder order saved.');
    }

    /**
     * Upstream majmuo category paths (root -> category) per dua id, from
     * the majmuo_categories mirror. Mirrors categories lazily when empty.
     *
     * @param  array<int, int|string|null>  $duaIds
     * @return array<int, array<int, object>>
     */
    private function majmuoCategoryPaths(array $duaIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $duaIds))));
        if ($ids === []) {
            return [];
        }

        $db = CmsService::db();
        $catIds = $db->table('majmuo_duas')->whereIn('dua_id', $ids)->pluck('cat_id', 'dua_id');
        if ($catIds->isEmpty() || ! $catIds->contains(fn ($value) => (int) $value > 0)) {
            return [];
        }

        $mirror = $db->table('majmuo_categories')->get(['cat_id', 'cat_name', 'cat_name_en', 'cat_parent']);
        if ($mirror->isEmpty()) {
            try {
                $this->majmuo->syncMirrorCategories();
            } catch (\Throwable) {
                // Cards simply show no category path when the mirror is unavailable.
            }
            $mirror = $db->table('majmuo_categories')->get(['cat_id', 'cat_name', 'cat_name_en', 'cat_parent']);
        }

        if ($mirror->isEmpty()) {
            return [];
        }

        $byId = $mirror->keyBy('cat_id');
        $paths = [];

        foreach ($catIds as $duaId => $catId) {
            $current = (int) $catId;
            $path = [];
            $guard = 0;
            while ($current > 0 && isset($byId[$current]) && $guard < 50) {
                array_unshift($path, $byId[$current]);
                $current = (int) $byId[$current]->cat_parent;
                $guard++;
            }
            if ($path !== []) {
                $paths[(int) $duaId] = $path;
            }
        }

        return $paths;
    }

    /**
     * Preview payload for the modal: mirror meta, the upstream majmuo
     * category path, local mapping, duplicate-audit info, and content lines.
     *
     * @return array<string, mixed>|null
     */
    private function placePreviewData(Request $request): ?array
    {
        $previewId = (int) $request->query('preview', 0);
        if ($previewId < 1) {
            return null;
        }

        $db = CmsService::db();

        $pending = $db->table('majmuo_pending_changes')
            ->where('id', $previewId)
            ->where('status', 'pending')
            ->where('change_type', 'new_dua')
            ->first();

        if (! $pending) {
            return null;
        }

        $dua = $db->table('majmuo_duas')->where('dua_id', $pending->dua_id)->first();

        $lines = $db->table('majmuo_dualines')
            ->where('dua_id', $pending->dua_id)
            ->orderBy('cont_lineno')
            ->orderBy('cont_id')
            ->get();

        $map = $db->table('majmuo_local_map')->where('dua_id', $pending->dua_id)->first();
        $audit = $db->table('majmuo_place_audit')->where('dua_id', $pending->dua_id)->first();

        $audioFiles = [];
        if (! empty($dua->dua_audio)) {
            $decoded = json_decode((string) $dua->dua_audio, true);
            if (is_array($decoded)) {
                foreach ($decoded as $label => $file) {
                    if (is_string($file) && $file !== '') {
                        $audioFiles[] = [
                            'label' => $label === 'ar' ? 'Recitation' : ($label === 'tr' ? 'Translation' : (string) $label),
                            'url' => MajmuoApi::AUDIO_BASE_URL.$file,
                        ];
                    }
                }
            }
        }

        $categoryPath = [];
        $majmuoCatId = (int) ($dua->cat_id ?? 0);
        if ($majmuoCatId > 0 && $db->table('majmuo_categories')->count() === 0) {
            try {
                $this->majmuo->syncMirrorCategories();
            } catch (\Throwable) {
                // Preview still works without upstream category meta.
            }
        }
        if ($majmuoCatId > 0) {
            $categoryPath = $this->majmuo->mirrorCategoryPath($majmuoCatId);
        }

        return [
            'pending_id' => (int) $pending->id,
            'dua' => $dua,
            'lines' => $lines,
            'map' => $map,
            'audit' => $audit,
            'audio_files' => $audioFiles,
            'category_path' => $categoryPath,
            'majmuo_cat_id' => $majmuoCatId,
        ];
    }

    /**
     * Folder data for the placement browser: children of the current folder
     * with counts, the breadcrumb path, and a flat searchable category index.
     *
     * @param  Collection<int, object>  $categories
     * @return array{0: Collection<int, object>, 1: array<int, object>, 2: array<int, array<int, string|int>>}
     */
    private function placeFolderData($categories, int $catId): array
    {
        $byId = [];
        $childrenOf = [];
        foreach ($categories as $category) {
            $id = (int) $category->id;
            $byId[$id] = $category;
            $childrenOf[(int) ($category->parent_id ?? 0)][] = $id;
        }

        $label = function (object $category): string {
            $name = trim((string) ($category->lang_name ?? ''));
            if ($name === '') {
                $name = trim((string) ($category->english_name ?? ''));
            }

            return $name !== '' ? $name : 'Category #'.$category->id;
        };

        $breadcrumb = [];
        $currentId = $catId;
        $guard = 0;
        while ($currentId > 0 && isset($byId[$currentId]) && $guard < 100) {
            array_unshift($breadcrumb, $byId[$currentId]);
            $currentId = (int) ($byId[$currentId]->parent_id ?? 0);
            $guard++;
        }

        $childIds = $childrenOf[$catId] ?? [];
        $childCategoryCounts = [];
        if ($childIds !== []) {
            $rows = CmsService::db()->table('categories')
                ->whereIn('parent_id', $childIds)
                ->selectRaw('parent_id, COUNT(*) as total')
                ->groupBy('parent_id')
                ->pluck('total', 'parent_id');
            foreach ($rows as $parentId => $total) {
                $childCategoryCounts[(int) $parentId] = (int) $total;
            }
        }

        $itemCounts = [];
        $scopeIds = array_merge($childIds, $catId > 0 ? [$catId] : []);
        if ($scopeIds !== []) {
            $rows = CmsService::db()->table('items')
                ->whereIn('category_id', $scopeIds)
                ->selectRaw('category_id, COUNT(*) as total')
                ->groupBy('category_id')
                ->pluck('total', 'category_id');
            foreach ($rows as $categoryId => $total) {
                $itemCounts[(int) $categoryId] = (int) $total;
            }
        }

        $folders = collect($childIds)->map(function (int $id) use ($byId, $childCategoryCounts, $itemCounts): object {
            $category = $byId[$id];
            $category->child_count = $childCategoryCounts[$id] ?? 0;
            $category->item_count = $itemCounts[$id] ?? 0;

            return $category;
        });

        $categoryIndex = [];
        $walk = function (int $id, string $prefix) use (&$walk, &$categoryIndex, $childrenOf, $byId, $label): void {
            if (! isset($byId[$id]) || isset($categoryIndex[$id])) {
                return;
            }
            $category = $byId[$id];
            $name = $label($category);
            $english = trim((string) ($category->english_name ?? ''));
            $searchName = $english !== '' && $english !== $name ? $name.' · '.$english : $name;
            $path = ($prefix !== '' ? $prefix.' › ' : '').$searchName;
            $categoryIndex[$id] = ['id' => $id, 'label' => $path];

            foreach ($childrenOf[$id] ?? [] as $childId) {
                $walk($childId, $path);
            }
        };
        foreach ($childrenOf[0] ?? [] as $rootId) {
            $walk($rootId, '');
        }

        return [$folders, $breadcrumb, array_values($categoryIndex)];
    }

    public function events(Request $request)
    {
        $this->majmuo->ensureSchema();
        $db = CmsService::db();

        $month = (int) $request->query('month', 0);
        if ($month < 1 || $month > 12) {
            $month = 0;
        }
        $search = trim((string) $request->query('search', ''));

        $events = $db->table('majmuo_events')
            ->when($month > 0, fn ($q) => $q->where('ev_month', $month))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where(function ($inner) use ($like) {
                    $inner->where('ev_title', 'like', $like)
                        ->orWhere('ev_desc', 'like', $like)
                        ->orWhere('ev_type', 'like', $like);
                });
            })
            ->orderBy('ev_month')
            ->orderBy('ev_day')
            ->orderBy('ev_id')
            ->paginate(25)
            ->withQueryString();

        $aamals = $db->table('events_aamal_list as eal')
            ->leftJoin('majmuo_events as e', 'e.ev_id', '=', 'eal.ev_id')
            ->leftJoin('majmuo_duas as d', 'd.dua_id', '=', 'eal.dua_id')
            ->select([
                'eal.*', 'e.ev_title', 'e.ev_type',
                'd.dua_name', 'd.dua_name_guj',
            ])
            ->when($month > 0, fn ($q) => $q->where('eal.event_month', $month))
            ->orderBy('eal.event_month')
            ->orderBy('eal.event_day')
            ->orderBy('eal.ev_id')
            ->orderBy('eal.priority')
            ->orderBy('eal.lineno')
            ->paginate(25, ['*'], 'aamal_page')
            ->withQueryString();

        $stats = $this->majmuo->stats();
        $categoryLabels = $this->categoryLabels();

        return view('cms.majmuo.events', compact('events', 'aamals', 'stats', 'month', 'search', 'categoryLabels'));
    }

    public function today(Request $request)
    {
        $this->majmuo->ensureSchema();
        $db = CmsService::db();

        $tz = 'Asia/Kolkata';
        $dateInput = trim((string) $request->query('date', ''));
        try {
            $date = $dateInput !== '' ? new \DateTime($dateInput, new \DateTimeZone($tz)) : new \DateTime('now', new \DateTimeZone($tz));
        } catch (\Throwable $e) {
            $date = new \DateTime('now', new \DateTimeZone($tz));
        }
        $gregorianDate = $date->format('Y-m-d');
        $weekday = $date->format('l');

        $fmt = new \IntlDateFormatter(
            'en_US@calendar=islamic-civil',
            \IntlDateFormatter::FULL,
            \IntlDateFormatter::NONE,
            $tz,
            \IntlDateFormatter::TRADITIONAL,
            'd-M-yyyy'
        );
        $hijriParts = $fmt->format($date);
        // format d-M-yyyy => day-month-year
        $hijriDay = 0;
        $hijriMonth = 0;
        $hijriYear = 0;
        if (is_string($hijriParts) && preg_match('/^(\d+)-(\d+)-(\d+)$/', $hijriParts, $m)) {
            $hijriDay = (int) $m[1];
            $hijriMonth = (int) $m[2];
            $hijriYear = (int) $m[3];
        }

        $dateKeyDay = $hijriDay.'-'.$hijriMonth;
        $dateKeyMonth = '0-'.$hijriMonth;

        $rows = $db->table('events_aamal_list as eal')
            ->leftJoin('majmuo_events as e', 'e.ev_id', '=', 'eal.ev_id')
            ->leftJoin('majmuo_duas as d', 'd.dua_id', '=', 'eal.dua_id')
            ->select([
                'eal.*', 'e.ev_title', 'e.ev_type', 'e.ev_desc',
                'd.dua_name', 'd.dua_name_guj', 'd.dua_days', 'd.dua_dates',
            ])
            ->where(function ($q) use ($dateKeyDay, $dateKeyMonth, $weekday) {
                $q->where(function ($q2) use ($dateKeyDay) {
                    $q2->where('eal.scope', 'day')->where('eal.date_key', $dateKeyDay);
                })->orWhere(function ($q2) use ($dateKeyMonth) {
                    $q2->where('eal.scope', 'month')->where('eal.date_key', $dateKeyMonth);
                })->orWhere(function ($q2) {
                    $q2->where('eal.scope', 'global')->where('eal.date_key', '0-0');
                })->orWhere(function ($q2) use ($weekday) {
                    $q2->where('eal.scope', 'weekday')->where('eal.date_key', $weekday);
                });
            })
            ->orderByRaw("CASE eal.scope WHEN 'day' THEN 1 WHEN 'month' THEN 2 WHEN 'global' THEN 3 WHEN 'weekday' THEN 4 ELSE 5 END")
            ->orderBy('eal.ev_id')
            ->orderBy('eal.priority')
            ->orderBy('eal.lineno')
            ->get();

        $categoryLabels = $this->categoryLabels();
        $hijriMonthName = CmsService::HIJRI_MONTHS[$hijriMonth] ?? ('Month '.$hijriMonth);

        return view('cms.majmuo.today', compact(
            'rows', 'categoryLabels', 'gregorianDate', 'weekday',
            'hijriDay', 'hijriMonth', 'hijriYear', 'hijriMonthName', 'dateKeyDay'
        ));
    }

    public function history(Request $request)
    {
        $this->majmuo->ensureSchema();
        $db = CmsService::db();

        $status = trim((string) $request->query('status', 'all'));
        if (! in_array($status, ['all', 'pending', 'applied', 'rejected'], true)) {
            $status = 'all';
        }
        $type = trim((string) $request->query('type', ''));
        if (! in_array($type, MajmuoService::PENDING_TYPES, true)) {
            $type = '';
        }

        $changes = $db->table('majmuo_pending_changes as p')
            ->leftJoin('majmuo_duas as d', 'd.dua_id', '=', 'p.dua_id')
            ->select(['p.*', 'd.dua_name', 'd.dua_name_guj'])
            ->when($status !== 'all', fn ($q) => $q->where('p.status', $status))
            ->when($type !== '', fn ($q) => $q->where('p.change_type', $type))
            ->orderByDesc('p.id')
            ->paginate(30)
            ->withQueryString();

        $activity = CmsHistory::query()
            ->where('action', 'like', 'majmuo_%')
            ->latest('id')
            ->limit(30)
            ->get();

        $stats = $this->majmuo->stats();
        $categoryLabels = $this->categoryLabels();

        return view('cms.majmuo.history', compact('changes', 'activity', 'stats', 'status', 'type', 'categoryLabels'));
    }

    /**
     * Category id => full path label, ordered like the category tree.
     *
     * @return array<int, string>
     */
    private function categoryLabels(): array
    {
        $categories = CmsService::db()->table('categories')
            ->orderBy('sequence')
            ->orderBy('id')
            ->get(['id', 'parent_id', 'lang_name', 'english_name']);

        $byId = [];
        $children = [];
        foreach ($categories as $category) {
            $id = (int) $category->id;
            $byId[$id] = $category;
            $parent = (int) ($category->parent_id ?? 0);
            $children[$parent][] = $id;
        }

        $labels = [];
        $walk = function (int $id, string $prefix) use (&$walk, &$labels, $children, $byId): void {
            if (! isset($byId[$id]) || isset($labels[$id])) {
                return;
            }
            $category = $byId[$id];
            $name = trim((string) (($category->english_name ?? '') !== '' ? $category->english_name : ($category->lang_name ?? '')));
            if ($name === '') {
                $name = 'Category';
            }
            $label = ($prefix !== '' ? $prefix.' › ' : '').$name.' (#'.$id.')';
            $labels[$id] = $label;

            foreach ($children[$id] ?? [] as $childId) {
                $walk($childId, $label);
            }
        };

        foreach ($children[0] ?? [] as $rootId) {
            $walk($rootId, '');
        }

        foreach ($categories as $category) {
            $id = (int) $category->id;
            if (! isset($labels[$id])) {
                $name = trim((string) (($category->english_name ?? '') !== '' ? $category->english_name : ($category->lang_name ?? '')));
                $labels[$id] = ($name !== '' ? $name : 'Category').' (#'.$id.')';
            }
        }

        return $labels;
    }

    /**
     * @param  array<int, int>  $categoryIds
     * @return array<int, string>
     */
    private function contentModes(array $categoryIds): array
    {
        if ($categoryIds === []) {
            return [];
        }

        $db = CmsService::db();
        $counts = $db->table('items')
            ->whereIn('category_id', $categoryIds)
            ->selectRaw('category_id, COUNT(*) as total, SUM(CASE WHEN is_line_by_line = 1 OR majmuo_cont_id IS NOT NULL THEN 1 ELSE 0 END) as line_rows')
            ->groupBy('category_id')
            ->get()
            ->keyBy('category_id');

        $modes = [];
        foreach ($categoryIds as $id) {
            $row = $counts->get($id);
            if (! $row) {
                $modes[$id] = 'empty';
            } else {
                $modes[$id] = (int) $row->line_rows > 0 ? 'line' : 'blob';
            }
        }

        return $modes;
    }
}
