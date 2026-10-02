<?php
/**
 * Plugin Name: Stock VOD Core
 * Description: 주식 교육 VOD·전자책 플랫폼 커스텀 기능 — WooCommerce 디지털 상품 결제 필드 정리 (TASK-0203)
 * Version: 0.2.17
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/ux-setup.php';
require_once __DIR__ . '/includes/search.php';
require_once __DIR__ . '/includes/public-vimeo.php';
require_once __DIR__ . '/includes/backlog-setup.php';
require_once __DIR__ . '/includes/player-recovery.php';
require_once __DIR__ . '/includes/account-security.php';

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
 * TASK-0502: PDF 전자책 — 결제 완료 즉시 다운로드 + 마이페이지 보관함
 * WooCommerce downloadable 상품 사용. 파일은 woocommerce_uploads(보호 디렉터리),
 * nginx에서 직접 접근 차단 → 인증된 다운로드 링크만 유효.
 * ========================================================================== */

// 마이페이지 메뉴에 '전자책 보관함' 추가
add_filter( 'woocommerce_account_menu_items', function ( array $items ): array {
	$out = [];
	foreach ( $items as $key => $label ) {
		$out[ $key ] = $label;
		if ( 'downloads' === $key ) {
			$out['ebook-library'] = '전자책 보관함';
		}
	}
	return $out;
} );

add_action( 'init', function () {
	add_rewrite_endpoint( 'ebook-library', EP_ROOT | EP_PAGES );
} );

add_action( 'woocommerce_account_ebook-library_endpoint', function () {
	echo do_shortcode( '[sv_ebook_library]' );
} );

/** 보관함 카드: 다운로드 잔여 횟수·만료·버튼 (DESIGN.md §6.6) */
function sv_render_ebook_library(): string {
	if ( ! is_user_logged_in() ) {
		return '<section class="sv-library"><p class="sv-card__meta">로그인 후 전자책 보관함을 이용할 수 있습니다.</p>'
			. '<a class="sv-btn sv-btn--primary" href="' . esc_url( wp_login_url() ) . '">로그인</a></section>';
	}
	// 소진·만료 건도 보관함에 상태로 표시해야 하므로 "전체 권한"(stdClass 행)을 조회하고,
	// 이용 가능 건의 다운로드 URL은 available_downloads 배열에서 꺼내 매핑한다.
	$perms = wc_get_customer_download_permissions( get_current_user_id() );
	if ( ! $perms ) {
		return '<section class="sv-library"><p class="sv-card__meta">보관함이 비어 있습니다. 전자책을 구매하면 여기에 표시됩니다.</p>'
			. '<a class="sv-btn sv-btn--primary" href="' . esc_url( wc_get_page_permalink( 'shop' ) ) . '">전자책 둘러보기</a></section>';
	}
	$urls = [];
	foreach ( wc_get_customer_available_downloads( get_current_user_id() ) as $a ) {
		$urls[ $a['order_id'] . '|' . $a['download_id'] ] = $a['download_url'];
	}
	$out = '<section class="sv-library"><ul class="sv-library__list">';
	foreach ( $perms as $p ) {
		$product = wc_get_product( (int) $p->product_id );
		$name    = ( $product ? $product->get_name() : '전자책' );
		$remain  = '' === (string) $p->downloads_remaining || null === $p->downloads_remaining
			? '무제한' : '잔여 ' . (int) $p->downloads_remaining . '회';
		$expired = $p->access_expires && strtotime( $p->access_expires ) < time();
		$used_up = null !== $p->downloads_remaining && '' !== (string) $p->downloads_remaining
			&& (int) $p->downloads_remaining <= 0;
		$expires = $p->access_expires ? ' · 만료 ' . wp_date( 'Y-m-d', strtotime( $p->access_expires ) ) : '';
		$url     = $urls[ $p->order_id . '|' . $p->download_id ] ?? '';

		$out .= '<li class="sv-card sv-library__item">'
			. '<span class="sv-card__title">' . esc_html( $name ) . '</span>'
			. '<span class="sv-card__meta sv-num">' . esc_html( $remain . $expires ) . '</span>';
		if ( $expired ) {
			$out .= '<span class="sv-badge">만료됨</span><span class="sv-card__meta">문의 시 재발급 가능 여부를 확인해 주세요.</span>';
		} elseif ( $used_up ) {
			$out .= '<span class="sv-badge">다운로드 횟수를 모두 사용했습니다</span>';
		} elseif ( $url ) {
			$out .= '<a class="sv-btn sv-btn--primary" href="' . esc_url( $url ) . '">다운로드</a>';
		}
		$out .= '</li>';
	}
	return $out . '</ul></section>';
}

add_shortcode( 'sv_ebook_library', 'sv_render_ebook_library' );

/* ==========================================================================
 * TASK-0503: 전자책 DRM 고지 + 다운로드 보안 안내
 * DESIGN.md §6.4 — 워터마크 안내는 실제 삽입 시에만 표시. 현재는
 * 개인 라이선스 고지 + 횟수/기한 + 다운로드 로그 기록 안내를 표시한다.
 * ========================================================================== */

