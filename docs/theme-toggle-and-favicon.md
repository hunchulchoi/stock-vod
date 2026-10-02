# 파비콘 추가 및 상단 다크/라이트 테마 변경 토글 구현

## 1. 개요
사용자 편의성 및 브랜딩 강화를 위해 사이트 파비콘(Favicon)을 추가하고, 헤더 상단에 다크 테마 / 라이트 테마 전환 토글 버튼 및 라이트 테마 스타일을 구현했습니다.

## 2. 세부 구현 사항

### 2.1 파비콘(Favicon) 제작 및 적용
- **파일 경로**: `wp-content/themes/stock-vod/assets/favicon.svg`
- **디자인 사양**:
  - TDS Mobile 규격의 곡률(rx=8)과 Vivid Indigo(`#6366F1`) 배경 그라데이션.
  - 플랫폼 정체성을 상징하는 금융 상승 차트와 VOD 지식 모티프의 고해상도 벡터 SVG.
- **적용**: `header.php`의 `<head>` 태그 내 `<link rel="icon" type="image/svg+xml" ...>` 등록.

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
- `scripts/test-theme-and-favicon.py`: 7개 신규 테스트 통과
- `scripts/test-news-refresh.cjs`: 통과
- 라이브 인스턴스 200 OK 파비콘 응답 및 테마 토글 마크업 확인 완료.
