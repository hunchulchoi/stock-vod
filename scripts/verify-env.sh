#!/usr/bin/env bash
# TASK-0201 검증 스크립트: 로컬 WordPress 개발환경 스모크 테스트
# 사용법: ./scripts/verify-env.sh [BASE_URL]  (기본값 http://localhost:8080)
set -euo pipefail

BASE_URL="${1:-http://localhost:8080}"
FAIL=0

# DB 자격 증명을 .env에서 로드 (없으면 compose 기본값 사용)
if [ -f .env ]; then set -a; source .env; set +a; fi
DB_USER="${WORDPRESS_DB_USER:-wordpress}"
DB_NAME="${WORDPRESS_DB_NAME:-wordpress}"
DB_PASS="${WORDPRESS_DB_PASSWORD:-}"

check() {
  local desc="$1"; shift
  if "$@" >/dev/null 2>&1; then
    echo "PASS  $desc"
  else
    echo "FAIL  $desc"
    FAIL=1
  fi
}

check_sh() {
  local desc="$1" cmd="$2"
  if bash -c "$cmd" >/dev/null 2>&1; then
    echo "PASS  $desc"
  else
    echo "FAIL  $desc"
    FAIL=1
  fi
}

echo "== 컨테이너 상태 =="
check_sh "db 컨테이너 실행 중"        "docker compose ps --status running --services | grep -qx db"
check_sh "wordpress 컨테이너 실행 중" "docker compose ps --status running --services | grep -qx wordpress"
check_sh "nginx 컨테이너 실행 중"     "docker compose ps --status running --services | grep -qx nginx"

echo "== DB 연결 (WordPress 계정으로 실제 쿼리) =="
if [ -z "$DB_PASS" ]; then
  echo "FAIL  WORDPRESS_DB_PASSWORD 미설정 (.env 확인)"; FAIL=1
else
  check_sh "WP 계정 SELECT 권한" \
    "docker compose exec -T db mariadb -u'$DB_USER' -p'$DB_PASS' '$DB_NAME' -e 'SELECT 1' --silent"
fi

echo "== PHP 버전 (8.2+ 요구) =="
PHP_MAJ=$(docker compose exec -T wordpress php -r 'echo PHP_MAJOR_VERSION;' 2>/dev/null || echo 0)
PHP_MIN=$(docker compose exec -T wordpress php -r 'echo PHP_MINOR_VERSION;' 2>/dev/null || echo 0)
if [ "$PHP_MAJ" -gt 8 ] || { [ "$PHP_MAJ" -eq 8 ] && [ "$PHP_MIN" -ge 2 ]; }; then
  echo "PASS  PHP ${PHP_MAJ}.${PHP_MIN} >= 8.2"
else
  echo "FAIL  PHP ${PHP_MAJ}.${PHP_MIN} < 8.2"; FAIL=1
fi

echo "== HTTP 응답 =="
check_sh "GET / 응답 (200 또는 설치 리다이렉트)" \
  "curl -sf -o /dev/null -w '%{http_code}' '$BASE_URL/' | grep -Eq '^(200|301|302)$'"

echo "== Nginx 보안 헤더 =="
HEADERS=$(curl -sI "$BASE_URL/" || true)
for h in X-Frame-Options X-Content-Type-Options Referrer-Policy; do
  if echo "$HEADERS" | grep -qi "^$h:"; then
    echo "PASS  헤더 $h 존재"
  else
    echo "FAIL  헤더 $h 없음"; FAIL=1
  fi
done

echo "== 정적 자산 캐싱 + 보안 헤더 =="
STATIC_URL="$BASE_URL/wp-includes/css/dashicons.min.css"
STATIC_CODE=$(curl -s -o /dev/null -w '%{http_code}' "$STATIC_URL" || echo 000)
STATIC_HEADERS=$(curl -sI "$STATIC_URL" || true)
if [ "$STATIC_CODE" = "200" ]; then
  echo "PASS  정적 자산 응답 200"
else
  echo "FAIL  정적 자산 응답 $STATIC_CODE"; FAIL=1
fi
# no-cache/no-store가 아닌 양수 max-age 정책인지 값으로 검증
if echo "$STATIC_HEADERS" | grep -iE '^Cache-Control:' | grep -qiE 'max-age=[1-9]'; then
  echo "PASS  Cache-Control max-age 유효"
else
  echo "FAIL  Cache-Control max-age 정책 없음"; FAIL=1
fi
if echo "$STATIC_HEADERS" | grep -qiE '^Expires:.*[0-9]{4}'; then
  echo "PASS  Expires 헤더 존재"
else
  echo "FAIL  Expires 헤더 없음"; FAIL=1
fi
if echo "$STATIC_HEADERS" | grep -qi '^X-Content-Type-Options:'; then
  echo "PASS  정적 응답에도 보안 헤더 존재"
else
  echo "FAIL  정적 응답 보안 헤더 없음"; FAIL=1
fi

echo
if [ "$FAIL" -eq 0 ]; then echo "ALL PASS"; else echo "FAILURES FOUND"; exit 1; fi
