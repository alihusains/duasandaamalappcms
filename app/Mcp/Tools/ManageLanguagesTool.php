<?php

namespace App\Mcp\Tools;

use App\Services\CmsService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('manage_languages')]
#[Description('Manage CMS languages. Actions: list (with usage counts), create (code, name, is_rtl), update (language_id + fields to change), delete (language_id - blocked while content uses the language).')]
class ManageLanguagesTool extends Tool
{
    public function handle(Request $request): Response|ResponseFactory
    {
        $action = (string) $request->get('action', 'list');

        return match ($action) {
            'list' => $this->listLanguages(),
            'create' => $this->createLanguage($request),
            'update' => $this->updateLanguage($request),
            'delete' => $this->deleteLanguage($request),
            default => Response::error('Unknown action. Use: list, create, update, delete.'),
        };
    }

    private function listLanguages(): ResponseFactory
    {
        $db = CmsService::db();
        $languages = $db->table('languages')->orderBy('id')->get();

        $usage = [
            'categories' => $db->table('categories')->selectRaw('language_code, COUNT(*) as total')->groupBy('language_code')->pluck('total', 'language_code')->all(),
            'events' => $db->table('events')->selectRaw('language_code, COUNT(*) as total')->groupBy('language_code')->pluck('total', 'language_code')->all(),
            'quran_translations' => $db->table('quran_translations')->selectRaw('language_code, COUNT(*) as total')->groupBy('language_code')->pluck('total', 'language_code')->all(),
        ];

        $rows = $languages->map(fn ($l) => [
            'id' => (int) $l->id,
            'code' => $l->code,
            'name' => $l->name,
            'is_rtl' => (int) $l->is_rtl,
            'usage' => [
                'categories' => (int) ($usage['categories'][$l->code] ?? 0),
                'events' => (int) ($usage['events'][$l->code] ?? 0),
                'quran_translations' => (int) ($usage['quran_translations'][$l->code] ?? 0),
            ],
        ])->all();

        return Response::structured(['languages' => $rows, 'count' => count($rows)]);
    }

    private function createLanguage(Request $request): Response|ResponseFactory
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

        return Response::structured([
            'message' => 'Language created.',
            'language' => (array) CmsService::db()->table('languages')->where('id', $id)->first(),
        ]);
    }

    private function updateLanguage(Request $request): Response|ResponseFactory
    {
        $data = $request->validate([
            'language_id' => ['required', 'integer'],
            'code' => ['sometimes', 'string', 'max:10'],
            'name' => ['sometimes', 'string', 'max:100'],
            'is_rtl' => ['sometimes', 'nullable', 'in:0,1'],
        ]);

        $db = CmsService::db();
        $existing = $db->table('languages')->where('id', $data['language_id'])->first();
        if (! $existing) {
            return Response::error('Language not found.');
        }

        $code = strtolower(trim($data['code'] ?? $existing->code));
        if (array_key_exists('code', $data)) {
            $request->validate(['code' => [Rule::unique('dna.languages', 'code')->ignore($existing->id)]]);
        }

        $db->table('languages')->where('id', $existing->id)->update([
            'code' => $code,
            'name' => $data['name'] ?? $existing->name,
            'is_rtl' => (int) ($data['is_rtl'] ?? $existing->is_rtl),
        ]);
        CmsService::log('updated', 'languages', $existing->id, 'Updated language "'.($data['name'] ?? $existing->name).'"');

        return Response::structured([
            'message' => 'Language updated.',
            'language' => (array) $db->table('languages')->where('id', $existing->id)->first(),
        ]);
    }

    private function deleteLanguage(Request $request): Response|ResponseFactory
    {
        $data = $request->validate(['language_id' => ['required', 'integer']]);
        $db = CmsService::db();
        $existing = $db->table('languages')->where('id', $data['language_id'])->first();
        if (! $existing) {
            return Response::error('Language not found.');
        }

        $inUse = $db->table('categories')->where('language_code', $existing->code)->exists()
            || $db->table('events')->where('language_code', $existing->code)->exists()
            || $db->table('quran_translations')->where('language_code', $existing->code)->exists();

        if ($inUse) {
            return Response::error('Cannot delete "'.$existing->name.'": content still uses this language code.');
        }

        $db->table('languages')->where('id', $existing->id)->delete();
        CmsService::log('deleted', 'languages', $existing->id, 'Deleted language "'.$existing->name.'"');

        return Response::structured(['message' => 'Language deleted.', 'language_id' => (int) $existing->id]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()->enum(['list', 'create', 'update', 'delete'])->description('Action to run.')->required(),
            'language_id' => $schema->integer()->description('Language id for update or delete.'),
            'code' => $schema->string()->description('Language code (for example gu, en). Required for create.'),
            'name' => $schema->string()->description('Language name. Required for create.'),
            'is_rtl' => $schema->integer()->enum([0, 1])->description('1 = right-to-left, 0 = left-to-right.'),
        ];
    }
}
