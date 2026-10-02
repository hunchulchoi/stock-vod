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

## 최종 배포 확인 — v0.2.18

2026-10-02 `v0.2.18`을 main에 반영하고 운영 배포했다. 읽기 전용 운영 검증에서 홈페이지와 시세·뉴스 JSON 응답, 비회원 사용자 API 401, 작성자·사용자 사이트맵 404, PHP 버전 헤더 제거를 확인했다. 메인의 정상 응답 3회 TTFB는 546·469·320ms였으며 해당 시점·회선의 측정값이다. 계정이 필요한 세션·권한 흐름은 로컬 통합 테스트 결과로 구분한다. Vimeo 실제 재생은 사용자의 정상 동작 확인을 기록하며, 자동 테스트의 외부 연결 제한을 봇 차단이라는 확정 원인으로 표현하지 않는다.

## #42 재오픈 대응 — 공개 oEmbed의 작성자 식별 정보

기존 사용자 API와 작성자 아카이브 보호와 별개로, WordPress의 공개 `/wp-json/oembed/1.0/embed`는 기본 응답에 게시물 작성자의 `author_name`, `author_url`을 넣는다. 작성자 표시명이 계정명과 같으면 사용자 목록을 차단한 뒤에도 이 공개 임베드 정보에서 계정명이 나타날 수 있다.

WordPress의 실제 `get_oembed_response_data()`와 REST 컨트롤러가 공통으로 사용하는 `oembed_response_data` 필터에서 두 작성자 식별 필드를 제거했다. 본 사이트 콘텐츠의 공개 임베드 메타데이터를 만드는 경로에 적용하며, 로그인 여부에 따라 결과를 달리하지 않아 로그인한 편집자가 생성한 공개 응답이 캐시·공유되어도 작성자 정보가 섞이지 않는다.

제목, HTML 임베드 코드, 이미지 주소·크기, 제공자 정보와 프레임 크기는 유지한다. 기존 비공개·미발행 콘텐츠의 oEmbed 404 정책과 인증한 편집자의 `/wp/v2/users/me` 사용자 식별 정보·권한도 그대로 유지한다. Vimeo 등 외부 제공자에서 받은 oEmbed 응답이나 화면에 명시한 공개 영상 제작자 표시는 이 필터의 대상이 아니다.

### TDD 및 실제 HTTP 확인

임시 로컬 사용자·게시물·이미지로 먼저 다음 경로의 개인정보 제거 테스트를 추가했고, 구현 전에 6개 실패를 확인했다.

- WordPress 네이티브 `get_oembed_response_data()`
- 같은 사이트 URL의 `get_oembed_response_data_for_url()`
- `/oembed/1.0/embed` REST 요청 처리
- nginx를 거친 실제 비회원 HTTP JSON 응답
- `?rest_route=/oembed/1.0/embed&format=xml` 실제 HTTP XML 응답
- 편집자 로그인 상태에서 생성한 공개 oEmbed 응답

구현 후 위 테스트와 기존 계정·세션·권한 테스트가 모두 통과했다. 실제 HTTP 응답은 200 상태와 제목·HTML·이미지를 유지하면서 작성자 식별 필드를 포함하지 않는다. 공개 XML도 정상 구조를 유지한다. 별도로 임시 게시물을 초안으로 전환해 편집자에게도 공개 oEmbed가 404를 반환함을 확인했다.

```bash
docker cp scripts/test-account-security.php stock-vod-wpcli-1:/tmp/test-account-security.php
docker compose -f docker-compose.yml exec -T wpcli wp eval-file /tmp/test-account-security.php
```

테스트에 사용한 계정·게시물·업로드 이미지는 종료 시 제거했다. 계정명·비밀번호·원본 토큰은 테스트 출력과 문서에 포함하지 않았다. 에이전트 리뷰는 사용자 지시대로 생략했으며, 운영 배포와 Plane 상태 변경은 전체 백로그 통합 작업에서 진행한다.

추가 공개 경로 검증 `scripts/verify-oembed-privacy.cjs`는 실제 공개 강의의 REST·쿼리 경로와 JSON·XML 네 가지 조합을 대상으로 작성자 필드 비노출과 임베드 제목·HTML·썸네일 보존을 확인한다. 운영 v0.2.18에서 네 가지 실패를 먼저 확인했고 수정된 로컬 환경에서는 네 가지 모두 통과했다. 응답 원문이나 작성자 식별 값은 출력하지 않는다.

### 운영 배포 확인 — v0.2.19

2026-10-02 `v0.2.19` 운영에서 공개 강의 URL을 대상으로 REST·쿼리 경로 각각의 JSON·XML 응답 네 가지를 확인했다. 모든 응답은 HTTP 200이며 `author_name`·`author_url`이 없고, 제목·HTML·썸네일은 유지된다. 기존 사용자 API 401, 작성자·사용자 사이트맵 404, PHP 버전 헤더 비노출도 통과했다. 작성자 식별 값은 테스트 출력·문서에 포함하지 않았다. 인증한 편집자와 비공개 콘텐츠 보호는 로컬 통합 테스트에서 확인했으며 운영 시험 계정은 만들지 않았다.
