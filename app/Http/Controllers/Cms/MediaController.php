<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Services\CmsService;
use Illuminate\Http\Request;

/**
 * Read-only browser for the media_* tables of dna_gu_final.sqlite.
 *
 * Tables covered: media_creators, media_collections, media_collection_items,
 * media_assets, media_files, media_links, media_packs, media_pack_items.
 */
class MediaController extends Controller
{
    public function index()
    {
        $db = CmsService::db();

        $creators = $db->table('media_creators')
            ->orderBy('sequence')
            ->orderBy('id')
            ->get();

        $collections = $db->table('media_collections as c')
            ->leftJoin('media_creators as cr', 'cr.id', '=', 'c.creator_id')
            ->orderBy('c.sequence')
            ->orderBy('c.id')
            ->get(['c.*', 'cr.name_en as creator_name']);

        $collectionCounts = $db->table('media_collection_items')
            ->selectRaw('collection_id, COUNT(*) as total')
            ->groupBy('collection_id')
            ->pluck('total', 'collection_id');

        $packs = $db->table('media_packs')
            ->orderBy('sequence')
            ->orderBy('id')
            ->get();

        $packCounts = $db->table('media_pack_items')
            ->selectRaw('pack_id, COUNT(*) as total')
            ->groupBy('pack_id')
            ->pluck('total', 'pack_id');

        $stats = [
            'assets' => $db->table('media_assets')->count(),
            'files' => $db->table('media_files')->count(),
            'links' => $db->table('media_links')->count(),
        ];

        $linkOwners = $db->table('media_links')
            ->selectRaw('owner_type, COUNT(*) as total')
            ->groupBy('owner_type')
            ->pluck('total', 'owner_type');

        return view('cms.media.index', compact(
            'creators', 'collections', 'collectionCounts', 'packs', 'packCounts', 'stats', 'linkOwners'
        ));
    }

    public function collection(int $collection)
    {
        $db = CmsService::db();

        $row = $db->table('media_collections as c')
            ->leftJoin('media_creators as cr', 'cr.id', '=', 'c.creator_id')
            ->where('c.id', $collection)
            ->first(['c.*', 'cr.name_en as creator_name']);
        abort_if(! $row, 404);

        $assets = $db->table('media_collection_items as ci')
            ->join('media_assets as a', 'a.id', '=', 'ci.asset_id')
            ->where('ci.collection_id', $collection)
            ->orderBy('ci.sequence')
            ->orderBy('a.id')
            ->get(['a.*', 'ci.sequence as collection_sequence']);

        $primaryFiles = $db->table('media_files')
            ->whereIn('asset_id', $assets->pluck('id')->all())
            ->where('is_primary', 1)
            ->get()
            ->keyBy('asset_id');

        return view('cms.media.collection', compact('row', 'assets', 'primaryFiles'));
    }

    public function asset(int $asset)
    {
        $db = CmsService::db();

        $row = $db->table('media_assets as a')
            ->leftJoin('media_creators as cr', 'cr.id', '=', 'a.creator_id')
            ->where('a.id', $asset)
            ->first(['a.*', 'cr.name_en as creator_name']);
        abort_if(! $row, 404);

        $files = $db->table('media_files')
            ->where('asset_id', $asset)
            ->orderByDesc('is_primary')
            ->orderBy('id')
            ->get();

        $links = $db->table('media_links')
            ->where('asset_id', $asset)
            ->orderBy('sequence')
            ->orderBy('id')
            ->get()
            ->each(fn ($link) => $link->owner_label = $this->ownerLabel($link->owner_type, (int) $link->owner_id));

        $collections = $db->table('media_collection_items as ci')
            ->join('media_collections as c', 'c.id', '=', 'ci.collection_id')
            ->where('ci.asset_id', $asset)
            ->get(['c.id', 'c.title', 'c.slug']);

        $packs = $db->table('media_pack_items as pi')
            ->join('media_packs as p', 'p.id', '=', 'pi.pack_id')
            ->where('pi.asset_id', $asset)
            ->get(['p.id', 'p.title', 'p.slug']);

        return view('cms.media.asset', compact('row', 'files', 'links', 'collections', 'packs'));
    }

    public function pack(int $pack)
    {
        $db = CmsService::db();

        $row = $db->table('media_packs as p')
            ->leftJoin('media_collections as c', 'c.id', '=', 'p.collection_id')
            ->where('p.id', $pack)
            ->first(['p.*', 'c.title as collection_title']);
        abort_if(! $row, 404);

        $assets = $db->table('media_pack_items as pi')
            ->join('media_assets as a', 'a.id', '=', 'pi.asset_id')
            ->where('pi.pack_id', $pack)
            ->orderBy('pi.sequence')
            ->orderBy('a.id')
            ->get(['a.*', 'pi.sequence as pack_sequence']);

        $primaryFiles = $db->table('media_files')
            ->whereIn('asset_id', $assets->pluck('id')->all())
            ->where('is_primary', 1)
            ->get()
            ->keyBy('asset_id');

        return view('cms.media.pack', compact('row', 'assets', 'primaryFiles'));
    }

