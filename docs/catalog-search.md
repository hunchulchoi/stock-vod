# Relevanssi + Nori 한국어 통합 검색

## 구성

헤더의 검색창에서 공개 강의와 전자책을 함께 찾는다. 검색어, 결과 건수, 콘텐츠 종류, 소개, 상세 이동과 빈 결과 안내를 한글로 제공한다. 모바일 검색창은 헤더의 새 행에 항상 표시하며 기본 GET 폼이므로 자바스크립트 없이 사용할 수 있다.

- Relevanssi 4.28.4: WordPress의 제목·공개 소개를 색인하고 관련도순으로 검색한다. 최소 단어 길이 2자, 제목 가중치 5, 기본 OR 검색이다.
- OpenSearch 2.18.0의 `analysis-nori`: `/_analyze` API로 한국어를 분석한다. `nori_tokenizer`의 `mixed` 모드와 품사·소문자 필터를 사용해 복합명사와 조사 변형을 처리한다.
- 검색 색인은 Relevanssi의 MariaDB 테이블에 저장한다. OpenSearch에는 새 문서 색인이나 고객 데이터를 저장하지 않는다. 기존 공유 Nori 서비스의 설정·문서 색인은 변경하지 않는다.
- 색인과 검색 모두 `relevanssi_remove_punctuation` 후크에서 같은 분석을 적용한다. 색인에는 `relevanssi_indexing_tokens` 후크에서 원문 기반 토큰도 보존해 Nori 장애 중 기존 복합명사를 기본 검색으로 찾을 수 있다. 영문만 있는 문자열은 기본 토큰화를 사용한다.

## 공개 범위와 장애 처리

검색·색인 대상은 공개된 `courses`, `product`이며 비공개·임시저장·비밀번호 보호 콘텐츠, 수업 본문인 lesson, 검색 숨김 상품은 제외한다. 사용자·계정·주문·다운로드 권한 정보·작성자·사용자 정의 메타는 색인하지 않는다. 쿼리와 IP 로그는 끈다.

Nori 연결 오류·잘못된 응답에서는 원문을 반환해 Relevanssi 기본 검색을 유지한다. 실패 후 60초간 반복 연결을 생략하고 한 요청 내 중복 분석은 객체 캐시에 보관한다. 분석 요청은 1.5초, 입력 32KB, 응답 512KB로 제한한다. 긴 문서는 기본 토큰화를 사용하므로 대용량 본문의 형태소 분석은 별도 검토가 필요하다. 장애 중 새로 등록한 콘텐츠의 한국어 분석 품질을 완전히 보장하지 않으며, 복구 후 색인 재구성을 권장한다.

## 설치와 배포

운영 이미지는 공식 배포 파일에서 Relevanssi 버전을 고정해 포함한다. `compose.yaml`의 WordPress와 WP-CLI를 기존 OpenSearch 외부 네트워크에 연결한다. `NORI_ANALYZE_URL`은 운영 내부 Analyze API 주소이며 공개 API로 노출하지 않는다. 로컬에서는 비워두면 Relevanssi 기본 검색을 사용한다. 다른 배포 환경은 `.env.example`의 검색 환경변수와 네트워크를 해당 환경에 맞게 설정한다.

플러그인 활성화 후 WP-CLI로 색인을 최초 구성한다. 공개 HTTP 요청에서는 전체 색인을 재구성하지 않는다.

```bash
# 로컬 (운영용 compose.yaml과 구분)
docker compose -f docker-compose.yml exec -T wpcli wp plugin install relevanssi --version=4.28.4 --activate
docker compose -f docker-compose.yml exec -T wpcli wp eval-file - < scripts/configure-search.php

# 운영: 기존 WP-CLI를 사용하는 관리자 셸에서 실행
wp plugin activate relevanssi
wp eval-file /opt/scripts/configure-search.php
```

강의 변경은 Relevanssi의 WordPress 저장 후크로 반영한다. 상품은 WooCommerce 객체 저장 완료 후 색인을 다시 동기화해 공개 범위만 변경한 경우에도 숨김 제거·공개 복구가 반영되도록 한다. Nori 설정이나 분석 규칙을 바꾸면 색인을 다시 구성해야 한다. 기존 운영자가 나중에 바꾼 검색 설정을 매 요청마다 덮어쓰지 않도록 최초 설정 버전을 기록한다.

## 검증

```bash
docker compose -f docker-compose.yml exec -T wpcli wp eval-file - < scripts/test-search.php
node scripts/verify-header-search.cjs
node scripts/verify-search-pagination.cjs
python3 scripts/verify-ux.py
```

먼저 Nori 브리지가 없어서 통합 테스트가 실패하는 것을 확인했다. 구현 후 형태소 요청, 조사·복합명사, 중복 호출 캐시, 영문·대용량 처리, 연결 오류·503·잘못된 JSON·빈 토큰·잘못된 토큰 응답, 공개 범위와 실제 Relevanssi 검색을 검증했다. 임시 픽스처는 삭제하고 장애 상태는 복원한다.

Chrome 390·768·1440px에서 헤더와 결과 페이지, 검색어 유지, 실제 상세 링크, 메뉴 접근, 가로 넘침 없음을 확인했다. 자바스크립트 비활성 상태의 GET 검색, XSS 문자열 이스케이프, 빈 검색어·공백·일치 없음과 목록 복귀 링크도 통과했다. 상품 13개를 임시 생성해 검색 결과가 12개와 1개로 페이지 이동하며 검색어가 유지되는지 확인하고 정상 삭제한다. 독립 Codex 리뷰에서 공개 범위 동기화·장애 시 원문 토큰 유지·테스트 상품 정리·운영 명령 경로를 지적받아 수정했으며 재리뷰에서 남은 확정 버그 없음으로 확인했다. 배포 후에는 운영 Nori 응답과 실제 상품 검색을 별도로 확인한다.

## 운영 반영 결과

`v0.2.6` 태그로 배포했고 Relevanssi를 활성화한 뒤 실제 Nori 연결을 확인하고 색인을 재구성했다. 운영 `재무제표를` 검색에서 `[샘플] 재무제표 한 장 읽기`가 반환된다. 운영 Chrome 390·768·1440px, 자바스크립트 없는 GET, 빈 검색어·공백·일치 없음과 XSS 이스케이프 검증도 통과했다.

`v0.2.6` 검색 배포 당시 운영에는 공개 강의가 없고 공개 전자책 샘플 6권이 있었다. 두 콘텐츠 유형이 함께 반환되는 테스트는 강의와 전자책을 준비한 로컬에서 수행했으며, 운영 브라우저 검증에는 `SV_ALLOW_SINGLE_CATALOG_TYPE=1`을 사용했다. 실제 콘텐츠가 없는 유형의 검색 결과를 만들어 표시하지 않는다.


`v0.2.10`에서는 한국어 공개 Vimeo 참고 강의 4개를 추가했다. 운영 `RSI` 검색과 헤더 자동완성에서 실제 등록한 강의를 확인했다. 영상·출처·등록 검증은 [공개 Vimeo 강의 등록](public-vimeo-courses.md)에 기록했다.
