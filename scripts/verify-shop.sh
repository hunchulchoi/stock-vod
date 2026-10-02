#!/usr/bin/env bash
# TASK-0203 검증: WooCommerce + 코어 플러그인 번들 + KRW + 디지털 상품 설정
set -euo pipefail

BASE_URL="${1:-http://localhost:8080}"
FAIL=0
wp() { docker compose exec -T wpcli wp "$@" 2>/dev/null; }

ok()  { echo "PASS  $1"; }
bad() { echo "FAIL  $1"; FAIL=1; }

echo "== 플러그인 번들 활성 상태 =="
for p in woocommerce tutor loggedin stock-vod-core; do
  wp plugin is-active "$p" && ok "플러그인 활성: $p" || bad "플러그인 미활성: $p"
done

echo "== WooCommerce 기본 세팅 =="
[ "$(wp option get woocommerce_currency)" = "KRW" ] \
  && ok "화폐 KRW" || bad "화폐=$(wp option get woocommerce_currency)"
[ "$(wp option get woocommerce_default_country)" = "KR" ] \
  && ok "기본 국가 KR" || bad "기본 국가=$(wp option get woocommerce_default_country)"
[ "$(wp option get woocommerce_ship_to_countries)" = "disabled" ] \
  && ok "배송지 수집 비활성" || bad "배송 설정=$(wp option get woocommerce_ship_to_countries)"

echo "== 결제 페이지 방식 (클래식 숏코드 필수) =="
# woocommerce_checkout_fields는 클래식 결제에만 적용 — 블록 사용 시 필터 미적용
CHECKOUT_ID=$(wp option get woocommerce_checkout_page_id || true)
CHECKOUT_CONTENT=$(wp post get "$CHECKOUT_ID" --field=post_content 2>/dev/null || true)
grep -q 'woocommerce_checkout' <<< "$CHECKOUT_CONTENT" \
  && grep -vq 'wp:woocommerce/checkout' <<< "$CHECKOUT_CONTENT" \
  && ok "결제 페이지 = 클래식 숏코드" \
  || bad "결제 페이지가 블록 또는 비정상 (id=$CHECKOUT_ID)"

echo "== 결제 필드 정리 (디지털 상품: 주소·우편번호·회사명 제거) =="
# stock-vod-core가 woocommerce_checkout_fields 필터로 주소계열을 제거해야 함
KEYS=$(wp eval 'echo implode(",", array_keys(apply_filters("woocommerce_checkout_fields", array("billing"=>array("billing_country"=>1,"billing_address_1"=>1,"billing_address_2"=>1,"billing_city"=>1,"billing_state"=>1,"billing_postcode"=>1,"billing_company"=>1,"billing_last_name"=>1,"billing_phone"=>1,"billing_email"=>1)))["billing"]));' 2>/dev/null || echo "ERR")
for f in billing_country billing_address_1 billing_address_2 billing_city billing_state billing_postcode billing_company; do
  grep -q "$f" <<< "$KEYS" && bad "주소 필드 잔존: $f" || ok "제거됨: $f"
done
for f in billing_last_name billing_phone billing_email; do
  grep -q "$f" <<< "$KEYS" && ok "유지됨: $f" || bad "필수 필드가 제거됨: $f (keys=$KEYS)"
done

echo "== 배송 필드 전체 제거 =="
SHIPKEYS=$(wp eval 'echo implode(",", array_keys(apply_filters("woocommerce_checkout_fields", array("shipping"=>array("shipping_address_1"=>1,"shipping_city"=>1,"shipping_postcode"=>1)))["shipping"]));' 2>/dev/null || echo "ERR")
[ -z "$SHIPKEYS" ] && ok "shipping 필드 전체 제거" || bad "shipping 필드 잔존: $SHIPKEYS"

echo "== TASK-0502 전자책 다운로드·보관함 =="
[ "$(wp option get woocommerce_downloads_require_login)" = "yes" ] \
  && ok "다운로드 로그인 필수" || bad "로그인 필수 미설정"
[ "$(wp option get woocommerce_downloads_grant_access_after_payment)" = "yes" ] \
  && ok "결제 후 즉시 권한 부여" || bad "즉시 권한 미설정"
