<?php
/** Versioned setup also runs for image deployments that do not invoke bootstrap. */
defined( 'ABSPATH' ) || exit;

function sv_ux_korean_locale(): string { return 'ko_KR'; }

/** Public UI language is explicit even when WordPress cannot save WPLANG without packs. */
function sv_frontend_locale( string $locale ): string {
	return ! is_admin() && 'ko_KR' === get_option( 'sv_frontend_locale' ) ? 'ko_KR' : $locale;
}
add_filter( 'locale', 'sv_frontend_locale', 20 );
add_filter( 'determine_locale', 'sv_frontend_locale', 20 );

function sv_configure_ux(): void {
	update_option( 'WPLANG', 'ko_KR' );
	// WordPress cached the old locale before init; update this response as well.
	if ( ! is_admin() && 'ko_KR' !== determine_locale() && ! switch_to_locale( 'ko_KR' ) ) {
		// Packs may be absent on image deployments. Public language hooks still
		// give HTML and our Tutor fallback translations the correct locale.
		add_filter( 'locale', 'sv_ux_korean_locale' );
		add_filter( 'determine_locale', 'sv_ux_korean_locale' );
	}
	update_option( 'sv_frontend_locale', 'ko_KR' );
	update_option( 'woocommerce_enable_myaccount_registration', 'yes' );
	update_option( 'users_can_register', 1 );
	$privacy = [
		'woocommerce_registration_privacy_policy_text' => '회원가입에 필요한 개인정보는 계정 관리와 서비스 제공에 사용됩니다. 자세한 내용은 [privacy_policy]에서 확인해 주세요.',
		'woocommerce_checkout_privacy_policy_text' => '주문 처리에 필요한 개인정보는 결제와 서비스 제공에 사용됩니다. 자세한 내용은 [privacy_policy]에서 확인해 주세요.',
	];
	foreach ( $privacy as $option => $text ) {
		$current = (string) get_option( $option );
		if ( '' === $current || str_starts_with( $current, 'Your personal data will be used' ) ) { update_option( $option, $text ); }
	}
	update_option( 'woocommerce_registration_generate_username', 'yes' );
	update_option( 'woocommerce_registration_generate_password', 'no' );
	update_option( 'woocommerce_price_num_decimals', 0 );
	$term_id = (int) get_option( 'default_product_cat' );
	$term = $term_id ? get_term( $term_id, 'product_cat' ) : null;
	if ( $term && ! is_wp_error( $term ) && 'Uncategorized' === $term->name ) { wp_update_term( $term_id, 'product_cat', [ 'name' => '전자책' ] ); }
	if ( 'Stock VOD' === get_option( 'blogname' ) ) { update_option( 'blogname', '투자배움' ); }
	$titles = [ 'shop' => [ 'Shop', '전자책' ], 'cart' => [ 'Cart', '장바구니' ], 'checkout' => [ 'Checkout', '결제' ], 'my-account' => [ 'My account', '마이페이지' ], 'dashboard' => [ 'Dashboard', '내 강의실' ], 'student-registration' => [ 'Student Registration', '회원가입' ], 'instructor-registration' => [ 'Instructor Registration', '전문가 등록' ] ];
	foreach ( $titles as $slug => [ $default, $title ] ) {
		$page = get_page_by_path( $slug );
		if ( $page && $default === $page->post_title ) { wp_update_post( [ 'ID' => $page->ID, 'post_title' => $title ] ); }
	}
	$front = get_post( (int) get_option( 'page_on_front' ) );
	if ( $front && has_shortcode( $front->post_content, 'sv_free_courses' ) && ! has_shortcode( $front->post_content, 'sv_benefits' ) ) {
		wp_update_post( [ 'ID' => $front->ID, 'post_content' => $front->post_content . "\n\n[sv_benefits]" ] );
	}
	// Tutor's native currency must agree with WooCommerce's existing KRW configuration.
	$tutor = get_option( 'tutor_option', [] );
	if ( is_array( $tutor ) ) {
		$tutor['show_dashboard_site_header'] = true; $tutor['show_dashboard_site_footer'] = true;
		$tutor['show_learning_site_header'] = true; $tutor['show_learning_site_footer'] = true;
		$tutor['currency_code'] = 'KRW'; $tutor['currency_position'] = 'right'; $tutor['currency_number_of_decimals'] = 0;
		update_option( 'tutor_option', $tutor );
	}

	// Only the known seeded demonstration videos get editorial placeholders.
	$demo_visuals = [ '주식 초보자를 위한 차트 읽기 입문' => 'chart', '실전 매매: 추세선과 지지·저항' => 'strategy', '파생상품 리스크 관리 기초' => 'risk' ];
	foreach ( get_posts( [ 'post_type' => 'courses', 'post_status' => 'publish', 'numberposts' => -1, 'meta_key' => 'sv_video_url', 'meta_value' => 'https://www.youtube.com/embed/aqz-KE-bpKQ?autoplay=1' ] ) as $course ) {
		if ( isset( $demo_visuals[ $course->post_title ] ) ) { update_post_meta( $course->ID, 'sv_demo_visual', $demo_visuals[ $course->post_title ] ); }
	}
	update_option( 'sv_ux_setup_version', '0.2.2', false );
}

function sv_maybe_configure_ux(): void {
	if ( '0.2.2' !== get_option( 'sv_ux_setup_version' ) ) { sv_configure_ux(); }
}
// Taxonomies and shortcodes are registered; setup precedes frontend rendering/POST handlers.
add_action( 'init', 'sv_maybe_configure_ux', 20 );

/** Initial storefront launch; later operator maintenance choices remain authoritative. */
function sv_maybe_open_storefront(): void {
	if ( '1' === get_option( 'sv_storefront_setup_version' ) ) { return; }
	update_option( 'woocommerce_coming_soon', 'no' );
	update_option( 'sv_storefront_setup_version', '1', false );
}
add_action( 'init', 'sv_maybe_open_storefront', 21 );
