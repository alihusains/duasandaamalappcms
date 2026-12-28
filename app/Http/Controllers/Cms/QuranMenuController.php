<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Services\CmsService;
use Illuminate\Http\Request;

class QuranMenuController extends Controller
{
    public function index()
    {
        $items = CmsService::db()->table('quran_menu')->orderBy('sequence')->orderBy('id')->get();

        return view('cms.quran-menu.index', compact('items'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'sequence' => ['required', 'integer', 'min:1'],
            'slug' => ['required', 'string', 'max:255'],
            'title_en' => ['required', 'string', 'max:255'],
            'title_gu' => ['nullable', 'string', 'max:255'],
            'node_type' => ['required', 'in:item,subsection'],
            'target_type' => ['required', 'in:category,item,surah_list,juz_list,page_list,ruku_list'],
            'target_id' => ['nullable', 'integer'],
            'content_status' => ['required', 'in:ready,pending,linked_existing'],
            'is_visible' => ['nullable', 'in:0,1'],
        ]);

        $db = CmsService::db();
        $data['slug'] = strtolower(trim($data['slug']));
        $data['title_gu'] = $data['title_gu'] ?? null;
        $data['target_id'] = $data['target_id'] ?: null;
        $data['is_visible'] = (int) ($data['is_visible'] ?? 1);

        try {
            $id = $db->table('quran_menu')->insertGetId($data);
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', 'Could not save Quran menu item. The slug may already exist.');
        }

        CmsService::log('created', 'quran_menu', $id, 'Added Quran menu item "'.$data['title_en'].'"', $data);

        return back()->with('success', 'Quran menu item created successfully.');
    }

    public function update(Request $request, int $item)
    {
        $db = CmsService::db();
        abort_if(! $db->table('quran_menu')->where('id', $item)->exists(), 404);

        $data = $request->validate([
            'sequence' => ['required', 'integer', 'min:1'],
            'slug' => ['required', 'string', 'max:255'],
            'title_en' => ['required', 'string', 'max:255'],
            'title_gu' => ['nullable', 'string', 'max:255'],
            'node_type' => ['required', 'in:item,subsection'],
            'target_type' => ['required', 'in:category,item,surah_list,juz_list,page_list,ruku_list'],
            'target_id' => ['nullable', 'integer'],
            'content_status' => ['required', 'in:ready,pending,linked_existing'],
            'is_visible' => ['nullable', 'in:0,1'],
        ]);

        $data['slug'] = strtolower(trim($data['slug']));
        $data['title_gu'] = $data['title_gu'] ?? null;
        $data['target_id'] = $data['target_id'] ?: null;
        $data['is_visible'] = (int) ($data['is_visible'] ?? 1);

        try {
            $db->table('quran_menu')->where('id', $item)->update($data);
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', 'Could not update Quran menu item. The slug may already exist.');
        }

        CmsService::log('updated', 'quran_menu', $item, 'Updated Quran menu item "'.$data['title_en'].'"', $data);

        return back()->with('success', 'Quran menu item updated successfully.');
    }

    public function destroy(int $item)
    {
        $db = CmsService::db();
        $row = $db->table('quran_menu')->where('id', $item)->first();
        abort_if(! $row, 404);

        $db->table('quran_menu')->where('id', $item)->delete();
        CmsService::log('deleted', 'quran_menu', $item, 'Deleted Quran menu item "'.$row->title_en.'"');

        return back()->with('success', 'Quran menu item deleted successfully.');
    }
}
