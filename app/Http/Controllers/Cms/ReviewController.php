<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Services\CmsService;
use App\Services\MajmuoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Ports the dua review app (github.com/alihusains/duas-review) into the CMS.
 *
 * The app renders entirely client side against the CMS DNA database through
 * the SQL endpoint below, so its UI and UX stay identical to the original
 * review app: category tree, line-by-line item review, pending queue with
 * old/new diffs, apply/reject, media, history and DB explorer.
 */
class ReviewController extends Controller
{
    public function __construct(private MajmuoService $majmuo) {}

    public function app(): View
    {
        $this->majmuo->ensureSchema();
        $this->ensureArchiveTable();

        return view('cms.review.app', [
            'tree' => $this->categoryTree(),
            'stats' => $this->majmuo->stats(),
        ]);
    }

    /**
     * Execute read or write SQL from the review app against the DNA database.
     */
    public function sql(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sql' => ['nullable', 'string', 'max:20000'],
            'args' => ['nullable', 'array'],
            'stmts' => ['nullable', 'array', 'max:200'],
            'stmts.*.sql' => ['required', 'string', 'max:20000'],
            'stmts.*.args' => ['nullable', 'array'],
        ]);

        $statements = [];

        if (isset($data['stmts'])) {
            foreach ($data['stmts'] as $statement) {
                $statements[] = [$statement['sql'], $statement['args'] ?? []];
            }
        } elseif (isset($data['sql']) && trim($data['sql']) !== '') {
            $statements[] = [$data['sql'], $data['args'] ?? []];
        }

        if ($statements === []) {
            return response()->json(['rows' => []]);
        }

        $db = CmsService::db();
        $rows = [];

        foreach ($statements as [$sql, $args]) {
            if ($this->isReadStatement($sql)) {
                foreach ($db->select($sql, $args) as $row) {
                    $rows[] = (array) $row;
                }
            } else {
                $db->statement($sql, $args);
            }
        }

        return response()->json(['rows' => $rows]);
    }

    /**
     * Category tree in the shape the review app expects (roots + nodes map).
     *
     * @return array{roots: array<int, int>, nodes: array<string, array<string, mixed>>}
     */
    private function categoryTree(): array
    {
        $categories = CmsService::db()->table('categories')
            ->orderBy('sequence')
            ->orderBy('id')
            ->get(['id', 'parent_id', 'lang_name', 'english_name', 'is_last_level']);

        $nodes = [];
        $children = [];

        foreach ($categories as $category) {
            $id = (int) $category->id;
            $nodes[(string) $id] = [
                'id' => $id,
                'parent' => $category->parent_id !== null ? (int) $category->parent_id : null,
                'lang' => (string) ($category->lang_name ?? ''),
                'eng' => (string) ($category->english_name ?? ''),
                'leaf' => (int) ($category->is_last_level ?? 0) === 1,
                'children' => [],
            ];
            $children[(int) ($category->parent_id ?? 0)][] = $id;
        }

        foreach ($children as $parentId => $childIds) {
            if (isset($nodes[(string) $parentId])) {
                $nodes[(string) $parentId]['children'] = $childIds;
            }
        }

        return [
            'roots' => $children[0] ?? [],
            'nodes' => $nodes,
        ];
    }

    /**
     * Archive table used by the review app when converting old blob rows.
     */
    private function ensureArchiveTable(): void
    {
        CmsService::db()->statement('CREATE TABLE IF NOT EXISTS item_translations_archive (
            id INTEGER PRIMARY KEY,
            category_id INTEGER NOT NULL,
            sequence INTEGER DEFAULT 0,
            language_title TEXT,
            arabic TEXT,
            translation TEXT,
            transliteration TEXT,
            is_visible INTEGER DEFAULT 1,
            english TEXT,
            is_line_by_line INTEGER NOT NULL DEFAULT 0,
            archived_at TEXT DEFAULT CURRENT_TIMESTAMP
        )');
    }

    private function isReadStatement(string $sql): bool
    {
        $keyword = strtolower(strtok(trim($sql), " \t\n\r"));

        return in_array($keyword, ['select', 'pragma', 'with', 'explain'], true);
    }
}
