"""Import ayatwise_audio from quran_final values JSON into the app DB.
Usage: import_ayatwise_audio.py <db> <quran_final_values.json> <creator_slug> <creator_name_en>
Creates/uses creator + 'quran-ayatwise' collection (expected 6236),
one media_asset per ayat linked owner_type='quran_ayat', owner_id=ayat_id.
Safe to re-run: existing URLs are reused, links are INSERT OR IGNORE.
When all 6236 are present the collection becomes visible.
"""
import json, sqlite3, sys
from urllib.parse import urlparse, unquote
db, sheet, slug, name = sys.argv[1:5]
rows = json.load(open(sheet, encoding="utf-8"))
header, data = rows[0], rows[1:]
idx = {h: i for i, h in enumerate(header)}
def v(r, c):
    i = idx[c]
    return r[i].strip() if i < len(r) and isinstance(r[i], str) else ""
con = sqlite3.connect(db); cur = con.cursor()
cur.execute("INSERT OR IGNORE INTO media_creators(creator_type,name_en,slug) VALUES('reciter',?,?)", (name, slug))
creator_id = cur.execute("SELECT id FROM media_creators WHERE slug=?", (slug,)).fetchone()[0]
cur.execute("INSERT OR IGNORE INTO media_collections(slug,title,creator_id,content_type,recording_scope,"
            "expected_count,sequence,is_visible) VALUES('quran-ayatwise','Quran ayat-wise',?,'quran','ayat',6236,5,0)",
            (creator_id,))
col_id = cur.execute("SELECT id FROM media_collections WHERE slug='quran-ayatwise'").fetchone()[0]
cur.execute("UPDATE media_collections SET creator_id=? WHERE id=?", (creator_id, col_id))
filled = 0
for r in data:
    url = v(r, 'ayatwise_audio')
    if not url:
        continue
    filled += 1
    ayat_id = int(v(r, 'id'))
    row = cur.execute("SELECT asset_id FROM media_files WHERE source_url=?", (url,)).fetchone()
    if row:
        aid = row[0]
    else:
        cur.execute("INSERT INTO media_assets(media_type,title,language_code,creator_id,recording_scope)"
                    " VALUES('audio',?,'gu',?,'ayat')",
                    (f"{v(r,'sura_name_guj')} {v(r,'sura_id')}:{v(r,'ayat_no')}", creator_id))
        aid = cur.lastrowid
        ext = urlparse(url).path.rsplit('.', 1)[-1].lower()
        cur.execute("INSERT INTO media_files(asset_id,source_url,local_filename,mime_type,file_ext)"
                    " VALUES(?,?,?,'audio/mpeg',?)",
                    (aid, url, unquote(urlparse(url).path.rsplit('/', 1)[-1]), ext))
    cur.execute("INSERT OR IGNORE INTO media_links(asset_id,owner_type,owner_id,role,sequence)"
                " VALUES(?,'quran_ayat',?,'primary',?)", (aid, ayat_id, ayat_id))
    cur.execute("INSERT OR IGNORE INTO media_collection_items(collection_id,asset_id,sequence) VALUES(?,?,?)",
                (col_id, aid, ayat_id))
count = cur.execute("SELECT COUNT(*) FROM media_collection_items WHERE collection_id=?", (col_id,)).fetchone()[0]
if count >= 6236:
    cur.execute("UPDATE media_collections SET is_visible=1,title='Quran ayat-wise' WHERE id=?", (col_id,))
    cur.execute("INSERT OR REPLACE INTO db_meta(key,value) VALUES('ayatwise_audio_status','complete')")
con.commit()
print(f"ayatwise filled in sheet: {filled}, in collection: {count}/6236")
