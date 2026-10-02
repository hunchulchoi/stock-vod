# WooCommerce 및 코어 플러그인 번들 (TASK-0203)

> 작성일: 2026-10-02
> 산출물: 활성 플러그인 구성 + `wp-content/plugins/stock-vod-core/` + `scripts/verify-shop.sh`

## 설치된 코어 번들

| 플러그인 | 용도 | 비고 |
| --- | --- | --- |
| WooCommerce | 디지털 상품 판매·주문 | 무료 |
| Tutor LMS | 강의·커리큘럼·진도율 | 무료 버전(Pro는 TASK-04xx에서 라이선스 필요 시 판단) |
| Loggedin | 동시 접속 세션 제한 | TASK-0402 연계 |
| stock-vod-core | 커스텀 기능(아래) | 자체 플러그인 |

## WooCommerce 기본 세팅 (wp-cli 적용)

- `woocommerce_currency = KRW`, `woocommerce_default_country = KR`
- `woocommerce_ship_to_countries = disabled` — 디지털 상품이라 배송지 수집 없음
- `woocommerce_enable_guest_checkout = no` — 수강 권한·보관함 연동을 위해 회원 필수

## stock-vod-core 플러그인

- `woocommerce_checkout_fields` 필터: billing 주소 6종 + `billing_company` 제거, shipping 필드 전체 제거 — 이름·연락처·이메일만 유지 (DESIGN.md §6.5)
- `woocommerce_cart_needs_shipping_address = false` — 배송 단계 스킵
- 결제/장바구니 페이지는 **클래식 숏코드**(`[woocommerce_checkout]`/`[woocommerce_cart]`)로 고정 — 블록 결제에서는 필터 미적용, 국내 PG 플러그인 호환성도 클래식이 안전

## 재현 (새 환경 부트스트랩)

```bash
cp .env.example .env   # 비밀번호 입력
./scripts/bootstrap.sh # 컨테이너 기동 → WP 설치 → 테마/플러그인 활성 → Woo 세팅 → 검증 3종
```

## 자동 생성 페이지

Woo: `shop`, `cart`, `checkout`, `my-account` / Tutor: `dashboard`, `student-registration`, `instructor-registration`

## 검증

```bash
./scripts/verify-shop.sh   # ALL PASS
```

## 잔여 사항

- PortOne 결제 연동은 TASK-0501 (상점 키·계약 필요)
- WooCommerce Subscriptions(유료)는 TASK-0504 멤버십 단계에서 구매 여부 결정

## 중복 로그인 방지 (TASK-0402)

- 플러그인: **Loggedin** (세션 관리 플러그인, WP-CLI 지원)
- 설정: `maximum 1`, `logic logout_oldest` — 신규 로그인이 기존 세션을 만료시킴 (DESIGN.md §6.3의 "다른 기기에서 로그인되어 접속이 종료되었습니다" 흐름과 일치)
- bootstrap.sh가 자동 설정, verify-shop.sh로 검증
- 유의: 기존 세션 만료 시 사용자 안내 문구는 플러그인 기본값 사용 — 커스텀 문구 필요 시 별도 필터 추가

## 전자책 다운로드·보관함 (TASK-0502)

- WooCommerce downloadable+virtual 상품. 파일은 `uploads/woocommerce_uploads/` 보호 디렉터리 — nginx `deny all`로 직접 접근 차단, 인증 다운로드 링크(`?order=&email=&key=`)만 유효
- 설정: `woocommerce_downloads_require_login=yes`, `woocommerce_downloads_grant_access_after_payment=yes`(결제 승인 즉시 권한)
- 상품별 `download_limit`/`download_expiry` (데모: 5회·30일 — 정책 확정 필요)
- 마이페이지 `전자책 보관함` 엔드포인트(`/my-account/ebook-library/`): 잔여 횟수·만료일·다운로드 버튼 (`[sv_ebook_library]`)
- 데모: "실전 차트 분석 가이드" 상품 + demostudent 완료 주문 시드

### 리뷰 반영 (TASK-0502, 2차)

- nginx 보호 경로는 `location ^~` 프리픽스로 처리 — 정적 확장자 정규식 우회 차단
- 보관함은 `wc_get_customer_download_permissions()`(stdClass 행) 전체 조회 + `wc_get_customer_available_downloads()`의 URL 매핑 — 소진/만료 건도 상태 표시
- 데모 주문에 `billing_email` 필수 (다운로드 인증 요건)
- 데모 회원 계정 시드(demostudent/demostudent2)를 seed-demo.sh로 이동

## 전자책 DRM 고지 (TASK-0503)

- 다운로드 가능 상품 상세에 `sv-notice` 고지: 개인 이용 라이선스, 계정 공유·재배포·재판매 금지, 다운로드마다 계정·시각·IP 기록(woocommerce_download_log), 상품별 횟수·기한 표기
- 워터마크 삽입은 미구현 — DESIGN.md §6.4에 따라 없는 기능은 표기하지 않음. 실제 워터마크는 PDF 라이브러리(예: 서버사이드 스탬핑) 도입이 필요한 별도 결정 사항
