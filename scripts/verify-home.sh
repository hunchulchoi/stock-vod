#!/usr/bin/env bash
# TASK-0301 검증: 최상단 증시 전광판 (자체 티커 — 한국식 상승 적/하락 청)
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

echo "== 전광판 마크업 =="
HTML=$(curl -s "$BASE_URL/" || true)
grep -q 'sv-ticker' <<< "$HTML" && ok "sv-ticker 컨테이너" || bad "sv-ticker 없음"
grep -q 'sv-ticker__track' <<< "$HTML" && ok "롤링 트랙" || bad "sv-ticker__track 없음"
grep -q 'sv-ticker__fallback' <<< "$HTML" && ok "실패 폴백 존재" || bad "폴백 없음"

echo "== 지수 항목 6종 (서버사이드 렌더) =="
for name in 'KOSPI' 'KOSDAQ' 'NASDAQ' 'S&amp;P 500' '미니 나스닥' '항셍'; do
  grep -qF "$name" <<< "$HTML" && ok "항목 $name" || bad "항목 $name 없음"
done

echo "== 한국식 색상 (상승 적 #F04452 / 하락 청 #3182F6) =="
grep -qE 'sv-tick--(rise|fall)' <<< "$HTML" \
  && ok "등락 클래스 sv-tick--rise/fall 렌더" || bad "등락 클래스 없음(데이터 없으면 N/A 확인)"
CSS=$(curl -s "$BASE_URL/wp-content/themes/stock-vod/assets/global.css" || true)
grep -q 'sv-tick--rise' <<< "$CSS" && grep -q 'var(--sv-rise)' <<< "$CSS" \
  && ok "상승=rise 토큰 사용" || bad "rise 스타일 없음"
grep -q 'sv-tick--fall' <<< "$CSS" && grep -q 'var(--sv-fall)' <<< "$CSS" \
  && ok "하락=fall 토큰 사용" || bad "fall 스타일 없음"

echo "== 롤링·일시정지·데이터 API =="
grep -q 'sv-ticker' <<< "$CSS" && grep -qE '@keyframes.*tick|animation' <<< "$CSS" \
  && ok "롤링 애니메이션 CSS" || bad "롤링 애니메이션 없음"
grep -qi 'paused\|sv-ticker__pause' <<< "$CSS$HTML" \
  && ok "일시정지 조작/호버 정지" || bad "일시정지 없음 (DESIGN.md §7)"
JS=$(curl -s "$BASE_URL/wp-content/themes/stock-vod/assets/global.js" || true)
grep -q 'tickerApi\|sv/v1/ticker' <<< "$JS" && ok "갱신용 REST 호출" || bad "REST 갱신 없음"
# 지연 시세 명시 + 항목 수 ≥6 (JSON 구조 검증)
TICKER_JSON=$(curl -sf "$BASE_URL/wp-json/sv/v1/ticker" || true)
python3 -c "import json,sys; d=json.loads(sys.stdin.read()); items=d.get('items',[]); sys.exit(0 if (len(items)>=6 and d.get('delayed')) else 1)" <<< "$TICKER_JSON" \
  && ok "REST /sv/v1/ticker: 항목≥6 + 지연 시세 표기" || bad "REST 응답 부족: $TICKER_JSON"

echo "== TASK-0302 금융 2단 섹션 (차트 60% + 속보 40%) =="
grep -q 'sv-market' <<< "$HTML" && ok "sv-market 섹션" || bad "sv-market 없음"
grep -q 'embed-widget-advanced-chart' <<< "$HTML" && ok "고급 차트 임베드" || bad "차트 임베드 없음"
grep -q 'embed-widget-timeline' <<< "$HTML" && ok "Top Stories 타임라인 임베드" || bad "속보 임베드 없음"
grep -qF 'KRX:KOSPI' <<< "$HTML" && ok "차트 기본 심볼 KOSPI" || bad "차트 심볼 없음"
grep -q '"theme": "dark"\|"theme":"dark"' <<< "$HTML" && ok "차트 다크 테마" || bad "차트 다크 테마 없음"
grep -q '"style": "1"\|"style":"1"' <<< "$HTML" && ok "캔들 차트 스타일" || bad "캔들 스타일 없음"
grep -o 'sv-widget__fallback' <<< "$HTML" | uniq -c | grep -qE '^\s*2' \
  && ok "차트·속보 각각 실패 폴백" || bad "위젯 폴백 2개 아님"
