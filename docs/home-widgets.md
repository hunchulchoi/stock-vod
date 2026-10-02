# 메인 대시보드 위젯 (TASK-0301)

> 작성일: 2026-10-02
> 산출물: `stock-vod-core` `[sv_ticker]` 숏코드 + `global.css` `.sv-ticker` + `scripts/verify-home.sh`

## 구현

- TradingView Ticker Tape 임베드 (외부 위젯, API 키 불요)
- `[sv_ticker]` 숏코드 + `wp_body_open` 훅으로 **프론트 페이지 body 직후 최상단** 자동 주입
- 심볼 6종: KRX:KOSPI, KRX:KOSDAQ, NASDAQ:IXIC, SP:SPX, CME_MINI:NQ1!(미니 나스닥 선물), HKEX:HSI1!(항셍 선물)
- `colorTheme: dark`, `isTransparent`, `locale: kr`, 높이 44px(`--sv-ticker-height`)
- `role="region"`, `aria-label="실시간 증시 전광판"` — DESIGN.md §7 접근성
- 위젯 실패 폴백: 6초 내 iframe 미생성 시 "다시 시도" 안내 표시 (global.js + `.sv-ticker--failed`)

## 확인 필요 (위젯 한계 — 발주사 결정 필요)

- **상승/하락 색상**: TradingView Ticker Tape는 서구식(녹 상승·적 하락) 고정으로 한국식 적/청 반전 불가. 요구 충족하려면 시세 API 기반 자체 티커 구현이 필요하며 실시간 지수 데이터는 유료 라이선스 소지. 위젯 그대로 사용할지 자체 티커로 갈지 발주사 확인 필요 (DESIGN.md §9 '금융 정보').
- 데이터 지연 표시 여부는 TradingView 제공 사양에 따름.

## 검증

```bash
./scripts/verify-home.sh   # ALL PASS (프론트 페이지·위젯·심볼 6종·44px·다크)
```
