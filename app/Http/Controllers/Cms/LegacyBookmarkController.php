<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Services\CmsService;
use Illuminate\Http\Request;

class LegacyBookmarkController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $source = trim((string) $request->query('source', ''));

        $rows = CmsService::db()->table('legacy_bookmark_map')
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where('legacy_title', 'like', $like)
                    ->orWhere('source_table', 'like', $like);
            })
            ->when($source !== '', fn ($q) => $q->where('source_table', $source))
            ->orderBy('source_table')
            ->orderBy('legacy_id')
            ->paginate(50)
            ->withQueryString();

        $sources = CmsService::db()->table('legacy_bookmark_map')
            ->selectRaw('source_table, COUNT(*) as total')
            ->groupBy('source_table')
            ->pluck('total', 'source_table');

        return view('cms.legacy-bookmarks.index', compact('rows', 'sources', 'search', 'source'));
    }
}