add_action( 'woocommerce_single_product_summary', function () {
	global $product;
	if ( ! $product || ! $product->is_downloadable() ) {
		return;
	}
	$limit  = $product->get_download_limit();
	$expiry = $product->get_download_expiry();
	$terms  = ( $limit > 0 ? "다운로드 {$limit}회" : '다운로드 무제한' )
		. ( $expiry > 0 ? " · 구매 후 {$expiry}일" : '' );
	echo '<div class="sv-notice sv-drm">'
		. '<strong>전자책 이용 조건</strong>'
		. '<p>본 전자책은 구매자 본인의 개인 이용 라이선스입니다. 계정 공유·재배포·재판매는 금지되며, '
		. '모든 다운로드는 계정·시각·IP가 기록됩니다. (' . esc_html( $terms ) . ')</p>'
		. '</div>'; // phpcs:ignore — esc_* 처리된 내부 마크업
}, 25 );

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
		return $cached;    // 빈 배열도 캐시됨 — 장애 중 외부 호출 반복 방지
	}
	// 단일 실행 잠금: 캐시 만료 시 동시 요청의 중복 외부 호출 방지
	if ( get_transient( 'sv_ticker_lock' ) ) {
		return [];
	}
	set_transient( 'sv_ticker_lock', 1, 15 );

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
	delete_transient( 'sv_ticker_lock' );
	// 성공 60초 / 전체 실패 20초 캐시
	set_transient( 'sv_ticker_quotes', $quotes, $quotes ? 60 : 20 );
	if ( $quotes ) { set_transient( 'sv_ticker_quotes_last', $quotes, HOUR_IN_SECONDS ); }
	return $quotes;
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'sv/v1', '/ticker', [
		'methods'             => 'GET',
		'callback'            => fn() => rest_ensure_response( [
			'fetchedAt' => time(),
			'delayed'   => true,   // 지연 시세임을 명시 (무료 데이터)
			'items'     => sv_fetch_quotes(),
		] ),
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
	// Page HTML never waits on six external endpoints. REST refreshes after render.
	$quotes = get_transient( 'sv_ticker_quotes' );
	if ( ! $quotes ) { $quotes = get_transient( 'sv_ticker_quotes_last' ) ?: []; }
	$items  = implode( '', array_map( 'sv_render_tick_item', $quotes ) );
	$failed = '' === $items ? ' sv-ticker--failed' : '';
	return '<div class="sv-ticker' . $failed . '" data-refresh="' . ( false === get_transient( 'sv_ticker_quotes' ) ? '1' : '0' ) . '" role="region" aria-label="증시 전광판 (지연 시세)">'
		. '<div class="sv-ticker__fallback" role="status">증시 정보를 불러오지 못했습니다. '
		. '<button type="button" class="sv-ticker__retry" onclick="location.reload()">다시 시도</button></div>'
		. '<div class="sv-ticker__track">' . $items . $items . '</div>'   // 무한 롤링용 2회 반복
		. '<button type="button" class="sv-ticker__pause" aria-label="전광판 일시정지" aria-pressed="false">⏸</button>'
		. '</div>';
}

add_shortcode( 'sv_ticker', 'sv_render_ticker' );

/* ==========================================================================
 * TASK-0302: 2단 금융 섹션 — 트레이딩뷰 차트(60%) + 금융속보(40%)
 * 외부 위젯 실패 시 각 영역에 폴백 안내 (DESIGN.md §5·§8).
 * ========================================================================== */

function sv_tv_widget( string $script, array $config, string $fail_label ): string {
	return '<div class="sv-widget">'
		. '<div class="sv-widget__fallback" role="status">' . esc_html( $fail_label )
		. ' <button type="button" class="sv-ticker__retry" onclick="location.reload()">다시 시도</button></div>'
		. '<div class="tradingview-widget-container"><div class="tradingview-widget-container__widget"></div>'
		. '<script type="text/javascript" src="https://s3.tradingview.com/external-embedding/' . esc_attr( $script ) . '" async>'
		. wp_json_encode( $config, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE )
		. '</script></div></div>';
}

/** Publisher RSS: titles, original links, and dates only; never import article bodies. */
function sv_parse_news( string $xml ): array {
	if ( strlen( $xml ) > 1048576 || preg_match( '/<!DOCTYPE|<!ENTITY/i', $xml ) ) { return []; }
	$previous = libxml_use_internal_errors( true );
	$feed = simplexml_load_string( $xml, 'SimpleXMLElement', LIBXML_NONET );
	libxml_clear_errors(); libxml_use_internal_errors( $previous );
	if ( false === $feed ) { return []; }
	$items = [];
	foreach ( $feed->channel->item ?? [] as $item ) {
		$url = (string) $item->link;
		$host = wp_parse_url( $url, PHP_URL_HOST );
		$timestamp = strtotime( (string) $item->pubDate );
		$title = trim( wp_strip_all_tags( (string) $item->title ) );
		if ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) || ! in_array( $host, [ 'www.mk.co.kr', 'mk.co.kr' ], true ) || ! $timestamp || $timestamp > time() + 300 || '' === $title ) { continue; }
		$items[] = [ 'title' => wp_html_excerpt( $title, 140, '…' ), 'url' => $url, 'timestamp' => $timestamp ];
	}
	usort( $items, function ( $a, $b ) { return $b['timestamp'] <=> $a['timestamp']; } );
	return array_slice( $items, 0, 8 );
}

