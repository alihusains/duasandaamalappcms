#!/usr/bin/env python3
"""
Complete scraper for duas.org - runs inside openbrowser-ai -c context.
Reads urls.txt, scrapes each page, stores structured data in SQLite.
All top-level code is async (wrapped by openbrowser-ai -c).
"""

import sqlite3
import re
import os
import json
from datetime import datetime

DB_PATH = "/Users/alihusainsorathiya/Documents/projects/duasandaamalappcms/duas.org/duas.db"
URLS_PATH = "/Users/alihusainsorathiya/Documents/projects/duasandaamalappcms/duas.org/urls.txt"

JS_EXTRACT_DUA = """
(function(){
    var result = {
        title: "", page_type: "dua", arabic_text: "", transliteration: "",
        translation: "", reference: "", segments: [], full_text: ""
    };
    var h1 = document.querySelector("h1, h2");
    if (h1) result.title = h1.textContent.trim();
    if (!result.title && document.title) result.title = document.title.replace(" - Duas.org", "").trim();

    var url = window.location.href;
    var text = document.body ? document.body.textContent : "";

    if (/ziyarat/i.test(url) || /ziaraat/i.test(text)) result.page_type = "ziyarat";
    else if (/salawat|salwaat|durood/i.test(url) || /[\u0635\u0627\u0644\u0648\u0627\u062a]/i.test(text)) result.page_type = "salawat";
    else if (/sahifa|sahife/i.test(url)) result.page_type = "sahifa";
    else if (/list|index/i.test(url)) result.page_type = "index";
    else result.page_type = "dua";

    var card = document.querySelector(".dua-card") || document.querySelector("#dua-content") || document.body;
    var segments = card.querySelectorAll(".dua-segment");
    
    if (segments.length > 0) {
        segments.forEach(function(seg){
            var segData = {arabic: "", transliteration: "", translation: ""};
            var arabicEl = seg.querySelector(".font-arabic, [class*='font-arabic']");
            if (!arabicEl) {
                var allEls = seg.querySelectorAll("p, div, span");
                for (var i = 0; i < allEls.length; i++) {
                    if (/[\u0600-\u06FF]/.test(allEls[i].textContent)) {
                        arabicEl = allEls[i]; break;
                    }
                }
            }
            if (arabicEl) segData.arabic = arabicEl.textContent.trim();

            var full = seg.textContent.trim();
            var nonArab = full.replace(/[\u0600-\u06FF\u0640-\u065F\u00A0\s]/g, "").trim();
            segData.full_text = full;
            result.segments.push(segData);
        });
        result.arabic_text = result.segments.map(function(s){ return s.arabic; }).filter(Boolean).join("\n\n");
        result.full_text = card.textContent.trim();
    } else {
        result.full_text = card.textContent.trim();
    }

    return result;
})()
"""

def normalize_url(url):
    url = url.strip()
    if not url:
        return None
    if url.startswith("//"):
        url = "https:" + url
    url = re.sub(r"https://www\.duas\.org//+", "https://www.duas.org/", url)
    url = re.sub(r"https://duas\.org//+", "https://www.duas.org/", url)
    url = url.replace("http://www.duas.org", "https://www.duas.org")
    url = url.replace("https://duas.org", "https://www.duas.org")
    url = url.replace("http://duas.org", "https://www.duas.org")
    url = url.split("#")[0]
    if len(url) > len("https://www.duas.org/"):
        url = url.rstrip("/")
    return url

def init_db(conn):
    cur = conn.cursor()
    cur.executescript("""
    PRAGMA journal_mode=WAL;
    PRAGMA synchronous=NORMAL;

    CREATE TABLE IF NOT EXISTS categories (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        slug TEXT NOT NULL UNIQUE,
        parent_id INTEGER
    );

    CREATE TABLE IF NOT EXISTS pages (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        url TEXT NOT NULL UNIQUE,
        title TEXT,
        page_type TEXT DEFAULT 'dua',
        category_id INTEGER,
        arabic_text TEXT,
        transliteration TEXT,
        translation TEXT,
        reference TEXT,
        full_text TEXT,
        segment_count INTEGER DEFAULT 0,
        scraped_at TEXT
    );

    CREATE TABLE IF NOT EXISTS dua_segments (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        page_id INTEGER NOT NULL,
        segment_order INTEGER DEFAULT 0,
        arabic TEXT,
        transliteration TEXT,
        translation TEXT,
        full_text TEXT,
        FOREIGN KEY (page_id) REFERENCES pages(id)
    );

    CREATE INDEX IF NOT EXISTS idx_pages_url ON pages(url);
    CREATE INDEX IF NOT EXISTS idx_pages_type ON pages(page_type);
    CREATE INDEX IF NOT EXISTS idx_pages_category ON pages(category_id);
    CREATE INDEX IF NOT EXISTS idx_pages_title ON pages(title);
    CREATE INDEX IF NOT EXISTS idx_segments_page ON dua_segments(page_id);
    CREATE INDEX IF NOT EXISTS idx_segments_arabic ON dua_segments(arabic);
    """)
    conn.commit()

