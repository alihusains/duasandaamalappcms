<?php

namespace App\Mcp\Tools;

use App\Models\CmsHistory;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('cms_history')]
#[Description('Read the CMS audit history of admin and agent actions (creates, updates, deletes, moves, exports). Optional filters: filter_action (for example created, updated, deleted, moved, reordered, exported), filter_table (for example categories, items, events, languages, quran_translations), limit (default 50, max 500).')]
class CmsHistoryTool extends Tool
{
    public function handle(Request $request): Response|ResponseFactory
    {
        $data = $request->validate([
            'filter_action' => ['nullable', 'string', 'max:50'],
            'filter_table' => ['nullable', 'string', 'max:100'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $limit = (int) ($data['limit'] ?? 50);

        $entries = CmsHistory::query()
            ->when(! empty($data['filter_action']), fn ($q) => $q->where('action', $data['filter_action']))
            ->when(! empty($data['filter_table']), fn ($q) => $q->where('table_name', $data['filter_table']))
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn ($h) => [
                'id' => $h->id,
                'user_id' => $h->user_id,
                'user_name' => $h->user_name,
                'action' => $h->action,
                'table_name' => $h->table_name,
                'record_id' => $h->record_id,
                'summary' => $h->summary,
                'details' => $h->details,
                'created_at' => (string) $h->created_at,
            ])->all();

        return Response::structured(['history' => $entries, 'count' => count($entries)]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'filter_action' => $schema->string()->description('Filter by action, for example created, updated, deleted, moved, reordered, exported.'),
            'filter_table' => $schema->string()->description('Filter by table, for example categories, items, events, languages, quran_translations.'),
            'limit' => $schema->integer()->description('Max rows, default 50, max 500.'),
        ];
    }
}
