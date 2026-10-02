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
	$items  = implode( '', array_map( 'sv_render_tick_item', sv_fetch_quotes() ) );
	$failed = '' === $items ? ' sv-ticker--failed' : '';
	return '<div class="sv-ticker' . $failed . '" role="region" aria-label="증시 전광판 (지연 시세)">'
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

function sv_render_market_section(): string {
	$chart = sv_tv_widget( 'embed-widget-advanced-chart.js', [
		'symbol'            => 'KRX:KOSPI',
		'interval'          => 'D',
		'theme'             => 'dark',
		'style'             => '1',          // 캔들 차트
		'locale'            => 'kr',
		'hide_side_toolbar' => false,
		'allow_symbol_change' => true,
		// 한국식 양/음봉 색상 (미지원 시 위젯 기본값 적용)
		'upColor'           => '#F04452',
		'downColor'         => '#3182F6',
		'borderUpColor'     => '#F04452',
		'borderDownColor'   => '#3182F6',
		'wickUpColor'       => '#F04452',
		'wickDownColor'     => '#3182F6',
	], '차트를 불러오지 못했습니다.' );

	$news = sv_tv_widget( 'embed-widget-timeline.js', [
		'feedMode'      => 'market',
		'market'        => 'stock',
		'isTransparent' => true,
		'displayMode'   => 'regular',
		'colorTheme'    => 'dark',
		'locale'        => 'kr',
	], '금융 속보를 불러오지 못했습니다.' );

	return '<section class="sv-market" aria-label="시장 차트와 금융 속보">'
		. '<div class="sv-market__chart">' . $chart . '</div>'
		. '<div class="sv-market__news">' . $news . '</div>'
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
		'0.1.0',
		true
	);
} );

function sv_free_course_card( WP_Post $post ): string {
	$video    = get_post_meta( $post->ID, 'sv_video_url', true );
	$level    = get_post_meta( $post->ID, 'sv_level', true ) ?: '초급';
	$duration = get_post_meta( $post->ID, 'sv_duration', true );
	$thumb    = get_the_post_thumbnail_url( $post->ID, 'medium' );
	$thumb_html = $thumb
		? '<img class="sv-card__thumb" src="' . esc_url( $thumb ) . '" alt="" loading="lazy">'
		: '<div class="sv-card__thumb sv-card__thumb--empty" aria-hidden="true"></div>';

	return '<button type="button" class="sv-card sv-card--course"'
		. ' data-video="' . esc_url( $video ) . '"'
		. ' data-title="' . esc_attr( $post->post_title ) . '">'
		. $thumb_html
		. '<span class="sv-card__badges"><span class="sv-badge sv-badge--free">무료</span>'
		. '<span class="sv-badge">' . esc_html( $level ) . '</span></span>'
		. '<span class="sv-card__title">' . esc_html( $post->post_title ) . '</span>'
		. ( $duration ? '<span class="sv-card__meta sv-num">' . esc_html( $duration ) . '</span>' : '' )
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
	if ( '' === $cards ) {
		return '<section class="sv-courses"><p class="sv-card__meta">공개된 무료 특강이 없습니다.</p></section>';
	}

	return '<section class="sv-courses" id="sv-courses" aria-label="무료 특강">'
		. '<div class="sv-card-grid sv-card-grid--carousel">' . $cards . '</div>'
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
		. '<p class="sv-lightbox__title"></p>'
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
	return '<a class="sv-btn sv-btn--primary" href="' . esc_url( home_url( '/my-account/' ) ) . '">가입하고 무료 PDF 받기</a>'
		. '<p class="sv-hero__note">가입 후 이 페이지에서 바로 다운로드할 수 있습니다.</p>';
}

function sv_render_hero(): string {
	return '<section class="sv-hero">'
		. '<p class="sv-hero__eyebrow">유튜브 무료 특강 시리즈</p>'
		. '<h1 class="sv-hero__title">유튜브에서 본 전략,<br>지금 무료로 이어서 배우세요</h1>'
		. '<p class="sv-hero__desc">차트 읽기부터 실전 매매까지 — 입문자용 무료 강의와 핵심 정리 PDF를 제공합니다.</p>'
		. '<div class="sv-hero__actions">'
		. sv_pdf_cta()
		. '<a class="sv-btn sv-btn--secondary" href="#sv-courses">무료 강의 보기</a>'
		. '</div></section>';
}

add_shortcode( 'sv_hero', 'sv_render_hero' );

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

function sv_lesson_row( WP_Post $lesson, int $course_id, int $num ): string {
	$duration = get_post_meta( $lesson->ID, 'sv_duration', true );
	$video    = sv_lesson_access( $lesson->ID, $course_id )
		? get_post_meta( $lesson->ID, 'sv_video_url', true ) : '';
	// 무료 맛보기 배지는 실제 재생 가능한 공개 강의에만 (DESIGN.md §6.2)
	$free   = '1' === (string) get_post_meta( $lesson->ID, 'sv_lesson_free', true ) && $video;
	$access = sv_lesson_access( $lesson->ID, $course_id );

	$meta = '<span class="sv-lesson__meta">'
		. ( $duration ? '<span class="sv-num">' . esc_html( $duration ) . '</span>' : '' )
		. ( $free ? '<span class="sv-badge sv-badge--free">무료 맛보기</span>' : '' )
		. ( $access ? '' : '<span class="sv-badge">🔒 잠김</span><span class="sv-lesson__hint">구매 후 이용 가능</span>' )
		. '</span>';

	if ( $video ) {
		$open = '<button type="button" class="sv-lesson sv-lesson--play" data-video="' . esc_url( $video ) . '" data-title="' . esc_attr( $lesson->post_title ) . '">';
		$end  = '</button>';
	} elseif ( ! $access ) {
		// 잠긴 강의 클릭 → 필요한 구매 조건 안내(비로그인: 로그인, 로그인: 구매 영역으로)
		$href = is_user_logged_in()
			? get_permalink( $course_id ) . '#tutor-course-sidebar'
			: wp_login_url( get_permalink( $course_id ) );
		$open = '<a class="sv-lesson sv-lesson--locked" href="' . esc_url( $href ) . '">';
		$end  = '</a>';
	} else {
		$open = '<div class="sv-lesson">';
		$end  = '</div>';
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

	$out = '<section class="sv-curriculum" aria-label="커리큘럼"><h2 class="sv-curriculum__title">커리큘럼</h2>';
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
			$rows .= sv_lesson_row( $lesson, $course_id, ++$n );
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