function sv_render_news( bool $refresh = false ): string {
	$items = get_transient( 'sv_korean_news' );
	$stale = false;
	if ( false === $items && $refresh ) {
		$response = wp_remote_get( 'https://www.mk.co.kr/rss/50200011/', [ 'timeout' => 5, 'limit_response_size' => 1048576 ] );
		$items = ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ? sv_parse_news( wp_remote_retrieve_body( $response ) ) : [];
		set_transient( 'sv_korean_news', $items, $items ? 300 : 30 );
		if ( $items ) { set_transient( 'sv_korean_news_last', $items, DAY_IN_SECONDS ); }
	}
	if ( ! $items ) { $items = get_transient( 'sv_korean_news_last' ) ?: []; $stale = (bool) $items; }
	$out = '<div class="sv-news__source"><span>매일경제 · 증권</span><span>발행 시각 기준</span></div>';
	if ( ! $items ) {
		return $out . '<div class="sv-widget__fallback sv-news__empty" role="status">금융 소식을 불러오지 못했어요. 잠시 후 다시 시도해 주세요. <button type="button" class="sv-ticker__retry" onclick="location.reload()">다시 시도</button></div>';
	}
	if ( $stale ) { $out .= '<p class="sv-news__notice" role="status">뉴스 갱신이 지연되고 있어요. 마지막으로 가져온 기사입니다.</p>'; }
	$out .= '<ol class="sv-news__list">';
	foreach ( $items as $item ) {
		$out .= '<li><a href="' . esc_url( $item['url'] ) . '" target="_blank" rel="noopener noreferrer"><span class="sv-news__title">' . esc_html( $item['title'] ) . '</span><time datetime="' . esc_attr( gmdate( 'c', $item['timestamp'] ) ) . '">' . esc_html( wp_date( 'm월 d일 H:i', $item['timestamp'] ) ) . '</time><span class="screen-reader-text">새 창에서 기사 보기</span></a></li>';
	}
	return $out . '</ol><a class="sv-news__more" href="https://www.mk.co.kr/news/stock/" target="_blank" rel="noopener noreferrer">매일경제에서 더 보기 <span aria-hidden="true">↗</span></a>';
}
add_action( 'rest_api_init', function () {
	register_rest_route( 'sv/v1', '/news', [ 'methods' => 'GET', 'permission_callback' => '__return_true', 'callback' => function () { return [ 'html' => sv_render_news( true ) ]; } ] );
} );

function sv_render_market_section(): string {
	$chart = sv_tv_widget( 'embed-widget-advanced-chart.js', [
		'symbol'            => 'FOREXCOM:SPXUSD',
		'interval'          => 'D',
		'theme'             => 'dark',
		'style'             => '1',          // 캔들 차트
		'locale'            => 'kr',
		'hide_side_toolbar' => true,
		'allow_symbol_change' => true,
		// 한국식 양/음봉 색상 (미지원 시 위젯 기본값 적용)
		'upColor'           => '#F04452',
		'downColor'         => '#3182F6',
		'borderUpColor'     => '#F04452',
		'borderDownColor'   => '#3182F6',
		'wickUpColor'       => '#F04452',
		'wickDownColor'     => '#3182F6',
	], '차트를 불러오지 못했습니다.' );

	$news = '<div class="sv-news" data-refresh="' . ( false === get_transient( 'sv_korean_news' ) ? '1' : '0' ) . '" aria-label="한글 금융 소식">' . sv_render_news() . '</div>';

	return '<section class="sv-market" id="sv-market" aria-label="시장 차트와 금융 속보">'
		. '<div class="sv-market__chart"><div class="sv-market__heading"><h2>오늘의 시장</h2><span>기본: S&amp;P 500 · 지수 CFD</span></div>' . $chart . '</div>'
		. '<div class="sv-market__news"><div class="sv-market__heading"><h2>금융 소식</h2><span class="sv-live-badge"><span class="sv-live-badge__dot" aria-hidden="true"></span>LIVE 속보</span></div>' . $news . '</div>'
		. '</section>';
}

add_shortcode( 'sv_market_section', 'sv_render_market_section' );

/* ==========================================================================
 * TASK-0303: 무료 특강 카드 그리드 + 라이트박스 (토스증권 스타일)
 * 카드 데이터: Tutor 'courses' CPT + sv_video_url/sv_level/sv_duration 메타
 * ========================================================================== */

add_action( 'wp_enqueue_scripts', function () {
	wp_enqueue_script(
		'sv-lightbox',
		plugins_url( 'assets/lightbox.js', __FILE__ ),
		[],
		'0.2.17',
		true
	);
} );

