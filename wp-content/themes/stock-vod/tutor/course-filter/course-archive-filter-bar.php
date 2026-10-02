<?php defined('ABSPATH') || exit;
if(is_post_type_archive('courses')) : ?>
<div class="sv-section-head"><div><p class="sv-section-head__eyebrow">나에게 맞는 속도로</p><h1 class="sv-section-head__title">투자 강의</h1><p class="sv-section-head__desc">차트 기초부터 실전 전략까지, 필요한 공부를 찾아보세요.</p></div></div>
<?php endif; ?>
<div class="sv-catalog-toolbar"><?php require tutor()->path.'templates/course-filter/course-archive-filter-bar.php'; ?></div>
