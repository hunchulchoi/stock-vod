# 위시켓 포트폴리오 근거·확인 필요 사항


### 확인 필요 사항

- 국내 PG 선택·계약·상용 승인, 결제·취소·환불과 수강 권한 부여의 실제 연동 검증.
- 소셜 로그인, Vimeo 요금제·도메인 제한과 영상 보호의 실제 적용·검증.
- 전문가 전용 VOD·PDF 상품 등록, 실제 판매 내역의 정산액 산출·표시, 환불·조정 처리. 정산 자동화와는 별도 범위다.
- 시스템 차트 가이드의 실제 게시 상태와 향후 멤버십·구독 구현 범위.
- 알림톡·발송 서비스, 구매자 PDF 워터마크, 상시 모니터링·백업·복구 검증, 발주처 인수인계용 운영 매뉴얼.
- 지연 시세·차트·RSS의 실서비스 이용 조건과 정식 실시간 데이터 라이선스 필요 여부.
- 수강량·해제 시각, 다운로드 횟수·기한, 전문가 수수료·원천세·반올림 정책. 데모 기본값을 확정 정책으로 등록하지 않는다.
- 검색은 v0.2.6, 자동완성은 v0.2.7 운영 배포와 실제 Nori 분석·브라우저 검증을 완료했다. 당시 운영 공개 강의가 없어 두 유형의 통합 결과는 로컬 강의·전자책으로 검증했고 운영에서는 등록된 샘플 전자책을 확인했다. 이후 v0.2.10에서 외부 제작자의 한국어 공개 Vimeo 참고 강의 4개를 등록하고 운영 강의 검색·자동완성 노출을 확인했다. 원본 제작자를 표시하며 자체 제작 강의로 표현하지 않는다. 실제 Vimeo 재생은 테스트 환경의 연결 보안 제한으로 확인 필요다. [등록 근거](public-vimeo-courses.md)를 참고한다.
- 무료 샘플 6권의 운영 공개·가격 0원·표지·PDF 파일 존재와 2쪽 구성을 확인했다. 표지와 PDF는 이번 작업에서 직접 제작했다. 실제 판매 실적은 없다.
- 포트폴리오 등록자의 개인별 담당 범위·분담률. 기록된 수행 업무를 근거 없이 단독 수행으로 표현하지 않는다.
- [위시켓 공개 참고 포트폴리오](https://www.wishket.com/partners/wishket-portfolio/257885/)에서 배경·성과·핵심 기능·진행 단계·프로젝트 상세와 프로젝트 정보·관련 기술의 공개 구성을 확인했다. 로그인으로 제한된 상세 내용과 등록 편집 폼은 확인 필요다. 참고 사례의 기능·성과 수치는 본 프로젝트에 사용하지 않았다.
- 위시켓 프로젝트 정보: 고객사는 자체 제안용 MVP로 설명하고 민감한 정보를 기재하지 않는다. 참여 기간·개인별 참여율은 확인 필요다. 업무 범위는 기획·디자인·개발, 플랫폼은 웹, 분야는 LMS·강의 플랫폼 및 디지털 콘텐츠 커머스로 제안한다. 이미지 규격은 사용자가 지정한 기준으로 제작했다.

### 자체 검수

| 항목 | 검수 결과 |
| --- | --- |
| 비개발자 이해 | MVP·진도 기준·차트 종류를 설명하고 사용자 행동 중심으로 작성했다. |
| 문제와 해결 연결 | 5개 구축 과제에 목표와 구현 방향을 대응시켰다. |
| 업무 가치 | 무료 체험·상태 안내·재이용·운영 정책 적용의 효용을 기능별로 기술했다. |
| 실제 범위 | 제안용 MVP·고객사 납품 아님을 소개와 최종 등록본에 명시하고 미완료 기능을 구분했다. |
| 기술 난이도 | 설정·권한·다운로드·외부 데이터의 문제, 해결, 결과와 한계를 5개로 설명했다. |
| 차별성 | 구현한 이용 제어·한국어 통합·데이터 상태 안내·범위 구분에서 도출했다. |
| 과장 없음 | 매출·고객 수·전환율·수익률·확정 수행 기간을 만들지 않았고 완전한 유출 방지나 상용 결제를 주장하지 않았다. |
| 최종 등록본 일치 | 앞의 6개 성과·10개 기능·7개 진행 단계·역할·기술·30개 키워드를 같은 범위로 반영했다. |

### 요구 해석에 사용한 자료 — 완료 증거 아님

| 자료 종류 | 파일 또는 Plane 페이지 제목 | 사용 범위 |
| --- | --- | --- |
| 공고 원문 | Plane 「Wishket 158804 공고 전문 및 요구사항」 | 신규 구축 목적·필수 기능·산출물 확인. 고객 관련 정보는 등록 내용에 사용하지 않았다. |
| UX 분석 | Plane 「주식 교육 VOD·전자책 플랫폼 UX 프로세스 및 디자인 벤치마킹 분석」 | 체험·가입·수강·자료 이용의 흐름 참고. 예시 수치·확장 제안은 실제 성과에서 제외했다. |
| 개발 계획 | Plane 「시스템 설계서 및 30일 개발 계획 (DESIGN & PLAN)」 | 계획과 완료 범위를 비교했다. 계획 일정·예산·미구현 기능을 완료 근거로 사용하지 않았다. |
| 디자인·화면 구조 | [DESIGN.md](../DESIGN.md), [ia-flowchart.md](ia-flowchart.md), [design-guide.md](design-guide.md) | 화면·문구·정책 기준 확인. 설계에 있는 기능 전체가 구현됐다고 해석하지 않았다. |

### 내부 검증 근거 표 — 완료 자료와 소스

| 확인한 구현·검증 범위 | 완료 자료·소스 파일 | Plane 완료 페이지 제목 |
| --- | --- | --- |
| 솔루션 구성·원화·디지털 상품 설정·세션 제한·전자책 다운로드·보관함 | [plugins-setup.md](plugins-setup.md), [stock-vod-core.php](../wp-content/plugins/stock-vod-core/stock-vod-core.php), [verify-shop.sh](../scripts/verify-shop.sh) | 「호스팅·테마·플러그인 세팅 (TASK-0201~0203)」 — 조회한 본문은 플러그인 구성·다운로드 중심 |
| 무료 강의·팝업·PDF 동선·지연 시세 티커 | [home-widgets.md](home-widgets.md), [stock-vod-core.php](../wp-content/plugins/stock-vod-core/stock-vod-core.php), [lightbox.js](../wp-content/plugins/stock-vod-core/assets/lightbox.js), [verify-home.sh](../scripts/verify-home.sh) | 「메인 대시보드 위젯 — 전광판 (TASK-0301)」 |
| 커리큘럼·권한·완료 표시 기반 진도·일일 한도 | [lms.md](lms.md), [stock-vod-core.php](../wp-content/plugins/stock-vod-core/stock-vod-core.php), [verify-course.sh](../scripts/verify-course.sh) | 「LMS 커리큘럼·권한 (TASK-0404)」 |
| 현재 한국어 뉴스·대체 차트·한국어 반응형 화면·가입 복귀·접근성·리뷰 반영 | [ux-polish.md](ux-polish.md), [functions.php](../wp-content/themes/stock-vod/functions.php), [global.js](../wp-content/themes/stock-vod/assets/global.js), [verify-ux-browser.cjs](../scripts/verify-ux-browser.cjs), [test-news.php](../scripts/test-news.php), [test-news-refresh.cjs](../scripts/test-news-refresh.cjs) | 「한국어 UI 및 토스증권 스타일 UX 개선」 |
| 전문가 등록 접근 오류·공개 한국어 유지·버전별 초기 설정·관리자 변경 보존 | [expert-registration-fix.md](expert-registration-fix.md), [ux-setup.php](../wp-content/plugins/stock-vod-core/includes/ux-setup.php), [test-ux-upgrade.php](../scripts/test-ux-upgrade.php) | 「전문가 입점 접근 제한 및 영어 표시 수정」 |
| 전자책 공개·빈 목록 안내·모바일 카드·한국어 전문가 폼 | [commerce-form-polish.md](commerce-form-polish.md), [registration.php](../wp-content/themes/stock-vod/tutor/dashboard/instructor/registration.php), [no-products-found.php](../wp-content/themes/stock-vod/woocommerce/loop/no-products-found.php), [test-storefront.php](../scripts/test-storefront.php), [verify-commerce-forms.cjs](../scripts/verify-commerce-forms.cjs) | 「전자책 공개 화면 및 전문가 입점 폼 정돈」 |
| 테마 분리·다크 공통 스타일 | [theme.md](theme.md), [functions.php](../wp-content/themes/stock-vod/functions.php), [global.css](../wp-content/themes/stock-vod/assets/global.css), [ux-polish.css](../wp-content/themes/stock-vod/assets/ux-polish.css) | 「한국어 UI 및 토스증권 스타일 UX 개선」 |
| 로컬 환경 검증·컨테이너 배포·소스 동기화·정적 캐시·기본 보안 규칙 | [hosting-setup.md](hosting-setup.md) 중 로컬 완료·검증 부분, [deploy.md](deploy.md), [Dockerfile](../docker/wordpress/Dockerfile), [entrypoint.sh](../docker/wordpress/entrypoint.sh), [default.conf](../nginx/conf.d/default.conf), [security-headers.conf](../nginx/snippets/security-headers.conf) | 로컬 완료·배포 문서 및 소스 기준 |
| 검색·색인·헤더·장애 처리·운영 검증 | [catalog-search.md](catalog-search.md), [test-search.php](../scripts/test-search.php), [verify-header-search.cjs](../scripts/verify-header-search.cjs), [verify-search-pagination.cjs](../scripts/verify-search-pagination.cjs) | 「Relevanssi·Nori 한국어 통합 검색」 |
| 무료 샘플 6권·직접 제작 표지/PDF·운영 확인 | [sample-ebooks.md](sample-ebooks.md) | 「무료 샘플 전자책 6권 등록」 |

| 자동완성·한글 조합·키보드·운영 검증 | [search-autocomplete.md](search-autocomplete.md), [test-search-suggestions.php](../scripts/test-search-suggestions.php), [verify-search-autocomplete.cjs](../scripts/verify-search-autocomplete.cjs) | 「헤더 검색 자동완성 구현 및 검증」 |
