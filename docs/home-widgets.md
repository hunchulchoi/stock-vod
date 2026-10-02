# 메인 대시보드 위젯 (TASK-0301)

> 작성일: 2026-10-02
> 산출물: `stock-vod-core` `[sv_ticker]` 숏코드 + `global.css` `.sv-ticker` + `scripts/verify-home.sh`

## 구현 (v2 — 자체 티커로 전환)

한국식 색상(상승 적/하락 청) 요구를 충족하기 위해 TradingView 위젯 대신 자체 티커를 구현했다.

- 데이터: Yahoo Finance chart API를 서버사이드(`wp_remote_get`)로 조회, transient 캐시(성공 60초·실패 20초) + 동시 호출 잠금 → `GET /wp-json/sv/v1/ticker` REST로 노출 (`{fetchedAt, delayed, items[]}`)
- JS 갱신(60초) 시 트랙을 통째로 재구성해 초기 실패 후 복구·누락 항목 복원 가능, `rest_url()` 기반 API 주소 전달
- 마퀴: 동일 세트를 짝수 반복하고 세트 폭이 컨테이너 2배 미만이면 JS가 복사본을 늘려 `-50%` 루프 경계 일치
- 항목 6종: KOSPI(`^KS11`), KOSDAQ(`^KQ11`), NASDAQ(`^IXIC`), S&P 500(`^GSPC`), 미니 나스닥 선물(`NQ=F`), 항셍(`^HSI` — 항셍 **선물**은 무료 시세 미지원으로 지수 대체)
- 상승 `--sv-rise`(#F04452)·하락 `--sv-fall`(#3182F6), ▲/▼ + 부호 + tabular-nums
- 무한 롤링 마퀴(내용 2회 반복 + translateX -50%), 호버/일시정지 버튼, `prefers-reduced-motion` 대응, 값 변동 시 플래시
- 프론트 페이지 `wp_body_open` 최상단 자동 주입 + `[sv_ticker]` 숏코드
- 실패 폴백: 서버 데이터 없음 또는 fetch 실패 시 "다시 시도" 안내

## TASK-0302 — 금융 2단 섹션

- `[sv_market_section]` 숏코드를 홈 페이지 본문에 삽입
- 좌 60%: TradingView Advanced Chart (KRX:KOSPI, 캔들, 다크, 한국식 양/음봉 색상 파라미터 시도 — 위젯 미지원 시 기본값)
- 우 40%: TradingView Top Stories 타임라인 (market/stock, 다크, kr) — 위젯 자체 갱신 주기에 따름
- 공통 `.sv-widget` 래퍼 + JS 8초 감지 실패 폴백(각 영역 독립)

## 확인 필요

- 시세 데이터는 Yahoo 무료 지연 데이터 — 실서비스는 정식 시세 라이선스(또는 허용 범위) 결정 필요
- 항셍 선물 → 지수 대체 상태 (위와 동일 사유)

## 검증

```bash
./scripts/verify-home.sh   # ALL PASS (프론트 페이지·위젯·심볼 6종·44px·다크)
```

## TASK-0303 — 무료 특강 카드 + 라이트박스

- `[sv_free_courses]`: Tutor `courses` CPT 중 `sv_video_url` 메타 보유(비어있지 않은) 포스트를 카드로 렌더 (썸네일·무료/난이도 배지·제목·재생시간)
- 라이트박스: `plugins/stock-vod-core/assets/lightbox.js` — 카드 클릭 시 iframe 주입 재생, Esc·오버레이·닫기로 종료+재생 중지, 포커스 트랩·복귀
- 다이얼로그 `max-height: 100dvh` + 닫기 버튼 내부 배치(저해상도 대응)
- 알려진 한계: 영상 iframe 포커스 중엔 Esc가 부모 문서에 전달되지 않음(외부 도메인 브라우저 한계) — 닫기 버튼 상시 노출로 대응
- 데모 시드: `scripts/seed-demo.sh` (멱등, 코스 3개 + 썸네일)

## TASK-0304 — 리드마그넷 히어로

- `[sv_hero]`: 유튜브 유입 히어로 — eyebrow/제목/설명 + 이중 CTA (`무료 강의 보기` → `#sv-courses` 앵커, PDF CTA)
- PDF 게이트: 비로그인 → `/my-account/` 가입 유도 / 로그인 + 자산 있음 → `download` 즉시 다운로드 / 로그인 + 자산 없음 → 준비 중 안내(가입 화면으로 되돌리지 않음)
- 자산: `sv_lead_pdf_url` 옵션, `seed-demo.sh`가 샘플 PDF를 미디어에 멱등 등록

## 한국어 UX 개선 (2026-10-02) — 현재 금융 영역

위 TASK-0302의 KOSPI/Top Stories 구현을 대체한다. 무료 임베드에서 표시되지 않는 KOSPI 대신 S&P 500 지수 CFD를 명시해 제공하며, 영문 Top Stories 대신 매일경제 증권 RSS 제목·원문 링크·발행 시각을 다크 뉴스 패널에 표시한다. 가입 혜택 `[sv_benefits]`와 무료 강의 빈 목록의 앵커도 추가했다. 이유·API·캐시·폴백·검증은 [ux-polish.md](ux-polish.md)를 참고한다.
