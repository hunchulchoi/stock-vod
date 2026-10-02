<?php
/**
 * Plugin Name: Stock VOD Core
 * Description: 주식 교육 VOD·전자책 플랫폼 커스텀 기능 — WooCommerce 디지털 상품 결제 필드 정리 (TASK-0203)
 * Version: 0.1.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * 디지털 상품 전용 스토어: 배송지·주소 입력 필드 제거 (DESIGN.md §6.5).
 * 이름/연락처/이메일은 유지한다.
 */
add_filter( 'woocommerce_checkout_fields', function ( array $fields ): array {
	foreach ( [ 'country', 'address_1', 'address_2', 'city', 'state', 'postcode', 'company' ] as $key ) {
		unset( $fields['billing'][ 'billing_' . $key ] );
	}
	$fields['shipping'] = [];
	return $fields;
} );

// 장바구니에 가상 상품만 있으면 배송 단계 자체를 건너뛰도록 요구
add_filter( 'woocommerce_cart_needs_shipping_address', '__return_false' );

/* ==========================================================================
 * TASK-0301: 최상단 실시간 증시 전광판 (TradingView Ticker Tape)
 * ARCHTECT.md §4-1: KOSPI, KOSDAQ, NASDAQ, S&P 500, 미니 나스닥·항셍 선물
 * 참고: 위젯 상승/하락 색상은 TradingView 고정(녹/적) — 한국식 적/청 전환은
 *       위젯 미지원으로 확인 필요 항목(DESIGN.md §9 금융 정보).
 * ========================================================================== */

function sv_ticker_symbols(): array {
	return [
		[ 'proName' => 'KRX:KOSPI',      'title' => 'KOSPI' ],
		[ 'proName' => 'KRX:KOSDAQ',     'title' => 'KOSDAQ' ],
		[ 'proName' => 'NASDAQ:IXIC',    'title' => 'NASDAQ' ],
		[ 'proName' => 'SP:SPX',         'title' => 'S&P 500' ],
		[ 'proName' => 'CME_MINI:NQ1!',  'title' => '미니 나스닥 선물' ],
		[ 'proName' => 'TVC:HSI',        'title' => '항셍' ],
	];
}

function sv_render_ticker(): string {
	$config = [
		'symbols'         => sv_ticker_symbols(),
		'showSymbolLogo'  => true,
		'isTransparent'   => true,
		'displayMode'     => 'adaptive',
		'colorTheme'      => 'dark',
		'locale'          => 'kr',
	];
	return '<div class="sv-ticker" role="region" aria-label="실시간 증시 전광판">'
		. '<div class="tradingview-widget-container"><div class="tradingview-widget-container__widget"></div>'
		. '<script type="text/javascript" src="https://s3.tradingview.com/external-embedding/embed-widget-ticker-tape.js" async>'
		. wp_json_encode( $config, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE )
		. '</script></div></div>';
}

add_shortcode( 'sv_ticker', 'sv_render_ticker' );

// 메인 대시보드 최상단 자동 주입 (body 직후, 헤더 위)
add_action( 'wp_body_open', function () {
	if ( is_front_page() ) {
		echo sv_render_ticker(); // phpcs:ignore — 위젯 마크업, 내부 생성 문자열
	}
} );
