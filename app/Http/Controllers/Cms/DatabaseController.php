<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Services\CmsService;

/**
 * Schema overview for dna_gu_final.sqlite: every table, its row count and
 * the key/value pairs stored in db_meta.
 */
class DatabaseController extends Controller
{
    public function index()
    {
        $db = CmsService::db();

        $names = collect($db->select(
            "select name from sqlite_master where type = 'table' and name not like 'sqlite_%' order by name"
        ))->pluck('name');

        $tables = $names->map(fn ($name) => (object) [
            'name' => $name,
            'rows' => $db->table($name)->count(),
            'is_shadow' => str_starts_with($name, 'quran_fts_'),
        ]);

        $meta = $db->table('db_meta')->orderBy('key')->get();

        return view('cms.database.index', compact('tables', 'meta'));
    }
}
