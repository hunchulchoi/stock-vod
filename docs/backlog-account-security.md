# 백로그 #40 · #42 · #44 — 세션 안내·계정 노출·전자책 메뉴 개선

## 문제와 변경

### #40. 다른 기기 로그인 후 기존 브라우저 안내

설치된 Loggedin 3.3.1은 `check_password` 필터의 우선순위 10에서 오래된 세션을 지우며, `loggedin_destroy_oldest_session` 액션에는 사용자 ID만 전달한다. 기존 브라우저는 다음 요청에서 비회원으로 돌아가지만 접속이 종료된 이유가 표시되지 않았다.

우선순위 9에서 해당 사용자의 세션 검증값을 일시적으로 기억하고, Loggedin이 실제 삭제했다고 알린 세션만 구분한다. 삭제된 세션의 **해시 검증값**에 대응하는 사유를 쿠키 유효기간 이내·최대 14일의 transient에 저장한다. 비밀번호·원본 토큰은 저장하거나 출력하지 않는다.

WordPress가 쿠키 서명을 검증한 뒤 `auth_cookie_bad_session_token`을 호출했을 때만 사유를 확인한다. 기존 브라우저에는 다음 안내와 `다시 로그인` 버튼이 표시된다.

> 다른 기기에서 로그인되어 접속이 종료되었습니다. 계속 이용하려면 다시 로그인해 주세요.

새 브라우저는 그대로 로그인 상태를 유지한다. 임의로 잘못 만든 쿠키나 관리자가 수동으로 종료한 세션을 다른 기기 로그인으로 오인하지 않는다. 해당 사유가 확인된 REST 요청에는 한국어 메시지와 `sv_session_ended`, HTTP 401을 반환한다. 기존 인증 오류는 덮어쓰지 않는다.

### #42. 비회원 사용자 목록·작성자 계정 경로 노출

- 비회원의 `/wp-json/wp/v2/users`, 개별 사용자 및 `?rest_route=` 변형 요청은 한국어 HTTP 401 응답으로 차단한다.
- 로그인한 편집자의 기존 사용자 API와 WordPress 권한 판단은 유지한다.
- WordPress 작성자 아카이브와 `?author=` 접근은 계정 경로로 리다이렉트하지 않고 HTTP 404로 응답한다.
- 사용자 사이트맵 provider를 제거한다. 사이트맵 인덱스에 사용자 사이트맵이 없으며 `/wp-sitemap-users-1.xml`은 404로 응답한다.
- 공개 WordPress 작성자 링크는 계정 슬러그를 포함하지 않는 강의 목록으로 연결한다. Tutor의 승인된 전문가 공개 프로필을 일괄 차단하지 않는다.
- PHP 상세 버전 헤더 노출 방지는 별도의 nginx `fastcgi_hide_header X-Powered-By`와 PHP `expose_php=Off` 설정으로 처리한다.

### #44. 디지털 전용 마이페이지 메뉴 정리

WooCommerce의 `다운로드`, `주소` 메뉴를 제거하고 `전자책 보관함` 한 곳에서 전자책 이용 상태와 다운로드를 확인하도록 통합한다. 주문 내역·계정 정보·로그아웃은 유지한다.

이전에 저장한 URL도 끊기지 않도록 `/my-account/downloads/`는 전자책 보관함으로, `/my-account/edit-address/`는 계정 정보로 HTTP 302 이동한다. 전자책 다운로드 권한·잔여 횟수·만료 정책은 기존 WooCommerce 검증을 그대로 사용한다.

## 테스트와 확인

`scripts/test-account-security.php`를 구현 전에 실행해 11개 실패를 확인했다. 구현 후 사용자 API·사이트맵·메뉴·실제 Loggedin 세션 무효화·인증 보존·쿠키 위조 및 수동 종료의 잘못된 사유 방지 테스트가 모두 통과했다.

```bash
docker cp scripts/test-account-security.php stock-vod-wpcli-1:/tmp/test-account-security.php
docker compose -f docker-compose.yml exec -T wpcli wp eval-file /tmp/test-account-security.php
node scripts/verify-account-security.cjs
```

브라우저 통합 테스트는 로컬에서만 임시 사용자를 만들고, 각각 독립된 두 브라우저에서 실제 WooCommerce 로그인 요청을 보낸다. 모바일 390px·PC 1440px에서 새 로그인 후 기존 세션의 한국어 안내, 로그인 상태 해제, 최소 48px 재로그인 버튼, 페이지 가로 넘침 없음, 새 브라우저 로그인 유지, 오래된 세션 API의 동일한 HTTP 401 사유를 확인했다. 마이페이지 메뉴와 과거 주소의 이동도 검증했다.

비회원 HTTP 검증은 사용자 REST 목록·개별 정보·쿼리형 경로의 401, 작성자 아카이브·작성자 쿼리·사용자 사이트맵의 404, 계정 경로로 리다이렉트하지 않음, 사이트맵 인덱스에서 사용자 경로가 빠짐을 확인했다. 검증용 사용자·게시글·기록은 테스트 종료 후 제거한다. 운영에 검증용 계정을 만들지 않는다.

사용자의 요청에 따라 에이전트 리뷰는 수행하지 않았다. 위 기록은 로컬 구현 검증이며 운영 배포 확인은 전체 백로그 배포 기록에 함께 정리한다.

## 수정 파일

- `wp-content/plugins/stock-vod-core/includes/account-security.php`
- `scripts/test-account-security.php`
- `scripts/verify-account-security.cjs`
- 코어 플러그인의 새 모듈 `require_once` 연결

## 운영 확인

v0.2.16 공개 운영 요청에서 비회원 사용자 API 401, 작성자 조회와 사용자 사이트맵 404, 사용자 사이트맵 제거 및 PHP 버전 헤더 제거를 확인했다. 실제 두 브라우저 로그인·세션 종료·보관함 메뉴와 기존 URL 이동은 로컬 임시 계정으로 검증했고 운영에 시험 계정·주문은 생성하지 않았다.
