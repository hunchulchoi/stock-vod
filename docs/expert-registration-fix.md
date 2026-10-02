# 전문가 입점 접근 제한 및 영어 표시 수정

작성일: 2026-10-02. 근거: `DESIGN.md` §6.8·§7, 한국어 UX 개선 요청.

## 원인

운영 `/instructor-registration/`에서 `lang=en-US`, 기본 영문 페이지 제목, Tutor `Ooh! Access Denied`를 재현했다. 이미지 재배포는 테마·플러그인 코드만 교체했으며, 로컬 bootstrap에서 실행한 `configure-ux.php`의 한국어·회원가입 설정이 운영 DB에 적용되지 않았다. Tutor 전문가 등록은 WordPress `users_can_register`가 꺼져 있으면 폼을 숨긴다.

## 변경

- 기존 한국어 UX 설정을 코어 플러그인 `includes/ux-setup.php`로 공유했다. `init`에서 `sv_ux_setup_version=0.2.2`를 확인하고 최초 1회 실행하므로 이미지 배포도 한국어·회원가입·기본 제목·Tutor 셸 설정을 적용한다. 명시적인 CLI 설정도 같은 함수를 사용한다.
- 이미 변경된 브랜드·페이지 제목·슬러그·콘텐츠와 Tutor의 승인 및 별도 설정은 보존한다. 초기 설정 후 운영자가 회원가입을 다시 끄더라도 다음 요청에서 덮어쓰지 않는다.
- Tutor 전문가 등록 필드·검증 오류·기존 회원 신청·검토 대기·승인·제한 안내를 한국어로 보완했다. 기존 Tutor 승인 로직을 사용한다.
- 권한 제한 템플릿의 장식 이미지에 빈 대체 텍스트를 적용해 `disabled`가 노출되지 않는다. 이스케이프와 기존 클래스는 유지한다.
- 로컬 설정 스크립트는 `docker-compose.yml`을 명시하여 신규 운영 `compose.yaml`을 잘못 선택하지 않는다.

## 검증

영어 설치 재현 테스트 실패 → 자동 설정 구현 → 등록/대기/제한 렌더 검증. 테스트는 옵션·제목을 복원하고 임시 회원을 삭제한다.

```bash
docker compose -f docker-compose.yml exec -T wpcli wp eval-file - < scripts/test-ux-upgrade.php
python3 scripts/verify-ux.py
```

설정 및 전문가 상태 17개, HTTP 한국어 UX 7개, 기존 상태 렌더 10개, CSS 20개 검사를 통과했다. PHP·Shell 문법과 실제 Chrome 320·390·768·1440px 화면 검증도 통과했다.

독립 `codex exec -s read-only` 리뷰의 2개 지적을 반영했다. 첫 요청에서 WordPress가 캐시한 영어 locale도 한국어로 전환하고, 번역팩이 없을 때 공개 locale 훅으로 등록 폼 번역과 HTML 언어를 보장한다. 테스트에서는 다른 기본 페이지·홈 본문·상품 분류·데모 메타까지 저장하고 복원한다. 수동 한국어 전환 없이 첫 요청 및 번역팩 부재 테스트를 추가해 통과했다.

Plane 작업 이슈: `81fb1a60-219d-4632-8394-efd7d582d18f`. 작업 페이지: `b8b4ebcb-b4c0-4c57-8365-c74aba9ec51d`.

운영 검증에서 추가로 확인한 WordPress 제약: 한국어 번역팩이 없으면 `sanitize_option('WPLANG')`이 `ko_KR` 저장을 거부한다. `v0.2.1`의 등록 차단 해제 후에도 다음 요청이 영어로 복귀해, `sv_frontend_locale`을 저장하고 공개 `locale`/`determine_locale` 훅에서 적용하도록 `v0.2.2`를 보완했다. 관리 화면의 사용자 언어는 유지한다. 테스트는 번역팩 목록·빈 WPLANG·다음 요청의 영어 캐시까지 재현한다.

한국어 공식 번역팩 설치는 `scripts/configure-ux.sh` 또는 운영 WP-CLI에서 실행한다. 이 마이그레이션은 공개 요청에서 외부 번역팩을 다운로드하지 않는다.

## 운영 완료

- `main`과 `v0.2.2` 태그 푸시 완료. 구현 커밋: `fd9f554`, 언어 지속성 보완: `9d94a3e`.
- 운영 `https://stock-cafe.devfor.link/instructor-registration/` HTTP 200, `lang=ko-KR`, 실제 전문가 등록 폼과 한글 제목·필드·제출 버튼 확인. 새 HTTP 요청에서도 유지됨을 확인했다.
- 실제 Chrome 390px·1440px에서 영문 접근 오류가 없고 한글 등록 폼이 표시되며 가로 넘침이 없다. 모바일 전체 화면 스크린샷을 육안 검수했다.
- 이 검증에서 실제 운영 회원을 생성하거나 입점을 자동 승인하지 않았다.
