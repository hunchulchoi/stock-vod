#!/usr/bin/env bash
# TASK-0202 검증: Astra 차일드 테마 + 다크 글로벌 스타일
# 사용법: ./scripts/verify-theme.sh [BASE_URL]  (기본값 http://localhost:8080)
set -euo pipefail

BASE_URL="${1:-http://localhost:8080}"
FAIL=0

ok()   { echo "PASS  $1"; }
bad()  { echo "FAIL  $1"; FAIL=1; }

echo "== 테마 활성화 =="
ACTIVE=$(docker compose exec -T wpcli wp option get stylesheet 2>/dev/null | tail -1 || true)
PARENT=$(docker compose exec -T wpcli wp option get template 2>/dev/null | tail -1 || true)
[ "$ACTIVE" = "stock-vod" ] && ok "활성 테마 stock-vod" || bad "활성 테마='$ACTIVE' (stock-vod 아님)"
[ "$PARENT" = "astra" ]   && ok "부모 테마 astra"    || bad "부모 테마='$PARENT' (astra 아님)"

# Astra Pro(astra-addon 플러그인)는 유료 라이선스 — 설치 여부만 보고(판정 제외)
if docker compose exec -T wpcli wp plugin is-active astra-addon >/dev/null 2>&1; then
  echo "INFO  Astra Pro 애드온 활성 상태"
else
  echo "INFO  Astra Pro 애드온 미설치 — 라이선스 확보 후 활성화 필요"
fi

echo "== 글로벌 에셋 로드 =="
HTML=$(curl -s "$BASE_URL/" || true)
grep -q 'stock-vod/assets/global.css' <<< "$HTML" \
  && ok "홈페이지가 global.css 참조" || bad "global.css 미로드"
grep -q 'stock-vod/assets/global.js' <<< "$HTML" \
  && ok "홈페이지가 global.js 참조"  || bad "global.js 미로드"
grep -qi 'pretendard' <<< "$HTML" \
  && ok "Pretendard 폰트 로드" || bad "Pretendard 미로드"

echo "== 디자인 토큰 (DESIGN.md §3.1 프로퍼티 정의 매칭) =="
CSS=$(curl -s "$BASE_URL/wp-content/themes/stock-vod/assets/global.css" || true)
while IFS='=' read -r prop val; do
  grep -qF -- "$prop: $val" <<< "$CSS" && ok "토큰 $prop" || bad "토큰 $prop: $val 정의 없음"
done <<'EOF'
--sv-background=#0B0E14
--sv-surface=#151C28
--sv-surface-active=#1E293B
--sv-border=#252D3D
--sv-text-primary=#F8FAFC
--sv-text-secondary=#94A3B8
--sv-text-muted=#64748B
--sv-primary=#6366F1
--sv-primary-hover=#818CF8
--sv-rise=#F04452
--sv-fall=#3182F6
--sv-promotion=#F59E0B
EOF
grep -q 'Pretendard' <<< "$CSS" && ok "Pretendard 폰트 스택" || bad "Pretendard 폰트 스택 없음"
grep -q 'tabular-nums' <<< "$CSS" && ok "tabular-nums 숫자 정렬" || bad "tabular-nums 없음"
grep -q -- '--sv-content-max: 1280px' <<< "$CSS" && ok "콘텐츠 최대폭 1280px" || bad "콘텐츠 최대폭 1280px 없음"

echo "== 컴포넌트 규격 =="
for cls in 'sv-btn' 'sv-card' 'sv-badge'; do
  grep -q "\.$cls" <<< "$CSS" && ok "컴포넌트 .$cls" || bad "컴포넌트 .$cls 없음"
done
grep -q -- '--sv-radius-card: 16px' <<< "$CSS" && ok "카드 라운드 16px (TDS Mobile)" || bad "카드 라운드 16px 없음"
grep -q 'min-height: 48px' <<< "$CSS" && ok "버튼 최소 높이 48px" || bad "버튼 높이 48px 없음"

echo "== 반응형 브레이크포인트 =="
# Desktop 경계: max-width 1199px 또는 min-width 1200px
grep -qE '(max|min)-width: (1199|1200)px' <<< "$CSS" \
  && ok "브레이크포인트 Desktop(1200px)" || bad "브레이크포인트 Desktop(1200px) 없음"
# Mobile 경계: max-width 767px 또는 min-width 768px
grep -qE '(max|min)-width: (767|768)px' <<< "$CSS" \
  && ok "브레이크포인트 Mobile(768px)" || bad "브레이크포인트 Mobile(768px) 없음"

echo "== 모바일 목록 정책 (전체 목록 세로 / 추천만 캐러셀) =="
grep -q 'sv-card-grid--carousel' <<< "$CSS" \
  && ok "캐러셀 변형 클래스 존재" || bad ".sv-card-grid--carousel 없음"
grep -q 'grid-template-columns: 1fr' <<< "$CSS" \
  && ok "모바일 기본 그리드 1열" || bad "모바일 기본 그리드 1열 없음"

echo
if [ "$FAIL" -eq 0 ]; then echo "ALL PASS"; else echo "FAILURES FOUND"; exit 1; fi
