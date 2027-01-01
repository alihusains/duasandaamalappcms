#!/usr/bin/env python3
"""Consolidate fetched GA4 JSON files into a single dashboard_data.json."""
import json, os, shutil
from datetime import datetime, timezone

DATA_DIR = os.path.dirname(os.path.abspath(__file__)) + "/data"
OUT = os.path.join(os.path.dirname(DATA_DIR), "dashboard_data.json")

def load(name):
    """Load a report file, following composio's outputFilePath indirection."""
    path = os.path.join(DATA_DIR, f"{name}.json")
    d = json.load(open(path))
    p = d.get("outputFilePath")
    if p and os.path.exists(p):
        full = os.path.join(DATA_DIR, f"{name}_full.json")
        shutil.copy(p, full)
        d = json.load(open(full))
    return d.get("data", {}) or {}

def rows_of(name):
    return load(name).get("rows", [])

def dim(r, i=0):
    return r["dimensionValues"][i]["value"]

def mets(r):
    return [m["value"] for m in r["metricValues"]]

def fnum(s):
    try:
        return float(s)
    except (TypeError, ValueError):
        return 0.0

def inum(s):
    try:
        return int(float(s))
    except (TypeError, ValueError):
        return 0

MONTHS = ["Jan","Feb","Mar","Apr","May","Jun","Jul","Aug","Sep","Oct","Nov","Dec"]

def ym_label(ym):
    return f"{MONTHS[int(ym[4:6])-1]} {ym[2:4]}"

# ---------- monthly (yearMonth) ----------
monthly_ym = {dim(r): mets(r) for r in rows_of("monthly_ym")}
monthly_eng = {dim(r): mets(r) for r in rows_of("monthly_eng_ym")}
monthly = []
for ym in sorted(monthly_ym):
    v = monthly_ym[ym]
    e = monthly_eng.get(ym, ["0","0","0","0"])
    monthly.append({
        "ym": ym, "label": ym_label(ym),
        "au": inum(v[0]), "nu": inum(v[1]), "sessions": inum(v[2]),
        "engSessions": inum(v[3]), "views": inum(v[4]), "events": inum(v[5]),
        "er": round(fnum(e[0]), 4), "avgDur": round(fnum(e[1]), 1),
        "spu": round(fnum(e[2]), 2), "vps": round(fnum(e[3]), 3),
    })

# ---------- daily 2026 ----------
def daily_map(name):
    m = {}
    for r in rows_of(name):
        m[dim(r)] = mets(r)
    return m

d_base = daily_map("trend_daily")
d_eng = daily_map("trend_engagement")
daily2026 = []
for d in sorted(d_base):
    b = d_base[d]
    e = d_eng.get(d, ["0","0","0","0","0"])
    daily2026.append({
        "d": d, "au": inum(b[0]), "nu": inum(b[1]), "sessions": inum(b[2]),
        "eng": inum(b[3]), "views": inum(b[4]), "events": inum(b[5]),
        "er": round(fnum(e[0]), 4), "dur": round(fnum(e[2]), 1),
    })

# ---------- retention ----------
ret_rows = rows_of("retention_daily")
d0 = inum(ret_rows[0]["metricValues"][0]["value"]) if ret_rows else 1
retention_curve = []
for r in sorted(ret_rows, key=lambda r: int(dim(r, 1))):
    day = int(dim(r, 1))
    users = inum(r["metricValues"][0]["value"])
    retention_curve.append({"day": day, "users": users, "pct": round(users / d0 * 100, 1) if d0 else 0})
def rpct(day):
    for x in retention_curve:
        if x["day"] == day:
            return x["pct"]
    return None

# ---------- dimensions ----------
def simple(name, n=None, metric_idx=None):
    out = []
    for r in rows_of(name):
        v = mets(r)
        out.append({"name": dim(r) or "(not set)", "values": [fnum(x) for x in v]})
    return out[:n] if n else out

channels = [{"name": dim(r), "sessions": inum(mets(r)[0]), "users": inum(mets(r)[1]),
             "newUsers": inum(mets(r)[2]), "engSessions": inum(mets(r)[3]),
             "er": round(fnum(mets(r)[4]), 4), "avgDur": round(fnum(mets(r)[5]), 1)}
            for r in rows_of("channel_2026")]
sources = [{"name": dim(r), "sessions": inum(mets(r)[0]), "users": inum(mets(r)[1]),
            "newUsers": inum(mets(r)[2]), "er": round(fnum(mets(r)[3]), 4)}
           for r in rows_of("source_medium_2026")]
campaigns = [{"name": dim(r), "sessions": inum(mets(r)[0]), "newUsers": inum(mets(r)[1])}
             for r in rows_of("campaign_2026")]
countries = [{"name": dim(r), "sessions": inum(mets(r)[0]), "users": inum(mets(r)[1]),
              "er": round(fnum(mets(r)[2]), 4)} for r in rows_of("country_2026")[:15]]
