# 파비콘 추가 및 상단 다크/라이트 테마 변경 토글 구현

## 1. 개요
사용자 편의성 및 브랜딩 강화를 위해 사이트 파비콘(Favicon)을 추가하고, 헤더 상단에 다크 테마 / 라이트 테마 전환 토글 버튼 및 라이트 테마 스타일을 구현했습니다.

## 2. 세부 구현 사항

### 2.1 파비콘(Favicon) 및 워드프레스 코어 Site Icon 등록
- **다중 규격 지원 파일**:
  - `wp-content/themes/stock-vod/assets/favicon.svg`: 모던 브라우저용 고해상도 벡터 아이콘
  - `wp-content/themes/stock-vod/assets/favicon.png`: 워드프레스 코어 Site Icon 규격(512x512) 원본
  - `wp-content/themes/stock-vod/assets/favicon-32x32.png`: 32x32 데스크톱 브라우저 탭 아이콘
  - `wp-content/themes/stock-vod/assets/favicon.ico`: 루트 `/favicon.ico` 및 레거시 클라이언트 호환 아이콘 (HTTP 200)
- **워드프레스 코어 Site Icon 등록**:
  - 미디어 라이브러리에 512x512 마스터 아이콘 등록 및 `site_icon` 옵션 설정 완료.
  - `wp_head()` 및 `admin_head()`에서 32x32, 192x192, apple-touch-icon(180x180), msapplication-TileImage 자동 생성 및 링크.
  - 신규 배포 시에도 `functions.php`의 `sv_ensure_core_site_icon()`을 통해 자동으로 워드프레스 Site Icon이 구성되도록 영구 보장.
- **웹 서버 루트 연동**:
  - 브라우저 기본 요청 경로인 `/favicon.ico`에 직접 매핑하여 404 없이 즉시 서빙.

### 2.2 상단 테마 변경 토글 버튼
- **위치**: 헤더 영역 (`.sv-header__inner`) 검색창과 마이페이지 버튼 사이 및 모바일 메뉴 내부.
- **아이콘**:
  - `functions.php`의 `sv_icon()`에 `sun` 및 `moon` 아이콘 벡터 경로 추가.
  - 다크 테마 활성 시: 해(`sun`) 아이콘 노출 (라이트 모드로 전환 유도).
  - 라이트 테마 활성 시: 달(`moon`) 아이콘 노출 (다크 모드로 전환 유도).
- **접근성(A11y)**:
  - `aria-label`, `title` 속성에 현재 상태에 맞는 설명("다크 모드로 전환", "라이트 모드로 전환") 동적 반영.
  - 터치 타깃 40px(모바일 48px), 포커스 링 보존.

### 2.3 테마 토글 및 상태 유지 (JavaScript & CSS)
- **상태 관리**:
  - `localStorage.getItem('sv_theme')`를 통한 사용자 테마 설정 영구 보존.
  - 초기 렌더링 시 깜빡임(FOUC) 방지를 위해 `header.php` `<head>` 최상단에서 인라인 테마 초기화 실행.
  - 토글 클릭 시 `document.documentElement`의 `data-theme` 속성 및 `classList` 갱신.
- **라이트 테마 토큰 및 스타일 오버라이드 (`ux-polish.css`)**:
  - 배경: `#F8FAFC` (슬레이트 50)
  - 서피스/카드: `#FFFFFF`
  - 테두리: `#E2E8F0`
  - 텍스트: `#0F172A` (Primary), `#475569` (Secondary), `#94A3B8` (Muted)
  - 헤더, 검색 추천창, 인풋 폼, 버튼, 카드에 모던한 그림자 및 경계선 대비 부여.

## 3. 검증 결과
- `scripts/test-design-css.py`: 20개 테스트 통과
- `scripts/verify-ux.py`: 7개 테스트 통과
- `scripts/test-theme-and-favicon.py`: 9개 테스트 통과 (SVG, PNG 512, ICO, 32x32, 코어 site_icon 및 루트 /favicon.ico 검증)
- `scripts/test-news-refresh.cjs`: 통과
- 라이브 인스턴스 200 OK 파비콘 응답 (`GET /favicon.ico` 200 OK, `GET /wp-content/themes/stock-vod/assets/favicon.svg` 200 OK) 확인 완료.

