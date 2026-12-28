<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Services\CmsService;
use Illuminate\Http\Request;

class QuranController extends Controller
{
    public function index(Request $request)
    {
        $db = CmsService::db();
        $languages = CmsService::languages();
        $defaultLang = $languages->firstWhere('code', 'gu') ? 'gu' : ($languages->first()->code ?? 'gu');
        $lang = (string) $request->query('lang', $defaultLang);

        $suras = $db->table('quran')
            ->selectRaw('sura_id, COUNT(*) as ayat, MAX(sura_name_guj) as name_gu, MAX(sura_name_en) as name_en, MAX(sura_name_ar) as name_ar, MAX(sura_name_ur) as name_ur, MAX(sura_name_ro) as name_ro, MAX(sura_name_fa) as name_fa, MAX(sura_name_fr) as name_fr')
            ->groupBy('sura_id')
            ->orderBy('sura_id')
            ->get();

        return view('cms.quran.index', compact('suras', 'languages', 'lang'));
    }

    public function juzIndex(Request $request)
    {
        $db = CmsService::db();
        $lang = (string) $request->query('lang', 'gu');

        $juzs = $db->table('quran')
            ->selectRaw('juz_no, COUNT(*) as ayat_count, COUNT(DISTINCT sura_id) as surah_count, MIN(sura_id) as first_sura, MAX(sura_id) as last_sura')
            ->whereNotNull('juz_no')
            ->groupBy('juz_no')
            ->orderBy('juz_no')
            ->get();

        $languages = CmsService::languages();

        return view('cms.quran.juz-index', compact('juzs', 'languages', 'lang'));
    }

    private function groupedAyatIndexView(string $field, string $viewName, Request $request, int $maximum)
    {
        $db = CmsService::db();
        $lang = (string) $request->query('lang', 'gu');
        $items = $db->table('quran')
            ->selectRaw($field.' as number, COUNT(*) as ayat_count, COUNT(DISTINCT sura_id) as surah_count, MIN(sura_id) as first_sura, MAX(sura_id) as last_sura')
            ->whereNotNull($field)
            ->groupBy($field)
            ->orderBy($field)
            ->get();
        $languages = CmsService::languages();

        return view($viewName, compact('items', 'languages', 'lang', 'maximum'));
    }

    public function pageIndex(Request $request)
    {
        return $this->groupedAyatIndexView('page_no', 'cms.quran.page-index', $request, 604);
    }

    public function pageShow(Request $request, int $page)
    {
        abort_if($page < 1 || $page > 604, 404);

        $db = CmsService::db();
        $lang = (string) $request->query('lang', 'gu');
        $ayat = $db->table('quran')->where('page_no', $page)->orderBy('sura_id')->orderBy('ayat_no')->get();
        abort_if($ayat->isEmpty(), 404);
        $translations = $db->table('quran_translations')->where('language_code', $lang)->whereIn('ayat_id', $ayat->pluck('ayat_id')->all())->get()->keyBy('ayat_id');
        $languages = CmsService::languages();

        return view('cms.quran.grouped-show', compact('ayat', 'translations', 'languages', 'lang', 'page'))->with('kind', 'Page')->with('number', $page);
    }

    public function rukuIndex(Request $request)
    {
        return $this->groupedAyatIndexView('ruku_no', 'cms.quran.ruku-index', $request, 556);
    }

    public function rukuShow(Request $request, int $ruku)
    {
        abort_if($ruku < 1 || $ruku > 556, 404);

        $db = CmsService::db();
        $lang = (string) $request->query('lang', 'gu');
        $ayat = $db->table('quran')->where('ruku_no', $ruku)->orderBy('sura_id')->orderBy('ayat_no')->get();
        abort_if($ayat->isEmpty(), 404);
        $translations = $db->table('quran_translations')->where('language_code', $lang)->whereIn('ayat_id', $ayat->pluck('ayat_id')->all())->get()->keyBy('ayat_id');
        $languages = CmsService::languages();

        return view('cms.quran.grouped-show', compact('ayat', 'translations', 'languages', 'lang', 'ruku'))->with('kind', 'Ruku')->with('number', $ruku);
    }

    public function juzShow(Request $request, int $juz)
    {
        abort_if($juz < 1 || $juz > 30, 404);

        $db = CmsService::db();
        $lang = (string) $request->query('lang', 'gu');

        $ayat = $db->table('quran')
            ->where('juz_no', $juz)
            ->orderBy('sura_id')
            ->orderBy('ayat_no')
            ->get();

        abort_if($ayat->isEmpty(), 404);

        $translations = $db->table('quran_translations')
            ->where('language_code', $lang)
            ->whereIn('ayat_id', $ayat->pluck('ayat_id')->all())
            ->get()
            ->keyBy('ayat_id');

        $languages = CmsService::languages();

        return view('cms.quran.juz-show', compact('juz', 'ayat', 'translations', 'languages', 'lang'));
    }

