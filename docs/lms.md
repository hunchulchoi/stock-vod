# LMS·커리큘럼 (TASK-0403~0405, 0404 포함)

> 작성일: 2026-10-02

## TASK-0404 — 커리큘럼 아코디언 + 권한 제어

- Tutor CPT 구조 사용: `courses` → `topics`(post_parent=course) → `lesson`(post_parent=topic)
- 코스 상세는 Tutor 템플릿이므로 `tutor_course/single/after/inner-wrap` 훅으로 부착 (the_content 불도달)
- 네이티브 `<details>/<summary>` 아코디언 (키보드 접근성 내장, JS 불요)
- 접근 판정 `sv_lesson_access()`: `sv_lesson_free` 메타 OR 로그인+수강 등록(`tutor_utils()->is_enrolled`) OR 관리자
- 잠금 강의: 🔒 배지 + "구매 후 이용 가능" 안내, 무료 강의: `data-video` 버튼 → 공용 라이트박스
- 라이트박스는 `wp_footer`에서 페이지당 1회 렌더, lightbox.js는 document 위임으로 모든 `[data-video]` 처리
- 검증: `scripts/verify-course.sh` (마크업 + `sv_lesson_access` PHP 단위 검증)
- 시드: `seed-demo.sh`에 유료 코스 "프리미엄 차트 마스터 클래스" (2챕터·5강, 1강 무료)

### 리뷰 반영 (2차)

- 무료 판정: `'1' === sv_lesson_free` 명시값 + 실제 영상 존재 시에만 배지/재생
- 잠긴 강의 클릭: 비로그인 → 로그인(돌아오기 URL), 로그인 → 구매 사이드바 앵커
- 권한 검증: 관리자 우회가 아닌 실제 subscriber 계정으로 미수강 거부/수강 허용 — `do_enroll`과 `is_enrolled`는 별도 요청에서 실행(Tutor 정적 캐시)
