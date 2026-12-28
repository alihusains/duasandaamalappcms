# majmuo sync — complete reference

## 1. What "majmuo sync" does

`sync_majmuo.py` keeps a **local mirror** of majmuo.com content (`majmuo_duas`, `majmuo_dualines`) in sync, and records **pending changes** for a reviewer to apply/reject. It **never edits `item_translations` content** — approved rows stay untouched. Reviewers apply changes from the web app (Pending tab) or locally.

Pipeline:
1. Fetch the authoritative dua list from `duas.php`.
2. Compare each dua's meta fields with the stored mirror; determine "touched" duas (changed or new; or all if `--full`).
3. For touched duas, fetch fresh content lines from `dua.php?id=N`.
4. Upsert mirror rows; delete lines removed upstream.
5. For duas mapped to a local category, diff the current local item's line rows vs fresh lines and write `add`/`update`/`delete` rows into `majmuo_pending_changes`.
6. For new duas not yet mapped, write a `new_dua` pending row so reviewers can see them.
7. Record removed duas as `remove_dua` pending rows.
8. Update `majmuo_sync_state` (`last_sync`, `last_touched_count`).

Modes:
- `python3 sync_majmuo.py` — incremental (only meta-changed/new duas)
- `python3 sync_majmuo.py --full` — all duas (weekly)
- `python3 sync_majmuo.py --dry-run` — report only, no writes

DB target: local SQLite (`DNA_DB` or `dna_gu.sqlite`) or Turso via `TURSO_DATABASE_URL` + `TURSO_AUTH_TOKEN`.

## 2. majmuo.com API

**Base URL:** `https://majmuo.com/webservices/`

**Headers (use these to be safe):**
```
accept: application/json
accept-language: en-US,en;q=0.9
referer: https://majmuo.com/
user-agent: Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36
```
Cookie (`mj_recent=...; mj_set=...`) is **optional** — endpoints return the same data without it.

**Response shape (all endpoints):**
```json
{"status": "Success", "response": [ ... ]}
```

### 2.1 `GET duas.php` — authoritative dua list
- Returns ~2049 dua rows.
- Key fields used by sync (`DUA_META_FIELDS`):
  `dua_id`, `cat_id`, `sr_no`, `dua_name`, `dua_name_guj`, `dua_name_ar`, `dua_reference`, `dua_video`, `dua_pdf`, `dua_tags`, `dua_audio`, `dua_days`, `dua_dates`, `dua_time`, `dua_status`, `thumb`, `created_on`, `modified_on`
- Extra fields: `isFav`, `cat_links` (array of `{cat_id, sr_no}` — a dua can belong to multiple categories).
- `dua_audio` is a JSON string, e.g. `{"ar":"2_ar.mp3","tr":"2_guj.m4a"}`. Audio URL pattern: `https://majmuo.com/data/audio/<file>`.
- `dua_pdf`, `dua_video`, `thumb` are full URLs.

### 2.2 `GET dua.php?id=N` — content lines for one dua
- Returns a list of line rows (can be hundreds; dua 2 has 254).
- Fields: `cont_id`, `dua_id`, `cont_lineno`, `cont_action`, `cont_ar`, `cont_trans`, `cont_translit`, `cont_ref`, `created_on`, `modified_on`, `cont_status`.
- Semantics:
  - `cont_action` = instruction/info text (often Gujarati). When present, content fields are usually empty.
  - `cont_ar` / `cont_trans` / `cont_translit` = Arabic / Gujarati translation / transliteration content.
  - A row is "active" when `cont_status == 1`.
  - `cont_lineno` groups lines; multiple rows can share a lineno.
- `cont_trans`/`cont_translit` may be `null`.

### 2.3 `GET events.php?day=0&month=M` — events by Hijri month
- `month` = 1..12. Call once per month, dedupe by `ev_id`.
- Fields: `ev_id`, `ev_day`, `ev_month`, `ev_title`, `ev_desc` (HTML), `ev_type`.

### 2.4 `GET categories.php` — category tree
- Fields: `cat_id`, `cat_name`, `cat_name_en`, `cat_parent`, `cat_srno`, `created_on`, `modified_on`, `cat_status`.
- Top-level categories have `cat_parent = 0`.

### curl examples
```bash
BASE=https://majmuo.com/webservices
HDR=(-H "accept: application/json" -H "referer: https://majmuo.com/"
     -H "user-agent: Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36")
curl -s "$BASE/duas.php" "${HDR[@]}" | jq '.response | length'
curl -s "$BASE/dua.php?id=2" "${HDR[@]}" | jq '.response[0]'
curl -s "$BASE/events.php?day=0&month=1" "${HDR[@]}" | jq '.response | length'
curl -s "$BASE/categories.php" "${HDR[@]}" | jq '.response | length'
```