function sv_free_course_card( WP_Post $post ): string {
	$video    = get_post_meta( $post->ID, 'sv_video_url', true );
	$level    = get_post_meta( $post->ID, 'sv_level', true ) ?: '초급';
	$duration = get_post_meta( $post->ID, 'sv_duration', true );
	$thumb    = ( function_exists( 'sv_demo_course_visual' ) ? sv_demo_course_visual( $post->ID ) : '' ) ?: get_the_post_thumbnail_url( $post->ID, 'medium' );
	$thumb_html = $thumb
		? '<img class="sv-card__thumb" src="' . esc_url( $thumb ) . '" alt="" loading="lazy">'
		: '<div class="sv-card__thumb sv-card__thumb--empty" aria-hidden="true"></div>';

	return '<button type="button" class="sv-card sv-card--course"'
		. sv_public_vimeo_source_attrs( $post->ID )
		. ' data-video="' . esc_url( $video ) . '"'
		. ' data-title="' . esc_attr( $post->post_title ) . '">'
		. '<span class="sv-card__media">' . $thumb_html . '<span class="sv-card__play" aria-hidden="true">▶</span></span>'
		. '<span class="sv-card__badges"><span class="sv-badge sv-badge--free">무료</span>'
		. '<span class="sv-badge">' . esc_html( $level ) . '</span></span>'
		. '<span class="sv-card__title">' . esc_html( $post->post_title ) . '</span>'
		. '<span class="sv-card__footer">' . ( $duration ? '<span class="sv-card__meta sv-num">' . esc_html( $duration ) . '</span>' : '' ) . '<span class="sv-card__action">강의 보기 <span aria-hidden="true">→</span></span></span>'
		. '</button>';
}

function sv_render_free_courses(): string {
	$query = new WP_Query( [
		'post_type'      => 'courses',
		'post_status'    => 'publish',
		'posts_per_page' => 12,
		'meta_query'     => [
			[ 'key' => 'sv_video_url', 'compare' => 'EXISTS' ],
			[ 'key' => 'sv_video_url', 'value' => '', 'compare' => '!=' ],   // 빈 URL 카드 제외
		],
	] );

	$cards = '';
	foreach ( $query->posts as $post ) {
		if ( get_post_meta( $post->ID, 'sv_video_url', true ) ) {
			$cards .= sv_free_course_card( $post );
		}
	}
	wp_reset_postdata();
	$heading = '<div class="sv-section-head"><div><p class="sv-section-head__eyebrow">부담 없이 한 걸음</p><h2 class="sv-section-head__title">무료로 시작하는 투자 공부</h2><p class="sv-section-head__desc">궁금했던 투자 이야기를 짧은 강의로 만나보세요.</p></div>'
		. '<a class="sv-section-head__link" href="' . esc_url( get_post_type_archive_link( 'courses' ) ?: home_url( '/courses/' ) ) . '">전체 강의 <span aria-hidden="true">→</span></a></div>';
	if ( '' === $cards ) {
		return '<section class="sv-courses" id="sv-courses" aria-label="무료 특강">' . $heading . '<p class="sv-card__meta">무료 특강을 준비하고 있어요. 곧 이곳에서 만나보실 수 있습니다.</p></section>';
	}

	return '<section class="sv-courses" id="sv-courses" aria-label="무료 특강">'
		. $heading . '<div class="sv-card-grid sv-card-grid--carousel">' . $cards . '</div>'
		. '</section>';
}

add_shortcode( 'sv_free_courses', 'sv_render_free_courses' );

// 라이트박스는 페이지 레벨에서 한 번만 렌더 — 모든 [data-video] 요소와 연동
add_action( 'wp_footer', function () {
	echo '<div class="sv-lightbox" hidden>'
		. '<div class="sv-overlay" data-lb-close></div>'
		. '<div class="sv-lightbox__dialog sv-modal" role="dialog" aria-modal="true" aria-label="영상 재생">'
		. '<button type="button" class="sv-lightbox__close" data-lb-close aria-label="닫기">✕</button>'
		. '<div class="sv-lightbox__frame"><iframe title="강의 영상" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen></iframe></div>'
		. '<p class="sv-lightbox__notice" role="alert" hidden></p>'
		. '<p class="sv-lightbox__title"></p>'
		. '<div class="sv-lightbox__source" hidden><span class="sv-lightbox__publisher"></span><a class="sv-btn sv-btn--secondary" target="_blank" rel="noopener noreferrer">Vimeo 원본 보기 <span aria-hidden="true">↗</span></a></div>'
		. '<div class="sv-lightbox__actions">'
		. '<button type="button" class="sv-btn sv-btn--secondary sv-lightbox__done" hidden>수강 완료로 표시</button>'
		. '</div>'
		. '</div></div>'; // phpcs:ignore — 내부 생성 마크업
} );

/* ==========================================================================
 * TASK-0304: 리드마그넷 히어로 — 유튜브 유입 → 무료 PDF → 회원가입
 * 비로그인: 가입 유도(my-account), 로그인: PDF 즉시 다운로드 버튼.
 * PDF 자산 URL은 옵션 sv_lead_pdf_url (seed-demo.sh가 등록).
 * ========================================================================== */

