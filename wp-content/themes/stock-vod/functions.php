<?php
/**
 * Stock VOD — Astra 차일드 테마 (TASK-0202)
 * DESIGN.md §3 디자인 토큰 기반 다크 글로벌 스타일.
 */

defined( 'ABSPATH' ) || exit;

define( 'STOCK_VOD_VERSION', '0.1.0' );

add_action( 'wp_enqueue_scripts', function () {
	// Pretendard Variable (CDN)
	wp_enqueue_style(
		'pretendard',
		'https://cdn.jsdelivr.net/gh/orioncactus/pretendard@v1.3.9/dist/web/variable/pretendardvariable-dynamic-subset.min.css',
		[],
		'1.3.9'
	);

	wp_enqueue_style(
		'stock-vod-global',
		get_stylesheet_directory_uri() . '/assets/global.css',
		[ 'pretendard' ],
		STOCK_VOD_VERSION
	);

	wp_enqueue_script(
		'stock-vod-global',
		get_stylesheet_directory_uri() . '/assets/global.js',
		[],
		STOCK_VOD_VERSION,
		true
	);
	wp_localize_script( 'stock-vod-global', 'svSettings', [
		'tickerApi' => esc_url_raw( rest_url( 'sv/v1/ticker' ) ),
		'apiBase'   => esc_url_raw( rest_url( 'sv/v1/' ) ),
		'nonce'     => wp_create_nonce( 'wp_rest' ),
		'loggedIn'  => is_user_logged_in(),
	] );
}, 20 );
