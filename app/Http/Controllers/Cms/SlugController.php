<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Services\CmsService;
use App\Services\SlugService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SlugController extends Controller
{
    public function __construct(private SlugService $slugs) {}

    public function index(Request $request)
    {
        $this->slugs->ensureSchema();
        $db = CmsService::db();
        $search = trim((string) $request->query('q', ''));

        $categories = $db->table('categories')
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';
                $isNumeric = ctype_digit($search);
                $query->where(function ($inner) use ($like, $isNumeric, $search) {
                    $inner->where('lang_name', 'like', $like)
                        ->orWhere('english_name', 'like', $like)
                        ->orWhere('slug', 'like', $like);
                    if ($isNumeric) {
                        $inner->orWhere('id', (int) $search);
                    }
                });
            })
            ->orderBy('id')
            ->paginate(25, ['id', 'parent_id', 'lang_name', 'english_name', 'slug', 'is_last_level'], 'category_page')
            ->withQueryString();

        $retiredSlugs = $db->table('retired_slugs as rs')
            ->leftJoin('categories as c', 'c.id', '=', 'rs.category_id')
            ->select(['rs.*', 'c.lang_name as category_gu', 'c.english_name as category_en'])
            ->orderByDesc('rs.created_at')
            ->orderBy('rs.slug')
            ->get();

        $allCategories = $db->table('categories')
            ->orderBy('english_name')
            ->orderBy('id')
            ->get(['id', 'lang_name', 'english_name']);

        return view('cms.slugs.index', compact('categories', 'retiredSlugs', 'allCategories', 'search'));
    }

    public function update(Request $request, int $category)
    {
        $data = $request->validate([
            'slug' => ['required', 'string', 'max:191'],
        ]);

        $result = $this->slugs->setSlug($category, $data['slug']);
        CmsService::log('updated', 'categories', $category, 'Set slug "'.$result['new'].'"'.($result['old'] !== '' ? ' (retired "'.$result['old'].'")' : ''), $result);

        return back()->with('success', 'Slug saved.');
    }

    public function startRetired(Request $request)
    {
        $data = $request->validate([
            'slug' => ['required', 'string', 'max:191'],
            'category_id' => ['required', 'integer'],
        ]);

        $this->slugs->addRetiredSlug($data['slug'], (int) $data['category_id']);
        CmsService::log('created', 'retired_slugs', $data['slug'], 'Added retired slug "'.$data['slug'].'" for category #'.$data['category_id']);

        return back()->with('success', 'Retired slug added.');
    }

    public function destroyRetired(string $slug)
    {
        $this->slugs->ensureSchema();
        $deleted = CmsService::db()->table('retired_slugs')->where('slug', $slug)->delete();
        if ($deleted === 0) {
            throw ValidationException::withMessages(['retired_slug' => 'Retired slug not found.']);
        }
        CmsService::log('deleted', 'retired_slugs', $slug, 'Deleted retired slug "'.$slug.'"');

        return back()->with('success', 'Retired slug removed.');
    }
}