    public function show(Request $request, int $sura)
    {
        $db = CmsService::db();
        $languages = CmsService::languages();
        $defaultLang = $languages->firstWhere('code', 'gu') ? 'gu' : ($languages->first()->code ?? 'gu');
        $lang = (string) $request->query('lang', $defaultLang);

        $ayat = $db->table('quran')->where('sura_id', $sura)->orderBy('ayat_no')->get();
        abort_if($ayat->isEmpty(), 404);

        $translations = $db->table('quran_translations')
            ->where('language_code', $lang)
            ->whereIn('ayat_id', $ayat->pluck('ayat_id')->all())
            ->get()
            ->keyBy('ayat_id');

        $first = $ayat->first();
        $suraNames = [
            'ar' => $first->sura_name_ar ?? '',
            'gu' => $first->sura_name_guj ?? '',
            'en' => $first->sura_name_en ?? '',
        ];

        return view('cms.quran.show', compact('ayat', 'translations', 'sura', 'lang', 'languages', 'suraNames'));
    }

    public function updateSurah(Request $request, int $sura)
    {
        $db = CmsService::db();
        abort_if(! $db->table('quran')->where('sura_id', $sura)->exists(), 404);

        $data = $request->validate([
            'sura_name_ar' => ['nullable', 'string', 'max:255'],
            'sura_name_guj' => ['nullable', 'string', 'max:255'],
            'sura_name_en' => ['nullable', 'string', 'max:255'],
            'sura_name_ur' => ['nullable', 'string', 'max:255'],
            'sura_name_ro' => ['nullable', 'string', 'max:255'],
            'sura_name_fa' => ['nullable', 'string', 'max:255'],
            'sura_name_fr' => ['nullable', 'string', 'max:255'],
            'sura_type' => ['nullable', 'string', 'max:50'],
            'total_ayat' => ['nullable', 'integer', 'min:1'],
            'audio_url' => ['nullable', 'string', 'max:2048'],
            'video_url' => ['nullable', 'string', 'max:2048'],
            'sequence' => ['nullable', 'integer', 'min:0'],
            'is_visible' => ['nullable', 'in:0,1'],
        ]);

        $payload = [];
        foreach ([
            'sura_name_ar', 'sura_name_guj', 'sura_name_en', 'sura_name_ur', 'sura_name_ro',
            'sura_name_fa', 'sura_name_fr', 'sura_type', 'total_ayat', 'audio_url', 'video_url',
            'sequence', 'is_visible',
        ] as $key) {
            if ($request->has($key)) {
                $payload[$key] = $data[$key] ?? null;
            }
        }

        if (array_key_exists('is_visible', $payload)) {
            $payload['is_visible'] = (int) $payload['is_visible'];
        }

        $db->table('quran')->where('sura_id', $sura)->update($payload);
        CmsService::log('updated', 'quran', $sura, 'Updated Surah #'.$sura.' metadata', $payload);

        return back()->with('success', 'Surah metadata updated successfully.');
    }

    public function storeAyah(Request $request, int $sura)
    {
        abort_if(! CmsService::db()->table('quran')->where('sura_id', $sura)->exists() && $sura < 1, 404);

        $data = $request->validate([
            'ayat_no' => ['required', 'integer', 'min:1'],
            'arabic' => ['nullable', 'string'],
            'is_sajda' => ['nullable', 'in:0,1'],
            'juz_no' => ['nullable', 'integer', 'min:1'],
            'ruku_no' => ['nullable', 'integer', 'min:1'],
            'page_no' => ['nullable', 'integer', 'min:1'],
            'sequence' => ['nullable', 'integer', 'min:0'],
            'is_visible' => ['nullable', 'in:0,1'],
        ]);

        $db = CmsService::db();
        $existing = $db->table('quran')->where('sura_id', $sura)->first();
        abort_if(! $existing && $sura > 114, 404);

        $payload = [
            'sura_id' => $sura,
            'ayat_no' => (int) $data['ayat_no'],
            'arabic' => $data['arabic'] ?? null,
            'is_sajda' => (int) ($data['is_sajda'] ?? 0),
            'juz_no' => $data['juz_no'] ?? ($existing->juz_no ?? null),
            'ruku_no' => $data['ruku_no'] ?? ($existing->ruku_no ?? null),
            'page_no' => $data['page_no'] ?? ($existing->page_no ?? null),
            'sequence' => (int) ($data['sequence'] ?? 0),
            'is_visible' => (int) ($data['is_visible'] ?? 1),
        ];

        foreach ([
            'sura_name_ar', 'sura_name_guj', 'sura_name_en', 'sura_name_ur', 'sura_name_ro',
            'sura_name_fa', 'sura_name_fr', 'sura_type', 'total_ayat', 'audio_url', 'video_url',
        ] as $key) {
            if ($existing && property_exists($existing, $key)) {
                $payload[$key] = $existing->$key;
            }
        }

        $duplicate = $db->table('quran')->where('sura_id', $sura)->where('ayat_no', (int) $data['ayat_no'])->exists();
        abort_if($duplicate, 422, 'Ayah number already exists in this surah.');

        $id = $db->table('quran')->insertGetId($payload);
        CmsService::log('created', 'quran', $id, 'Added Ayah '.$data['ayat_no'].' to Surah #'.$sura, $payload);

        return back()->with('success', 'Ayah added successfully.');
    }