function sv_pdf_cta(): string {
	$pdf_url = get_option( 'sv_lead_pdf_url' );
	if ( is_user_logged_in() ) {
		if ( $pdf_url ) {
			return '<a class="sv-btn sv-btn--primary" href="' . esc_url( $pdf_url ) . '" download>무료 PDF 다운로드</a>'
				. '<p class="sv-hero__note">가입 감사합니다 — 버튼을 눌러 PDF를 받으세요.</p>';
		}
		// 로그인 회원이지만 자료 미등록 — 가입 화면으로 보내지 않고 상태를 안내
		return '<p class="sv-hero__note">무료 PDF 자료를 준비 중입니다. 등록되면 이곳에서 바로 다운로드할 수 있습니다.</p>';
	}
	return '<a class="sv-btn sv-btn--primary" href="' . esc_url( add_query_arg( 'sv_return', 'pdf', function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : home_url( '/my-account/' ) ) ) . '">가입하고 무료 PDF 받기</a>'
		. '<p class="sv-hero__note">가입 후 이 페이지에서 바로 다운로드할 수 있습니다.</p>';
}

/** Static learning preview, never presented as an actual downloadable book cover. */
function sv_guide_preview(): string {
	return '<div class="sv-guide-preview" aria-hidden="true">'
		. '<span class="sv-guide-preview__label">투자 공부 노트</span><strong class="sv-guide-preview__title">좋은 투자는<br>나만의 기준부터</strong>'
		. '<div class="sv-guide-preview__row"><span>01</span> 차트의 흐름 읽기</div>'
		. '<div class="sv-guide-preview__row"><span>02</span> 매매 기준 세우기</div>'
		. '<div class="sv-guide-preview__row"><span>03</span> 리스크 점검하기</div></div>';
}

function sv_render_hero(): string {
	return '<section class="sv-hero">'
		. '<div class="sv-hero__copy"><p class="sv-hero__eyebrow">오늘부터, 차근차근 투자 공부</p>'
		. '<h1 class="sv-hero__title">시장을 읽는 눈,<br>스스로 만드는 투자 기준</h1>'
		. '<p class="sv-hero__desc">유튜브에서 시작한 공부를 이어가세요.<br>차트 기초부터 실전 매매까지, 하나씩 함께 배워요.</p>'
		. '<div class="sv-hero__actions">' . sv_pdf_cta()
		. '<a class="sv-btn sv-btn--secondary" href="#sv-courses">무료 강의 보기</a></div>'
		. '<div class="sv-hero__steps" aria-label="학습 순서"><span class="sv-hero__step">01 무료 강의</span><span class="sv-hero__step">02 핵심 정리</span><span class="sv-hero__step">03 실전 학습</span></div></div>'
		. '<div class="sv-hero__visual">' . sv_guide_preview() . '<p class="sv-hero__visual-note">처음이어도 괜찮아요. 기초부터 시작하세요.</p></div></section>';
}

function sv_render_benefits(): string {
	return '<section class="sv-benefits" id="sv-benefits" aria-labelledby="sv-benefits-title"><div class="sv-benefits__copy">'
		. '<p class="sv-section-head__eyebrow">공부한 내용을 다시 꺼내볼 수 있도록</p><h2 class="sv-section-head__title" id="sv-benefits-title">배운 내용을 내 것으로</h2>'
		. '<p class="sv-section-head__desc">회원에게 제공하는 무료 PDF 자료를 받아보세요.<br>로그인하면 이 페이지에서 다운로드할 수 있어요.</p>'
		. '<div class="sv-benefits__actions">' . sv_pdf_cta() . '</div></div>'
		. '<div class="sv-benefits__visual" aria-hidden="true">' . sv_guide_preview() . '</div></section>';
}
add_shortcode( 'sv_benefits', 'sv_render_benefits' );

add_shortcode( 'sv_hero', 'sv_render_hero' );

/* ==========================================================================
 * TASK-0405: 학습 진도율 트래킹 + 일일 시청 분량 제한 (하루 N강)
 * - 유료 강의 영상 URL은 DOM에 노출하지 않고 POST /sv/v1/lesson-open 으로
 *   서버에서 권한·일일 한도 판정 후 발급 (우회 방지)
 * - 일일 한도: 옵션 sv_daily_limit (기본 3) — 데모 기본값, 실제 정책 확정 필요
 * - 진도율: user meta sv_progress_{course_id} = {lesson_id: timestamp}
 * ========================================================================== */

function sv_lesson_course_id( int $lesson_id ): int {
	$topic = (int) ( get_post( $lesson_id )->post_parent ?? 0 );
	return (int) ( get_post( $topic )->post_parent ?? 0 );
}

function sv_watch_key( int $uid ): string {
	return 'sv_watch_' . gmdate( 'Ymd' ) . '_' . $uid;
}

function sv_watch_today( int $uid ): array {
	$w = get_user_meta( $uid, sv_watch_key( $uid ), true );
	return is_array( $w ) ? $w : [];
}

/**
 * 짧은 임계구역 잠금 — add_option은 옵션명 유니크라 원자적이다.
 * 잠금 실패(동시 요청 진행 중) 또는 30초 이상된 잠금은 정리 후 반환.
 */
