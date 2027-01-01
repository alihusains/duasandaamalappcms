#!/bin/bash
# Fetch GA4 data for duas-and-aamal (properties/449144732) via Composio CLI.
set -u
PROP="properties/449144732"
OUT="$(dirname "$0")/data"
mkdir -p "$OUT"

run() {
  local name="$1"; local slug="$2"; local payload="$3"
  local attempt=1 rc=1
  while [ $attempt -le 3 ]; do
    printf '%s' "$payload" > "$OUT/.payload.json"
    composio execute "$slug" -d @"$OUT/.payload.json" > "$OUT/$name.json" 2>"$OUT/.err"
    rc=$?
    if [ $rc -eq 0 ]; then break; fi
    if [ $rc -eq 75 ]; then sleep 3; attempt=$((attempt+1)); continue; fi
    echo "FAILED $name (rc=$rc): $(head -c 200 "$OUT/.err")"; break
  done
  # quick sanity check
  python3 - "$OUT/$name.json" <<'PY'
import json,sys
try:
    d=json.load(open(sys.argv[1]))
    ok=d.get("successful")
    print(("OK  " if ok else "BAD "), sys.argv[1].split("/")[-1], ("rows=%s" % d.get("data",{}).get("rowCount")) if ok else d.get("error","")[:160])
except Exception as e:
    print("ERR ", sys.argv[1], e)
PY
}

Y_START="2026-01-01"; Y_END="2026-12-31"
ALL_START="2024-07-01"

run trend_daily        GOOGLE_ANALYTICS_RUN_REPORT "{\"property\":\"$PROP\",\"dateRanges\":[{\"startDate\":\"$Y_START\",\"endDate\":\"$Y_END\"}],\"dimensions\":[{\"name\":\"date\"}],\"metrics\":[{\"name\":\"activeUsers\"},{\"name\":\"newUsers\"},{\"name\":\"sessions\"},{\"name\":\"engagedSessions\"},{\"name\":\"screenPageViews\"},{\"name\":\"eventCount\"}],\"limit\":400}"

run trend_engagement   GOOGLE_ANALYTICS_RUN_REPORT "{\"property\":\"$PROP\",\"dateRanges\":[{\"startDate\":\"$Y_START\",\"endDate\":\"$Y_END\"}],\"dimensions\":[{\"name\":\"date\"}],\"metrics\":[{\"name\":\"engagementRate\"},{\"name\":\"userEngagementDuration\"},{\"name\":\"averageSessionDuration\"},{\"name\":\"sessionsPerUser\"},{\"name\":\"screenPageViewsPerSession\"}],\"limit\":400}"

run monthly_all        GOOGLE_ANALYTICS_RUN_REPORT "{\"property\":\"$PROP\",\"dateRanges\":[{\"startDate\":\"$ALL_START\",\"endDate\":\"$Y_END\"}],\"dimensions\":[{\"name\":\"month\"}],\"metrics\":[{\"name\":\"activeUsers\"},{\"name\":\"newUsers\"},{\"name\":\"sessions\"},{\"name\":\"engagedSessions\"},{\"name\":\"screenPageViews\"},{\"name\":\"eventCount\"}],\"limit\":100}"

run monthly_engagement GOOGLE_ANALYTICS_RUN_REPORT "{\"property\":\"$PROP\",\"dateRanges\":[{\"startDate\":\"$ALL_START\",\"endDate\":\"$Y_END\"}],\"dimensions\":[{\"name\":\"month\"}],\"metrics\":[{\"name\":\"engagementRate\"},{\"name\":\"averageSessionDuration\"},{\"name\":\"sessionsPerUser\"},{\"name\":\"screenPageViewsPerSession\"}],\"limit\":100}"

run channel_2026       GOOGLE_ANALYTICS_RUN_REPORT "{\"property\":\"$PROP\",\"dateRanges\":[{\"startDate\":\"$Y_START\",\"endDate\":\"$Y_END\"}],\"dimensions\":[{\"name\":\"sessionDefaultChannelGroup\"}],\"metrics\":[{\"name\":\"sessions\"},{\"name\":\"activeUsers\"},{\"name\":\"newUsers\"},{\"name\":\"engagedSessions\"},{\"name\":\"engagementRate\"},{\"name\":\"averageSessionDuration\"}],\"limit\":50}"

run source_medium_2026 GOOGLE_ANALYTICS_RUN_REPORT "{\"property\":\"$PROP\",\"dateRanges\":[{\"startDate\":\"$Y_START\",\"endDate\":\"$Y_END\"}],\"dimensions\":[{\"name\":\"sessionSourceMedium\"}],\"metrics\":[{\"name\":\"sessions\"},{\"name\":\"activeUsers\"},{\"name\":\"newUsers\"},{\"name\":\"engagementRate\"}],\"orderBys\":[{\"desc\":true,\"metric\":{\"metricName\":\"sessions\"}}],\"limit\":30}"

run campaign_2026      GOOGLE_ANALYTICS_RUN_REPORT "{\"property\":\"$PROP\",\"dateRanges\":[{\"startDate\":\"$Y_START\",\"endDate\":\"$Y_END\"}],\"dimensions\":[{\"name\":\"sessionCampaignName\"}],\"metrics\":[{\"name\":\"sessions\"},{\"name\":\"newUsers\"}],\"orderBys\":[{\"desc\":true,\"metric\":{\"metricName\":\"sessions\"}}],\"limit\":30}"

