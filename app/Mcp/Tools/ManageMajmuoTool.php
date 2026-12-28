<?php

namespace App\Mcp\Tools;

use App\Models\CmsHistory;
use App\Services\CmsService;
use App\Services\MajmuoService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('manage_majmuo')]
#[Description('Manage Majmuo sync mirror, mapping and pending review queue. Actions: status, sync (full, dry_run), sync_events (dry_run), rebuild_aamal (dry_run), auto_map, map (dua_id, category_id or null to unmap), list_mappings (status, search, limit), list_pending (type, search, limit), apply_pending (ids, placement_category_id, placement_overrides), reject_pending (ids), list_events (month, search, limit), history (status, type, limit). Sync never edits approved local content; pending changes must be applied or rejected explicitly.')]
class ManageMajmuoTool extends Tool
{
    public function handle(Request $request): Response|ResponseFactory
    {
        $action = (string) $request->get('action', 'status');

        try {
            return match ($action) {
                'status' => $this->status(),
                'sync' => $this->sync($request),
                'sync_events' => $this->syncEvents($request),
                'rebuild_aamal' => $this->rebuildAamal($request),
                'auto_map' => $this->autoMap(),
                'map' => $this->map($request),
                'list_mappings' => $this->listMappings($request),
                'list_pending' => $this->listPending($request),
                'apply_pending' => $this->applyPending($request),
                'reject_pending' => $this->rejectPending($request),
                'list_events' => $this->listEvents($request),
                'history' => $this->history($request),
                default => Response::error('Unknown action. Use: status, sync, sync_events, rebuild_aamal, auto_map, map, list_mappings, list_pending, apply_pending, reject_pending, list_events, history.'),
            };
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            return Response::error($e->getMessage());
        }
    }

    private function status(): ResponseFactory
    {
        $majmuo = new MajmuoService;

        return Response::structured($majmuo->stats());
    }