function sv_with_lock( string $key, callable $fn ) {
	$lock = 'sv_lock_' . $key;
	$held = get_option( $lock );
	if ( $held && ( time() - (int) $held ) < 30 ) {
		return null;    // 다른 요청 처리 중
	}
	delete_option( $lock );
	if ( ! add_option( $lock, (string) time(), '', 'no' ) ) {
		return null;
	}
	try {
		return $fn();
	} finally {
		delete_option( $lock );
	}
}

/** 강의 오픈 판정: 권한 → 영상 존재 → 일일 한도(무료 맛보기 제외) → URL 발급 */
function sv_lesson_open( int $uid, int $lesson_id ): array {
	$lesson = get_post( $lesson_id );
	if ( ! $lesson || 'lesson' !== $lesson->post_type ) {
		return [ 'ok' => false, 'message' => '강의를 찾을 수 없습니다.' ];
	}
	$course_id = sv_lesson_course_id( $lesson_id );
	if ( ! sv_lesson_access( $lesson_id, $course_id ) ) {
		return [ 'ok' => false, 'message' => '이용 권한이 없습니다. 구매 후 이용 가능합니다.' ];
	}
	// 영상 존재 확인을 한도 차감보다 먼저 — 실패 재생에 할당량 소비 방지
	$video = get_post_meta( $lesson_id, 'sv_video_url', true );
	if ( ! $video ) {
		return [ 'ok' => false, 'message' => '영상이 아직 등록되지 않았습니다.' ];
	}
	$is_free = '1' === (string) get_post_meta( $lesson_id, 'sv_lesson_free', true );
	if ( ! $is_free ) {
		$limit = max( 1, (int) get_option( 'sv_daily_limit', 3 ) );
		// 조회→판정→기록을 잠금으로 원자화 — 동시 요청 한도 우회 방지
		$granted = sv_with_lock( "watch_{$uid}", function () use ( $uid, $lesson_id, $limit ) {
			$watched = sv_watch_today( $uid );
			if ( in_array( $lesson_id, $watched, true ) ) {
				return true;    // 기시청 강의 재오픈은 한도 제외
			}
			if ( count( $watched ) >= $limit ) {
				return false;
			}
			$watched[] = $lesson_id;
			update_user_meta( $uid, sv_watch_key( $uid ), $watched );
			return true;
		} );
		if ( null === $granted ) {
			return [ 'ok' => false, 'message' => '처리 중입니다. 잠시 후 다시 시도해 주세요.' ];
		}
		if ( false === $granted ) {
			return [
				'ok'       => false,
				'limit'    => true,
				'message'  => '오늘 수강 가능한 분량을 모두 이용했습니다.',
				// 데모: 자정 해제 가정 (실제 해제 시각은 정책 확정 필요)
				'reset_at' => gmdate( 'c', strtotime( 'tomorrow 00:00:00' ) ),
			];
		}
	}
	return [ 'ok' => true, 'video' => $video, 'title' => $lesson->post_title, 'lesson_id' => $lesson_id ];
}

function sv_course_lesson_ids( int $course_id ): array {
	$ids = [];
	foreach ( get_posts( [
		'post_type' => 'topics', 'post_parent' => $course_id,
		'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids',
	] ) as $t ) {
		$ids = array_merge( $ids, get_posts( [
			'post_type' => 'lesson', 'post_parent' => $t,
			'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids',
		] ) );
	}
	return array_map( 'intval', $ids );
}

function sv_course_progress( int $uid, int $course_id ): array {
	$done    = get_user_meta( $uid, 'sv_progress_' . $course_id, true );
	$done    = is_array( $done ) ? $done : [];
	$valid   = sv_course_lesson_ids( $course_id );
	// 삭제·비공개·이동된 강의 기록은 분자에서 제외 — 100% 초과 방지
	$done    = array_intersect_key( $done, array_flip( $valid ) );
	$total   = count( $valid );
	return [
		'done'   => $done,
		'total'  => $total,
		'pct'    => $total ? round( count( $done ) / $total * 100 ) : 0,
	];
}

