<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Models\CmsHistory;
use App\Services\CmsService;
use App\Services\MajmuoService;
use Illuminate\Http\Request;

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
