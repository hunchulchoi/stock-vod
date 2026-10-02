# 한국어 UI 및 토스증권 스타일 UX 개선

작성일: 2026-10-02. 대상: 현재 구현된 WordPress/Astra·WooCommerce·Tutor 화면.

## 근거

Plane의 Wishket 158804 공고(`ad16583b-c3d5-4d2c-9135-1a5e995b9876`), UX 벤치마킹(`1a6dccf9-b323-45d8-8810-c63bed9a1c5c`), IA(`acf61147-abb3-43d0-8ccf-9e14454b2fc5`)와 저장소 `DESIGN.md`를 확인했다. 사용자 요청은 전체적인 UX·디자인 개선 및 한글 표시다.

## 화면 변경

- 다크 토큰·Pretendard·1280px·카드 12px·4→2→1열·차트/뉴스 60:40 유지. 제목·가격·행동·보조 설명의 위계를 정돈했다.
- Astra의 자동 영문 페이지 메뉴를 실제 WooCommerce/Tutor 페이지로 연결되는 한글 헤더로 대체했다. 모바일 하단은 홈·강의·전자책·내 강의실이며 현재 위치를 `aria-current`로 표시한다. 실제 구매 바가 있을 때 하단 메뉴를 숨긴다.
- 홈: 좌정렬 히어로·나란한 CTA·시장/뉴스 제목·무료 강의 제목·주제별 카드 그림·가입 혜택·간결한 푸터. 모바일은 장식용 공부 노트를 숨겨 내용을 먼저 보여준다.
- 강의 목록·상세·커리큘럼, 전자책 목록·상세, 계정·가입·장바구니·결제·주문 표·보관함에 다크 표면과 동일한 폼·버튼·포커스를 적용했다.
- 초기 영문 서비스명 `Stock VOD`에만 가칭 **투자배움**을 적용한다. 관리자가 정한 별도 이름·페이지 제목·슬러그는 덮어쓰지 않는다.
- 단색 데모 썸네일은 저장소 SVG 학습 주제 그림으로 대체한다. 기존 실제 콘텐츠의 썸네일은 유지한다. 전자책 그림은 표지 미등록 상태의 일반적인 PDF 자리 표시자이며 실제 책 표지라고 표현하지 않는다.

## 한글과 가입 동선

`scripts/configure-ux.sh`가 한국어 코어·Astra·WooCommerce·Tutor 번역팩을 설치하고 `configure-ux.php`로 기존 기본 페이지 제목·원화 소수점·기본 상품 분류·가입 안내를 설정한다. Tutor의 미번역 프런트 문구는 해당 text domain과 한국어 locale에만 보완한다. bootstrap에서 동일 설정을 호출해 재현 가능하게 했다.

WooCommerce 마이페이지 회원가입과 WordPress 회원가입을 활성화해 무료 PDF CTA가 실제 가입 폼으로 이어진다. 로그인 회원은 PDF 다운로드, 자산이 없으면 준비 중 상태를 보여준다. 무료 PDF CTA에서 가입·로그인하면 고정 내부 경로 `/#sv-benefits`로 복귀하며 임의 외부 복귀 URL은 허용하지 않는다. 소셜 로그인 연동을 완료한 것처럼 표현하지 않는다.

## 금융 정보

