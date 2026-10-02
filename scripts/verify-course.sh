#!/usr/bin/env bash
# TASK-0404 검증: 커리큘럼 아코디언 + 권한별 열람 제어
set -euo pipefail

BASE_URL="${1:-http://localhost:8080}"
FAIL=0
wp() { docker compose exec -T wpcli wp "$@" 2>/dev/null; }

ok()  { echo "PASS  $1"; }
bad() { echo "FAIL  $1"; FAIL=1; }

# 유료 데모 코스 찾기 (커리큘럼 있는 것)
COURSE_ID=$(wp eval 'echo sv_find_demo_course();' 2>/dev/null || echo 0)
[ "$COURSE_ID" -gt 0 ] && ok "데모 유료 코스 존재 (id=$COURSE_ID)" || bad "유료 코스 없음"

COURSE_URL=$(wp eval "echo get_permalink($COURSE_ID);" 2>/dev/null)
HTML=$(curl -s "$COURSE_URL" || true)

echo "== 커리큘럼 아코디언 =="
grep -q 'sv-curriculum' <<< "$HTML" && ok "커리큘럼 섹션" || bad "sv-curriculum 없음"
grep -q '<details' <<< "$HTML" && grep -q '<summary' <<< "$HTML" \
  && ok "네이티브 아코디언 (details/summary)" || bad "details/summary 없음"
grep -q 'sv-lesson' <<< "$HTML" && ok "강의 행" || bad "강의 행 없음"

echo "== 권한 표시 =="
grep -q '무료 맛보기' <<< "$HTML" && ok "무료 배지" || bad "무료 배지 없음"
grep -q '잠김' <<< "$HTML" && ok "잠금 표시" || bad "잠금 없음"
grep -q 'sv-num' <<< "$HTML" && ok "재생시간 표시" || bad "재생시간 없음"
# 비로그인(익명) 요청에서 무료 강의만 재생 가능해야 함
FREE_N=$(grep -o 'data-video' <<< "$HTML" | wc -l | tr -d ' ')
[ "$FREE_N" -ge 1 ] && ok "익명 재생 가능 무료 강의 ${FREE_N}개" || bad "무료 재생 없음"
LOCKED_N=$(grep -o 'sv-lesson--locked' <<< "$HTML" | wc -l | tr -d ' ')
[ "$LOCKED_N" -ge 1 ] && ok "잠긴 강의 ${LOCKED_N}개" || bad "잠금 강의 없음"
grep -q '구매 후 이용' <<< "$HTML" && ok "구매 안내 문구" || bad "구매 안내 없음"

echo "== 권한 함수 로직 (PHP 단위 검증) =="
wp eval 'echo sv_lesson_access( sv_find_demo_lesson(false), sv_find_demo_course() ) ? "free-ok" : "BAD";' 2>/dev/null | grep -q free-ok \
  && ok "무료 강의 익명 허용" || bad "무료 강의 접근 거부됨"
wp eval 'echo sv_lesson_access( sv_find_demo_lesson(true), sv_find_demo_course() ) ? "BAD" : "locked-ok";' 2>/dev/null | grep -q locked-ok \
  && ok "유료 강의 익명 잠금" || bad "유료 강의가 익명에 열림"
# 실제 수강/미수강 회원으로 검증 (관리자 우회가 아닌 is_enrolled 경로)
DEMO_UID=$(wp user list --login=demostudent --field=ID 2>/dev/null || echo '')
if [ -z "$DEMO_UID" ]; then
  DEMO_UID=$(wp user create demostudent demostudent@example.com --role=subscriber --user_pass=demo-pass-1234 --porcelain 2>/dev/null)
fi
# 미수강 검증은 미등록 전용 계정 사용 (demostudent는 수강 등록으로 상태가 변하므로)
NOENROLL_UID=$(wp user list --login=demostudent2 --field=ID 2>/dev/null || echo '')
if [ -z "$NOENROLL_UID" ]; then
  NOENROLL_UID=$(wp user create demostudent2 demostudent2@example.com --role=subscriber --user_pass=demo-pass-1234 --porcelain 2>/dev/null)
fi
wp eval "wp_set_current_user($NOENROLL_UID); echo sv_lesson_access( sv_find_demo_lesson(true), sv_find_demo_course() ) ? 'BAD' : 'deny-ok';" 2>/dev/null | grep -q deny-ok \
  && ok "미수강 회원 거부" || bad "미수강 회원에게 열림"
# Tutor 수강 등록 후 허용 (do_enroll과 is_enrolled는 요청 간 캐시 분리 필요 → 별도 eval)
wp eval "tutor_utils()->do_enroll(sv_find_demo_course(), 0, $DEMO_UID);" >/dev/null 2>&1
wp eval "wp_set_current_user($DEMO_UID); echo sv_lesson_access( sv_find_demo_lesson(true), sv_find_demo_course() ) ? 'enrolled-ok' : 'BAD';" 2>/dev/null | grep -q enrolled-ok \
  && ok "수강 등록 회원 허용" || bad "수강 회원 허용 실패"

