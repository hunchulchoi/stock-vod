<?php defined( 'ABSPATH' ) || exit; get_header(); ?>
<main class="sv-empty-catalog" aria-labelledby="sv-not-found-title">
 <p class="sv-section-head__eyebrow">404</p>
 <h1 id="sv-not-found-title">페이지를 찾을 수 없어요</h1>
 <p>주소가 바뀌었거나 더 이상 제공하지 않는 페이지입니다. 강의와 전자책을 검색하거나 홈으로 이동해 주세요.</p>
 <form class="sv-header__search sv-not-found-search" role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
  <label for="sv-404-search">강의·전자책 검색</label>
  <div class="sv-header__search-controls">
   <input id="sv-404-search" type="search" name="s" placeholder="검색어를 입력해 주세요">
   <input type="hidden" name="sv_catalog" value="1">
   <button class="sv-btn sv-btn--primary" type="submit">검색</button>
  </div>
 </form>
 <p><a class="sv-btn sv-btn--primary" href="<?php echo esc_url( home_url( '/' ) ); ?>">홈으로</a></p>
</main>
<?php get_footer(); ?>