- 한국어 locale로 설정한 기존 TradingView Top Stories에서 실제로 영문 기사와 밝은 배경이 확인되어, 공고에서 허용한 경제지 RSS 방식으로 전환했다.
- 출처: [매일경제 공식 RSS 안내](https://www.mk.co.kr/rss)의 증권 RSS. 기사 제목·원문 링크·발행 시각만 표시한다. 본문은 가져오지 않는다. 오래된 기사를 실시간 속보로 표시하지 않는다.
- `GET /wp-json/sv/v1/news` → `{html}`. 서버 성공 캐시 5분·실패 캐시 30초. 마지막 정상 데이터는 24시간 보관하며 실패 시 갱신 지연 안내와 실제 기사 날짜를 유지한다. 아무 데이터도 없으면 다시 시도 안내를 제공한다. 브라우저는 5분마다 갱신하고 링크에 포커스가 있거나 탭이 숨겨졌으면 교체하지 않는다.
- RSS 크기는 1MB로 제한하며 DTD/외부 엔티티·비HTTPS·다른 도메인·미상 발행시각을 제외한다. 제목·URL·날짜는 출력 시 이스케이프한다.
- 실제 무료 임베드에서 `KRX:KOSPI`가 표시되지 않아, [TradingView 공식 예시](https://www.tradingview.com/widget-docs/widgets/watchlists/market-overview)에 있는 `FOREXCOM:SPXUSD`로 기본 차트를 변경했다. **기본: S&P 500 · 지수 CFD**로 명시해 위젯 안에서 종목을 바꿔도 기본 심볼 안내임을 알 수 있게 한다. 코스피 현물·정식 실시간 지수와 동일하다고 표현하지 않는다. 위젯 심볼 변경 기능은 유지한다.
- 기존 지수 티커 6종·지연 시세 안내·한국식 빨강/파랑·일시정지는 유지한다. iframe의 거래소명·상품 코드 같은 고유 표기는 외부 제공자 표시다.

## 검증과 재현

TDD: 한국어/내비게이션 테스트 실패 → 구현, 가입 동선/기본 영문 분류 실패 → 수정, RSS 파싱 테스트 실패 → 구현. CSS 작업도 별도 Codex 개발 파트너가 선행 실패 테스트 후 구현했다.

```bash
./scripts/configure-ux.sh
python3 scripts/test-design-css.py
python3 scripts/verify-ux.py
docker compose exec -T wpcli wp eval-file - < scripts/test-ux-render.php
docker compose exec -T wpcli wp eval-file - < scripts/test-news.php
node scripts/test-news-refresh.cjs
./scripts/verify-theme.sh
./scripts/verify-home.sh
./scripts/verify-shop.sh
./scripts/verify-course.sh
```

실제 브라우저 검사에는 Playwright와 Chrome이 필요하다. 예시:

```bash
npm install --prefix /tmp/stock-vod-browser playwright --no-audit --no-fund
SV_PLAYWRIGHT_PATH=/tmp/stock-vod-browser/node_modules/playwright \
SV_CHROME_PATH='/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' \
node scripts/verify-ux-browser.cjs
```

CSS 20개, HTTP 한글/동선 6개, PHP 상태 렌더 10개, RSS 7개 검사 통과. 브라우저 320·390·768·1440px에서 가로 넘침·한글 폼·48px 입력·모바일 메뉴·라이트박스 Esc/포커스 복귀·동작 줄이기·PC CTA 배치를 확인했다. 기존 테마·홈·수강 권한·진도·일일 한도·다운로드/보호 경로 회귀 검사 및 PHP 문법 검사도 통과했다.

별도 Codex 읽기 전용 코드 리뷰에서 3건을 확인하고 반영했다: Tutor 로그인 대비, 심볼 변경 시 기본 차트 라벨 의미, 뉴스 응답 대기 중 포커스 유실. 뉴스 핸들러의 지연 응답/성공/HTTP 실패/탭 숨김 레이스 검증을 추가했다.

추가 실화면 검증에서 로그인 후 Tutor4 대시보드가 테마 셸을 숨기고 흰색·영문 화면을 표시하는 것을 확인했다. 플러그인의 공식 `show_dashboard_site_header/footer`, `show_learning_site_header/footer` 옵션을 사용하고 Tutor4의 semantic 색상 변수를 매핑했다. 문맥/복수형 번역도 보완했다. LMS 로그인에는 고정 한글 라벨과 자동완성을 추가했다. `verify-member-ux.cjs`로 비회원 LMS 대비·라벨, 로그인 후 대시보드 한글/다크·보관함·실제 무료 PDF 로그인 복귀를 확인했다. 이 검사는 시드된 데모 수강생을 사용하고 `SV_TEST_USER`/`SV_TEST_PASSWORD`로 지정할 수도 있다. 실행 환경 변수는 일반 브라우저 검사와 같다.

재검수에서 기존 3건 반영을 확인했고, 추가로 발견된 Tutor 첫 진입 안내 버튼의 역상 글자 대비도 밝은 토큰으로 보정했다. 브라우저 검사에 해당 버튼의 실제 대비(4.5:1 이상)와 역상 토큰 검증을 추가하고 통과했다. 총 4건의 검수 지적을 반영했다. PG 계약·소셜 로그인·Vimeo 도메인 제한·실제 상품 콘텐츠·시스템 차트 멤버십·전문가 상품 등록/정산 개발의 완료를 이번 화면 개선으로 대신하지 않는다.

## 완료 기록

- 구현 커밋: `439a001` (`feat: polish Korean UX across the stock education storefront`).
- Plane 작업 이슈: `c4ad4d2b-df2c-494d-927f-e706c3eb3da2` — 검증·검수 결과 댓글 등록, Done.
- Plane 작업 문서: `b5883378-8613-43c1-962d-be5f55fa43d6`.
- 기존 디자인 가이드 페이지 `c4aeaf24-f06e-42e5-9886-906d5dfdbf92`도 최신 `DESIGN.md`로 갱신했다.

## 운영 전자책·전문가 폼 보완

WooCommerce의 영문 coming-soon 차단과 Astra 모바일 2열 충돌을 해결하고 전문가 등록 폼의 정렬·라벨·입력 크기·비밀번호 조작을 보완했다. [전자책 및 전문가 폼 수정 기록](commerce-form-polish.md)에 실제 화면과 제출 검증을 기록했다.
