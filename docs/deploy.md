# 프로덕션 배포 — stock-cafe.devfor.link (Portainer)

> 작성일: 2026-10-02
> 대상: devfor.link 공용 인프라 (traefik + sablier + mariadb + minio)

## 구성

| 서비스 | 이미지 | 역할 |
| --- | --- | --- |
| wordpress | `docker/wordpress/Dockerfile` 빌드 (`wordpress:php8.2-fpm`) | WP 코어 + 테마/플러그인 베이크, entrypoint가 기동 시 볼륨으로 동기화 |
| nginx | `docker/nginx/Dockerfile` 빌드 (`nginx:1.27-alpine`) | 리버스 프록시·보안 헤더·정적 캐싱, Traefik 라우팅 대상 |
| wpcli | `wordpress:cli-php8.2` | 운영용 WP-CLI (1회성) |

- DB: 공용 `mariadb` 컨테이너 (`mariadb_default` 네트워크), DB/계정 `stock-vod` 사전 생성됨
- 파일 스토리지: 공용 `minio` (`minio_default`), 버킷 `stock-vod`
- 외부 네트워크만 사용 — 이 호스트는 docker 브리지 IPv4 풀이 고갈돼 프로젝트 네트워크 생성이 실패한다
- WordPress·nginx는 `restart: unless-stopped`로 상시 기동한다. 이 스택의 Sablier 라벨과 라우터 슬립 미들웨어를 제거해 첫 접속·REST API가 대기 HTML을 정상 응답으로 받는 경로를 없앴다. 공용 Sablier나 다른 사이트 설정은 변경하지 않는다.

## Portainer 스택

- 스택명: `stock-cafe` (ID 23), Git repo `forgejo.dgst.me/choihunchul/stock-vod`, ref `refs/heads/main`
- compose 경로: `compose.yaml` (로컬용 `docker-compose.yml`과 별개)

### 필수 Environment variables

| 변수 | 설명 |
| --- | --- |
| `DB_NAME` `DB_USER` `DB_PASSWORD` | 공용 mariadb 계정 — 미설정 시 배포 즉시 실패 |

### 선택 Environment variables

| 변수 | 기본값 |
| --- | --- |
| `DB_HOST` / `DB_PORT` | `mariadb` / `3306` |
| `WP_URL` | `https://stock-cafe.devfor.link` |
| `TRAEFIK_HOST` | `stock-cafe.devfor.link` |
| `WORDPRESS_TABLE_PREFIX` | `sv_` |
| `WORDPRESS_DEBUG` | `0` |
| `HTTP_PORT` | `18090` (127.0.0.1 디버그 바인드) |
| `S3_*` / `AWS_*` | minio 기본값, 서로 alias fallback |

## CD — 태그 push 자동 리빌드

`git tag vX.Y && git push --tags` → Forgejo repo webhook(`refs/tags/*` push 이벤트)
→ Portainer stack webhook → `AutoUpdate{Webhook, forceUpdate, forcePullImage}`
→ 리포 재클론 + 이미지 리빌드 + 재배포.

- Portainer webhook URL은 스택 상세의 `AutoUpdate.webhook` — 인증 없는 트리거이므로 비공개 유지
- `forceUpdate: true` 덕분에 같은 커밋 재태깅도 리빌드됨

## 운영 명령

```bash
# wp-cli (테마/플러그인 활성화, 시드 등) — Portainer console 또는:
docker exec <stock-cafe wpcli 컨테이너> wp plugin list
# 직접 확인 (Traefik/sablier 우회)
curl -s http://127.0.0.1:18090/wp-login.php -o /dev/null -w '%{http_code}'
```

## 주의

- nginx는 `resolver 127.0.0.11` + 변수 기반 `fastcgi_pass`로 이 스택의 고유 별칭 `stock-cafe-php`를 요청 시점에 해석한다. 공용 네트워크에서 다른 사이트의 일반 `wordpress` 별칭으로 연결되는 것을 방지한다
- `wp-config.php`는 DB/설정 env fingerprint가 바뀔 때만 재생성 (salt 재발급으로 세션 깨짐 방지)
- 업로드: `woocommerce_uploads` 직접 접근은 nginx `^~` deny — WooCommerce 다운로드 경유만 허용
- 이미지 배포 후 코어 플러그인의 버전별 UX 설정이 최초 요청에서 실행된다. 한국어·회원가입·기본 제목 설정이 bootstrap 실행 여부에 의존하지 않는다. 적용 후 운영자 설정은 매 요청 덮어쓰지 않는다. [전문가 입점 수정 기록](expert-registration-fix.md) 참고.
- 전자책 공개 화면은 `sv_storefront_setup_version=1` 최초 적용으로 Woo 기본 coming-soon을 해제한다. 이후 운영자가 설정한 준비 중/점검 상태는 보존한다. [전자책 및 전문가 폼 기록](commerce-form-polish.md) 참고.

상태 확인은 로컬 `/?rest_route=/`를 사용한다. 로그인 화면처럼 외부 HTTPS로 리다이렉트하는 경로는 정상 내부 서버를 unhealthy로 잘못 판정할 수 있어 상태 확인에 사용하지 않는다.

## main 태그 푸시 — v0.2.20

2026-10-02 사용자의 요청으로 최신 main에 `v0.2.20` annotated 태그를 생성해 원격에 푸시한다. 이번 태그는 검증된 v0.2.19 구현과 최종 문서를 포함한 main의 재배포 기준이다. 구현과 테마·플러그인 자산 버전(0.2.19)은 변경하지 않는다. 기존 v0.2.19 태그는 이동하지 않는다.
