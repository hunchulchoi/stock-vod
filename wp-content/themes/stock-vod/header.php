<?php
/** Astra structure with a concise Korean navigation shell. */
defined( 'ABSPATH' ) || exit;
$links = sv_navigation_links();
$account = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : wp_login_url();
$expert_id = function_exists( 'tutor_utils' ) ? (int) tutor_utils()->get_option( 'instructor_register_page' ) : 0;
$chart = get_page_by_path( 'system-chart' );
?>
<!DOCTYPE html>
<?php astra_html_before(); ?>
<html <?php language_attributes(); ?>>
<head>
<?php astra_head_top(); ?>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" type="image/svg+xml" href="<?php echo esc_url( get_stylesheet_directory_uri() . '/assets/favicon.svg' ); ?>">
<link rel="alternate icon" href="<?php echo esc_url( get_stylesheet_directory_uri() . '/assets/favicon.ico' ); ?>">
<script>
(function() {
	var saved = localStorage.getItem('sv_theme');
	if (saved === 'light') {
		document.documentElement.setAttribute('data-theme', 'light');
		document.documentElement.classList.add('light-theme');
	}
})();
</script>
<?php wp_head(); astra_head_bottom(); ?>
</head>
<body <?php astra_schema_body(); ?> <?php body_class(); ?>>
<?php astra_body_top(); wp_body_open(); ?>
<a class="skip-link screen-reader-text" href="#content">본문으로 이동</a>
<div id="page" class="hfeed site">
<?php astra_header_before(); ?>
<header class="sv-header">
	<div class="sv-header__inner">
		<a class="sv-header__brand" href="<?php echo esc_url( home_url( '/' ) ); ?>" aria-label="<?php echo esc_attr( get_bloginfo( 'name' ) . ' 홈' ); ?>"><span class="sv-header__mark" aria-hidden="true"><?php echo sv_icon( 'book' ); ?></span><?php bloginfo( 'name' ); ?></a>
		<nav class="sv-header__nav" aria-label="주요 메뉴">
			<?php foreach ( [ 'home', 'courses', 'ebooks' ] as $key ) { echo sv_navigation_anchor( $links[ $key ] ); } ?>
			<?php if ( $chart && 'publish' === $chart->post_status ) : ?><a href="<?php echo esc_url( get_permalink( $chart ) ); ?>"<?php if ( is_page( $chart->ID ) ) { echo ' aria-current="page"'; } ?>>시스템 차트</a><?php endif; ?>
			<?php if ( $expert_id ) : ?><a href="<?php echo esc_url( get_permalink( $expert_id ) ); ?>"<?php if ( is_page( $expert_id ) ) { echo ' aria-current="page"'; } ?>>전문가 입점</a><?php endif; ?>
		</nav>
		<form class="sv-header__search" role="search" aria-label="강의·전자책 검색" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
			<label for="sv-header-search">검색어</label>
			<div class="sv-header__search-controls">
				<input id="sv-header-search" type="search" name="s" value="<?php echo esc_attr( get_search_query( false ) ); ?>" placeholder="강의·전자책 검색">
				<input type="hidden" name="sv_catalog" value="1">
				<button class="sv-btn sv-btn--primary" type="submit">검색</button>
			</div>
			<div class="sv-search-hints" id="sv-search-hints" hidden>
				<p id="sv-search-status" role="status" aria-live="polite"></p>
				<ul id="sv-search-suggestions" role="listbox" aria-label="추천 강의·전자책"></ul>
			</div>
		</form>
		<button type="button" class="sv-theme-toggle" id="sv-theme-toggle" aria-label="다크/라이트 모드 전환" title="테마 전환">
			<span class="sv-theme-toggle__icon sv-theme-toggle__icon--moon" aria-hidden="true"><?php echo sv_icon( 'moon' ); ?></span>
			<span class="sv-theme-toggle__icon sv-theme-toggle__icon--sun" aria-hidden="true"><?php echo sv_icon( 'sun' ); ?></span>
		</button>
		<a class="sv-btn sv-btn--secondary sv-header__account" href="<?php echo esc_url( $account ); ?>"><?php echo is_user_logged_in() ? '마이페이지' : '로그인'; ?></a>
		<details class="sv-header__mobile-menu">
			<summary class="sv-header__toggle" aria-label="전체 메뉴"><?php echo sv_icon( 'menu' ); ?></summary>
			<nav class="sv-header__mobile-links" aria-label="전체 메뉴">
				<?php foreach ( $links as $item ) { echo sv_navigation_anchor( $item ); } ?>
				<?php if ( $chart && 'publish' === $chart->post_status ) : ?><a href="<?php echo esc_url( get_permalink( $chart ) ); ?>">시스템 차트</a><?php endif; ?>
				<?php if ( $expert_id ) : ?><a href="<?php echo esc_url( get_permalink( $expert_id ) ); ?>">전문가 입점</a><?php endif; ?>
				<a href="<?php echo esc_url( $account ); ?>"><?php echo is_user_logged_in() ? '마이페이지' : '로그인'; ?></a>
				<button type="button" class="sv-theme-toggle sv-theme-toggle--mobile" id="sv-theme-toggle-mobile" aria-label="다크/라이트 모드 전환">
					<span class="sv-theme-toggle__icon sv-theme-toggle__icon--moon" aria-hidden="true"><?php echo sv_icon( 'moon' ); ?></span>
					<span class="sv-theme-toggle__icon sv-theme-toggle__icon--sun" aria-hidden="true"><?php echo sv_icon( 'sun' ); ?></span>
					<span class="sv-theme-toggle__text">테마 전환</span>
				</button>
			</nav>
		</details>
	</div>
</header>
<?php astra_header_after(); astra_content_before(); ?>
<div id="content" class="site-content" tabindex="-1"><div class="ast-container">
<?php astra_content_top(); ?>
