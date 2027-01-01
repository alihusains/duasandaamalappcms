# Duas.org Scraped Database

This folder contains a complete scrape of [https://www.duas.org/](https://www.duas.org/) — an Islamic dua and ziyarat resource site — organized into an optimized SQLite database.

## Contents

| File | Description |
|------|-------------|
| `urls.txt` | 447 discovered HTML page URLs from duas.org |
| `duas.db` | Raw SQLite database (380 pages, 46,437 segments) |
| `duas_optimized.db` | Optimized SQLite database with FTS5 full-text search |
| `scraped_data.json` | Raw JSON export of all scraped page data |
| `scraper_v2.py` | Comprehensive scraper v2 (handles all page structures) |
| `batch_config_v2.json` | Batch configuration file |

## Database Schema

### `duas_optimized.db` (recommended)

**`categories`** — Content categories (dua, ziyarat, sahifa, salawat, taqibat, rajab, shaban, ramadan, muharram, other)

**`pages`** — One row per scraped page:
- `url`, `title`, `page_type`, `category_id`
- `arabic_text`, `transliteration`, `translation`, `reference`
- `full_text`, `segment_count`, `scraped_at`

**`segments`** — One row per verse/segment within a page:
- `page_id`, `segment_order`, `arabic`, `transliteration`, `translation`, `full_text`

**`tags` / `page_tags`** — Tag-based cross-referencing

**`pages_fts`** — FTS5 virtual table for full-text search on `title`, `arabic_text`, `translation`

## Statistics

- **380 pages** scraped from duas.org
- **46,437 segments** (individual dua verses/ziyarat passages)
- **10 categories**, **9 tags**
- Categories: salawat (246), ziyarat (87), dua (42), index (3), sahifa (2)
- Pages with Arabic text: 328 of 380

## Example Queries

```sql
-- Full-text search
SELECT p.title, p.url FROM pages_fts fts
JOIN pages p ON p.id = fts.rowid
WHERE pages_fts MATCH 'Kumayl';

-- All ziyarat pages
SELECT title, url FROM pages WHERE page_type = 'ziyarat';

-- Pages with most segments
SELECT title, segment_count FROM pages ORDER BY segment_count DESC LIMIT 10;

-- Segments of a specific dua
SELECT segment_order, arabic FROM segments
WHERE page_id = (SELECT id FROM pages WHERE title = 'Dua Kumayl')
ORDER BY segment_order;
```

## Scraping Method

- Site structure discovered via browser-based link extraction from homepage, dua-sections, ziyarat, ahlulbayt, and index pages (447 HTML URLs found)
- Each page visited and parsed with JavaScript DOM extraction using **scraper v2**, which handles **all page structures**:
  - Newer mobile pages with `.dua-segment` div structure
  - Older `.htm` pages with inline Arabic/transliteration/translation
  - Pages with content in tables or other structures
- Arabic text detected via Unicode range `\u0600-\u06FF` and extracted per segment
- Rate-limited batching (30 pages per batch) to avoid overwhelming the server
