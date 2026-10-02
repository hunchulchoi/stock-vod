# 메인 대시보드 위젯 (TASK-0301)

> 작성일: 2026-10-02
> 산출물: `stock-vod-core` `[sv_ticker]` 숏코드 + `global.css` `.sv-ticker` + `scripts/verify-home.sh`

## 구현

- TradingView Ticker Tape 임베드 (외부 위젯, API 키 불요)
- `[sv_ticker]` 숏코드 + `wp_body_open` 훅으로 **프론트 페이지 body 직후 최상단** 자동 주입
- 심볼 6종: KRX:KOSPI, KRX:KOSDAQ, NASDAQ:IXIC, SP:SPX, CME_MINI:NQ1!(미니 나스닥 선물), TVC:HSI(항셍)
- `colorTheme: dark`, `isTransparent`, `locale: kr`, 높이 44px(`--sv-ticker-height`)
- `role="region"`, `aria-label="실시간 증시 전광판"` — DESIGN.md §7 접근성

## 확인 필요 (위젯 한계)

- 상승/하락 색상은 위젯 고정(녹색 상승/적색 하락, 서구식). 한국식 적/청 반전은 Ticker Tape 미지원 → 자체 티커 구현 또는 위젯 그대로 사용 여부 발주사 확인 필요 (DESIGN.md §9 '금융 정보').
- 데이터 지연 표시 여부는 TradingView 제공 사양에 따름.

## 검증

```bash
./scripts/verify-home.sh   # ALL PASS (프론트 페이지·위젯·심볼 6종·44px·다크)
```