add_action( 'rest_api_init', function () {
	// 강의 오픈(권한+일일 한도 서버 판정) — 로그인 필수
	register_rest_route( 'sv/v1', '/lesson-open', [
		'methods'             => 'POST',
		'callback'            => fn( WP_REST_Request $r ) => rest_ensure_response(
			sv_lesson_open( get_current_user_id(), (int) $r['lesson_id'] )
		),
		'permission_callback' => 'is_user_logged_in',
		'args'                => [ 'lesson_id' => [ 'required' => true, 'type' => 'integer' ] ],
	] );
	// 수강 완료 표시 → 진도율 반환 (유료 강의는 오늘 실제 오픈한 강의만)
	register_rest_route( 'sv/v1', '/progress', [
		'methods'             => 'POST',
		'callback'            => function ( WP_REST_Request $r ) {
			$uid       = get_current_user_id();
			$lesson_id = (int) $r['lesson_id'];
			$course_id = sv_lesson_course_id( $lesson_id );
			if ( ! sv_lesson_access( $lesson_id, $course_id ) ) {
				return new WP_Error( 'forbidden', '권한 없음', [ 'status' => 403 ] );
			}
			// 게이트를 거치지 않은 직접 완료 POST 차단 — 유료 강의는 오늘 시청 기록 필요
			$is_free = '1' === (string) get_post_meta( $lesson_id, 'sv_lesson_free', true );
			if ( ! $is_free && ! in_array( $lesson_id, sv_watch_today( $uid ), true ) ) {
				return new WP_Error( 'not_opened', '먼저 강의를 재생해 주세요.', [ 'status' => 403 ] );
			}
			$p = sv_with_lock( "progress_{$uid}_{$course_id}", function () use ( $uid, $lesson_id, $course_id ) {
				$key  = 'sv_progress_' . $course_id;
				$done = get_user_meta( $uid, $key, true );
				$done = is_array( $done ) ? $done : [];
				$done[ $lesson_id ] = time();
				update_user_meta( $uid, $key, $done );
				return sv_course_progress( $uid, $course_id );
			} );
			if ( null === $p ) {
				return new WP_Error( 'busy', '처리 중입니다. 잠시 후 다시 시도해 주세요.', [ 'status' => 409 ] );
			}
			return rest_ensure_response( [ 'ok' => true, 'pct' => $p['pct'], 'done' => array_keys( $p['done'] ) ] );
		},
		'permission_callback' => 'is_user_logged_in',
		'args'                => [ 'lesson_id' => [ 'required' => true, 'type' => 'integer' ] ],
	] );
} );

/* ==========================================================================
 * TASK-0404: 코스 상세 커리큘럼 아코디언 + 권한별 열람 제어
 * 구조: courses → topics(post_parent=course) → lesson(post_parent=topic)
 * 접근: sv_lesson_free=1(무료 맛보기) 또는 수강 등록 회원. 나머지는 잠금.
 * ========================================================================== */

function sv_lesson_access( int $lesson_id, int $course_id ): bool {
	// '1' 명시값만 무료 인정 — 'false' 등 임의 문자열 오인 방지
	if ( '1' === (string) get_post_meta( $lesson_id, 'sv_lesson_free', true ) ) {
		return true;
	}
	if ( ! is_user_logged_in() ) {
		return false;
	}
	if ( current_user_can( 'manage_options' ) ) {
		return true;
	}
	if ( function_exists( 'tutor_utils' ) ) {
		return (bool) tutor_utils()->is_enrolled( $course_id, get_current_user_id() );
	}
	return false;
}

function sv_lesson_row( WP_Post $lesson, int $course_id, int $num, array $done = [] ): string {
	$duration = get_post_meta( $lesson->ID, 'sv_duration', true );
	$access   = sv_lesson_access( $lesson->ID, $course_id );
	$free     = '1' === (string) get_post_meta( $lesson->ID, 'sv_lesson_free', true )
		&& get_post_meta( $lesson->ID, 'sv_video_url', true );   // 실제 영상 있는 공개 강의만
	$watched  = array_key_exists( $lesson->ID, $done );

	$meta = '<span class="sv-lesson__meta">'
		. ( $duration ? '<span class="sv-num">' . esc_html( $duration ) . '</span>' : '' )
		. ( $watched ? '<span class="sv-badge">✓ 완료</span>' : '' )
		. ( $free ? '<span class="sv-badge sv-badge--free">무료 맛보기</span>' : '' )
		. ( $access ? '' : '<span class="sv-badge">🔒 잠김</span><span class="sv-lesson__hint">구매 후 이용 가능</span>' )
		. '</span>';

	if ( $free ) {
		// 무료 맛보기: URL 직접 노출 OK (공개 영상)
		$video = get_post_meta( $lesson->ID, 'sv_video_url', true );
		$open  = '<button type="button" class="sv-lesson sv-lesson--play' . ( $watched ? ' sv-lesson--done' : '' ) . '" data-video="' . esc_url( $video ) . '" data-title="' . esc_attr( $lesson->post_title ) . '" data-lesson-id="' . $lesson->ID . '"' . sv_public_vimeo_source_attrs( $lesson->ID ) . '>';
		$end   = '</button>';
	} elseif ( $access ) {
		// 유료 강의: 영상 URL은 DOM에 두지 않고 서버 게이트(권한+일일 한도)로 발급
		$open = '<button type="button" class="sv-lesson sv-lesson--play sv-lesson--gated' . ( $watched ? ' sv-lesson--done' : '' ) . '" data-lesson-id="' . $lesson->ID . '" data-title="' . esc_attr( $lesson->post_title ) . '">';
		$end  = '</button>';
	} else {
		// 잠긴 강의 클릭 → 필요한 구매 조건 안내(비로그인: 로그인, 로그인: 구매 영역으로)
		$href = is_user_logged_in()
			? get_permalink( $course_id ) . '#tutor-course-sidebar'
			: wp_login_url( get_permalink( $course_id ) );
		$open = '<a class="sv-lesson sv-lesson--locked" href="' . esc_url( $href ) . '">';
		$end  = '</a>';
	}

	return '<li>' . $open
		. '<span class="sv-lesson__num sv-num">' . $num . '</span>'
		. '<span class="sv-lesson__title">' . esc_html( $lesson->post_title ) . '</span>'
		. $meta . $end . '</li>';
}

