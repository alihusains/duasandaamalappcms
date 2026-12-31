# Flutter App Integration Guide — Playlists, Recordings & Slugs

This document explains the new CMS database changes and how the Flutter app should consume them.

**Data delivery model:** the app does not call an API for this content. The CMS exports a snapshot of `dna_gu_final.sqlite` and the app reads that SQLite file offline. All new tables live in that same database, and the export already includes them automatically.

---

## 1. What changed in the database

Database: `dna_gu_final.sqlite`

New tables:
- `playlists`
- `playlist_items`
- `category_recordings`
- `retired_slugs`

Modified table:
- `categories` — new nullable column `slug` (unique index `idx_categories_slug`)

All new tables/columns are additive. Older app versions that ignore them will keep working.

### 1.1 `playlists`

```sql
CREATE TABLE playlists (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    slug TEXT NOT NULL UNIQUE,
    title TEXT NOT NULL,             -- Gujarati title
    title_en TEXT,                   -- English title
    description TEXT,
    language_code TEXT NOT NULL DEFAULT 'gu',
    is_default INTEGER NOT NULL DEFAULT 0,  -- 1 = curated/starter playlist
    is_visible INTEGER NOT NULL DEFAULT 1,
    sequence INTEGER NOT NULL DEFAULT 0,
    cover_url TEXT,
    created_at TEXT,
    updated_at TEXT
);
```

Rules:
- Show only `is_visible = 1`.
- Order by `sequence ASC, id ASC`.
- `slug` is stable and URL-safe; use it for deep links, not `title` or `id`.
- `is_default = 1` means a CMS-curated/starter playlist. User-created playlists should live locally in the app and not be written back into this read-only DB.

### 1.2 `playlist_items`

```sql
CREATE TABLE playlist_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    playlist_id INTEGER NOT NULL,
    sequence INTEGER NOT NULL DEFAULT 0,
    title TEXT NOT NULL,             -- Gujarati title
    title_en TEXT,
    audio_url TEXT NOT NULL,         -- full playable URL (snapshot)
    source_type TEXT NOT NULL DEFAULT 'custom',
        -- category | item | quran_sura | quran_juz | custom
    source_id TEXT,                 -- traceability only, e.g. "120", "62:3248-3295", "36"
    reciter TEXT,
    duration_ms INTEGER,
    is_visible INTEGER NOT NULL DEFAULT 1,
    created_at TEXT,
    updated_at TEXT
);
```

