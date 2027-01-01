#!/usr/bin/env python3
"""
Comprehensive re-scraper for duas.org - handles ALL page structures:
1. Pages with .dua-segment divs (newer mobile pages)
2. Older .htm pages with inline Arabic/transliteration/translation
3. Pages where content is in tables or other structures
"""

import sqlite3
import re
import os
import json
from datetime import datetime

DB_PATH = "/Users/alihusainsorathiya/Documents/projects/duasandaamalappcms/duas.org/duas.db"
URLS_PATH = "/Users/alihusainsorathiya/Documents/projects/duasandaamalappcms/duas.org/urls.txt"

CONFIG_PATH = "/Users/alihusainsorathiya/Documents/projects/duasandaamalappcms/duas.org/batch_config_v2.json"
import json as _json
with open(CONFIG_PATH, "r") as _f:
    _cfg = _json.load(_f)
BATCH_START = _cfg.get("batch_start", 0)
BATCH_SIZE = _cfg.get("batch_size", 30)

ARABIC_RANGE = "[" + chr(0x0600) + "-" + chr(0x06FF) + "]"

# Comprehensive extraction that handles all page structures
JS_EXTRACT_ALL = """
(function(){
    var result = {
        title: "", page_type: "dua", arabic_text: "", transliteration: "",
        translation: "", reference: "", segments: [], full_text: ""
    };
    
    var arabicRe = new RegExp("__ARABIC_RANGE__");
    
    // Get title
    var h1 = document.querySelector("h1, h2");
    if (h1) result.title = h1.textContent.trim();
    if (!result.title && document.title) result.title = document.title.replace(" - Duas.org", "").trim();

    // Detect page type
    var url = window.location.href;
    var text = document.body ? document.body.textContent : "";
    if (/ziyarat/i.test(url) || /ziaraat/i.test(text)) result.page_type = "ziyarat";
    else if (/salawat|salwaat|durood/i.test(url) || /[\u0635\u0627\u0644\u0648\u0627\u062a]/i.test(text)) result.page_type = "salawat";
    else if (/sahifa|sahife/i.test(url)) result.page_type = "sahifa";
    else if (/list|index/i.test(url)) result.page_type = "index";
    else result.page_type = "dua";

    // Try to find the main content area
    var card = document.querySelector(".dua-card") || document.querySelector("#dua-content") || document.body;
    var fullText = card.textContent.trim();
    result.full_text = fullText;

    // METHOD 1: Try .dua-segment divs (newer mobile pages)
    var segments = card.querySelectorAll(".dua-segment");
    if (segments.length > 0) {
        segments.forEach(function(seg){
            var segData = {arabic: "", transliteration: "", translation: "", full_text: ""};
            var arabicEl = seg.querySelector(".font-arabic, [class*='font-arabic']");
            if (!arabicEl) {
                var allEls = seg.querySelectorAll("p, div, span");
                for (var i = 0; i < allEls.length; i++) {
                    if (arabicRe.test(allEls[i].textContent)) { arabicEl = allEls[i]; break; }
                }
            }
            if (arabicEl) segData.arabic = arabicEl.textContent.trim();
            segData.full_text = seg.textContent.trim();
            result.segments.push(segData);
        });
        result.arabic_text = result.segments.map(function(s){ return s.arabic; }).filter(Boolean).join("\\n\\n");
    } else {
        // METHOD 2: Older pages - extract from structure
        // Look for common patterns: Arabic in blocks, transliteration, translation
        var arabicBlocks = [];
        var allElements = card.querySelectorAll("p, div, span, td, li");
        
        // Collect elements that contain Arabic
        var arabicElements = [];
        for (var i = 0; i < allElements.length; i++) {
            var t = allElements[i].textContent.trim();
            if (t && arabicRe.test(t) && t.length > 10) {
                arabicElements.push({el: allElements[i], text: t});
            }
        }
        
        if (arabicElements.length > 0) {
            // Extract Arabic from elements
            arabicElements.forEach(function(ae){
                // Get just the Arabic parts
                var parts = ae.text.split(/[\u0600-\u06FF\u0640-\u065F\s]+/);
                var arabicOnly = ae.text.replace(/[^\u0600-\u06FF\u0640-\u065F\s]/g, " ").replace(/\s+/g, " ").trim();
                if (arabicOnly.length > 5) {
                    arabicBlocks.push(arabicOnly);
                }
            });
            result.arabic_text = arabicBlocks.join("\\n\\n");
            
            // Create segments from arabic blocks
            arabicBlocks.forEach(function(ab, idx){
                result.segments.push({
                    arabic: ab,
                    transliteration: "",
                    translation: "",
                    full_text: ab
                });
            });
        } else {
            // METHOD 3: No Arabic detected - store full text as a segment
            result.segments.push({
                arabic: "",
                transliteration: "",
                translation: "",
                full_text: fullText.slice(0, 5000)
            });
        }
    }

    return result;
})()
""".replace("__ARABIC_RANGE__", ARABIC_RANGE)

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
        FOREIGN KEY (page_id) REFERENCES pages(id) ON DELETE CASCADE
    );
    CREATE INDEX IF NOT EXISTS idx_pages_url ON pages(url);
    CREATE INDEX IF NOT EXISTS idx_pages_type ON pages(page_type);
    CREATE INDEX IF NOT EXISTS idx_pages_title ON pages(title);
    CREATE INDEX IF NOT EXISTS idx_segments_page ON dua_segments(page_id);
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

# ---- Main execution ----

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

batch = content_urls[BATCH_START:BATCH_START + BATCH_SIZE]

print(f"Batch: {BATCH_START}-{BATCH_START + len(batch)} of {len(content_urls)} content URLs")

conn = sqlite3.connect(DB_PATH)
init_db(conn)
cur = conn.cursor()

# Initialize categories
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
no_content = 0

for i, url in enumerate(batch):
    global_idx = BATCH_START + i
    print(f"[{global_idx+1}/{len(content_urls)}] {url}")
    try:
        await navigate(url)
        await wait(2)
        data = await evaluate(JS_EXTRACT_ALL)
        data["url"] = url
        data["scraped_at"] = datetime.utcnow().isoformat()

        cat_slug = categorize_url(url)
        cat_id = cat_ids.get(cat_slug, cat_ids["other"])

        # Check if page has meaningful content
        has_arabic = bool(data.get("arabic_text","").strip())
        has_segments = len(data.get("segments",[])) > 0
        
        if not has_arabic and not has_segments:
            no_content += 1
            print(f"  -> WARNING: No Arabic content found")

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
        arabic_len = len(data.get("arabic_text",""))
        print(f"  -> '{title_disp[:60]}' ({data.get('page_type','dua')}) segs={len(data.get('segments',[]))} arabic_len={arabic_len}")

    except Exception as e:
        print(f"  ERROR: {e}")
        errors.append({"url": url, "error": str(e)})
        continue

conn.close()

print(f"\nBatch done! Scraped {len(results)} pages, {len(errors)} errors, {no_content} with no Arabic content.")
print(f"Progress: {BATCH_START + len(batch)}/{len(content_urls)}")