cities = [{"name": dim(r), "sessions": inum(mets(r)[0]), "users": inum(mets(r)[1])}
          for r in rows_of("city_2026")[:12]]
platforms = [{"name": dim(r), "sessions": inum(mets(r)[0]), "users": inum(mets(r)[1]),
              "newUsers": inum(mets(r)[2]), "er": round(fnum(mets(r)[3]), 4)}
             for r in rows_of("platform_2026")]
devices = [{"name": dim(r), "sessions": inum(mets(r)[0]), "users": inum(mets(r)[1]),
            "er": round(fnum(mets(r)[2]), 4), "avgDur": round(fnum(mets(r)[3]), 1)}
           for r in rows_of("device_2026")]
os_versions = [{"name": dim(r), "sessions": inum(mets(r)[0]), "users": inum(mets(r)[1])}
               for r in rows_of("os_version_2026")[:10]]
app_versions = [{"name": dim(r), "sessions": inum(mets(r)[0]), "users": inum(mets(r)[1]),
                 "events": inum(mets(r)[2])} for r in rows_of("app_version_2026")]
screens = [{"name": dim(r), "views": inum(mets(r)[0]), "users": inum(mets(r)[1])}
           for r in rows_of("screens_2026")]
events = [{"name": dim(r), "count": inum(mets(r)[0]), "users": inum(mets(r)[1])}
          for r in rows_of("events_2026")]

# ---------- exceptions & event trends ----------
exception_monthly = [{"ym": dim(r), "label": ym_label(dim(r)), "count": inum(mets(r)[0])}
                     for r in rows_of("trend_app_exception")]
exc_versions = [{"name": dim(r), "count": inum(mets(r)[0]), "users": inum(mets(r)[1])}
                for r in rows_of("exceptions_by_version")[:8]]
exc_os = [{"name": dim(r), "count": inum(mets(r)[0])} for r in rows_of("exceptions_by_os")[:6]]

def trend(name):
    return [{"ym": dim(r), "label": ym_label(dim(r)), "count": inum(mets(r)[0])}
            for r in rows_of(name)]

event_trends = {
    "first_open": trend("trend_first_open"),
    "app_remove": trend("trend_app_remove"),
    "notification_open": trend("trend_notification_open"),
    "share": trend("trend_share_button_clicked"),
}

# ---------- KPIs ----------
dec = next(m for m in monthly if m["ym"] == "202612")
nov = next(m for m in monthly if m["ym"] == "202611")
y2026 = [m for m in monthly if m["ym"] >= "202601"]
realtime = rows_of("realtime")
realtime_au = inum(realtime[0]["metricValues"][0]["value"]) if realtime else 0

first_m, last_m = monthly[0], monthly[-1]
years = (2026 - 2024) + (12 - 7) / 12  # Jul 2024 -> Dec 2026 = 2.42 years
cagr = (last_m["au"] / first_m["au"]) ** (1 / years) - 1

# notifications & FIAM from 2026 events table
ev = {e["name"]: e for e in events}
notif = {
    "received": ev.get("notification_receive", {}).get("count", 0),
    "opened": ev.get("notification_open", {}).get("count", 0),
    "dismissed": ev.get("notification_dismiss", {}).get("count", 0),
    "fiam_impressions": ev.get("fiam_impression", {}).get("count", 0),
    "fiam_dismissals": ev.get("fiam_dismiss", {}).get("count", 0),
    "share_events": ev.get("share_button_clicked", {}).get("count", 0),
    "share_users": ev.get("share_button_clicked", {}).get("users", 0),
    "first_open": ev.get("first_open", {}).get("count", 0),
    "app_remove": ev.get("app_remove", {}).get("count", 0),
}
notif["openRate"] = round(notif["opened"] / notif["received"], 4) if notif["received"] else 0
notif["fiamDismissRate"] = round(notif["fiam_dismissals"] / notif["fiam_impressions"], 4) if notif["fiam_impressions"] else 0

total_screen_views = sum(s["views"] for s in screens)
unattributed = sum(s["views"] for s in screens if s["name"] in ("(not set)", "unknown", ""))

# ---------- top-10 recited / opened content ----------
def merge_titles(*names):
    merged = {}
    for n in names:
        for r in rows_of(n):
            t = dim(r, 0).strip()
            if not t or t == "(not set)":
                continue
            ty = dim(r, 1).strip()
            e = inum(mets(r)[0]); u = inum(mets(r)[1])
            cur = merged.get(t)
            if cur is None:
                merged[t] = {"t": t, "v": e, "u": u, "quran": ty == "quran"}
            else:
                cur["v"] += e
                cur["u"] = max(cur["u"], u)
                cur["quran"] = cur["quran"] or ty == "quran"
    return list(merged.values())

all_titles = merge_titles("titles_select_content", "titles_v2_consumption")

def classify(x):
    t = x["t"]
    if "ઝિયારત" in t:
        return "ziyarat"
    if x["quran"] or t.startswith(("સૂર", "સુર", "આય", "આયત")):
        return "surahs"
    if "દુઆ" in t:
        return "duas"
    if "નમાઝ" in t:
        return "namaz"
    return None

