<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Services\CmsService;
use Illuminate\Http\Request;

class EventController extends Controller
{
    private function rules(): array
    {
        return [
            'event_group_id' => ['required', 'integer'],
            'hijri_date' => ['nullable', 'string', 'max:50'],
            'date_long' => ['nullable', 'string', 'max:255'],
            'color' => ['nullable', 'string', 'max:20'],
            'event_type' => ['nullable', 'string', 'max:50'],
            'deeplink_id' => ['nullable', 'string', 'max:255'],
            'deeplink_id_text' => ['nullable', 'string', 'max:255'],
            'link_type' => ['nullable', 'string', 'max:50'],
            'sequence' => ['nullable', 'integer', 'min:0'],
            'language_code' => ['required', 'string', 'max:10'],
            'title' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string'],
            'is_visible' => ['nullable', 'in:0,1'],
        ];
    }

    private function payload(array $data, bool $creating): array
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

    public function index(Request $request)
    {
        $db = CmsService::db();
        $languages = CmsService::languages();
        $lang = (string) $request->query('lang', '');
        $search = trim((string) $request->query('search', ''));

        $events = $db->table('events')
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
            ->paginate(25)
            ->withQueryString();

        return view('cms.events.index', compact('events', 'languages', 'lang', 'search'));
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules());
        $payload = $this->payload($data, true);

        if ($payload['sequence'] === null) {
            $payload['sequence'] = (int) CmsService::db()->table('events')->max('sequence') + 1;
        }

        $newId = CmsService::db()->table('events')->insertGetId($payload);
        CmsService::log('created', 'events', $newId, 'Added event "'.($payload['title'] ?? '').'"', $payload);

        return back()->with('success', 'Event created successfully.');
    }

    public function update(Request $request, int $event)
    {
        $existing = CmsService::db()->table('events')->where('id', $event)->first();
        abort_if(! $existing, 404);

        $data = $request->validate($this->rules());
        $payload = $this->payload($data, false);
        if ($payload['sequence'] === null) {
            $payload['sequence'] = $existing->sequence;
        }

        CmsService::db()->table('events')->where('id', $event)->update($payload);
        CmsService::log('updated', 'events', $event, 'Updated event "'.($payload['title'] ?? '').'"', $payload);

        return back()->with('success', 'Event updated successfully.');
    }

    public function destroy(int $event)
    {
        $existing = CmsService::db()->table('events')->where('id', $event)->first();
        abort_if(! $existing, 404);

        CmsService::db()->table('events')->where('id', $event)->delete();
        CmsService::log('deleted', 'events', $event, 'Deleted event "'.($existing->title ?? '').'"');

        return back()->with('success', 'Event deleted successfully.');
    }
}
