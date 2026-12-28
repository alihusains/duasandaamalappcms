<?php

namespace App\Services;

use App\Models\CmsHistory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Helpers for the dna_gu_final.sqlite CMS connection.
 */
class CmsService
{
    public static function db()
    {
        return DB::connection('dna');
    }

    /**
     * Write an entry to the CMS audit history.
     */
    public static function log(string $action, string $table, $recordId, string $summary, ?array $details = null): void
    {
        try {
            CmsHistory::create([
                'user_id' => Auth::id(),
                'user_name' => Auth::user()->name ?? 'system',
                'action' => $action,
                'table_name' => $table,
                'record_id' => $recordId !== null ? (string) $recordId : null,
                'summary' => $summary,
                'details' => $details,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // History logging must never break a CMS action.
        }
    }

    /**
     * Return all descendant category ids of a category.
     *
     * @return int[]
     */
    public static function descendants(int $categoryId): array
    {
        $children = self::db()->table('categories')
            ->where('parent_id', $categoryId)
            ->pluck('id')
            ->all();

        $all = [];
        foreach ($children as $childId) {
            $all[] = (int) $childId;
            $all = array_merge($all, self::descendants((int) $childId));
        }

        return $all;
    }

    /**
     * Ancestor path (root -> ... -> category) for breadcrumbs.
     */
    public static function categoryPath(int $categoryId): array
    {
        $path = [];
        $guard = 0;
        $currentId = $categoryId;

        while ($currentId && $guard < 100) {
            $row = self::db()->table('categories')->where('id', $currentId)->first();
            if (! $row) {
                break;
            }
            array_unshift($path, $row);
            $currentId = $row->parent_id;
            $guard++;
        }

        return $path;
    }

    /**
     * Keep is_last_level consistent with the actual tree: a category with
     * sub-categories is a folder, one with content lines (and no children) is
     * a content leaf. Empty categories keep their manually chosen type.
     */
    public static function syncCategoryType(int $categoryId): void
    {
        $db = self::db();
        $cat = $db->table('categories')->where('id', $categoryId)->first();
        if (! $cat) {
            return;
        }

        $hasChildren = $db->table('categories')->where('parent_id', $categoryId)->exists();
        $hasItems = $db->table('items')->where('category_id', $categoryId)->exists();

        if ($hasChildren) {
            $flag = 0;
        } elseif ($hasItems) {
            $flag = 1;
        } else {
            return; // keep the manually chosen type for empty categories
        }

        $db->table('categories')->where('id', $categoryId)->update(['is_last_level' => $flag]);
    }

    /**
     * Renumber sequences for the children of a parent category (null = roots).
     */
    public static function renumberCategories(?int $parentId): void
    {
        $db = self::db();
        $query = $db->table('categories')->orderBy('sequence')->orderBy('id');
        if ($parentId === null) {
            $query->whereNull('parent_id');
        } else {
            $query->where('parent_id', $parentId);
        }

        foreach ($query->pluck('id')->all() as $index => $id) {
            $db->table('categories')->where('id', $id)->update(['sequence' => $index + 1]);
        }
    }

    /**
     * Renumber items of a category to 1..N in current sequence order.
     */
    public static function renumberItems(int $categoryId): void
    {
        $db = self::db();
        $ids = $db->table('items')
            ->where('category_id', $categoryId)
            ->orderBy('sequence')
            ->orderBy('id')
            ->pluck('id')
            ->all();

        foreach ($ids as $index => $id) {
            $db->table('items')->where('id', $id)->update(['sequence' => $index + 1]);
        }
    }

    /**
     * Insert a new item at the end, or above/below an anchor item.
     * Returns the new item id.
     */
    public static function insertItem(int $categoryId, array $data = [], ?int $beforeId = null, ?int $afterId = null): int
    {
        $db = self::db();

        $ids = $db->table('items')
            ->where('category_id', $categoryId)
            ->orderBy('sequence')
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $newId = $db->table('items')->insertGetId(array_merge([
            'category_id' => $categoryId,
            'sequence' => 0,
            'language_title' => null,
            'arabic' => null,
            'translation' => null,
            'transliteration' => null,
            'is_visible' => 1,
            'english' => null,
        ], $data));

        $position = count($ids);
        if ($beforeId) {
            $found = array_search($beforeId, $ids, true);
            if ($found !== false) {
                $position = $found;
            }
        } elseif ($afterId) {
            $found = array_search($afterId, $ids, true);
            if ($found !== false) {
                $position = $found + 1;
            }
        }

        array_splice($ids, $position, 0, [$newId]);

        foreach ($ids as $index => $id) {
            $db->table('items')->where('id', $id)->update(['sequence' => $index + 1]);
        }

        return (int) $newId;
    }

    /**
     * Insert a new category among its siblings (end by default, or before/after an anchor).
     */
    public static function insertCategory(array $data, ?int $beforeId = null, ?int $afterId = null): int
    {
        $db = self::db();
        $parentId = $data['parent_id'] ?? null;

        $query = $db->table('categories')->orderBy('sequence')->orderBy('id');
        if ($parentId === null) {
            $query->whereNull('parent_id');
        } else {
            $query->where('parent_id', $parentId);
        }
        $ids = $query->pluck('id')->map(fn ($id) => (int) $id)->all();

        $newId = $db->table('categories')->insertGetId($data);

        $position = count($ids);
        if ($beforeId) {
            $found = array_search($beforeId, $ids, true);
            if ($found !== false) {
                $position = $found;
            }
        } elseif ($afterId) {
            $found = array_search($afterId, $ids, true);
            if ($found !== false) {
                $position = $found + 1;
            }
        }

        array_splice($ids, $position, 0, [$newId]);

        foreach ($ids as $index => $id) {
            $db->table('categories')->where('id', $id)->update(['sequence' => $index + 1]);
        }

        return (int) $newId;
    }

    /**
     * Move one item up or down inside its category by one position.
     */
    public static function moveItem(int $itemId, string $direction): void
    {
        $db = self::db();
        $item = $db->table('items')->where('id', $itemId)->first();
        if (! $item) {
            return;
        }

        $ids = $db->table('items')
            ->where('category_id', $item->category_id)
            ->orderBy('sequence')
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $index = array_search($itemId, $ids, true);
        if ($index === false) {
            return;
        }

        $swapWith = $direction === 'up' ? $index - 1 : $index + 1;
        if (! isset($ids[$swapWith])) {
            return;
        }

        [$ids[$index], $ids[$swapWith]] = [$ids[$swapWith], $ids[$index]];

        foreach ($ids as $i => $id) {
            $db->table('items')->where('id', $id)->update(['sequence' => $i + 1]);
        }
    }

    /**
     * Move one category up or down among its siblings.
     */
    public static function moveCategory(int $categoryId, string $direction): void
    {
        $db = self::db();
        $category = $db->table('categories')->where('id', $categoryId)->first();
        if (! $category) {
            return;
        }

        $query = $db->table('categories')->orderBy('sequence')->orderBy('id');
        if ($category->parent_id === null) {
            $query->whereNull('parent_id');
        } else {
            $query->where('parent_id', $category->parent_id);
        }

        $ids = $query->pluck('id')->map(fn ($id) => (int) $id)->all();
        $index = array_search($categoryId, $ids, true);
        if ($index === false) {
            return;
        }

        $swapWith = $direction === 'up' ? $index - 1 : $index + 1;
        if (! isset($ids[$swapWith])) {
            return;
        }

        [$ids[$index], $ids[$swapWith]] = [$ids[$swapWith], $ids[$index]];

        foreach ($ids as $i => $id) {
            $db->table('categories')->where('id', $id)->update(['sequence' => $i + 1]);
        }
    }

    /**
     * Hijri month names. The events.hijri_date column uses Day-Month, for example 10-1 = 10 Muharram.
     */
    public const HIJRI_MONTHS = [
        1 => 'Muharram',
        2 => 'Safar',
        3 => 'Rabi al-Awwal',
        4 => 'Rabi al-Thani',
        5 => 'Jumada al-Awwal',
        6 => 'Jumada al-Thani',
        7 => 'Rajab',
        8 => "Sha'ban",
        9 => 'Ramadan',
        10 => 'Shawwal',
        11 => "Dhu al-Qi'dah",
        12 => 'Dhu al-Hijjah',
    ];

    public const HIJRI_MONTHS_GU = [
        1 => 'મોહર્રમ',
        2 => 'સફર',
        3 => 'રબ્બીઉલ અવ્વલ',
        4 => 'રબીઉલ આખિર',
        5 => 'જમાદીઉલ અવ્વલ',
        6 => 'જમાદીઉલ આખિર',
        7 => 'રજબ',
        8 => 'શાબાન',
        9 => 'રમઝાન',
        10 => 'શવ્વાલ',
        11 => 'ઝિલકાદ',
        12 => 'ઝીલહજ',
    ];

    public const HIJRI_MONTHS_AR = [
        1 => 'مُحَرَّم',
        2 => 'صَفَر',
        3 => 'رَبِيع الأوَّل',
        4 => 'رَبِيع الآخِر',
        5 => 'جُمَادَى الأوَّل',
        6 => 'جُمَادَى الآخِر',
        7 => 'رَجَب',
        8 => 'شَعْبَان',
        9 => 'رَمَضَان',
        10 => 'شَوَّال',
        11 => 'ذُو القِعْدَة',
        12 => 'ذُو الحِجَّة',
    ];

    public const HIJRI_MONTHS_UR = [
        1 => 'محرم',
        2 => 'صفر',
        3 => 'ربیع الاول',
        4 => 'ربیع الآخر',
        5 => 'جمادی الاول',
        6 => 'جمادی الآخر',
        7 => 'رجب',
        8 => 'شعبان',
        9 => 'رمضان',
        10 => 'شوال',
        11 => 'ذو القعدہ',
        12 => 'ذو الحجہ',
    ];

    /**
     * Parse a Day-Month Hijri value (for example "10-1").
     * Returns [day, month] or null when the value is empty or invalid.
     *
     * @return array{0:int,1:int}|null
     */
    public static function parseHijriDate(?string $value): ?array
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $parts = preg_split('/\s*[-\/]\s*/', trim($value));
        if (! $parts || count($parts) < 2 || ! ctype_digit($parts[0]) || ! ctype_digit($parts[1])) {
            return null;
        }

        $day = (int) $parts[0];
        $month = (int) $parts[1];
        if ($day < 1 || $day > 30 || $month < 1 || $month > 12) {
            return null;
        }

        return [$day, $month];
    }

    /**
     * Readable Islamic date from a Day-Month value, for example "10-1" => "10 Muharram".
     */
    public static function hijriDateLabel(?string $value, string $lang = 'en'): string
    {
        $parts = self::parseHijriDate($value);
        if (! $parts) {
            return $value ? (string) $value : '—';
        }

        [$day, $month] = $parts;

        if ($lang === 'gu') {
            $guDigits = ['૦', '૧', '૨', '૩', '૪', '૫', '૬', '૭', '૮', '૯'];
            $dayText = str_replace(range(0, 9), $guDigits, (string) $day).'મી';

            return $dayText.' '.self::HIJRI_MONTHS_GU[$month];
        }

        if ($lang === 'ar') {
            return $day.' '.self::HIJRI_MONTHS_AR[$month];
        }

        if ($lang === 'ur') {
            return $day.' '.self::HIJRI_MONTHS_UR[$month];
        }

        return $day.' '.self::HIJRI_MONTHS[$month];
    }

    /**
     * Available languages for selects.
     */
    public static function languages()
    {
        return self::db()->table('languages')->orderBy('name')->get();
    }
}
