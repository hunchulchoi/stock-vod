<?php
/** Tutor 4 learning and registration UX corrections. */
defined('ABSPATH') || exit;
add_action('wp_enqueue_scripts',function(){
 wp_enqueue_style('stock-vod-backlog-ux',get_stylesheet_directory_uri().'/assets/backlog-ux.css',['stock-vod-ux'],STOCK_VOD_VERSION);
 wp_enqueue_script('stock-vod-backlog-ux',get_stylesheet_directory_uri().'/assets/backlog-ux.js',['stock-vod-global'],STOCK_VOD_VERSION,true);
},30);
add_filter('gettext_tutor',function($translated,$text){
 if(is_admin()||'ko_KR'!==determine_locale())return $translated;
 $labels=[
 'Uncategorized'=>'미분류',
 'Hi, Welcome back!'=>'다시 오신 것을 환영합니다', 'Keep me signed in'=>'로그인 상태 유지',
 'Discussions'=>'학습 질문', 'Explore Courses'=>'강의 둘러보기','Explore Course'=>'강의 둘러보기',
 'Enrolled'=>'수강 중','Quiz Attempts'=>'퀴즈 기록','No Courses Found'=>'수강 중인 강의가 없어요','Profile'=>'프로필',
 '%s Completed'=>'%s 완료','Video - %s mins'=>'영상 · %s','Video'=>'영상','More'=>'더 보기','Share'=>'공유',
 'Close course sidebar'=>'강의 목차 닫기','Toggle course sidebar'=>'강의 목차 열기','Back to dashboard'=>'내 강의실로 돌아가기',
 'Enter fullscreen'=>'전체 화면으로 보기','Exit fullscreen'=>'전체 화면 종료',
 'Expand panel'=>'목차 펼치기','Collapse panel'=>'목차 접기','Previous'=>'이전 강의','Next'=>'다음 강의',
 'Learning area'=>'수강실','Reset Progress'=>'진도 초기화','Reset Course Progress?'=>'수강 진도를 초기화할까요?',
 'No, Keep My Progress'=>'진도 유지','Yes, Reset Everything'=>'진도 초기화',
 'This will remove your completed lessons, quizzes, and assignments. You will start the course from the beginning.'=>'완료한 수업과 퀴즈, 과제 기록이 초기화됩니다. 강의를 처음부터 시작합니다.',
 'Comments'=>'댓글','Join The Conversation'=>'강의에 대한 질문을 남겨 주세요','Write your comment...'=>'댓글을 입력해 주세요',
 'Be the first to ask a question about this lesson!'=>'이 수업에 대해 첫 질문을 남겨 주세요','Exercise Files'=>'강의 자료',
 'Cancel'=>'취소','Save'=>'저장','Announcements'=>'공지사항','No Announcements Found!'=>'등록된 공지가 없어요',
 'Write a Review'=>'후기 작성','No Reviews Found!'=>'등록된 후기가 없어요',
 ];return $labels[$text]??$translated;
},20,2);
/** Translate only the plugin-created English fallback, preserving edited names. */
add_filter('get_the_terms',function($terms,$post_id,$taxonomy){
 if(is_admin()||'ko_KR'!==determine_locale()||'course-category'!==$taxonomy||!is_array($terms))return $terms;
 foreach($terms as $i=>$term){
  if($term instanceof WP_Term && 'uncategorized'===$term->slug && 'Uncategorized'===$term->name){
   $terms[$i]=clone $term;$terms[$i]->name='미분류';
  }
 }
 return $terms;
},20,3);