grep -qE 'grid-template-columns:\s*6fr 4fr' <<< "$CSS" \
  && ok "PC 60/40 그리드" || bad "60/40 그리드 없음"
grep -qE '\.sv-market \{ grid-template-columns: 1fr' <<< "$CSS" \
  && ok "모바일/태블릿 수직 적층" || bad "sv-market 적층 규칙 없음"

echo "== TASK-0303 무료 특강 카드 + 라이트박스 =="
grep -q 'sv-courses' <<< "$HTML" && ok "무료 강의 섹션" || bad "sv-courses 없음"
CARD_N=$(grep -o 'sv-card sv-card--course' <<< "$HTML" | wc -l | tr -d ' ')
[ "$CARD_N" -ge 3 ] && ok "카드 ${CARD_N}장" || bad "카드 ${CARD_N}장 (<3)"
grep -q 'sv-badge' <<< "$HTML" && ok "난이도/무료 배지" || bad "배지 없음"
grep -q 'data-video=' <<< "$HTML" && ok "카드에 영상 URL 데이터" || bad "data-video 없음"
grep -q 'sv-lightbox' <<< "$HTML" && ok "라이트박스 마크업" || bad "라이트박스 없음"
grep -q 'role="dialog"' <<< "$HTML" && ok "dialog 역할" || bad "role=dialog 없음"
# enqueue 여부는 실제 HTML에 스크립트 태그가 있는지로 확인
grep -q 'lightbox.js' <<< "$HTML" && ok "라이트박스 JS enqueue" || bad "lightbox.js 미로드(HTML)"
JS=$(curl -s "$BASE_URL/wp-content/plugins/stock-vod-core/assets/lightbox.js" || true)
grep -q 'Escape' <<< "$JS" && ok "Esc 닫기" || bad "Esc 처리 없음"
grep -q 'focus' <<< "$JS" && ok "포커스 관리" || bad "포커스 관리 없음"
grep -q 'sv-lightbox' <<< "$CSS" && ok "라이트박스 스타일" || bad "라이트박스 CSS 없음"

echo "== TASK-0304 리드마그넷 히어로 배너 =="
grep -q 'sv-hero' <<< "$HTML" && ok "히어로 섹션" || bad "sv-hero 없음"
grep -q 'sv-hero__title' <<< "$HTML" && ok "히어로 제목" || bad "제목 없음"
grep -q '무료 강의 보기' <<< "$HTML" && ok "CTA 무료 강의 보기" || bad "강의 CTA 없음"
grep -q '무료 PDF 받기\|PDF' <<< "$HTML" && ok "CTA 무료 PDF" || bad "PDF CTA 없음"
grep -q 'href="#sv-courses"' <<< "$HTML" && grep -q 'id="sv-courses"' <<< "$HTML" \
  && ok "앵커 연결 (#sv-courses)" || bad "앵커 미연결"
# 비로그인 → 가입 유도(히어로 내부 CTA), 로그인 → 다운로드 (분기를 PHP 레벨에서 직접 검증)
HERO=$(python3 -c "import re,sys; m=re.search(r'<section class=\"sv-hero\".*?</section>', sys.stdin.read(), re.S); print(m.group(0) if m else '')" <<< "$HTML")
grep -q 'my-account' <<< "$HERO" && ok "비로그인 가입 유도 링크(히어로)" || bad "히어로 가입 유도 없음"
wp option get sv_lead_pdf_url 2>/dev/null | grep -q 'http' \
  && ok "PDF 자산 등록 (sv_lead_pdf_url)" || bad "PDF 자산 미등록"
wp eval 'wp_set_current_user(1); echo sv_pdf_cta();' 2>/dev/null | grep -q 'download>무료 PDF' \
  && ok "로그인 시 다운로드 CTA" || bad "로그인 다운로드 분기 없음"
grep -q 'sv-hero' <<< "$CSS" && ok "히어로 스타일" || bad "히어로 CSS 없음"
grep -q 'sv-btn--primary' <<< "$HTML" && ok "Primary 버튼 컴포넌트" || bad "버튼 컴포넌트 없음"

echo
if [ "$FAIL" -eq 0 ]; then echo "ALL PASS"; else echo "FAILURES FOUND"; exit 1; fi
