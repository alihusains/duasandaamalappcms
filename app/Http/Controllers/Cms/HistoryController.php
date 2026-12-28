<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Models\CmsHistory;
use Illuminate\Http\Request;

class HistoryController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));

        $histories = CmsHistory::query()
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';
                $query->where(function ($inner) use ($like) {
                    $inner->where('summary', 'like', $like)
                        ->orWhere('user_name', 'like', $like)
                        ->orWhere('action', 'like', $like)
                        ->orWhere('table_name', 'like', $like);
                });
            })
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        return view('cms.history.index', compact('histories', 'search'));
    }
}