### Python fetch pattern (from `fetch_majmuo_dualines.py`)
```python
import json, subprocess, time

API = "https://majmuo.com/webservices/"
HEADERS = [
    "accept: application/json", "accept-language: en-US,en;q=0.9",
    "referer: https://majmuo.com/",
    "user-agent: Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36",
]

def api_get(url, retries=4):
    cmd = ["curl", "-s", "--max-time", "30", "-w", "\n%{http_code}", "--url", url]
    for h in HEADERS:
        cmd += ["-H", h]
    for attempt in range(retries):
        out = subprocess.run(cmd, capture_output=True, text=True)
        if out.returncode == 0:
            body, _, code = out.stdout.rpartition("\n")
            if code.strip() == "200":
                return json.loads(body)
        time.sleep(1.5 * (attempt + 1))
    raise RuntimeError(f"failed: {url}")

meta = api_get(API + "duas.php")["response"]   # list of duas
lines = api_get(API + "dua.php?id=2")["response"]  # list of cont rows
```
Use modest concurrency (4 workers), 4 retries, 1.5s backoff, 0.3s between event months.

## 3. Mirror / sync database schema

Tables created by `ensure_host_schema` + fetch scripts:

**`majmuo_duas`** — one row per dua (meta mirror). Columns: `dua_id PK, cat_id, sr_no, dua_name, dua_name_guj, dua_name_ar, dua_reference, dua_video, dua_pdf, dua_tags, dua_audio, dua_days, dua_dates, dua_time, dua_status, thumb, created_on, modified_on`.

**`majmuo_dualines`** — content lines. Columns: `cont_id PK, dua_id, cont_lineno, cont_action, cont_ar, cont_trans, cont_translit, cont_ref, created_on, modified_on, cont_status`. Index: `(dua_id, cont_lineno)`.

**`majmuo_local_map`** — mapping majmuo dua → local category/item. Columns: `dua_id PK, dua_name, dua_name_guj, local_category_id, local_item_id, local_title, score, matched_lines, matchable_lines, status (matched/partial/unmatched/no_content)`.

**`majmuo_pending_changes`** — review queue. Columns: `id, category_id, dua_id, cont_id, change_type (add|update|delete|new_dua|remove_dua), current_row_id, sequence, old_arabic, old_translation, old_transliteration, old_english, new_arabic, new_translation, new_transliteration, new_english, meta (JSON), status (pending|applied|rejected), batch_id, created_at`.

**`majmuo_sync_state`** — `key, value` (last_sync, last_touched_count).

**`majmuo_events`** — `ev_id PK, ev_day, ev_month, ev_title, ev_desc, ev_type`.

