# Astra 차일드 테마 & 다크 글로벌 스타일 (TASK-0202)

> 작성일: 2026-10-02
> 산출물: `wp-content/themes/stock-vod/`, `scripts/verify-theme.sh`

## 구성

- `style.css` — 차일드 테마 헤더 (`Template: astra`)
- `functions.php` — Pretendard Variable CDN + `global.css`/`global.js` enqueue
- `assets/global.css` — DESIGN.md §3 토큰을 CSS 변수(`--sv-*`)로 정의하고 공통 컴포넌트 규격화
- `assets/global.js` — `.sv-bottom-bar` 존재 시 `body.sv-has-bottom-bar` 자동 부여(콘텐츠 가림 방지)

## 토큰 매핑

| DESIGN.md 토큰 | CSS 변수 |
| --- | --- |
| background `#0B0E14` | `--sv-background` |
| surface `#151C28` / active `#1E293B` | `--sv-surface`, `--sv-surface-active` |
| border `#252D3D` | `--sv-border` |
| text 3종 | `--sv-text-primary/secondary/muted` |
| primary `#6366F1` / hover `#818CF8` | `--sv-primary`, `--sv-primary-hover` (Vivid Indigo) |
| rise `#F04452` / fall `#3182F6` | `--sv-rise`, `--sv-fall` |
| promotion `#F59E0B` | `--sv-promotion` |
| 라운드 16/12/20 (TDS Mobile 규격) | `--sv-radius-card/btn/modal` |
| 콘텐츠 최대폭 1280px | `--sv-content-max` |

## 컴포넌트 클래스 (§5 템플릿화)

- `.sv-btn`(`--primary`/`--secondary`), `.sv-badge`(`--free`/`--promo`/`--rise`/`--fall`)
- `.sv-card` + `.sv-card__thumb/__title/__meta`, `.sv-card-grid`(4→2→1열)
- 모바일 가로 스크롤은 추천 섹션용 `.sv-card-grid--carousel` 변형에만 적용 (§4)
- `.sv-bottom-bar`(safe-area), `.sv-modal`/`.sv-overlay`, `.sv-input`/`.sv-label`/`.sv-error`
- 숫자 `.sv-num`, `.price`에 `tabular-nums`

## 검증

```bash
./scripts/verify-theme.sh   # ALL PASS (토큰 12종·컴포넌트·브레이크포인트·모바일 정책)
```

## 잔여 사항

- Astra Pro 애드온(`astra-addon`)은 유료 라이선스 — 무료 Astra로 스타일 검증 완료, 라이선스 확보 후 활성화
- 커스터마이저 옵션(로고·GNB 메뉴)은 화면 구현 단계(TASK-03xx)에서 설정

## 한국어 UX 개선 (2026-10-02)

커스텀 `header.php`/`footer.php`로 한글 내비게이션을 적용했다. `global.css`는 Astra·WooCommerce·Tutor의 공통 다크 스타일까지 확장했고, `ux-polish.css`는 실제 플러그인 마크업에서 확인한 통합 보정을 담당한다. 상세 설계·재현·검증은 [ux-polish.md](ux-polish.md)에 기록했다.
