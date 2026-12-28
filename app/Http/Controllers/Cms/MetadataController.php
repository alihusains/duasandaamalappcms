<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Services\CmsService;
use Illuminate\Http\Request;

class MetadataController extends Controller
{
    public function index()
    {
        $rows = CmsService::db()->table('db_meta')->orderBy('key')->get();

        return view('cms.metadata.index', compact('rows'));
    }

    public function update(Request $request, string $key)
    {
        $data = $request->validate([
            'value' => ['nullable', 'string'],
        ]);

        $db = CmsService::db();
        abort_if(! $db->table('db_meta')->where('key', $key)->exists(), 404);

        $value = $data['value'] ?? '';
        $db->table('db_meta')->where('key', $key)->update(['value' => $value]);
        CmsService::log('updated', 'db_meta', null, 'Updated metadata "'.$key.'"', ['key' => $key, 'value' => $value]);

        return back()->with('success', 'Metadata updated successfully.');
    }
}