    public function updateAyah(Request $request, int $ayatId)
    {
        $db = CmsService::db();
        $existing = $db->table('quran')->where('ayat_id', $ayatId)->first();
        abort_if(! $existing, 404);

        $data = $request->validate([
            'ayat_no' => ['required', 'integer', 'min:1'],
            'arabic' => ['nullable', 'string'],
            'is_sajda' => ['nullable', 'in:0,1'],
            'juz_no' => ['nullable', 'integer', 'min:1'],
            'ruku_no' => ['nullable', 'integer', 'min:1'],
            'page_no' => ['nullable', 'integer', 'min:1'],
            'sequence' => ['nullable', 'integer', 'min:0'],
            'is_visible' => ['nullable', 'in:0,1'],
            'audio_url' => ['nullable', 'string', 'max:2048'],
            'video_url' => ['nullable', 'string', 'max:2048'],
        ]);

        $duplicate = $db->table('quran')
            ->where('sura_id', $existing->sura_id)
            ->where('ayat_no', (int) $data['ayat_no'])
            ->where('ayat_id', '!=', $ayatId)
            ->exists();
        abort_if($duplicate, 422, 'Ayah number already exists in this surah.');

        $payload = [
            'ayat_no' => (int) $data['ayat_no'],
            'arabic' => $data['arabic'] ?? null,
            'is_sajda' => (int) ($data['is_sajda'] ?? 0),
            'juz_no' => $data['juz_no'] ?? null,
            'ruku_no' => $data['ruku_no'] ?? null,
            'page_no' => $data['page_no'] ?? null,
            'sequence' => (int) ($data['sequence'] ?? $existing->sequence),
            'is_visible' => (int) ($data['is_visible'] ?? 1),
            'audio_url' => $data['audio_url'] ?? null,
            'video_url' => $data['video_url'] ?? null,
        ];

        $db->table('quran')->where('ayat_id', $ayatId)->update($payload);
        CmsService::log('updated', 'quran', $ayatId, 'Updated Ayah #'.$ayatId, $payload);

        return back()->with('success', 'Ayah updated successfully.');
    }

    public function destroyAyah(int $ayatId)
    {
        $db = CmsService::db();
        $existing = $db->table('quran')->where('ayat_id', $ayatId)->first();
        abort_if(! $existing, 404);

        $db->transaction(function () use ($db, $ayatId) {
            $db->table('quran_translations')->where('ayat_id', $ayatId)->delete();
            $db->table('media_links')->where('owner_type', 'quran_ayat')->where('owner_id', $ayatId)->delete();
            $db->table('quran')->where('ayat_id', $ayatId)->delete();
        });

        CmsService::log('deleted', 'quran', $ayatId, 'Deleted Ayah #'.$ayatId);

        return back()->with('success', 'Ayah deleted successfully.');
    }

    public function updateTranslation(Request $request, int $ayatId)
    {
        $db = CmsService::db();
        $ayat = $db->table('quran')->where('ayat_id', $ayatId)->first();
        abort_if(! $ayat, 404);

        $data = $request->validate([
            'language_code' => ['required', 'string', 'max:10'],
            'arabic' => ['nullable', 'string'],
            'translation' => ['nullable', 'string'],
            'transliteration' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'is_visible' => ['nullable', 'in:0,1'],
        ]);

        if ($request->has('arabic')) {
            $db->table('quran')->where('ayat_id', $ayatId)->update(['arabic' => $data['arabic'] ?? null]);
        }

        $db->table('quran_translations')->updateOrInsert(
            ['ayat_id' => $ayatId, 'language_code' => $data['language_code']],
            [
                'translation' => $data['translation'] ?? null,
                'transliteration' => $data['transliteration'] ?? null,
                'notes' => $data['notes'] ?? null,
                'is_visible' => (int) ($data['is_visible'] ?? 1),
            ]
        );

        CmsService::log('updated', 'quran_translations', $ayatId, 'Updated Quran translation for ayah #'.$ayatId.' ('.$data['language_code'].')', [
            'language_code' => $data['language_code'],
        ]);

        return back()->with('success', 'Ayah translation updated.');
    }
}
