<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Services\CmsService;
use App\Services\PlaylistService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PlaylistController extends Controller
{
    public function __construct(private PlaylistService $playlists) {}

    private function playlistRules(): array
    {
        return [
            'slug' => ['nullable', 'string', 'max:191', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'title' => ['required', 'string', 'max:500'],
            'title_en' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string'],
            'language_code' => ['required', 'string', 'max:10'],
            'sequence' => ['nullable', 'integer', 'min:0'],
            'cover_url' => ['nullable', 'string', 'max:2048'],
            'is_default' => ['nullable', 'in:0,1'],
            'is_visible' => ['nullable', 'in:0,1'],
        ];
    }

    private function itemRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:500'],
            'title_en' => ['nullable', 'string', 'max:500'],
            'audio_url' => ['required', 'string', 'max:2048'],
            'source_type' => ['required', Rule::in(PlaylistService::SOURCE_TYPES)],
            'source_id' => ['nullable', 'string', 'max:191'],
            'reciter' => ['nullable', 'string', 'max:255'],
            'duration_ms' => ['nullable', 'integer', 'min:0'],
            'sequence' => ['nullable', 'integer', 'min:0'],
            'is_visible' => ['nullable', 'in:0,1'],
        ];
    }

    private function playlistPayload(array $data, ?string $fallbackSlug = null): array
    {
        $nullable = fn (string $key) => (isset($data[$key]) && trim((string) $data[$key]) !== '') ? trim((string) $data[$key]) : null;
        $slug = trim((string) ($data['slug'] ?? ''));
        if ($slug === '') {
            $slug = Str::slug((string) ($data['title_en'] ?? '') ?: (string) $data['title']);
        }
        if ($slug === '') {
            $slug = $fallbackSlug ?: 'playlist-'.Str::lower(Str::random(6));
        }

        return [
            'slug' => $slug,
            'title' => trim((string) $data['title']),
            'title_en' => $nullable('title_en'),
            'description' => $nullable('description'),
            'language_code' => (string) $data['language_code'],
            'sequence' => (isset($data['sequence']) && $data['sequence'] !== '') ? (int) $data['sequence'] : null,
            'cover_url' => $nullable('cover_url'),
            'is_default' => (int) ($data['is_default'] ?? 0),
            'is_visible' => (int) ($data['is_visible'] ?? 1),
        ];
    }

    private function itemPayload(array $data): array
    {
        $nullable = fn (string $key) => (isset($data[$key]) && trim((string) $data[$key]) !== '') ? trim((string) $data[$key]) : null;

        return [
            'title' => trim((string) $data['title']),
            'title_en' => $nullable('title_en'),
            'audio_url' => trim((string) $data['audio_url']),
            'source_type' => (string) $data['source_type'],
            'source_id' => $nullable('source_id'),
            'reciter' => $nullable('reciter'),
            'duration_ms' => (isset($data['duration_ms']) && $data['duration_ms'] !== '') ? (int) $data['duration_ms'] : null,
            'sequence' => (isset($data['sequence']) && $data['sequence'] !== '') ? (int) $data['sequence'] : null,
            'is_visible' => (int) ($data['is_visible'] ?? 1),
        ];
    }

    public function index()
    {
        $this->playlists->ensureSchema();
        $db = CmsService::db();

        $playlists = $db->table('playlists')
            ->orderBy('sequence')
            ->orderBy('id')
            ->get()
            ->each(function ($playlist) use ($db) {
                $playlist->item_count = $db->table('playlist_items')->where('playlist_id', $playlist->id)->count();
            });

        $languages = CmsService::languages();

        return view('cms.playlists.index', compact('playlists', 'languages'));
    }

    public function store(Request $request)
    {
        $this->playlists->ensureSchema();
        $data = $request->validate($this->playlistRules());
        $payload = $this->playlistPayload($data);

        if (CmsService::db()->table('playlists')->where('slug', $payload['slug'])->exists()) {
            throw ValidationException::withMessages(['slug' => 'A playlist with this slug already exists.']);
        }

        if ($payload['sequence'] === null) {
            $payload['sequence'] = (int) CmsService::db()->table('playlists')->max('sequence') + 1;
        }
        $payload['created_at'] = now()->toDateTimeString();
        $payload['updated_at'] = now()->toDateTimeString();

        $newId = CmsService::db()->table('playlists')->insertGetId($payload);
        CmsService::log('created', 'playlists', $newId, 'Added playlist "'.$payload['title'].'"', $payload);

        return redirect()->route('admin.cms.playlists.show', $newId)->with('success', 'Playlist created successfully.');
    }

    public function show(int $playlist)
    {
        $this->playlists->ensureSchema();
        $db = CmsService::db();
        $row = $db->table('playlists')->where('id', $playlist)->first();
        abort_if(! $row, 404);

        $items = $db->table('playlist_items')
            ->where('playlist_id', $playlist)
            ->orderBy('sequence')
            ->orderBy('id')
            ->get();

        $catalog = [
            'categories' => $this->playlists->categoryPickerData(),
            'surahs' => $this->playlists->quranPickerData(),
        ];

        $languages = CmsService::languages();

        return view('cms.playlists.show', compact('row', 'items', 'catalog', 'languages'));
    }

    public function update(Request $request, int $playlist)
    {
        $this->playlists->ensureSchema();
        $db = CmsService::db();
        $existing = $db->table('playlists')->where('id', $playlist)->first();
        abort_if(! $existing, 404);

        $data = $request->validate($this->playlistRules());
        $payload = $this->playlistPayload($data, (string) $existing->slug);

        if ($db->table('playlists')->where('slug', $payload['slug'])->where('id', '!=', $playlist)->exists()) {
            throw ValidationException::withMessages(['slug' => 'A playlist with this slug already exists.']);
        }

        if ($payload['sequence'] === null) {
            $payload['sequence'] = $existing->sequence;
        }
        $payload['updated_at'] = now()->toDateTimeString();

        $db->table('playlists')->where('id', $playlist)->update($payload);
        CmsService::log('updated', 'playlists', $playlist, 'Updated playlist "'.$payload['title'].'"', $payload);

        return back()->with('success', 'Playlist updated successfully.');
    }

    public function destroy(int $playlist)
    {
        $this->playlists->ensureSchema();
        $db = CmsService::db();
        $existing = $db->table('playlists')->where('id', $playlist)->first();
        abort_if(! $existing, 404);

        $db->transaction(function () use ($db, $playlist): void {
            $db->table('playlist_items')->where('playlist_id', $playlist)->delete();
            $db->table('playlists')->where('id', $playlist)->delete();
        });

        CmsService::log('deleted', 'playlists', $playlist, 'Deleted playlist "'.($existing->title ?? '').'"');

        return redirect()->route('admin.cms.playlists.index')->with('success', 'Playlist deleted successfully.');
    }

    public function seedStarters()
    {
        $stats = $this->playlists->seedStarters();
        CmsService::log('seeded', 'playlists', null, 'Seeded starter playlists', $stats);

        return back()->with('success', sprintf(
            'Starter playlists: %d created, %d already present, %d tracks added.',
            $stats['created'],
            $stats['skipped'],
            $stats['items']
        ));
    }

    public function storeItem(Request $request, int $playlist)
    {
        $this->playlists->ensureSchema();
        $db = CmsService::db();
        abort_if(! $db->table('playlists')->where('id', $playlist)->exists(), 404);

        $data = $request->validate($this->itemRules());
        $payload = $this->itemPayload($data);

        if ($payload['sequence'] === null) {
            $payload['sequence'] = (int) $db->table('playlist_items')->where('playlist_id', $playlist)->max('sequence') + 1;
        }
        $payload['playlist_id'] = $playlist;
        $payload['created_at'] = now()->toDateTimeString();
        $payload['updated_at'] = now()->toDateTimeString();

        $newId = $db->table('playlist_items')->insertGetId($payload);
        $this->playlists->renumberItems($playlist);

        CmsService::log('created', 'playlist_items', $newId, 'Added track "'.$payload['title'].'" to playlist #'.$playlist, $payload);

        return back()->with('success', 'Track added successfully.');
    }

    public function updateItem(Request $request, int $playlist, int $item)
    {
        $this->playlists->ensureSchema();
        $db = CmsService::db();
        abort_if(! $db->table('playlists')->where('id', $playlist)->exists(), 404);
        $existing = $db->table('playlist_items')->where('id', $item)->where('playlist_id', $playlist)->first();
        abort_if(! $existing, 404);

        $data = $request->validate($this->itemRules());
        $payload = $this->itemPayload($data);

        if ($payload['sequence'] === null) {
            $payload['sequence'] = $existing->sequence;
        }
        $payload['updated_at'] = now()->toDateTimeString();

        $db->table('playlist_items')->where('id', $item)->update($payload);
        $this->playlists->renumberItems($playlist);

        CmsService::log('updated', 'playlist_items', $item, 'Updated track "'.$payload['title'].'" in playlist #'.$playlist, $payload);

        return back()->with('success', 'Track updated successfully.');
    }

    public function destroyItem(int $playlist, int $item)
    {
        $this->playlists->ensureSchema();
        $db = CmsService::db();
        $existing = $db->table('playlist_items')->where('id', $item)->where('playlist_id', $playlist)->first();
        abort_if(! $existing, 404);

        $db->table('playlist_items')->where('id', $item)->delete();
        $this->playlists->renumberItems($playlist);
        CmsService::log('deleted', 'playlist_items', $item, 'Deleted track "'.($existing->title ?? '').'" from playlist #'.$playlist);

        return back()->with('success', 'Track deleted successfully.');
    }

    public function moveItem(Request $request, int $playlist, int $item)
    {
        $this->playlists->ensureSchema();
        $db = CmsService::db();
        $direction = (string) $request->input('direction', 'up');
        $existing = $db->table('playlist_items')->where('id', $item)->where('playlist_id', $playlist)->first();
        abort_if(! $existing, 404);

        $items = $db->table('playlist_items')
            ->where('playlist_id', $playlist)
            ->orderBy('sequence')
            ->orderBy('id')
            ->get(['id', 'sequence'])
            ->all();

        // Normalize to 1..N first, then swap with the neighbour.
        $ids = [];
        foreach ($items as $index => $row) {
            $db->table('playlist_items')->where('id', $row->id)->update(['sequence' => $index + 1]);
            $ids[] = (int) $row->id;
        }

        $position = array_search($item, $ids, true);
        if ($position === false) {
            abort(404);
        }

        $swapWith = $direction === 'down' ? $position + 1 : $position - 1;
        if (! isset($ids[$swapWith])) {
            return back();
        }

        [$ids[$position], $ids[$swapWith]] = [$ids[$swapWith], $ids[$position]];
        foreach ($ids as $index => $id) {
            $db->table('playlist_items')->where('id', $id)->update(['sequence' => $index + 1]);
        }

        return back()->with('success', 'Track order updated.');
    }
}
