# 호스팅 환경 세팅 (TASK-0201)

> 작성일: 2026-10-02
> 범위: 로컬 Docker 개발환경(완료) + 프로덕션 호스팅 세팅 런북(계정 필요)

## 1. 로컬 개발환경 (완료)

프로덕션 사양을 미러링한 Docker 구성. `docker-compose.yml` + `nginx/conf.d/default.conf`.

| 서비스 | 이미지 | 역할 |
| --- | --- | --- |
| db | `mariadb:11.4` | MariaDB (헬스체크 내장) |
| wordpress | `wordpress:php8.2-fpm` | PHP 8.2-FPM + WP 코어 |
| nginx | `nginx:1.27-alpine` | 리버스 프록시, 보안 헤더, 정적 캐싱 |

### 실행

```bash
cp .env.example .env   # WORDPRESS_DB_PASSWORD 등 입력
docker compose up -d
./scripts/verify-env.sh   # 스모크 테스트 (컨테이너·DB·PHP 8.2·보안 헤더·캐싱)
open http://localhost:8080  # WP 설치 마법사
```

### Nginx 설정 요약 (`nginx/conf.d/default.conf`)

- 보안 헤더: `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`, `server_tokens off`
- 정적 자산 캐싱: CSS/JS/폰트 30일 immutable, 이미지 7일
- `wp-config.php`·`.ht*`·업로드 디렉토리 PHP 실행 차단
- `client_max_body_size 256m` (전자책·전문가 상품 업로드 대비)
- gzip: css/js/json/svg

## 2. 프로덕션 세팅 런북 (호스팅 계정 확보 후 진행)

### 2-1. 서버 요구사항

- PHP 8.2+ (FPM), MariaDB 10.6+ 또는 MySQL 8.0+, Nginx
- 디지털 상품(다운로드·VOD 스트리밍 임베드) 특성상 대역폭보다 I/O·안정성 우선
- 권장: 카페24/닷홈 매니지드 워드프레스 호스팅 또는 VPS(Nginx + PHP-FPM 직접 구성)

### 2-2. SSL 인증서

- Let's Encrypt + certbot: `certbot --nginx -d example.com -d www.example.com`
- 80→443 리다이렉트, HSTS(`Strict-Transport-Security`) 추가 — 발급 후 `default.conf`에 TLS server 블록 확장
- Vimeo 도메인 락·PG 결제창 모두 HTTPS 필수이므로 도메인 확정이 선행 조건
- **자동 갱신 검증**:
  - `certbot renew --dry-run`으로 갱신 시뮬레이션 통과 확인
  - `systemctl list-timers | grep certbot`으로 갱신 타이머 동작 확인
  - 갱신 후 재적용 hook: `/etc/letsencrypt/renewal-hooks/deploy/`에 `nginx -t && systemctl reload nginx` 스크립트 배치
  - 만료 알림 이메일 등록(`certbot register` 시) 또는 만료일 모니터링

### 2-3. 성능 최적화 체크리스트

- [ ] PHP: `opcache.enable=1`, `memory_limit=256M`, `upload_max_filesize/post_max_size=256M`
- [ ] MariaDB: `innodb_buffer_pool_size`(가용 메모리 50~70%), 슬로우쿼리 로그
- [ ] Nginx: `fastcgi_cache`(익명 페이지 캐시, 로그인·수강실·결제 경로는 bypass), 위 정적 캐싱 그대로 적용
- [ ] WP: 오브젝트 캐시(Redis) + 페이지 캐시 플러그인(WP Rocket 또는 호스팅 내장)
- [ ] 이미지 WebP 변환, 영상은 Vimeo 외부 호스팅(서버 부하 없음)

### 2-4. 보안 체크리스트

- [ ] 위 Nginx 보안 헤더 + HSTS
- [ ] `wp-admin`·`xmlrpc.php` 접근 제한(IP 또는 rate limit)
- [ ] DB 계정 최소 권한, `wp-config.php` 0600
- [ ] WooCommerce 다운로드 경로 Force Download / X-Accel-Redirect (TASK-0503 연계)
- [ ] 자동 업데이트(코어 마이너·보안 패치) 활성화 + 일일 백업(파일+DB) 스케줄

### 2-5. 배포 전 확인 필요 정보

| 항목 | 비고 |
| --- | --- |
| 서비스 도메인 | SSL 발급·Vimeo 도메인 락·소셜 로그인 콜백 URL에 필요 |
| 호스팅 계정/서버 접근 | SSH 또는 매니지드 패널 |
| DNS 관리 권한 | A 레코드·서브도메인 |

## 3. 검증 기록

- 2026-10-02 로컬: `scripts/verify-env.sh` ALL PASS (PHP 8.2, MariaDB ping, 보안 헤더 3종, 정적 캐시 헤더, HTTP 200)
