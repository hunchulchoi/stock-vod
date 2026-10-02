#!/usr/bin/env bash
# TASK-0301 검증: 최상단 증시 전광판 (TradingView Ticker Tape)
set -euo pipefail

BASE_URL="${1:-http://localhost:8080}"
FAIL=0
wp() { docker compose exec -T wpcli wp "$@" 2>/dev/null; }

ok()  { echo "PASS  $1"; }
bad() { echo "FAIL  $1"; FAIL=1; }

echo "== 프론트 페이지 설정 =="
[ "$(wp option get show_on_front)" = "page" ] \
  && ok "정적 프론트 페이지" || bad "show_on_front=$(wp option get show_on_front)"
FRONT_ID=$(wp option get page_on_front || echo 0)
[ "$FRONT_ID" != "0" ] && ok "프론트 페이지 지정 (id=$FRONT_ID)" || bad "프론트 페이지 미지정"

echo "== 전광판 위젯 =="
HTML=$(curl -s "$BASE_URL/" || true)
grep -q 'sv-ticker' <<< "$HTML" && ok "sv-ticker 컨테이너" || bad "sv-ticker 없음"
grep -q 'tradingview.com' <<< "$HTML" && ok "TradingView 스크립트 로드" || bad "TradingView 스크립트 없음"
grep -q 'ticker-tape' <<< "$HTML" && ok "Ticker Tape 위젯 타입" || bad "ticker-tape 아님"

echo "== 지수 심볼 (공고 요구 6종) =="
for sym in 'KRX:KOSPI' 'KRX:KOSDAQ' 'NASDAQ:IXIC' 'SP:SPX' 'CME_MINI:NQ1!' 'TVC:HSI'; do
  grep -qF "$sym" <<< "$HTML" && ok "심볼 $sym" || bad "심볼 $sym 없음"
done

echo "== 스타일 규격 =="
CSS=$(curl -s "$BASE_URL/wp-content/themes/stock-vod/assets/global.css" || true)
grep -q 'sv-ticker' <<< "$CSS" && ok "sv-ticker CSS 규칙" || bad "sv-ticker CSS 없음"
grep -q '44px' <<< "$CSS" && ok "높이 44px" || bad "44px 없음"
grep -q 'colorTheme.*dark\|"colorTheme": "dark"' <<< "$HTML" && ok "다크 테마 위젯" || bad "다크 테마 미지정"

echo
if [ "$FAIL" -eq 0 ]; then echo "ALL PASS"; else echo "FAILURES FOUND"; exit 1; fi