    private function sync(Request $request): ResponseFactory
    {
        $data = $request->validate([
            'full' => ['nullable', 'boolean'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $majmuo = new MajmuoService;
        $stats = $majmuo->sync((bool) ($data['full'] ?? false), (bool) ($data['dry_run'] ?? false));

        return Response::structured(['message' => 'Majmuo mirror sync finished. Review pending changes before applying.', 'result' => $stats]);
    }

    private function syncEvents(Request $request): ResponseFactory
    {
        $data = $request->validate(['dry_run' => ['nullable', 'boolean']]);
        $stats = (new MajmuoService)->syncEvents((bool) ($data['dry_run'] ?? false));

        return Response::structured(['message' => 'Majmuo events sync finished.', 'result' => $stats]);
    }

    private function rebuildAamal(Request $request): ResponseFactory
    {
        $data = $request->validate(['dry_run' => ['nullable', 'boolean']]);
        $stats = (new MajmuoService)->buildEventsAamalList((bool) ($data['dry_run'] ?? false));

        return Response::structured(['message' => 'events_aamal_list rebuild finished.', 'result' => $stats]);
    }

    private function autoMap(): ResponseFactory
    {
        $stats = (new MajmuoService)->mapDuas();

        return Response::structured(['message' => 'Auto-mapping finished. Manual mappings were preserved.', 'result' => $stats]);
    }

    private function map(Request $request): ResponseFactory
    {
        $data = $request->validate([
            'dua_id' => ['required', 'integer', 'min:1'],
            'category_id' => ['nullable', 'integer', 'min:1'],
        ]);

        if (! array_key_exists('category_id', $data)) {
            return Response::error('category_id is required for map (pass null to unmap).');
        }

        $categoryId = $data['category_id'] !== null ? (int) $data['category_id'] : null;
        $result = (new MajmuoService)->mapDua((int) $data['dua_id'], $categoryId);

        return Response::structured([
            'message' => $categoryId !== null ? 'Majmuo dua mapped to local category.' : 'Majmuo dua unmapped.',
            'mapping' => $result,
        ]);
    }

    private function listMappings(Request $request): ResponseFactory
    {
        $data = $request->validate([
            'status' => ['nullable', 'string', 'in:'.implode(',', MajmuoService::MAP_STATUSES)],
            'search' => ['nullable', 'string', 'max:255'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $majmuo = new MajmuoService;
        $majmuo->ensureSchema();

        $search = trim((string) ($data['search'] ?? ''));
        $limit = (int) ($data['limit'] ?? 100);

        $rows = CmsService::db()->table('majmuo_duas as d')
            ->leftJoin('majmuo_local_map as m', 'm.dua_id', '=', 'd.dua_id')
            ->select([
                'd.dua_id', 'd.cat_id', 'd.sr_no', 'd.dua_name', 'd.dua_name_guj', 'd.dua_dates', 'd.dua_status',
                'm.local_category_id', 'm.local_item_id', 'm.local_title', 'm.score', 'm.matched_lines', 'm.matchable_lines', 'm.status as map_status',
            ])
            ->when(! empty($data['status']), fn ($q) => $q->where('m.status', $data['status']))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where(function ($inner) use ($like, $search) {
                    $inner->where('d.dua_name', 'like', $like)
                        ->orWhere('d.dua_name_guj', 'like', $like)
                        ->orWhere('m.local_title', 'like', $like);
                    if (ctype_digit($search)) {
                        $inner->orWhere('d.dua_id', (int) $search);
                    }
                });
            })
            ->orderBy('d.dua_id')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();

        return Response::structured(['mappings' => $rows, 'count' => count($rows)]);
    }

    private function listPending(Request $request): ResponseFactory
    {
        $data = $request->validate([
            'type' => ['nullable', 'string', 'in:'.implode(',', MajmuoService::PENDING_TYPES)],
            'search' => ['nullable', 'string', 'max:255'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $majmuo = new MajmuoService;
        $majmuo->ensureSchema();

        $search = trim((string) ($data['search'] ?? ''));
        $limit = (int) ($data['limit'] ?? 100);

        $rows = CmsService::db()->table('majmuo_pending_changes as p')
            ->leftJoin('majmuo_duas as d', 'd.dua_id', '=', 'p.dua_id')
            ->select(['p.*', 'd.dua_name', 'd.dua_name_guj'])
            ->where('p.status', 'pending')
            ->when(! empty($data['type']), fn ($q) => $q->where('p.change_type', $data['type']))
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
            ->orderBy('p.id')
            ->limit($limit)
            ->get()
            ->map(function ($change) {
                $row = (array) $change;
                $row['meta'] = json_decode((string) ($change->meta ?? '{}'), true) ?: [];

                return $row;
            })
            ->all();

        return Response::structured([
            'pending' => $rows,
            'count' => count($rows),
            'pending_total' => $majmuo->stats()['pending_total'],
        ]);
    }

    private function applyPending(Request $request): ResponseFactory
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
            'placement_category_id' => ['nullable', 'integer', 'min:1'],
            'placement_overrides' => ['nullable', 'array'],
            'placement_overrides.*' => ['nullable', 'integer', 'min:1'],
        ]);

        $overrides = [];
        foreach ($data['placement_overrides'] ?? [] as $pendingId => $categoryId) {
            if ($categoryId !== null && $categoryId !== '') {
                $overrides[(int) $pendingId] = (int) $categoryId;
            }
        }

        $placement = isset($data['placement_category_id']) ? (int) $data['placement_category_id'] : null;
        $result = (new MajmuoService)->applyPending(
            array_map('intval', $data['ids']),
            $placement,
            $overrides
        );

        return Response::structured([
            'message' => 'Applied '.$result['applied'].' pending change(s)'.($result['skipped'] ? ', skipped '.$result['skipped'].' new dua(s)' : '').'.',
            'result' => $result,
        ]);
    }

    private function rejectPending(Request $request): ResponseFactory
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $count = (new MajmuoService)->rejectPending(array_map('intval', $data['ids']));

        return Response::structured(['message' => 'Rejected '.$count.' pending change(s).', 'rejected' => $count]);
    }

    private function listEvents(Request $request): ResponseFactory
    {
        $data = $request->validate([
            'month' => ['nullable', 'integer', 'min:1', 'max:12'],
            'search' => ['nullable', 'string', 'max:255'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $majmuo = new MajmuoService;
        $majmuo->ensureSchema();

        $search = trim((string) ($data['search'] ?? ''));
        $limit = (int) ($data['limit'] ?? 100);

        $events = CmsService::db()->table('majmuo_events')
            ->when(! empty($data['month']), fn ($q) => $q->where('ev_month', (int) $data['month']))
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
            ->limit($limit)
            ->get()
            ->map(fn ($event) => (array) $event)
            ->all();

        return Response::structured(['events' => $events, 'count' => count($events)]);
    }

    private function history(Request $request): ResponseFactory
    {
        $data = $request->validate([
            'status' => ['nullable', 'string', 'in:pending,applied,rejected'],
            'type' => ['nullable', 'string', 'in:'.implode(',', MajmuoService::PENDING_TYPES)],
            'limit' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $majmuo = new MajmuoService;
        $majmuo->ensureSchema();

        $limit = (int) ($data['limit'] ?? 100);

        $changes = CmsService::db()->table('majmuo_pending_changes')
            ->when(! empty($data['status']), fn ($q) => $q->where('status', $data['status']))
            ->when(! empty($data['type']), fn ($q) => $q->where('change_type', $data['type']))
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn ($change) => (array) $change)
            ->all();

        $activity = CmsHistory::query()
            ->where('action', 'like', 'majmuo_%')
            ->latest('id')
            ->limit(min($limit, 50))
            ->get()
            ->map(fn ($entry) => [
                'id' => $entry->id,
                'user_name' => $entry->user_name,
                'action' => $entry->action,
                'summary' => $entry->summary,
                'details' => $entry->details,
                'created_at' => (string) $entry->created_at,
            ])
            ->all();

        return Response::structured(['changes' => $changes, 'activity' => $activity]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()->enum([
                'status', 'sync', 'sync_events', 'rebuild_aamal', 'auto_map', 'map',
                'list_mappings', 'list_pending', 'apply_pending', 'reject_pending', 'list_events', 'history',
            ])->description('Action to run.')->required(),
            'full' => $schema->boolean()->description('sync: scan all mirror duas instead of only meta-changed ones.'),
            'dry_run' => $schema->boolean()->description('sync, sync_events, rebuild_aamal: report only, no writes.'),
            'dua_id' => $schema->integer()->description('map: Majmuo dua id from the mirror.'),
            'category_id' => $schema->integer()->description('map: local category id, or null to unmap.'),
            'status' => $schema->string()->enum([...MajmuoService::MAP_STATUSES, 'pending', 'applied', 'rejected'])->description('list_mappings status filter, or history status filter (pending, applied, rejected).'),
            'type' => $schema->string()->enum(MajmuoService::PENDING_TYPES)->description('list_pending or history change type filter.'),
            'search' => $schema->string()->description('list_mappings, list_pending or list_events search text.'),
            'month' => $schema->integer()->description('list_events Hijri month (1-12).'),
            'limit' => $schema->integer()->description('Max rows to return (default 100, max 500).'),
            'ids' => $schema->array()->items($schema->integer())->description('apply_pending or reject_pending: pending change ids.'),
            'placement_category_id' => $schema->integer()->description('apply_pending: parent category for new_dua rows.'),
            'placement_overrides' => $schema->object()->description('apply_pending: map of pending row id => parent category id for new_dua rows.'),
        ];
    }
}
