#!/usr/bin/env bash
# TASK-0201 검증 스크립트: 로컬 WordPress 개발환경 스모크 테스트
# 사용법: ./scripts/verify-env.sh [BASE_URL]  (기본값 http://localhost:8080)
set -euo pipefail

BASE_URL="${1:-http://localhost:8080}"
FAIL=0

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

echo "== DB 연결 =="
check "MariaDB ping" docker compose exec -T db mariadb-admin ping --silent

echo "== PHP 버전 (8.2+ 요구) =="
PHP_VER=$(docker compose exec -T wordpress php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;' 2>/dev/null || echo "0.0")
if awk -v v="$PHP_VER" 'BEGIN{exit !(v>=8.2)}'; then
  echo "PASS  PHP $PHP_VER >= 8.2"
else
  echo "FAIL  PHP $PHP_VER < 8.2"; FAIL=1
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

echo "== 정적 자산 캐싱 =="
STATIC_HEADERS=$(curl -sI "$BASE_URL/wp-includes/css/dashicons.min.css" || true)
if echo "$STATIC_HEADERS" | grep -qiE '^(Cache-Control|Expires):'; then
  echo "PASS  정적 자산 캐시 헤더 존재"
else
  echo "FAIL  정적 자산 캐시 헤더 없음"; FAIL=1
fi

echo
if [ "$FAIL" -eq 0 ]; then echo "ALL PASS"; else echo "FAILURES FOUND"; exit 1; fi
