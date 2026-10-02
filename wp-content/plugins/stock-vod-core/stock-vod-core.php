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
 * TASK-0301: 최상단 실시간 증시 전광판 (자체 티커 — 한국식 상승 적/하락 청)
 * ARCHTECT.md §4-1: KOSPI, KOSDAQ, NASDAQ, S&P 500, 미니 나스닥·항셍 선물
 * 데이터: Yahoo Finance chart API(지연 시세) 서버사이드 프록시 + 60초 캐시.
 *         제안용 데모 데이터 — 정식 실시간 시세 라이선스는 별도 결정 사항.
 * ========================================================================== */

function sv_ticker_symbols(): array {
	return [
		[ 'symbol' => '^KS11', 'label' => 'KOSPI' ],
		[ 'symbol' => '^KQ11', 'label' => 'KOSDAQ' ],
		[ 'symbol' => '^IXIC', 'label' => 'NASDAQ' ],
		[ 'symbol' => '^GSPC', 'label' => 'S&P 500' ],
		[ 'symbol' => 'NQ=F',  'label' => '미니 나스닥 선물' ],
		[ 'symbol' => '^HSI',  'label' => '항셍' ],   // 항셍 선물은 무료 시세 미지원 → 지수로 대체
	];
}

function sv_fetch_quotes(): array {
	$cached = get_transient( 'sv_ticker_quotes' );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$quotes = [];
	foreach ( sv_ticker_symbols() as $s ) {
		$url      = 'https://query1.finance.yahoo.com/v8/finance/chart/' . rawurlencode( $s['symbol'] ) . '?range=2d&interval=1d';
		$response = wp_remote_get( $url, [
			'timeout' => 5,
			'headers' => [ 'User-Agent' => 'Mozilla/5.0 (compatible; stock-vod-ticker)' ],
		] );
		if ( is_wp_error( $response ) ) {
			continue;
		}
		$meta = json_decode( wp_remote_retrieve_body( $response ), true )['chart']['result'][0]['meta'] ?? null;
		if ( ! $meta || ! isset( $meta['regularMarketPrice'] ) ) {
			continue;
		}
		$price = (float) $meta['regularMarketPrice'];
		$prev  = (float) ( $meta['chartPreviousClose'] ?? $meta['previousClose'] ?? 0 );
		$pct   = $prev > 0 ? ( $price - $prev ) / $prev * 100 : 0.0;
		$quotes[] = [
			'symbol'    => $s['symbol'],
			'label'     => $s['label'],
			'price'     => $price,
			'changePct' => round( $pct, 2 ),
		];
	}
	if ( $quotes ) {
		set_transient( 'sv_ticker_quotes', $quotes, 60 );
	}
	return $quotes;
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'sv/v1', '/ticker', [
		'methods'             => 'GET',
		'callback'            => fn() => rest_ensure_response( sv_fetch_quotes() ),
		'permission_callback' => '__return_true',
	] );
} );

function sv_render_tick_item( array $q ): string {
	$dir   = $q['changePct'] > 0 ? 'rise' : ( $q['changePct'] < 0 ? 'fall' : 'flat' );
	$arrow = [ 'rise' => '▲', 'fall' => '▼' ][ $dir ] ?? '';
	$sign  = $q['changePct'] > 0 ? '+' : '';
	return sprintf(
		'<span class="sv-tick sv-tick--%s" data-symbol="%s">'
		. '<span class="sv-tick__name">%s</span> '
		. '<span class="sv-tick__price sv-num">%s</span> '
		. '<span class="sv-tick__chg sv-num">%s %s%s%%</span></span>',
		esc_attr( $dir ),
		esc_attr( $q['symbol'] ),
		esc_html( $q['label'] ),
		esc_html( number_format( $q['price'], 2 ) ),
		$arrow,
		$sign,
		esc_html( number_format( $q['changePct'], 2 ) )
	);
}

function sv_render_ticker(): string {
	$items  = implode( '', array_map( 'sv_render_tick_item', sv_fetch_quotes() ) );
	$failed = '' === $items ? ' sv-ticker--failed' : '';
	return '<div class="sv-ticker' . $failed . '" role="region" aria-label="실시간 증시 전광판">'
		. '<div class="sv-ticker__fallback" role="status">증시 정보를 불러오지 못했습니다. '
		. '<button type="button" class="sv-ticker__retry" onclick="location.reload()">다시 시도</button></div>'
		. '<div class="sv-ticker__track" aria-hidden="' . ( '' === $items ? 'true' : 'false' ) . '">'
		. $items . $items   // 무한 롤링용 동일 내용 2회 반복
		. '</div>'
		. '<button type="button" class="sv-ticker__pause" aria-label="전광판 일시정지" aria-pressed="false">⏸</button>'
		. '</div>';
}

add_shortcode( 'sv_ticker', 'sv_render_ticker' );

// 메인 대시보드 최상단 자동 주입 (body 직후, 헤더 위)
add_action( 'wp_body_open', function () {
	if ( is_front_page() ) {
		echo sv_render_ticker(); // phpcs:ignore — esc_* 처리된 내부 생성 마크업
	}
} );
