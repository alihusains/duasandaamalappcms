<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Services\CmsService;
use App\Services\RecordingService;
use Illuminate\Http\Request;

class RecordingController extends Controller
{
    public function __construct(private RecordingService $recordings) {}

    private function rules(): array
    {
        return [
            'category_id' => ['required', 'integer'],
            'label' => ['nullable', 'string', 'max:255'],
            'reciter' => ['nullable', 'string', 'max:255'],
            'audio_url' => ['required', 'string', 'max:2048'],
            'duration_ms' => ['nullable', 'integer', 'min:0'],
            'sequence' => ['nullable', 'integer', 'min:0'],
            'is_primary' => ['nullable', 'in:0,1'],
            'is_visible' => ['nullable', 'in:0,1'],
        ];
    }

    private function payload(array $data): array
    {
        $nullable = fn (string $key) => (isset($data[$key]) && trim((string) $data[$key]) !== '') ? trim((string) $data[$key]) : null;

        return [
            'category_id' => (int) $data['category_id'],
            'label' => $nullable('label'),
            'reciter' => $nullable('reciter'),
            'audio_url' => trim((string) $data['audio_url']),
            'duration_ms' => (isset($data['duration_ms']) && $data['duration_ms'] !== '') ? (int) $data['duration_ms'] : null,
            'sequence' => (isset($data['sequence']) && $data['sequence'] !== '') ? (int) $data['sequence'] : null,
            'is_primary' => (int) ($data['is_primary'] ?? 0),
            'is_visible' => (int) ($data['is_visible'] ?? 1),
        ];
    }

    public function index(Request $request)
    {
        $this->recordings->ensureSchema();
        $db = CmsService::db();
        $search = trim((string) $request->query('q', ''));

        $items = $db->table('category_recordings as r')
            ->leftJoin('categories as c', 'c.id', '=', 'r.category_id')
            ->select(['r.*', 'c.lang_name as category_gu', 'c.english_name as category_en'])
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';
                $query->where(function ($inner) use ($like) {
                    $inner->where('r.reciter', 'like', $like)
                        ->orWhere('r.label', 'like', $like)
                        ->orWhere('r.audio_url', 'like', $like)
                        ->orWhere('c.lang_name', 'like', $like)
                        ->orWhere('c.english_name', 'like', $like);
                });
            })
            ->orderBy('r.category_id')
            ->orderBy('r.is_primary', 'desc')
            ->orderBy('r.sequence')
            ->orderBy('r.id')
            ->paginate(25)
            ->withQueryString();

        $categories = $db->table('categories')
            ->orderBy('english_name')
            ->orderBy('id')
            ->get(['id', 'lang_name', 'english_name']);

        return view('cms.recordings.index', compact('items', 'categories', 'search'));
    }

    public function store(Request $request)
    {
        $this->recordings->ensureSchema();
        $db = CmsService::db();
        $data = $request->validate($this->rules());
        $payload = $this->payload($data);

        abort_if(! $db->table('categories')->where('id', $payload['category_id'])->exists(), 422, 'Category not found.');

        if ($payload['sequence'] === null) {
            $payload['sequence'] = (int) $db->table('category_recordings')->where('category_id', $payload['category_id'])->max('sequence') + 1;
        }
        $payload['created_at'] = now()->toDateTimeString();
        $payload['updated_at'] = now()->toDateTimeString();

        $newId = $db->table('category_recordings')->insertGetId($payload);
        $this->applyPrimary($payload['category_id'], $newId, $payload['is_primary']);

        CmsService::log('created', 'category_recordings', $newId, 'Added recording "'.($payload['label'] ?: $payload['reciter'] ?: $payload['audio_url']).'" to category #'.$payload['category_id'], $payload);

        return back()->with('success', 'Recording added successfully.');
    }

    public function update(Request $request, int $recording)
    {
        $this->recordings->ensureSchema();
        $db = CmsService::db();
        $existing = $db->table('category_recordings')->where('id', $recording)->first();
        abort_if(! $existing, 404);

        $data = $request->validate($this->rules());
        $payload = $this->payload($data);
        abort_if(! $db->table('categories')->where('id', $payload['category_id'])->exists(), 422, 'Category not found.');

        if ($payload['sequence'] === null) {
            $payload['sequence'] = $existing->sequence;
        }
        $payload['updated_at'] = now()->toDateTimeString();

        $db->table('category_recordings')->where('id', $recording)->update($payload);
        $this->applyPrimary($payload['category_id'], $recording, $payload['is_primary']);

        CmsService::log('updated', 'category_recordings', $recording, 'Updated recording "'.($payload['label'] ?: $payload['reciter'] ?: $payload['audio_url']).'"', $payload);

        return back()->with('success', 'Recording updated successfully.');
    }

    public function destroy(int $recording)
    {
        $this->recordings->ensureSchema();
        $db = CmsService::db();
        $existing = $db->table('category_recordings')->where('id', $recording)->first();
        abort_if(! $existing, 404);

        $db->table('category_recordings')->where('id', $recording)->delete();
        CmsService::log('deleted', 'category_recordings', $recording, 'Deleted recording from category #'.$existing->category_id);

        return back()->with('success', 'Recording deleted successfully.');
    }

    private function applyPrimary(int $categoryId, int $recordingId, int $isPrimary): void
    {
        if ($isPrimary !== 1) {
            return;
        }

        CmsService::db()->table('category_recordings')
            ->where('category_id', $categoryId)
            ->where('id', '!=', $recordingId)
            ->update(['is_primary' => 0]);
    }
}
