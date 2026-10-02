<?php
/** Korean empty/search states. WooCommerce template: loop/no-products-found, 7.8.0. */
defined( 'ABSPATH' ) || exit;
$has_products = (bool) wc_get_products( [ 'limit' => 1, 'return' => 'ids', 'status' => 'publish', 'visibility' => 'visible' ] );
?>
<section class="sv-empty-catalog" aria-labelledby="sv-empty-catalog-title">
	<span class="sv-empty-catalog__icon" aria-hidden="true"><?php echo sv_icon( 'book' ); ?></span>
	<h2 id="sv-empty-catalog-title"><?php echo $has_products ? '조건에 맞는 전자책이 없어요' : '전자책을 준비하고 있어요'; ?></h2>
	<p><?php echo $has_products ? '검색어나 분류를 바꾸거나 전체 목록을 확인해 주세요.' : '전자책이 등록되면 이곳에서 내용을 확인하고 구매할 수 있습니다.'; ?></p>
	<a class="sv-btn sv-btn--primary" href="<?php echo esc_url( $has_products ? wc_get_page_permalink( 'shop' ) : home_url( '/' ) . '#sv-courses' ); ?>"><?php echo $has_products ? '전체 전자책 보기' : '무료 강의 둘러보기'; ?></a>
</section>