function sv_course_curriculum( int $course_id ): string {
	$topics = get_posts( [
		'post_type'   => 'topics',
		'post_parent' => $course_id,
		'post_status' => 'publish',
		'orderby'     => 'menu_order',
		'order'       => 'ASC',
		'numberposts' => -1,
	] );
	if ( ! $topics ) {
		return '';
	}

	// 로그인 회원: 진도율 표시 + 완료 표시를 위해 진행 상태 조회
	$done = [];
	if ( is_user_logged_in() ) {
		$p    = sv_course_progress( get_current_user_id(), $course_id );
		$done = $p['done'];
	}
	$out = '<section class="sv-curriculum" aria-label="커리큘럼">'
		. '<h2 class="sv-curriculum__title">커리큘럼</h2>';
	if ( is_user_logged_in() ) {
		$out .= '<div class="sv-progress" role="progressbar" aria-label="강의 진도율" aria-valuenow="' . (int) $p['pct'] . '" aria-valuemin="0" aria-valuemax="100">'
			. '<div class="sv-progress__bar" style="width:' . (int) $p['pct'] . '%"></div>'
			. '<span class="sv-progress__pct sv-num">' . (int) $p['pct'] . '%</span></div>';
	}
	$n   = 0;
	foreach ( $topics as $i => $topic ) {
		$lessons = get_posts( [
			'post_type'   => 'lesson',
			'post_parent' => $topic->ID,
			'post_status' => 'publish',
			'orderby'     => 'menu_order',
			'order'       => 'ASC',
			'numberposts' => -1,
		] );
		$rows = '';
		foreach ( $lessons as $lesson ) {
			$rows .= sv_lesson_row( $lesson, $course_id, ++$n, $done );
		}
		$out .= '<details class="sv-acc"' . ( 0 === $i ? ' open' : '' ) . '>'
			. '<summary class="sv-acc__head"><span>' . esc_html( $topic->post_title ) . '</span>'
			. '<span class="sv-acc__count sv-num">' . count( $lessons ) . '강</span></summary>'
			. '<ol class="sv-acc__body">' . $rows . '</ol></details>';
	}
	return $out . '</section>';
}

// 코스 상세 메인 컬럼 하단에 커리큘럼 부착 (Tutor 템플릿 훅)
add_action( 'tutor_course/single/after/inner-wrap', function () {
	if ( 'courses' === get_post_type() ) {
		echo sv_course_curriculum( get_the_ID() ); // phpcs:ignore — esc_* 처리된 내부 마크업
	}
} );

/* --- 검증·데모 헬퍼 (verify-course.sh에서 사용) --- */

function sv_find_demo_course(): int {
	$courses = get_posts( [
		'post_type'   => 'courses',
		'post_status' => 'publish',
		'meta_key'    => 'sv_paid',
		'meta_value'  => '1',
		'numberposts' => 1,
		'fields'      => 'ids',
	] );
	return $courses ? (int) $courses[0] : 0;
}

function sv_find_demo_lesson( bool $locked ): int {
	$course_id = sv_find_demo_course();
	if ( ! $course_id ) {
		return 0;
	}
	$topic_ids = get_posts( [
		'post_type'   => 'topics',
		'post_parent' => $course_id,
		'post_status' => 'publish',
		'numberposts' => -1,
		'fields'      => 'ids',
	] );
	if ( ! $topic_ids ) {
		return 0;
	}
	$meta = $locked
		? [ [ 'key' => 'sv_lesson_free', 'compare' => 'NOT EXISTS' ] ]
		: [ [ 'key' => 'sv_lesson_free', 'value' => '1' ] ];
	$lessons = get_posts( [
		'post_type'      => 'lesson',
		'post_parent__in' => array_map( 'intval', $topic_ids ),
		'post_status'    => 'publish',
		'meta_query'     => $meta,
		'numberposts'    => 1,
		'fields'         => 'ids',
	] );
	return $lessons ? (int) $lessons[0] : 0;
}

// 메인 대시보드 최상단 자동 주입 (body 직후, 헤더 위)
add_action( 'wp_body_open', function () {
	if ( is_front_page() ) {
		echo sv_render_ticker(); // phpcs:ignore — esc_* 처리된 내부 생성 마크업
	}
} );

// Fixed internal return destination; never trust a caller-supplied redirect URL.
function sv_pdf_account_return( string $redirect ): string {
	return isset( $_GET['sv_return'] ) && is_string( $_GET['sv_return'] ) && 'pdf' === $_GET['sv_return']
		? home_url( '/' ) . '#sv-benefits' : $redirect;
}
add_filter( 'woocommerce_login_redirect', 'sv_pdf_account_return' );
add_filter( 'woocommerce_registration_redirect', 'sv_pdf_account_return' );