run country_2026       GOOGLE_ANALYTICS_RUN_REPORT "{\"property\":\"$PROP\",\"dateRanges\":[{\"startDate\":\"$Y_START\",\"endDate\":\"$Y_END\"}],\"dimensions\":[{\"name\":\"country\"}],\"metrics\":[{\"name\":\"sessions\"},{\"name\":\"activeUsers\"},{\"name\":\"engagementRate\"}],\"orderBys\":[{\"desc\":true,\"metric\":{\"metricName\":\"sessions\"}}],\"limit\":60}"

run city_2026          GOOGLE_ANALYTICS_RUN_REPORT "{\"property\":\"$PROP\",\"dateRanges\":[{\"startDate\":\"$Y_START\",\"endDate\":\"$Y_END\"}],\"dimensions\":[{\"name\":\"city\"}],\"metrics\":[{\"name\":\"sessions\"},{\"name\":\"activeUsers\"}],\"orderBys\":[{\"desc\":true,\"metric\":{\"metricName\":\"sessions\"}}],\"limit\":40}"

run device_2026        GOOGLE_ANALYTICS_RUN_REPORT "{\"property\":\"$PROP\",\"dateRanges\":[{\"startDate\":\"$Y_START\",\"endDate\":\"$Y_END\"}],\"dimensions\":[{\"name\":\"deviceCategory\"}],\"metrics\":[{\"name\":\"sessions\"},{\"name\":\"activeUsers\"},{\"name\":\"engagementRate\"},{\"name\":\"averageSessionDuration\"}],\"limit\":10}"

run platform_2026      GOOGLE_ANALYTICS_RUN_REPORT "{\"property\":\"$PROP\",\"dateRanges\":[{\"startDate\":\"$Y_START\",\"endDate\":\"$Y_END\"}],\"dimensions\":[{\"name\":\"platform\"}],\"metrics\":[{\"name\":\"sessions\"},{\"name\":\"activeUsers\"},{\"name\":\"newUsers\"},{\"name\":\"engagementRate\"}],\"limit\":10}"

run os_version_2026    GOOGLE_ANALYTICS_RUN_REPORT "{\"property\":\"$PROP\",\"dateRanges\":[{\"startDate\":\"$Y_START\",\"endDate\":\"$Y_END\"}],\"dimensions\":[{\"name\":\"operatingSystemWithVersion\"}],\"metrics\":[{\"name\":\"sessions\"},{\"name\":\"activeUsers\"}],\"orderBys\":[{\"desc\":true,\"metric\":{\"metricName\":\"sessions\"}}],\"limit\":25}"

run app_version_2026   GOOGLE_ANALYTICS_RUN_REPORT "{\"property\":\"$PROP\",\"dateRanges\":[{\"startDate\":\"$Y_START\",\"endDate\":\"$Y_END\"}],\"dimensions\":[{\"name\":\"appVersion\"}],\"metrics\":[{\"name\":\"sessions\"},{\"name\":\"activeUsers\"},{\"name\":\"eventCount\"}],\"orderBys\":[{\"desc\":true,\"metric\":{\"metricName\":\"sessions\"}}],\"limit\":30}"

run browser_2026       GOOGLE_ANALYTICS_RUN_REPORT "{\"property\":\"$PROP\",\"dateRanges\":[{\"startDate\":\"$Y_START\",\"endDate\":\"$Y_END\"}],\"dimensions\":[{\"name\":\"browser\"}],\"metrics\":[{\"name\":\"sessions\"},{\"name\":\"activeUsers\"}],\"orderBys\":[{\"desc\":true,\"metric\":{\"metricName\":\"sessions\"}}],\"limit\":15}"

run screens_2026       GOOGLE_ANALYTICS_RUN_REPORT "{\"property\":\"$PROP\",\"dateRanges\":[{\"startDate\":\"$Y_START\",\"endDate\":\"$Y_END\"}],\"dimensions\":[{\"name\":\"screenClass\"}],\"metrics\":[{\"name\":\"screenPageViews\"},{\"name\":\"activeUsers\"}],\"orderBys\":[{\"desc\":true,\"metric\":{\"metricName\":\"screenPageViews\"}}],\"limit\":50}"

run events_2026        GOOGLE_ANALYTICS_RUN_REPORT "{\"property\":\"$PROP\",\"dateRanges\":[{\"startDate\":\"$Y_START\",\"endDate\":\"$Y_END\"}],\"dimensions\":[{\"name\":\"eventName\"}],\"metrics\":[{\"name\":\"eventCount\"},{\"name\":\"activeUsers\"}],\"orderBys\":[{\"desc\":true,\"metric\":{\"metricName\":\"eventCount\"}}],\"limit\":60}"

run retention_daily    GOOGLE_ANALYTICS_RUN_REPORT "{\"property\":\"$PROP\",\"dimensions\":[{\"name\":\"cohort\"},{\"name\":\"cohortNthDay\"}],\"metrics\":[{\"name\":\"activeUsers\"}],\"cohortSpec\":{\"cohortsRange\":{\"granularity\":\"DAILY\",\"startOffset\":0,\"endOffset\":27},\"cohorts\":[{\"name\":\"0\",\"dimension\":\"firstSessionDate\",\"dateRange\":{\"startDate\":\"2026-10-01\",\"endDate\":\"2026-12-03\"}}]},\"limit\":200}"

run realtime           GOOGLE_ANALYTICS_RUN_REALTIME_REPORT "{\"property\":\"$PROP\",\"metrics\":[{\"name\":\"activeUsers\"}],\"limit\":10}"

rm -f "$OUT/.payload.json" "$OUT/.err"
echo "DONE"