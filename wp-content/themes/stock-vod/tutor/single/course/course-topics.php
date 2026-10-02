<?php
/** Use the permission-aware SV curriculum once; retain native fallback. */
defined('ABSPATH') || exit;
if(function_exists('sv_course_curriculum') && '' !== sv_course_curriculum(get_the_ID())) {
 do_action('tutor_course/single/before/topics');
 do_action('tutor_course/single/after/topics');
 return;
}
require tutor()->path.'templates/single/course/course-topics.php';
