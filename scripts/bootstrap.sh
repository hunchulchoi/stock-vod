#!/usr/bin/env bash
# 재현 스크립트: 빈 볼륨에서 TASK-0201~0203 환경을 한 번에 구성
# 사용법: cp .env.example .env (비밀번호 입력) → ./scripts/bootstrap.sh
set -euo pipefail
cd "$(dirname "$0")/.."

set -a; source .env; set +a
wp() { docker compose exec -T wpcli wp "$@"; }

echo "== 컨테이너 기동 =="
docker compose up -d --wait

echo "== WordPress 코어 설치 =="
if ! wp core is-installed 2>/dev/null; then
  wp core install \
    --url="http://localhost:${HTTP_PORT:-8080}" \
    --title="Stock VOD" \
    --admin_user="${WP_ADMIN_USER:-admin}" \
    --admin_password="${WP_ADMIN_PASSWORD:?set in .env}" \
    --admin_email="${WP_ADMIN_EMAIL:-admin@localhost.local}" \
    --locale=ko_KR --skip-email
fi

echo "== 테마 =="
wp theme is-installed astra 2>/dev/null || wp theme install astra
wp theme activate stock-vod

echo "== 플러그인 번들 =="
wp plugin install woocommerce tutor loggedin --activate
wp plugin activate stock-vod-core
# 커스텀 엔드포인트(ebook-library) 반영을 위해 리라이트 규칙 갱신
wp rewrite flush
# TASK-0402: 동시 접속 세션 1개 강제 — 신규 로그인 시 기존 세션 만료(logout_oldest)
wp loggedin settings set maximum 1
wp loggedin settings set logic logout_oldest
# TASK-0405: 일일 시청 한도 (하루 N강) — 데모 기본 3, 실제 정책 확정 필요
wp option update sv_daily_limit 3

echo "== WooCommerce 기본 세팅 (TASK-0203) =="
wp option update woocommerce_currency KRW
wp option update woocommerce_default_country KR
# TASK-0502: 전자책 다운로드 — 로그인 필수 + 결제 즉시 권한
wp option update woocommerce_downloads_require_login yes
wp option update woocommerce_downloads_grant_access_after_payment yes
wp option update woocommerce_ship_to_countries disabled
wp option update woocommerce_enable_guest_checkout no

# 클래식 결제/장바구니 숏코드로 교체 — woocommerce_checkout_fields 필터 적용 및
# 국내 PG(포트원) 플러그인 호환을 위해 블록 체크아웃 대신 클래식을 사용
CHECKOUT_ID=$(wp option get woocommerce_checkout_page_id)
CART_ID=$(wp option get woocommerce_cart_page_id)
[ -n "$CHECKOUT_ID" ] && wp post update "$CHECKOUT_ID" --post_content='[woocommerce_checkout]'
[ -n "$CART_ID" ]     && wp post update "$CART_ID"     --post_content='[woocommerce_cart]'

echo "== 정적 프론트 페이지 =="
if ! wp post list --post_type=page --name=home --format=ids | grep -q .; then
  HOME_ID=$(wp post create --post_type=page --post_title='홈' --post_name=home \
    --post_status=publish --post_content='[sv_market_section]' --porcelain)
else
  HOME_ID=$(wp post list --post_type=page --name=home --format=ids | head -1)
fi
wp option update show_on_front page
wp option update page_on_front "$HOME_ID"

echo "== 데모 콘텐츠 시드 =="
./scripts/seed-demo.sh
./scripts/configure-ux.sh

echo
echo "== 검증 =="
./scripts/verify-env.sh
./scripts/verify-theme.sh
./scripts/verify-shop.sh
./scripts/verify-home.sh
./scripts/verify-course.sh
