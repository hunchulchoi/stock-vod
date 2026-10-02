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

echo "== 글로벌 CSS 로드 =="
HTML=$(curl -s "$BASE_URL/" || true)
echo "$HTML" | grep -q 'stock-vod/assets/global.css' \
  && ok "홈페이지가 global.css 참조" \
  || bad "global.css 미로드"
echo "$HTML" | grep -qi 'pretendard' \
  && ok "Pretendard 폰트 로드" \
  || bad "Pretendard 미로드"

echo "== 디자인 토큰 (DESIGN.md §3 일치) =="
CSS=$(curl -s "$BASE_URL/wp-content/themes/stock-vod/assets/global.css" || true)
for token in '0B0E14' '151C28' '252D3D' 'F8FAFC' '94A3B8' '64748B' '2563EB' 'F04452' '3182F6' 'F59E0B'; do
  echo "$CSS" | grep -qi "$token" && ok "토큰 #$token" || bad "토큰 #$token 없음"
done
echo "$CSS" | grep -q 'Pretendard' && ok "Pretendard 폰트 스택" || bad "Pretendard 폰트 스택 없음"
echo "$CSS" | grep -q 'tabular-nums' && ok "tabular-nums 숫자 정렬" || bad "tabular-nums 없음"
echo "$CSS" | grep -q '1280px' && ok "콘텐츠 최대폭 1280px" || bad "콘텐츠 최대폭 1280px 없음"

echo "== 컴포넌트 규격 =="
for cls in 'sv-btn' 'sv-card' 'sv-badge'; do
  echo "$CSS" | grep -q "\.$cls" && ok "컴포넌트 .$cls" || bad "컴포넌트 .$cls 없음"
done
echo "$CSS" | grep -q '12px' && ok "카드 라운드 12px" || bad "카드 라운드 12px 없음"
echo "$CSS" | grep -q '48px' && ok "버튼 최소 높이 48px" || bad "버튼 높이 48px 없음"

echo "== 반응형 브레이크포인트 =="
# Desktop 경계: max-width 1199px 또는 min-width 1200px
echo "$CSS" | grep -qE '(max|min)-width: (1199|1200)px' \
  && ok "브레이크포인트 Desktop(1200px)" || bad "브레이크포인트 Desktop(1200px) 없음"
# Mobile 경계: max-width 767px 또는 min-width 768px
echo "$CSS" | grep -qE '(max|min)-width: (767|768)px' \
  && ok "브레이크포인트 Mobile(768px)" || bad "브레이크포인트 Mobile(768px) 없음"

echo
if [ "$FAIL" -eq 0 ]; then echo "ALL PASS"; else echo "FAILURES FOUND"; exit 1; fi
