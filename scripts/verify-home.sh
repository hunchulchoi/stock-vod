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

echo "== 전광판 위젯 마크업 (실제 렌더링은 브라우저 의존 — 외부 스크립트) =="
HTML=$(curl -s "$BASE_URL/" || true)
grep -q 'sv-ticker' <<< "$HTML" && ok "sv-ticker 컨테이너 삽입" || bad "sv-ticker 없음"
grep -q 'embed-widget-ticker-tape' <<< "$HTML" && ok "Ticker Tape 임베드 마크업" || bad "ticker-tape 마크업 아님"
grep -q 'sv-ticker__fallback' <<< "$HTML" && ok "위젯 실패 폴백 존재" || bad "폴백 없음"
# 외부 스크립트 URL 도달 가능 여부 (네트워크 의존)
curl -sf -o /dev/null --max-time 10 'https://s3.tradingview.com/external-embedding/embed-widget-ticker-tape.js' \
  && ok "TradingView 임베드 스크립트 URL 접근 가능" || bad "TradingView 스크립트 URL 접근 실패"

echo "== 지수 심볼 (공고 요구 6종) =="
for sym in 'KRX:KOSPI' 'KRX:KOSDAQ' 'NASDAQ:IXIC' 'SP:SPX' 'CME_MINI:NQ1!' 'HKEX:HSI1!'; do
  grep -qF "$sym" <<< "$HTML" && ok "심볼 설정 $sym" || bad "심볼 $sym 없음"
done

echo "== 스타일 규격 =="
CSS=$(curl -s "$BASE_URL/wp-content/themes/stock-vod/assets/global.css" || true)
grep -q '.sv-ticker' <<< "$CSS" && ok "sv-ticker CSS 규칙" || bad "sv-ticker CSS 없음"
grep -q -- '--sv-ticker-height: 44px' <<< "$CSS" && ok "높이 토큰 44px" || bad "44px 토큰 없음"
grep -q 'sv-ticker--failed' <<< "$CSS" && ok "실패 상태 스타일" || bad "실패 상태 스타일 없음"
grep -q '"colorTheme": "dark"\|"colorTheme":"dark"' <<< "$HTML" && ok "다크 테마 위젯 설정" || bad "다크 테마 미지정"

echo
if [ "$FAIL" -eq 0 ]; then echo "ALL PASS"; else echo "FAILURES FOUND"; exit 1; fi
