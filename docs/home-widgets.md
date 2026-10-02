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

## 확인 필요

- 시세 데이터는 Yahoo 무료 지연 데이터 — 실서비스는 정식 시세 라이선스(또는 허용 범위) 결정 필요
- 항셍 선물 → 지수 대체 상태 (위와 동일 사유)

## 검증

```bash
./scripts/verify-home.sh   # ALL PASS (프론트 페이지·위젯·심볼 6종·44px·다크)
```