    public function storeAsset(Request $request)
    {
        $data = $request->validate([
            'media_type' => ['required', 'in:audio,video,image'],
            'title' => ['nullable', 'string', 'max:255'],
            'title_en' => ['nullable', 'string', 'max:255'],
            'language_code' => ['nullable', 'string', 'max:10'],
            'creator_id' => ['nullable', 'integer'],
            'recording_scope' => ['nullable', 'in:ayat,sura,juz,dua,ziyarat,lecture,other'],
            'style' => ['nullable', 'string', 'max:100'],
            'duration_ms' => ['nullable', 'integer', 'min:0'],
            'is_downloadable' => ['nullable', 'in:0,1'],
            'is_visible' => ['nullable', 'in:0,1'],
            'sequence' => ['nullable', 'integer', 'min:0'],
        ]);

        $payload = $this->assetPayload($data);
        $id = CmsService::db()->table('media_assets')->insertGetId($payload);
        CmsService::log('created', 'media_assets', $id, 'Added media asset "'.($payload['title'] ?? $payload['title_en'] ?? '#'.$id).'"', $payload);

        return back()->with('success', 'Media asset created successfully.');
    }

    public function updateAsset(Request $request, int $asset)
    {
        $db = CmsService::db();
        abort_if(! $db->table('media_assets')->where('id', $asset)->exists(), 404);

        $data = $request->validate([
            'media_type' => ['required', 'in:audio,video,image'],
            'title' => ['nullable', 'string', 'max:255'],
            'title_en' => ['nullable', 'string', 'max:255'],
            'language_code' => ['nullable', 'string', 'max:10'],
            'creator_id' => ['nullable', 'integer'],
            'recording_scope' => ['nullable', 'in:ayat,sura,juz,dua,ziyarat,lecture,other'],
            'style' => ['nullable', 'string', 'max:100'],
            'duration_ms' => ['nullable', 'integer', 'min:0'],
            'is_downloadable' => ['nullable', 'in:0,1'],
            'is_visible' => ['nullable', 'in:0,1'],
            'sequence' => ['nullable', 'integer', 'min:0'],
        ]);

        $payload = $this->assetPayload($data);
        $payload['updated_at'] = now()->toDateTimeString();
        $db->table('media_assets')->where('id', $asset)->update($payload);
        CmsService::log('updated', 'media_assets', $asset, 'Updated media asset #'.$asset, $payload);

        return back()->with('success', 'Media asset updated successfully.');
    }

    public function destroyAsset(int $asset)
    {
        $db = CmsService::db();
        $row = $db->table('media_assets')->where('id', $asset)->first();
        abort_if(! $row, 404);

        $db->transaction(function () use ($db, $asset) {
            $db->table('media_collection_items')->where('asset_id', $asset)->delete();
            $db->table('media_pack_items')->where('asset_id', $asset)->delete();
            $db->table('media_links')->where('asset_id', $asset)->delete();
            $db->table('media_files')->where('asset_id', $asset)->delete();
            $db->table('media_assets')->where('id', $asset)->delete();
        });

        CmsService::log('deleted', 'media_assets', $asset, 'Deleted media asset "'.($row->title ?? $row->title_en ?? '#'.$asset).'"');

        return back()->with('success', 'Media asset deleted successfully.');
    }

    private function assetPayload(array $data): array
    {
        return [
            'media_type' => $data['media_type'],
            'title' => $data['title'] ?? null,
            'title_en' => $data['title_en'] ?? null,
            'language_code' => $data['language_code'] ?? 'gu',
            'creator_id' => $data['creator_id'] ?: null,
            'recording_scope' => $data['recording_scope'] ?? null,
            'style' => $data['style'] ?? null,
            'duration_ms' => $data['duration_ms'] ?: null,
            'is_downloadable' => (int) ($data['is_downloadable'] ?? 1),
            'is_visible' => (int) ($data['is_visible'] ?? 1),
            'sequence' => (int) ($data['sequence'] ?? 0),
        ];
    }

    /**
     * Human readable name for a media_links.owner_type/owner_id pair.
     */
    private function ownerLabel(string $type, int $id): string
    {
        $db = CmsService::db();

        return match ($type) {
            'category' => (string) ($db->table('categories')->where('id', $id)->value('lang_name') ?? "Category #{$id}"),
            'quran_sura' => (string) ($db->table('quran')->where('sura_id', $id)->value('sura_name_guj') ?? "Surah #{$id}"),
            'quran_juz' => "Juz {$id}",
            'quran_ayat' => "Ayah #{$id}",
            default => ucfirst($type)." #{$id}",
        };
    }
}
