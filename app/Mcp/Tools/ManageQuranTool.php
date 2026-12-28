<?php

namespace App\Mcp\Tools;

use App\Services\CmsService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('manage_quran')]
#[Description('Manage Quran content. Actions: list_surahs, get_surah (sura_id, language_code default gu - returns ayat with Arabic and translation for that language), update_translation (ayat_id, language_code, translation, transliteration, is_visible; optional arabic to update the Arabic text).')]
class ManageQuranTool extends Tool
{
    public function handle(Request $request): Response|ResponseFactory
    {
        $action = (string) $request->get('action', 'list_surahs');

        return match ($action) {
            'list_surahs' => $this->listSurahs(),
            'get_surah' => $this->getSurah($request),
            'update_translation' => $this->updateTranslation($request),
            default => Response::error('Unknown action. Use: list_surahs, get_surah, update_translation.'),
        };
    }

    private function listSurahs(): ResponseFactory
    {
        $suras = CmsService::db()->table('quran')
            ->selectRaw('sura_id, COUNT(*) as ayat, MAX(sura_name_guj) as name_gu, MAX(sura_name_en) as name_en, MAX(sura_name_ar) as name_ar, MAX(sura_name_ur) as name_ur, MAX(sura_name_ro) as name_ro, MAX(sura_name_fa) as name_fa, MAX(sura_name_fr) as name_fr')
            ->groupBy('sura_id')
            ->orderBy('sura_id')
            ->get()
            ->map(fn ($s) => (array) $s)
            ->all();

        return Response::structured(['surahs' => $suras, 'count' => count($suras)]);
    }

    private function getSurah(Request $request): Response|ResponseFactory
    {
        $data = $request->validate([
            'sura_id' => ['required', 'integer'],
            'language_code' => ['nullable', 'string', 'max:10'],
        ]);

        $db = CmsService::db();
        $lang = (string) ($data['language_code'] ?? 'gu');
        $ayat = $db->table('quran')->where('sura_id', $data['sura_id'])->orderBy('ayat_no')->get();
        if ($ayat->isEmpty()) {
            return Response::error('Surah not found. Use manage_quran action list_surahs to see available sura_id values.');
        }

        $translations = $db->table('quran_translations')
            ->where('language_code', $lang)
            ->whereIn('ayat_id', $ayat->pluck('ayat_id')->all())
            ->get()
            ->keyBy('ayat_id');

        $rows = $ayat->map(function ($a) use ($translations) {
            $t = $translations->get($a->ayat_id);

            return [
                'ayat_id' => (int) $a->ayat_id,
                'sura_id' => (int) $a->sura_id,
                'ayat_no' => (int) $a->ayat_no,
                'arabic' => $a->arabic,
                'translation' => $t->translation ?? null,
                'transliteration' => $t->transliteration ?? null,
                'notes' => $t->notes ?? null,
                'is_visible' => $t ? (int) $t->is_visible : null,
            ];
        })->all();

        return Response::structured([
            'language_code' => $lang,
            'sura' => [
                'sura_id' => (int) $data['sura_id'],
                'name_ar' => $ayat->first()->sura_name_ar ?? null,
                'name_gu' => $ayat->first()->sura_name_guj ?? null,
                'name_en' => $ayat->first()->sura_name_en ?? null,
            ],
            'ayat' => $rows,
            'count' => count($rows),
        ]);
    }

    private function updateTranslation(Request $request): Response|ResponseFactory
    {
        $all = $request->all();
        $data = $request->validate([
            'ayat_id' => ['required', 'integer'],
            'language_code' => ['required', 'string', 'max:10'],
            'arabic' => ['sometimes', 'nullable', 'string'],
            'translation' => ['sometimes', 'nullable', 'string'],
            'transliteration' => ['sometimes', 'nullable', 'string'],
            'notes' => ['sometimes', 'nullable', 'string'],
            'is_visible' => ['sometimes', 'nullable', 'in:0,1'],
        ]);

        $db = CmsService::db();
        $ayat = $db->table('quran')->where('ayat_id', $data['ayat_id'])->first();
        if (! $ayat) {
            return Response::error('Ayah not found. Use manage_quran action get_surah to see ayat_id values.');
        }

        if (array_key_exists('arabic', $all)) {
            $db->table('quran')->where('ayat_id', $data['ayat_id'])->update(['arabic' => $data['arabic'] ?? null]);
        }

        $db->table('quran_translations')->updateOrInsert(
            ['ayat_id' => $data['ayat_id'], 'language_code' => $data['language_code']],
            [
                'translation' => $data['translation'] ?? null,
                'transliteration' => $data['transliteration'] ?? null,
                'notes' => $data['notes'] ?? null,
                'is_visible' => (int) ($data['is_visible'] ?? 1),
            ]
        );

        CmsService::log('updated', 'quran_translations', $data['ayat_id'], 'Updated Quran translation for ayah #'.$data['ayat_id'].' ('.$data['language_code'].')', [
            'language_code' => $data['language_code'],
        ]);

        $row = $db->table('quran_translations')
            ->where('ayat_id', $data['ayat_id'])
            ->where('language_code', $data['language_code'])
            ->first();

        return Response::structured([
            'message' => 'Ayah translation updated.',
            'ayat_id' => (int) $data['ayat_id'],
            'language_code' => $data['language_code'],
            'arabic' => $db->table('quran')->where('ayat_id', $data['ayat_id'])->value('arabic'),
            'translation' => $row->translation ?? null,
            'transliteration' => $row->transliteration ?? null,
            'notes' => $row->notes ?? null,
            'is_visible' => isset($row->is_visible) ? (int) $row->is_visible : null,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()->enum(['list_surahs', 'get_surah', 'update_translation'])->description('Action to run.')->required(),
            'sura_id' => $schema->integer()->description('Sura id for get_surah (1-114).'),
            'ayat_id' => $schema->integer()->description('Ayah id for update_translation.'),
            'language_code' => $schema->string()->description('Language code (for example gu, en). Default gu for get_surah. Required for update_translation.'),
            'arabic' => $schema->string()->description('Arabic text of the ayah (update_translation).'),
            'translation' => $schema->string()->description('Translated text (update_translation).'),
            'transliteration' => $schema->string()->description('Transliteration text (update_translation).'),
            'notes' => $schema->string()->description('Notes text (update_translation).'),
            'is_visible' => $schema->integer()->enum([0, 1])->description('1 = visible, 0 = hidden.'),
        ];
    }
}
