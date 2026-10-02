<?php
/** Behavioral template/translation checks. Run with wp eval-file. */
$failed=0;
$check=function($ok,$name)use(&$failed){echo ($ok?'PASS ':'FAIL ').$name."\n";if(!$ok)$failed++;};
$check(apply_filters('gettext_tutor','Uncategorized','Uncategorized','tutor')==='미분류','Tutor category-free fallback Korean');
$check(__('Video - %s mins','tutor')==='영상 · %s','lesson video duration Korean');
$check(__('%s Completed','tutor')==='%s 완료','learning progress Korean');
$check(__('Quiz Attempts','tutor')==='퀴즈 기록','dashboard course tabs Korean');
ob_start();tutor_load_template('shared.tour');$tour=ob_get_clean();$check(!str_contains($tour,'tutor-tour-modal'),'no external dummy tour');
ob_start();tutor_load_template('dashboard.student.dashboard-empty');$empty=ob_get_clean();$check(str_contains($empty,'강의 둘러보기')&&!str_contains($empty,'Quick Tips')&&!str_contains($empty,'live sessions'),'empty dashboard real Korean flows');
$terms=apply_filters('get_the_terms',[new WP_Term((object)['term_id'=>99,'name'=>'Uncategorized','slug'=>'uncategorized','taxonomy'=>'course-category','term_taxonomy_id'=>99,'parent'=>0,'count'=>0,'description'=>'','filter'=>'raw'])],1,'course-category');
$check($terms[0]->name==='미분류','default course category display Korean');
if($failed)WP_CLI::error("{$failed} failures");