echo "== TASK-0405 진도율·일일 한도 =="
CODE=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$BASE_URL/wp-json/sv/v1/lesson-open" -H 'Content-Type: application/json' -d '{"lesson_id":1}')
{ [ "$CODE" = "401" ] || [ "$CODE" = "403" ]; } && ok "비로그인 게이트 거부($CODE)" || bad "게이트 상태 $CODE"
# 수강 회원: 한도 3강 — 4번째 서로 다른 유료 강의 오픈은 거절
wp eval 'tutor_utils()->do_enroll(sv_find_demo_course(), 0, (int)get_user_by("login","demostudent")->ID);' >/dev/null 2>&1
LIMIT_RES=$(wp eval '
$uid = (int) get_user_by("login","demostudent")->ID;
wp_set_current_user( $uid );    // is_user_logged_in() 판정용
delete_user_meta( $uid, sv_watch_key( $uid ) );
$ids = [];
foreach ( get_posts( ["post_type"=>"topics","post_parent"=>sv_find_demo_course(),"fields"=>"ids","numberposts"=>-1] ) as $t )
  foreach ( get_posts( ["post_type"=>"lesson","post_parent"=>$t,"fields"=>"ids","numberposts"=>-1] ) as $l )
    if ( "1" !== (string) get_post_meta( $l, "sv_lesson_free", true ) ) $ids[] = $l;
$out = [];
foreach ( array_slice( $ids, 0, 4 ) as $id ) {
  $r = sv_lesson_open( $uid, $id );
  $out[] = $r["ok"] ? "ok" : ( "deny" . ( ! empty( $r["limit"] ) ? "-limit" : "" ) );
}
echo implode( ",", $out );' 2>/dev/null)
[ "$LIMIT_RES" = "ok,ok,ok,deny-limit" ] \
  && ok "일일 한도 3강 → 4번째 거절" || bad "한도 판정: $LIMIT_RES"
# 같은 강의 재오픈은 한도에 재집계되지 않음
wp eval '
$uid = (int) get_user_by("login","demostudent")->ID;
wp_set_current_user( $uid );
$ids = [];
foreach ( get_posts( ["post_type"=>"topics","post_parent"=>sv_find_demo_course(),"fields"=>"ids"] ) as $t )
  foreach ( get_posts( ["post_type"=>"lesson","post_parent"=>$t,"fields"=>"ids"] ) as $l )
    if ( "1" !== (string) get_post_meta( $l, "sv_lesson_free", true ) ) { echo sv_lesson_open( $uid, $l )["ok"] ? "reopen-ok" : "BAD"; exit; }' 2>/dev/null | grep -q reopen-ok \
  && ok "기시청 강의 재오픈 허용(한도 제외)" || bad "재오픈 거절"
# 진도 표시 → 진도율 상승 (기존 진도 초기화 후 실측)
wp eval '
$uid = (int) get_user_by("login","demostudent")->ID;
wp_set_current_user( $uid );
delete_user_meta( $uid, "sv_progress_" . sv_find_demo_course() );
$lid = sv_find_demo_lesson( false );   // 무료 강의 — 게이트 없이 완료 가능
$req = new WP_REST_Request( "POST", "/sv/v1/progress" );
$req->set_param( "lesson_id", $lid );
$res = rest_do_request( $req )->get_data();
echo ( $res["ok"] ?? false ) && $res["pct"] > 0 ? "pct-ok" : "BAD";' 2>/dev/null | grep -q pct-ok \
  && ok "수강 완료 → 진도율 반영" || bad "진도율 미반영"
# 게이트 미통과 유료 강의 완료 차단 (한도 테스트에서 4번째 강의는 미오픈 상태)
wp eval '
$uid = (int) get_user_by("login","demostudent")->ID;
wp_set_current_user( $uid );
$cid = sv_find_demo_course();
$ids = [];
foreach ( get_posts( ["post_type"=>"topics","post_parent"=>$cid,"fields"=>"ids"] ) as $t )
  foreach ( get_posts( ["post_type"=>"lesson","post_parent"=>$t,"fields"=>"ids"] ) as $l )
    if ( "1" !== (string) get_post_meta( $l, "sv_lesson_free", true )
         && ! in_array( $l, sv_watch_today( $uid ), true ) ) { $ids[] = $l; }
if ( ! $ids ) { echo "BAD"; exit; }
$req = new WP_REST_Request( "POST", "/sv/v1/progress" );
$req->set_param( "lesson_id", $ids[0] );
$res = rest_do_request( $req );
echo $res->get_status() === 403 ? "deny-ok" : "BAD";' 2>/dev/null | grep -q deny-ok \
  && ok "미오픈 유료 강의 완료 차단" || bad "미오픈 강의 완료 허용"
# 익명 progress 거부
CODE=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$BASE_URL/wp-json/sv/v1/progress" -H 'Content-Type: application/json' -d '{"lesson_id":1}')
{ [ "$CODE" = "401" ] || [ "$CODE" = "403" ]; } && ok "비로그인 완료 거부($CODE)" || bad "익명 완료 상태 $CODE"
wp eval 'echo get_option("sv_daily_limit");' 2>/dev/null | grep -q '[0-9]' \
  && ok "일일 한도 옵션 존재 (sv_daily_limit)" || bad "sv_daily_limit 없음"

echo "== 페이지 레벨 라이트박스 =="
grep -q 'sv-lightbox' <<< "$HTML" && ok "라이트박스 존재" || bad "라이트박스 없음"
CSS=$(curl -s "$BASE_URL/wp-content/themes/stock-vod/assets/global.css" || true)
grep -q 'sv-acc\|sv-curriculum' <<< "$CSS" && ok "아코디언 스타일" || bad "커리큘럼 CSS 없음"

echo
if [ "$FAIL" -eq 0 ]; then echo "ALL PASS"; else echo "FAILURES FOUND"; exit 1; fi