def categorize_url(url):
    url_lower = url.lower()
    if "ziyarat" in url_lower or "ziaraat" in url_lower: return "ziyarat"
    if "sahifa" in url_lower or "sahife" in url_lower: return "sahifa"
    if "salawat" in url_lower or "salwaat" in url_lower or "durood" in url_lower: return "salawat"
    if "taqibat" in url_lower or "taqeeb" in url_lower: return "taqibat"
    if "rajab" in url_lower: return "rajab"
    if "shaban" in url_lower: return "shaban"
    if "ramadan" in url_lower: return "ramadan"
    if "muharram" in url_lower or "ashura" in url_lower or "arbaeen" in url_lower: return "muharram"
    if "dua" in url_lower: return "dua"
    return "other"

# ---- Main execution (async context) ----

with open(URLS_PATH, "r") as f:
    raw_urls = [line.strip() for line in f if line.strip()]

seen = set()
urls = []
for u in raw_urls:
    nu = normalize_url(u)
    if nu and nu not in seen:
        seen.add(nu)
        urls.append(nu)

skip_patterns = [
    "search.html", "my-favorites.html", "hijri-events-calendar",
    "about-us.html", "appsduas.html", "articlesbooks.htm", "duabooks/",
    "WF-PPT/", "list.html", "list?q=", "index-mobile-", "index.v1.html",
    "index.html$", "sahifas-ahlulbayt", "Sahife%20Zehra", "SahifaMahdi/",
    "Sahraz/", "hindiduas.org", "nahjulbalagha.duas.org", "quran.duas.org/",
    "ziaraat.org/", "weekday-mp3.html", "Calendar.html",
    "mobile/about-us.html", "mobile/weekday", "mobile/weekday-mp3"
]
content_urls = [u for u in urls if not any(p in u for p in skip_patterns)]

print(f"Total URLs: {len(urls)}")
print(f"Content URLs to scrape: {len(content_urls)}")

conn = sqlite3.connect(DB_PATH)
init_db(conn)
cur = conn.cursor()

cats = [("dua","dua",None),("ziyarat","ziyarat",None),("sahifa","sahifa",None),
        ("salawat","salawat",None),("taqibat","taqibat",None),("rajab","rajab",None),
        ("shaban","shaban",None),("ramadan","ramadan",None),("muharram","muharram",None),
        ("other","other",None)]
cat_ids = {}
for name, slug, parent in cats:
    cur.execute("INSERT OR IGNORE INTO categories (name, slug, parent_id) VALUES (?,?,?)", (name, slug, parent))
    cur.execute("SELECT id FROM categories WHERE slug = ?", (slug,))
    cat_ids[slug] = cur.fetchone()[0]
conn.commit()

results = []
errors = []

for i, url in enumerate(content_urls):
    print(f"[{i+1}/{len(content_urls)}] {url}")
    try:
        await navigate(url)
        await wait(2)
        
        data = await evaluate(JS_EXTRACT_DUA)
        data["url"] = url
        data["scraped_at"] = datetime.utcnow().isoformat()

        cat_slug = categorize_url(url)
        cat_id = cat_ids.get(cat_slug, cat_ids["other"])

        cur.execute("""
            INSERT OR REPLACE INTO pages
            (url, title, page_type, category_id, arabic_text, transliteration,
             translation, reference, full_text, segment_count, scraped_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        """, (
            data["url"], data.get("title",""), data.get("page_type","dua"), cat_id,
            data.get("arabic_text",""), data.get("transliteration",""),
            data.get("translation",""), data.get("reference",""),
            data.get("full_text",""), len(data.get("segments",[])),
            data["scraped_at"]
        ))
        page_id = cur.lastrowid

        for j, seg in enumerate(data.get("segments",[])):
            cur.execute("""
                INSERT INTO dua_segments
                (page_id, segment_order, arabic, transliteration, translation, full_text)
                VALUES (?, ?, ?, ?, ?, ?)
            """, (page_id, j, seg.get("arabic",""), seg.get("transliteration",""),
                  seg.get("translation",""), seg.get("full_text","")))

        conn.commit()
        results.append(data)

        title_disp = data.get("title","") or "(no title)"
        print(f"  -> '{title_disp[:60]}' ({data.get('page_type','dua')}) segs={len(data.get('segments',[]))}")

    except Exception as e:
        print(f"  ERROR: {e}")
        errors.append({"url": url, "error": str(e)})
        continue

conn.close()

with open(os.path.join(os.path.dirname(DB_PATH), "scraped_data.json"), "w") as f:
    json.dump({"results": results, "errors": errors}, f, indent=2, ensure_ascii=False)

print(f"\nDone! Scraped {len(results)} pages, {len(errors)} errors.")
print(f"Database: {DB_PATH}")