**Local content table (your DB's equivalent of `item_translations`)** needs at least: `id, category_id, sequence, language_title, arabic, translation, transliteration, english, is_line_by_line, majmuo_cont_id` (the last column links a line row to `majmuo_dualines.cont_id`). Sequence semantics: `0` = original HTML blob, `1` = blank/QA row, `>=2` = line rows.

## 4. Sync algorithm (detailed)

1. `data = api_get(API + "duas.php")`; `meta_rows = data["response"]`.
2. `fresh_ids = sorted({int(r["dua_id"]) for r in meta_rows})`; `fresh_meta_by_id`.
3. Load `local_map` (`majmuo_local_map` where `local_category_id IS NOT NULL`) and `old_meta` (`majmuo_duas`).
4. Determine `touched`:
   - `--full`: all `fresh_ids`.
   - default: ids where `meta_differs(old, fresh)` — compares all 15 `DUA_META_FIELDS` as strings (new duas included because old is None).
5. `removed = [did for did in old_meta if did not in fresh_meta_by_id]` → insert `remove_dua` pending row per removed dua (skip if already pending).
6. `batch_id = UTC timestamp YYYYMMDDTHHMMSSZ`.
7. For each touched dua:
   - `fresh_lines = fetch_line_list(did)` (dua.php).
   - Compute added/deleted/changed line counts vs stored mirror (for reporting).
   - If not dry-run:
     - if meta changed: `upsert_dua(db, meta)` (INSERT OR REPLACE).
     - if line changes or new: `upsert_lines(db, did, fresh_lines)` (upsert lines; delete cont_ids no longer present).
   - If mapped to a local category (`cat = local_map.get(did)`):
     - Check overlap: current item's `majmuo_cont_id` set vs fresh cont_ids. If item has rows but overlap == 0 → skip (this dua is not the current source).
     - `recompute_pending(db, cat, did, batch_id)`:
       - delete old pending rows for that category with status='pending'.
       - load current item line rows (seq >= 2).
       - match current rows → fresh cont_ids: first by stored `majmuo_cont_id`, then by content tuple `(ar, tr, tl, en)` (with normalization: if ar/tr/tl present, english is nulled).
       - For each fresh cont_id: if matched row's content differs → `update` pending row; if no match → `add`.
       - For each matched cont_id absent from fresh → `delete` pending row.
       - Returns count of pending rows written.
   - If unmapped:
     - new dua → write `new_dua` pending row (category_id null or suggested cat), with meta JSON `{dua_name, dua_name_guj, lines}`.
8. If not dry-run: write `majmuo_sync_state` last_sync/batch_id and last_touched_count.
9. Commit/close.

**Normalization rule (important):** `line_fields()`/`row_fields()` treat a row as content if any of ar/tr/tl is non-empty; in that case `english` is set to None. This is the mutual-exclusion invariant between content and instruction.

## 5. Mapping duas to your DB (optional, for pending-change review)

`map_duas_to_local.py` matches majmuo duas to your local items by 28/15-gram content hashing (Arabic normalized, Gujarati normalized). It writes `majmuo_local_map` with status `matched` (score ≥ 0.5) / `partial` (0.25–0.5) / `unmatched` / `no_content`. Only `matched` duas should drive line insertion.

`add_majmuo_lines.py` then inserts line rows for matched items (seq 2+, plus a blank seq-1 row), using `arabic_match.py` to confirm Arabic coverage.

## 6. Using the majmuo API for another database — minimal recipe

If you only need the data (no review workflow):

```python
import sqlite3, json, time
from concurrent.futures import ThreadPoolExecutor
# reuse api_get from above

conn = sqlite3.connect("mydb.sqlite")
cur = conn.cursor()
cur.execute("""CREATE TABLE IF NOT EXISTS majmuo_duas (
  dua_id INTEGER PRIMARY KEY, cat_id INTEGER, sr_no INTEGER,
  dua_name TEXT, dua_name_guj TEXT, dua_name_ar TEXT, dua_reference TEXT,
  dua_video TEXT, dua_pdf TEXT, dua_tags TEXT, dua_audio TEXT,
  dua_days TEXT, dua_dates TEXT, dua_time TEXT, dua_status INTEGER,
  thumb TEXT, created_on TEXT, modified_on TEXT)""")
cur.execute("""CREATE TABLE IF NOT EXISTS majmuo_dualines (
  cont_id INTEGER PRIMARY KEY, dua_id INTEGER NOT NULL, cont_lineno INTEGER NOT NULL,
  cont_action TEXT NOT NULL DEFAULT '', cont_ar TEXT NOT NULL DEFAULT '',
  cont_trans TEXT NOT NULL DEFAULT '', cont_translit TEXT NOT NULL DEFAULT '',
  cont_ref TEXT NOT NULL DEFAULT '', created_on TEXT, modified_on TEXT,
  cont_status INTEGER NOT NULL DEFAULT 1)""")
cur.execute("CREATE INDEX IF NOT EXISTS idx_dualines_dua ON majmuo_dualines (dua_id, cont_lineno)")

meta = api_get("https://majmuo.com/webservices/duas.php")["response"]
dua_ids = sorted({int(r["dua_id"]) for r in meta})

# fetch lines in parallel
all_lines = []
with ThreadPoolExecutor(max_workers=4) as ex:
    futs = {ex.submit(lambda i: api_get(f"https://majmuo.com/webservices/dua.php?id={i}")["response"], i): i for i in dua_ids}
    for f in futs:
        all_lines.extend(f.result() or [])

# store
cur.execute("DELETE FROM majmuo_duas")
cur.executemany("INSERT INTO majmuo_duas VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
    [(int(r["dua_id"]), int(r.get("cat_id") or 0), int(r.get("sr_no") or 0),
      r.get("dua_name") or "", r.get("dua_name_guj") or "", r.get("dua_name_ar") or "",
      r.get("dua_reference") or "", r.get("dua_video") or "", r.get("dua_pdf") or "",
      r.get("dua_tags") or "", r.get("dua_audio") or "", r.get("dua_days") or "",
      r.get("dua_dates") or "", r.get("dua_time") or "",
      int(r.get("dua_status") or 1), r.get("thumb") or "",
      r.get("created_on"), r.get("modified_on")) for r in meta])

cur.execute("DELETE FROM majmuo_dualines")
cur.executemany("INSERT INTO majmuo_dualines VALUES (?,?,?,?,?,?,?,?,?,?,?)",
    [(int(r["cont_id"]), int(r["dua_id"]), int(r.get("cont_lineno") or 0),
      r.get("cont_action") or "", r.get("cont_ar") or "", r.get("cont_trans") or "",
      r.get("cont_translit") or "", r.get("cont_ref") or "",
      r.get("created_on"), r.get("modified_on"),
      int(r.get("cont_status") or 1)) for r in all_lines])
conn.commit()
```

For events, loop `month in 1..12`: `api_get(f".../events.php?day=0&month={month}")`, dedupe by `ev_id`.

## 7. Gotchas

- `dua.php?id=N` can return a very large payload (hundreds of lines); use `--max-time 30`+.
- `cont_trans`/`cont_translit` can be `null` — coerce to `""`.
- Multiple duas can share content; `cat_links` lets a dua belong to several categories.
- `dua_audio` is a JSON string, not an object — parse it.
- `cont_status != 1` means inactive line — filter these out for active content.
- The API is public but be polite: 4 workers, retries with backoff, small sleeps.
- If you want the **review/sync workflow**, you also need the `majmuo_local_map` mapping (content-based matching) and the `item_translations`-style table with `majmuo_cont_id` linkage and sequence semantics.
- For Turso, use the HTTP pipeline (`POST /v2/pipeline`) with Bearer token, not libSQL native.