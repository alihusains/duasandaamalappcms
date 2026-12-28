<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Services\CmsService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LanguageController extends Controller
{
    public function index()
    {
        $db = CmsService::db();
        $languages = $db->table('languages')->orderBy('id')->get();

        $usage = [
            'categories' => $db->table('categories')->selectRaw('language_code, COUNT(*) as total')->groupBy('language_code')->pluck('total', 'language_code')->all(),
            'events' => $db->table('events')->selectRaw('language_code, COUNT(*) as total')->groupBy('language_code')->pluck('total', 'language_code')->all(),
            'quran_translations' => $db->table('quran_translations')->selectRaw('language_code, COUNT(*) as total')->groupBy('language_code')->pluck('total', 'language_code')->all(),
        ];

        return view('cms.languages.index', compact('languages', 'usage'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:10', Rule::unique('dna.languages', 'code')],
            'name' => ['required', 'string', 'max:100'],
            'is_rtl' => ['nullable', 'in:0,1'],
        ]);

        $id = CmsService::db()->table('languages')->insertGetId([
            'code' => strtolower(trim($data['code'])),
            'name' => $data['name'],
            'is_rtl' => (int) ($data['is_rtl'] ?? 0),
        ]);
        CmsService::log('created', 'languages', $id, 'Added language "'.$data['name'].'" ('.$data['code'].')');

        return back()->with('success', 'Language created successfully.');
    }

    public function update(Request $request, int $language)
    {
        $existing = CmsService::db()->table('languages')->where('id', $language)->first();
        abort_if(! $existing, 404);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:10', Rule::unique('dna.languages', 'code')->ignore($language)],
            'name' => ['required', 'string', 'max:100'],
            'is_rtl' => ['nullable', 'in:0,1'],
        ]);

        CmsService::db()->table('languages')->where('id', $language)->update([
            'code' => strtolower(trim($data['code'])),
            'name' => $data['name'],
            'is_rtl' => (int) ($data['is_rtl'] ?? 0),
        ]);
        CmsService::log('updated', 'languages', $language, 'Updated language "'.$data['name'].'"');

        return back()->with('success', 'Language updated successfully.');
    }

    public function destroy(int $language)
    {
        $db = CmsService::db();
        $existing = $db->table('languages')->where('id', $language)->first();
        abort_if(! $existing, 404);

        $inUse = $db->table('categories')->where('language_code', $existing->code)->exists()
            || $db->table('events')->where('language_code', $existing->code)->exists()
            || $db->table('quran_translations')->where('language_code', $existing->code)->exists();

        if ($inUse) {
            return back()->with('error', 'Cannot delete "'.$existing->name.'": content still uses this language code.');
        }

        $db->table('languages')->where('id', $language)->delete();
        CmsService::log('deleted', 'languages', $language, 'Deleted language "'.$existing->name.'"');

        return back()->with('success', 'Language deleted successfully.');
    }
}