Rules:
- Query: `WHERE playlist_id = ? AND is_visible = 1 ORDER BY sequence ASC, id ASC`.
- Build the playback queue directly from `audio_url`; do **not** resolve `source_type`/`source_id` at playback time. They are references for traceability and future admin tools.
- `audio_url` is a snapshot taken when the track was added. It can point to any host (our CDN, media library, or Shia Companion's public bucket for Ramazan tracks).
- **Multiple audios per content are supported:** the same `source_type` + `source_id` can appear in multiple rows with different `audio_url` and `reciter`. Example: Ziyarat Ashura by Ali Fani and by ShakerNejad are two rows. If the app wants a "choose recording" UI for a zikr, see section 2.
- Do not deduplicate by `source_id`; deduplicate only by `playlist_items.id` if needed.
- Skip any row with an empty `audio_url` (the CMS currently requires it, but guard anyway).

### 1.3 Categories that now have audio (newly added)

The following high-demand categories previously had no `audio_url` and now have recordings:

| Category ID | English name | Primary audio URL | Reciter |
|---|---|---|---|
| 289 | Namaz E Shab (Tahajjud) | `https://mp3.duas.org/Sahifa%20Sajjadia/sahifasajjadia-32nightprayer.mp3` | Unknown (duas.org) |
| 205 | After Fajr Prayer | `https://audio.shiacompanion.app/dua_after_fajr_ali_alizadeh_96k.mp3` | Ali Alizadeh |
| 672 | Ayat al Kursi | `https://audio.shiacompanion.app/ayat_al-kursi_shakernejad_96k.mp3` | Hamed Shakernejad |
| 42 | Daily Amaal and Duas of Rajab | `https://audio.shiacompanion.app/rajab_dua_khaab_alwafidun_musawi_96k.mp3` | Sayyid Mustafa Al-Musawi |

Category 42 also has a second recording (`https://mp3.duas.org/Rajabamal/Khabalwaafidon.mp3`, duas.org).

**No audio found** for `Namaz E Ghofayla` (category 284) — no public recording was located for this prayer. The category remains audio-less; if one is found later, add it via CMS → Recordings.

### 1.4 Multilingual translations

The CMS now supports multilingual content via translation tables that keep the same category/subcategory structure for all languages.

#### `category_translations`

```sql
CREATE TABLE category_translations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    category_id INTEGER NOT NULL,
    language_code TEXT NOT NULL,   -- gu, en, ur, ar, fr, fa, ro, az
    name TEXT NOT NULL,            -- category name in that language
    created_at TEXT,
    updated_at TEXT,
    UNIQUE(category_id, language_code)
);
```

Supported languages (from `languages` table):

| Code | Name | RTL |
|---|---|---|
| gu | Gujarati | No |
| en | English | No |
| ur | Urdu | Yes |
| ar | Arabic | Yes |
| fr | French | No |
| fa | Persian | Yes |
| ro | Roman Urdu | No |
| az | Azerbaijani | No |

Coverage:
- **gu**: all 1,120 categories (from `categories.lang_name`)
- **en**: all 1,120 categories (from `categories.english_name`)
- **ur, ar, fa**: 134 matched categories (from ShiaCompanion zikr_i18n)
- **fr**: 132 matched categories

#### `playlist_translations`

```sql
CREATE TABLE playlist_translations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    playlist_id INTEGER NOT NULL,
    language_code TEXT NOT NULL,
    title TEXT NOT NULL,
    description TEXT,
    created_at TEXT,
    updated_at TEXT,
    UNIQUE(playlist_id, language_code)
);
```

#### `playlist_item_translations`

```sql
CREATE TABLE playlist_item_translations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    playlist_item_id INTEGER NOT NULL,
    language_code TEXT NOT NULL,
    title TEXT NOT NULL,
    created_at TEXT,
    updated_at TEXT,
    UNIQUE(playlist_item_id, language_code)
);
```

#### Querying translations

```sql
-- Category name in user's language (fallback to Gujarati)
SELECT COALESCE(
    (SELECT name FROM category_translations WHERE category_id = c.id AND language_code = ?),
    c.lang_name
) AS display_name
FROM categories c WHERE c.id = ?;

-- All translations for a category
SELECT language_code, name FROM category_translations WHERE category_id = ?;

-- Playlist title in user's language
SELECT COALESCE(
    (SELECT title FROM playlist_translations WHERE playlist_id = p.id AND language_code = ?),
    p.title
) AS display_title
FROM playlists p WHERE p.id = ?;
```

#### Best practices for the Flutter app
- Store the user's preferred language code (default: `gu`).
- Always fall back to `gu` if a translation is missing for the user's language.
- Use `COALESCE` in SQL queries to handle fallback automatically.
- For RTL languages (ur, ar, fa), set text direction accordingly in the UI.
- The `languages` table includes an `is_rtl` flag for this purpose.
- Category structure (IDs, parent/child relationships) is identical across all languages — only the display name changes.

### 1.5 `category_recordings`

Extra recordings for a category/zikr, beyond the legacy `categories.audio_url`.

```sql
CREATE TABLE category_recordings (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    category_id INTEGER NOT NULL,
    label TEXT,
    reciter TEXT,
    audio_url TEXT NOT NULL,
    duration_ms INTEGER,
    is_primary INTEGER NOT NULL DEFAULT 0,
    is_visible INTEGER NOT NULL DEFAULT 1,
    sequence INTEGER NOT NULL DEFAULT 0,
    created_at TEXT,
    updated_at TEXT
);
```

To get every playable recording for a category, merge:
1. `categories.audio_url` (legacy primary, if non-empty)
2. `category_recordings` where `category_id = ? AND is_visible = 1`, ordered by `is_primary DESC, sequence ASC, id ASC`
3. Optionally audio entries from `media_links` + `media_assets` + `media_files` (owner_type `category`) — the CMS Playlists picker also includes these.

Deduplicate by `audio_url`. Use `reciter` (or `label`) as the UI label and the lock-screen artist.

### 1.4 Slugs and retired slugs

```sql
-- Existing table, new column:
ALTER TABLE categories ADD COLUMN slug TEXT;
CREATE UNIQUE INDEX idx_categories_slug ON categories (slug);

CREATE TABLE retired_slugs (
    slug TEXT PRIMARY KEY,
    category_id INTEGER NOT NULL,
    created_at TEXT
);
```

Deep-link resolution order:
1. `categories.slug = ?` → open category with that row’s `id`.
2. Else `retired_slugs.slug = ?` → open category `category_id` (old link redirects permanently).
3. Else fall back to existing legacy resolution (`legacy_bookmark_map`) or show not-found.

Slugs are assigned from the CMS (**CMS → Slugs**). The client must not generate slugs. A slug change automatically retires the previous slug.

---

## 2. Suggested Dart data layer

Add a small read-only layer over the opened SQLite database. Example models:

```dart
class PlaylistRecord {
  final int id;
  final String slug;
  final String title;
  final String? titleEn;
  final String? description;
  final String? coverUrl;
  final bool isDefault;
  final int sequence;

  const PlaylistRecord({
    required this.id,
    required this.slug,
    required this.title,
    this.titleEn,
    this.description,
    this.coverUrl,
    this.isDefault = false,
    required this.sequence,
  });
}

class PlaylistTrack {
  final int id;
  final int playlistId;
  final int sequence;
  final String title;
  final String? titleEn;
  final String audioUrl;
  final String sourceType;
  final String? sourceId;
  final String? reciter;
  final int? durationMs;

  const PlaylistTrack({
    required this.id,
    required this.playlistId,
    required this.sequence,
    required this.title,
    this.titleEn,
    required this.audioUrl,
    required this.sourceType,
    this.sourceId,
    this.reciter,
    this.durationMs,
  });
}
```

Queries:

```sql
-- Playlists
SELECT id, slug, title, title_en, description, cover_url, is_default, sequence
FROM playlists
WHERE is_visible = 1
ORDER BY sequence ASC, id ASC;

-- Tracks of one playlist
SELECT id, playlist_id, sequence, title, title_en, audio_url,
       source_type, source_id, reciter, duration_ms
FROM playlist_items
WHERE playlist_id = ? AND is_visible = 1
ORDER BY sequence ASC, id ASC;

-- Extra recordings for a category
SELECT id, label, reciter, audio_url, duration_ms, is_primary
FROM category_recordings
WHERE category_id = ? AND is_visible = 1
ORDER BY is_primary DESC, sequence ASC, id ASC;

-- Resolve a deep link slug
SELECT id FROM categories WHERE slug = ?
UNION ALL
SELECT category_id AS id FROM retired_slugs WHERE slug = ?
LIMIT 1;
```

**Backward compatibility:** before querying new tables/columns, check `sqlite_master` / `PRAGMA table_info` because a user may still have an older exported DB. If `playlists` is missing, show no starter playlists; if `categories.slug` is missing, treat slugs as unavailable.

---

## 3. Starter playlists currently in the CMS

Seeded from Google Analytics demand and available audio:

| slug | English | Tracks |
|---|---|---|
| `daily-surahs` | Daily Surahs | Surah Yasin, Waqiah, Mulk, Rahman |
| `morning` | Morning | Dua Ahad, Ziyarat Ashura, Ziyarat Aale Yasin, Ziyarat Jamea Kabira, Ziyarat Aminullah |
| `thursday-night` | Thursday Night | Ziyarat Warisa, Dua Kumayl, Ziyarat Imam Husain (Shabe Juma) |
| `friday` | Friday | Dua Nudbah, Dua Simaat, Surah Jumuah |
| `rajab` | Rajab | Ziyarat Mahe Rajab, Munajaat Imam Ali, Dua Kumayl, Dua Nudbah, Dua Tawassul |
| `ramazan-nights` | Mahe Ramazan Nights | Dua Iftitah, Ya Uddati |
| `ramazan-suhoor` | Mahe Ramazan Suhoor | Dua Sahar (Ya Mafzai), Dua Baha, Dua Abu Hamza Thumali |

Ramazan/Suhoor tracks are now **mirrored locally** in the CMS storage (`storage/app/public/audio/ramazan/`) and served at `/storage/audio/ramazan/<filename>.mp3`. The `playlist_items.audio_url` values use **relative paths** (`/storage/audio/ramazan/...`) instead of external URLs.

The Flutter app must resolve these relative paths against the CMS base URL (configurable). If the app is fully offline, bundle these 5 files as app assets and map the relative path to the bundled asset.

Files mirrored:
- `dua_iftitah_96k.mp3` (14.2 MB)
- `aa13_sahar-3ya-uddate.mp3` (15.3 MB)
- `aa16_ya-mafzai.mp3` (540 KB)
- `dua_baha_96k.mp3` (7.4 MB)
- `dua_abu_hamza_thumali_96k.mp3` (58.2 MB)

Original external URLs (Shia Companion) are preserved in the CMS recording metadata if a fallback is needed.

---

## 4. Integration best practices for the Flutter app

### 4.0 Resolving audio URLs (important)

Audio URLs in `playlist_items.audio_url` and `category_recordings.audio_url` can be:
- **Absolute** (`https://...`): fetch directly.
- **Relative** (`/storage/audio/...`): resolve against the CMS base URL (e.g., `https://your-cms-domain.com/storage/audio/...`).

The app should check `Uri.parse(url).isAbsolute`. If not absolute, prepend the configured CMS base URL. If the app is fully offline, bundle the mirrored files as assets and map relative paths to local asset paths.

### 4.1 Reading the database
- Open the exported DB read-only. Never write to CMS tables.
- Query on a background isolate (`compute`/`Isolate.run`) if using `sqflite`; do not block the UI thread.
- Cache parsed playlists in memory and refresh when the DB snapshot is replaced.
- Use `db_meta.content_version` (if present) to detect a new export and re-read.

### 4.2 Starter playlists vs user playlists
- Treat `playlists` / `playlist_items` as the **starter/curated catalogue**.
- Store user edits, renames, reorderings and user-created playlists locally (SharedPreferences/JSON or a local user table), keyed by playlist `slug` or item `id`.
- A good pattern: on first launch, copy visible starter playlists into the local store (mark them `seeded`), then let the user edit/delete them freely. Do not copy deleted starters back unless you explicitly version starter content.
- If a starter playlist's `slug` already exists locally, merge only when the user has not modified it (compare a `sourceUpdatedAt` or track a `seededVersion`).

### 4.3 Playback queue
- Flatten each playlist to an ordered queue of `PlaylistTrack`s; every row is one playable audio item.
- Support background playback and lock-screen metadata:
  - title: `title_en` when the app language is English, else `title`
  - album/playlist: playlist `title_en` / `title`
  - artist: `reciter` (fallback to app name)
- Implement next/previous, repeat-all, pause/resume, and skip-on-error. If one URL fails, do not stop the whole queue; skip to the next track (limit consecutive skips).
- Preload/cache the next track if using a streaming player. Respect `is_downloadable` on media assets if offline downloads are supported.
- For multiple rows with the same `source_id`, play them in `sequence` order. If you want per-zikr artist selection instead, group by `(source_type, source_id)` and let the user pick which recording row(s) to keep.

### 4.4 Multiple recordings / reciters
- Use `category_recordings` + `categories.audio_url` + media audio to offer a recording chooser in the zikr detail screen.
- Persist the chosen recording by `audio_url` (or by the recording row `id` plus a URL fallback), similar to how a playlist remembers a chosen track.
- Default order: primary recording first, then `sequence`, then `id`.
- Always display a fallback if a saved URL is no longer present in the latest export.

### 4.5 Slugs and deep links
- Treat `categories.slug` as immutable for a given link target; only the CMS changes it.
- On incoming deep link: resolve active `slug` first, then `retired_slugs`, then existing legacy ID mapping.
- Prefer slugs in share links (`/dua/<slug>`), but keep numeric `id` support for old links/bookmarks.
- Preserve existing `legacy_bookmark_map` handling for old app bookmarks.

### 4.6 Safety and edge cases
- `audio_url` may be `http://` or `https://`; prefer `https://` and allow only safe URL schemes in your player.
- `duration_ms` can be `NULL`; let the player obtain duration from the file.
- `title` is required; `title_en` may be null → fall back to `title`.
- `reciter` may be null → show app/playlist name or hide the artist line.
- `is_visible = 0` rows must never be shown or queued.
- Handle empty playlists gracefully (hide or disable play button).

---

## 5. CMS-side reference (for maintainers)

New admin pages:
- **CMS → Playlists** (`/admin/cms/playlists`) — create/edit/delete playlists, manage tracks, add starter playlists, choose from category/Quran audio or paste a custom URL.
- **CMS → Recordings** (`/admin/cms/recordings`) — add/edit/delete alternate reciter recordings for a category.
- **CMS → Slugs** (`/admin/cms/slugs`) — set category slugs and manage retired-slug redirects.

Key files:
- `app/Services/PlaylistService.php` — playlist schema, audio candidate resolution, starter seed.
- `app/Services/RecordingService.php` — extra recordings schema and lookup.
- `app/Services/SlugService.php` — slug + retired slug logic.
- `app/Http/Controllers/Cms/PlaylistController.php`
- `app/Http/Controllers/Cms/RecordingController.php`
- `app/Http/Controllers/Cms/SlugController.php`
- `resources/views/cms/playlists/*`, `resources/views/cms/recordings/*`, `resources/views/cms/slugs/*`
- `tests/Feature/PlaylistUiTest.php`, `tests/Feature/CmsRecordingsSlugsTest.php`

All new tables/columns are exported automatically by the existing **CMS → Backup & Export** snapshot flow. No app-facing HTTP API exists for these features; the exported SQLite file is the contract.
