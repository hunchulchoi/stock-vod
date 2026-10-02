# 메인 금융 차트 확대 및 금융 소식 LIVE 실시간 스크롤 구현

> 일자: 2026-10-02  
> 대상: Wishket 158804 — 주식 교육 VOD·전자책 플랫폼  
> 컴포넌트: `.sv-market`, `.sv-widget`, `.sv-news`, `.sv-live-badge`  

---

## 1. 개요 및 변경 배경

사용자 피드백을 반영하여 메인 화면의 금융 정보 섹션을 대폭 개선했습니다:
1. **차트 확대**: 기존 400px 높이에서 **540px**로 약 35% 확대하여 캔들 차트, 보조 지표, 시간축이 훤히 보이는 전문 HTS/트레이딩뷰 뷰포트를 제공합니다.
2. **금융 소식 LIVE 실시간 스크롤**: 정적인 박스에서 탈피하여 실시간 증권 뉴스룸처럼 부드럽게 위로 자동 롤링되는 라이브 피드를 구현했습니다.

---

## 2. 세부 구현 내역

### 2.1 차트 및 뉴스 높이 확대
- **PC 데스크톱**:
  - `.sv-widget` (TradingView 차트): `min-height: 400px; height: 540px;`
  - `.sv-news` (금융 소식): `min-height: 400px; height: 540px;` (차트와 완벽한 수평 균형 유지)
- **모바일 (767px 이하)**:
  - `.sv-widget`: `height: 420px;`
  - `.sv-news`: `height: 380px;`

### 2.2 금융 소식 LIVE 인터랙션
- **LIVE 속보 배지 (`.sv-live-badge`)**:
  - 헤더 우측에 펄스 애니메이션(🔴 `LIVE 속보`) 배지를 추가하여 실시간 감각 강화.
- **부드러운 연속 오토 스크롤 (`requestAnimationFrame`)**:
  - 기사 리스트가 초당 약 20px씩 천천히 위로 스크롤되며, 끝에 도달하면 부드럽게 상단으로 순환.
- **철저한 접근성 및 사용자 제어 (Pause on Hover/Focus)**:
  - **마우스 호버 (`mouseenter`)**: 마우스를 올리면 즉시 스크롤이 일시정지되어 기사를 편안하게 읽고 클릭 가능.
  - **키보드 포커스 (`focusin`)**: Tab 키 등으로 링크에 포커스 이동 시 스크롤 일시정지.
  - **휠/터치 조작**: 사용자가 직접 스크롤하거나 터치할 때 즉시 멈추며, 조작 종료 후 2.5~3초 뒤 자동 재개.
  - **`prefers-reduced-motion` 준수**: 사용자의 모션 억제 설정 시 오토 스크롤 정지.

---

## 3. 검증 결과

- `python3 scripts/test-design-css.py`: **20/20 ALL PASS**
- `python3 scripts/verify-ux.py`: **7/7 ALL PASS**
- `node scripts/test-news-refresh.cjs`: **PASS** (기존 RSS 백그라운드 갱신 로직과 완벽 호환)
- 브라우저 Playwright 검증: 데스크톱 540px 렌더링, 모바일 420px/380px 렌더링, 자동 스크롤 동작 확인