cats = {"ziyarat": [], "duas": [], "namaz": [], "surahs": []}
for x in all_titles:
    c = classify(x)
    if c:
        cats[c].append(x)
for c in cats:
    cats[c].sort(key=lambda x: -x["v"])

# Best-effort English labels + audio catalogue counts from the CMS sqlite.
en_map = {}
audio_cat = {"playlistItems": 0, "recordings": 0}
try:
    import sqlite3
    con = sqlite3.connect(os.path.join(os.path.dirname(DATA_DIR), "..", "database", "dna_gu_final.sqlite"))
    for gt, en in con.execute("select lang_name, english_name from categories where ifnull(english_name,'') != '' and ifnull(lang_name,'') != ''"):
        en_map.setdefault(gt, en)
    audio_cat["playlistItems"] = con.execute("select count(*) from playlist_items where is_visible=1").fetchone()[0]
    audio_cat["recordings"] = con.execute("select count(*) from category_recordings where is_visible=1").fetchone()[0]
    con.close()
except Exception:
    pass

top_lists = {c: [{"t": x["t"], "en": en_map.get(x["t"], ""), "v": x["v"], "u": x["u"]} for x in cats[c][:10]] for c in cats}

fav_events = 0
try:
    for r in rows_of("events_all_range"):
        if dim(r) in ("added_favourites", "removed_favourites"):
            fav_events += inum(mets(r)[0])
except Exception:
    pass
fav_screen = next((s for s in screens if s["name"] == "/favourites"), {"views": 0, "users": 0})

top_content = {
    "lists": top_lists,
    "fav": {"events": fav_events, "screenViews": fav_screen["views"], "screenUsers": fav_screen["users"]},
    "audio": audio_cat,
    "rangeLabel": "Jul 2024 – Dec 2026",
}

data = {
    "meta": {
        "appName": "Duas & Aamaal",
        "property": "duas-and-aamal",
        "propertyId": "properties/449144732",
        "timezone": "Asia/Dubai (UTC+4)",
        "generatedAt": datetime.now(timezone.utc).strftime("%Y-%m-%d %H:%M UTC"),
        "dataThrough": "2026-12-31",
        "rangeLabel": "Jul 2024 – Dec 2026",
        "realtimeActiveUsers": realtime_au,
    },
    "kpis": {
        "dec2026": dec, "nov2026": nov,
        "y2026": {
            "sessions": sum(m["sessions"] for m in y2026),
            "engSessions": sum(m["engSessions"] for m in y2026),
            "newUsers": sum(m["nu"] for m in y2026),
            "exceptions": sum(e["count"] for e in exception_monthly if e["ym"] >= "202601"),
            "avgEr": round(sum(m["er"] for m in y2026) / len(y2026), 4),
            "avgDur": round(sum(m["avgDur"] for m in y2026) / len(y2026), 1),
        },
        "retention": {"d1": rpct(1), "d2": rpct(2), "d3": rpct(3), "d7": rpct(7),
                       "d14": rpct(14), "d21": rpct(21), "d27": rpct(27)},
        "growth": {
            "mauStart": first_m["au"], "mauStartLabel": first_m["label"],
            "mauNow": last_m["au"], "mauNowLabel": last_m["label"],
            "cagrAnnual": round(cagr, 4),
            "peakMau": max(m["au"] for m in monthly),
            "peakMauLabel": max(monthly, key=lambda m: m["au"])["label"],
            "peakSessions": max(m["sessions"] for m in monthly),
            "peakSessionsLabel": max(monthly, key=lambda m: m["sessions"])["label"],
        },
    },
    "monthly": monthly,
    "daily2026": daily2026,
    "retentionCurve": retention_curve,
    "channels": channels, "sources": sources, "campaigns": campaigns,
    "countries": countries, "cities": cities,
    "platforms": platforms, "devices": devices,
    "osVersions": os_versions, "appVersions": app_versions,
    "screens": screens, "events": events,
    "exceptions": {"monthly": exception_monthly, "byVersion": exc_versions, "byOs": exc_os},
    "eventTrends": event_trends,
    "notifications": notif,
    "quality": {
        "totalScreenViews": total_screen_views,
        "unattributedScreenViews": unattributed,
        "unattributedShare": round(unattributed / total_screen_views, 4) if total_screen_views else 0,
    },
    "top_content": top_content,
}

json.dump(data, open(OUT, "w"), separators=(",", ":"), ensure_ascii=False)
print(f"wrote {OUT} ({os.path.getsize(OUT):,} bytes)")
print("monthly:", len(monthly), "| daily:", len(daily2026), "| retention pts:", len(retention_curve))
print("2026 sessions:", f"{data['kpis']['y2026']['sessions']:,}", "| 2026 newUsers:", f"{data['kpis']['y2026']['newUsers']:,}")
print("CAGR:", f"{cagr:.1%}", "| Dec ER:", dec["er"], "| Dec avgDur:", dec["avgDur"])