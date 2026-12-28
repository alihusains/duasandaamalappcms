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

#[Name('manage_events')]
#[Description('Manage CMS events. Actions: list (language_code, search, limit), create (event_group_id, language_code + optional fields), update (event_id + fields to change), delete (event_id).')]
class ManageEventsTool extends Tool
{
    private const FIELDS = [
        'event_group_id', 'hijri_date', 'date_long', 'color', 'event_type',
        'deeplink_id', 'deeplink_id_text', 'link_type', 'sequence',
        'language_code', 'title', 'description', 'is_visible',
    ];

    public function handle(Request $request): Response|ResponseFactory
    {
        $action = (string) $request->get('action', 'list');

        return match ($action) {
            'list' => $this->listEvents($request),
            'create' => $this->createEvent($request),
            'update' => $this->updateEvent($request),
            'delete' => $this->deleteEvent($request),
            default => Response::error('Unknown action. Use: list, create, update, delete.'),
        };
    }

    private function listEvents(Request $request): ResponseFactory
    {
        $data = $request->validate([
            'language_code' => ['nullable', 'string', 'max:10'],
            'search' => ['nullable', 'string', 'max:255'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $lang = trim((string) ($data['language_code'] ?? ''));
        $search = trim((string) ($data['search'] ?? ''));
        $limit = (int) ($data['limit'] ?? 50);

        $events = CmsService::db()->table('events')
            ->when($lang !== '', fn ($q) => $q->where('language_code', $lang))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where(function ($inner) use ($like) {
                    $inner->where('title', 'like', $like)
                        ->orWhere('description', 'like', $like)
                        ->orWhere('hijri_date', 'like', $like);
                });
            })
            ->orderBy('event_group_id')
            ->orderBy('sequence')
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->map(function ($e) {
                $row = (array) $e;
                $row['islamic_date'] = CmsService::hijriDateLabel($e->hijri_date, (string) ($e->language_code ?? 'en'));

                return $row;
            })
            ->all();

        return Response::structured(['events' => $events, 'count' => count($events)]);
    }

    private function createEvent(Request $request): Response|ResponseFactory
    {
        $data = $request->validate($this->rules(true));
        $payload = $this->payload($data);

        if ($payload['sequence'] === null) {
            $payload['sequence'] = (int) CmsService::db()->table('events')->max('sequence') + 1;
        }

        $newId = CmsService::db()->table('events')->insertGetId($payload);
        CmsService::log('created', 'events', $newId, 'Added event "'.($payload['title'] ?? '').'"', $payload);

        return Response::structured([
            'message' => 'Event created.',
            'event' => (array) CmsService::db()->table('events')->where('id', $newId)->first(),
        ]);
    }

    private function updateEvent(Request $request): Response|ResponseFactory
    {
        $data = $request->validate(array_merge([
            'event_id' => ['required', 'integer'],
        ], $this->rules(false)));

        $db = CmsService::db();
        $existing = $db->table('events')->where('id', $data['event_id'])->first();
        if (! $existing) {
            return Response::error('Event not found.');
        }

        $merged = (array) $existing;
        foreach (self::FIELDS as $field) {
            if (array_key_exists($field, $data)) {
                $merged[$field] = $data[$field];
            }
        }

        $payload = $this->payload($merged);
        if ($payload['sequence'] === null) {
            $payload['sequence'] = $existing->sequence;
        }

        $db->table('events')->where('id', $existing->id)->update($payload);
        CmsService::log('updated', 'events', $existing->id, 'Updated event "'.($payload['title'] ?? '').'"', $payload);

        return Response::structured([
            'message' => 'Event updated.',
            'event' => (array) $db->table('events')->where('id', $existing->id)->first(),
        ]);
    }

    private function deleteEvent(Request $request): Response|ResponseFactory
    {
        $data = $request->validate(['event_id' => ['required', 'integer']]);
        $db = CmsService::db();
        $existing = $db->table('events')->where('id', $data['event_id'])->first();
        if (! $existing) {
            return Response::error('Event not found.');
        }

        $db->table('events')->where('id', $existing->id)->delete();
        CmsService::log('deleted', 'events', $existing->id, 'Deleted event "'.($existing->title ?? '').'"');

        return Response::structured(['message' => 'Event deleted.', 'event_id' => (int) $existing->id]);
    }

    private function rules(bool $creating): array
    {
        return [
            'event_group_id' => [$creating ? 'required' : 'sometimes', 'integer'],
            'hijri_date' => ['sometimes', 'nullable', 'string', 'max:50'],
            'date_long' => ['sometimes', 'nullable', 'string', 'max:255'],
            'color' => ['sometimes', 'nullable', 'string', 'max:20'],
            'event_type' => ['sometimes', 'nullable', 'string', 'max:50'],
            'deeplink_id' => ['sometimes', 'nullable', 'string', 'max:255'],
            'deeplink_id_text' => ['sometimes', 'nullable', 'string', 'max:255'],
            'link_type' => ['sometimes', 'nullable', 'string', 'max:50'],
            'sequence' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'language_code' => [$creating ? 'required' : 'sometimes', 'string', 'max:10'],
            'title' => ['sometimes', 'nullable', 'string', 'max:500'],
            'description' => ['sometimes', 'nullable', 'string'],
            'is_visible' => ['sometimes', 'nullable', 'in:0,1'],
        ];
    }

    private function payload(array $data): array
    {
        $nullable = fn ($key) => (isset($data[$key]) && $data[$key] !== '') ? $data[$key] : null;

        return [
            'event_group_id' => (int) $data['event_group_id'],
            'hijri_date' => $nullable('hijri_date'),
            'date_long' => $nullable('date_long'),
            'color' => $nullable('color'),
            'event_type' => $nullable('event_type'),
            'deeplink_id' => $nullable('deeplink_id'),
            'deeplink_id_text' => $nullable('deeplink_id_text'),
            'link_type' => $nullable('link_type'),
            'sequence' => (isset($data['sequence']) && $data['sequence'] !== '') ? (int) $data['sequence'] : null,
            'language_code' => $data['language_code'],
            'title' => $nullable('title'),
            'description' => $nullable('description'),
            'is_visible' => (int) ($data['is_visible'] ?? 1),
        ];
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()->enum(['list', 'create', 'update', 'delete'])->description('Action to run.')->required(),
            'event_id' => $schema->integer()->description('Event id for update or delete.'),
            'event_group_id' => $schema->integer()->description('Event group id. Required for create.'),
            'hijri_date' => $schema->string()->description('Hijri date text.'),
            'date_long' => $schema->string()->description('Long date text.'),
            'color' => $schema->string()->description('Event color.'),
            'event_type' => $schema->string()->description('Event type.'),
            'deeplink_id' => $schema->string()->description('Deeplink id.'),
            'deeplink_id_text' => $schema->string()->description('Deeplink text.'),
            'link_type' => $schema->string()->description('Link type.'),
            'sequence' => $schema->integer()->description('Sequence number.'),
            'language_code' => $schema->string()->description('Language code. Required for create. Also used as list filter.'),
            'title' => $schema->string()->description('Event title.'),
            'description' => $schema->string()->description('Event description.'),
            'is_visible' => $schema->integer()->enum([0, 1])->description('1 = visible, 0 = hidden.'),
            'search' => $schema->string()->description('Search title, description or hijri date (list).'),
            'limit' => $schema->integer()->description('Max rows for list, default 50, max 200.'),
        ];
    }
}