EB=$(wp eval 'echo count(get_posts(["post_type"=>"product","meta_key"=>"sv_demo_ebook","meta_value"=>"1"]));')
[ "$EB" -ge 1 ] && ok "다운로드 상품 존재" || bad "전자책 상품 없음"
DL=$(wp eval '
$uid = (int) get_user_by("login","demostudent")->ID;
$d = wc_get_customer_available_downloads( $uid );
echo count( $d );' 2>/dev/null)
[ "${DL:-0}" -ge 1 ] && ok "구매자 다운로드 권한 ${DL}건" || bad "다운로드 권한 없음"
# 보호 디렉터리 실제 파일 직접 접근 차단 (nginx ^~ — 확장자 정규식 우회 불가)
PROTECTED_FILE=$(wp eval '
$d = wc_get_customer_available_downloads( (int) get_user_by( "login", "demostudent" )->ID );
echo $d ? basename( $d[0]["file"]["file"] ?? "" ) : "";' 2>/dev/null)
YRM=$(wp eval 'echo date("Y/m");')
PROT=$(curl -s -o /dev/null -w '%{http_code}' "$BASE_URL/wp-content/uploads/woocommerce_uploads/$YRM/$PROTECTED_FILE" || echo ERR)
{ [ "$PROT" = "403" ] || [ "$PROT" = "404" ]; } && ok "보호 파일 직접 접근 차단($PROT)" || bad "보호 파일 접근 허용($PROT)"
# 다운로드 URL이 인증 키를 포함하는지
wp eval '
$d = wc_get_customer_available_downloads( (int) get_user_by( "login", "demostudent" )->ID );
echo ( $d && str_contains( $d[0]["download_url"], "key=" ) ) ? "key-ok" : "BAD";' 2>/dev/null | grep -q key-ok \
  && ok "인증 다운로드 URL (key=)" || bad "다운로드 URL 무효"
# 보관함 렌더가 치명 오류 없이 카드+버튼을 만드는지 (PHP 레벨)
wp eval 'wp_set_current_user( (int) get_user_by( "login", "demostudent" )->ID ); $h = sv_render_ebook_library(); echo ( str_contains( $h, "다운로드" ) && str_contains( $h, "잔여" ) ) ? "lib-ok" : "BAD";' 2>/dev/null | grep -q lib-ok \
  && ok "보관함 렌더 (잔여+버튼)" || bad "보관함 렌더 실패"
# 주문 청구 이메일 설정 (다운로드 인증 요건)
wp eval '
$o = wc_get_orders( [ "customer_id" => (int) get_user_by( "login", "demostudent" )->ID, "limit" => 1 ] );
echo $o && $o[0]->get_billing_email() ? "email-ok" : "BAD";' 2>/dev/null | grep -q email-ok \
  && ok "주문 청구 이메일" || bad "주문 이메일 없음"
# 보관함 엔드포인트·메뉴
wp eval 'echo isset( wc_get_account_menu_items()["ebook-library"] ) ? "menu-ok" : "BAD";' 2>/dev/null | grep -q menu-ok \
  && ok "마이페이지 보관함 메뉴" || bad "보관함 메뉴 없음"
CODE=$(curl -s -o /dev/null -w '%{http_code}' "$BASE_URL/my-account/ebook-library/" || echo 000)
[ "$CODE" = "200" ] && ok "보관함 엔드포인트 응답($CODE)" || bad "엔드포인트 응답 $CODE"

echo "== TASK-0503 DRM 고지·다운로드 보안 =="
# 다운로드 가능 상품 상세 페이지에 DRM 고지 + 횟수/기한 표시
EBPID=$(wp eval 'echo get_posts(["post_type"=>"product","meta_key"=>"sv_demo_ebook","meta_value"=>"1","numberposts"=>1,"fields"=>"ids"])[0] ?? 0;')
EHTML=$(curl -s "$(wp eval "echo get_permalink($EBPID);" 2>/dev/null)" || true)
grep -q 'sv-drm' <<< "$EHTML" && ok "DRM 고지 표시" || bad "DRM 고지 없음"
grep -q '개인 이용 라이선스' <<< "$EHTML" && ok "라이선스 문구" || bad "문구 없음"
grep -q '다운로드 5회' <<< "$EHTML" && ok "횟수/기한 표시" || bad "횟수 표시 없음"
# 다운로드 로그 테이블·기록 함수 존재
wp eval 'echo function_exists("wc_download_log_file_url") || class_exists("WC_Download_Handler") ? "log-ok" : "BAD";' 2>/dev/null | grep -q log-ok \
  && ok "다운로드 로그 시스템(WC 기본)" || bad "로그 시스템 없음"
wp db query "SHOW TABLES LIKE '%download_log%'" --skip-column-names 2>/dev/null | grep -q download_log \
  && ok "download_log 테이블" || bad "download_log 테이블 없음"
# 워터마크 미삽입 정책과 일치 — 실제 워터마크 표시 안 함
grep -vq '워터마크가 삽입' <<< "$EHTML" && ok "미삽입 워터마크 미표기 (DESIGN.md §6.4)" || bad "없는 워터마크를 표기"

echo "== TASK-0402 중복 로그인 방지 (Loggedin) =="
wp plugin is-active loggedin && ok "Loggedin 활성" || bad "Loggedin 비활성"
[ "$(wp loggedin settings get maximum 2>/dev/null)" = "1" ] \
  && ok "동시 세션 최대 1" || bad "maximum=$(wp loggedin settings get maximum 2>/dev/null)"
[ "$(wp loggedin settings get logic 2>/dev/null)" = "logout_oldest" ] \
  && ok "신규 로그인 시 기존 세션 강제 종료" || bad "logic=$(wp loggedin settings get logic 2>/dev/null)"

echo
if [ "$FAIL" -eq 0 ]; then echo "ALL PASS"; else echo "FAILURES FOUND"; exit 1; fi
