<?php
/** Reproduce an existing English install; restore every changed fixture afterwards. */
$options = [ 'WPLANG', 'users_can_register', 'woocommerce_enable_myaccount_registration',
	'woocommerce_registration_privacy_policy_text', 'woocommerce_checkout_privacy_policy_text',
	'woocommerce_registration_generate_username', 'woocommerce_registration_generate_password',
	'woocommerce_price_num_decimals', 'blogname', 'tutor_option', 'sv_ux_setup_version', 'sv_frontend_locale' ];
$saved = [];
foreach ( $options as $key ) { $saved[ $key ] = get_option( $key, null ); }
$saved_posts = [];
foreach ( [ 'shop', 'cart', 'checkout', 'my-account', 'dashboard', 'student-registration', 'instructor-registration' ] as $slug ) {
	$post = get_page_by_path( $slug );
	if ( $post ) { $saved_posts[ $post->ID ] = [ 'ID' => $post->ID, 'post_title' => $post->post_title, 'post_content' => $post->post_content ]; }
}
$front = get_post( (int) get_option( 'page_on_front' ) );
if ( $front ) { $saved_posts[ $front->ID ] = [ 'ID' => $front->ID, 'post_title' => $front->post_title, 'post_content' => $front->post_content ]; }
$term = get_term( (int) get_option( 'default_product_cat' ), 'product_cat' );
$saved_visuals = [];
foreach ( get_posts( [ 'post_type' => 'courses', 'post_status' => 'publish', 'numberposts' => -1, 'meta_key' => 'sv_video_url', 'meta_value' => 'https://www.youtube.com/embed/aqz-KE-bpKQ?autoplay=1' ] ) as $course ) {
	$saved_visuals[ $course->ID ] = get_post_meta( $course->ID, 'sv_demo_visual', false );
}
$page = get_page_by_path( 'instructor-registration' );
$checks = 0;
$member_id = 0;
$original_locale = $GLOBALS['locale'];
$check = function ( $ok, $label ) use ( &$checks ) {
	if ( ! $ok ) { throw new RuntimeException( $label ); }
	$checks++; echo "PASS {$label}\n";
};
try {
	delete_option( 'sv_ux_setup_version' );
	delete_option( 'sv_frontend_locale' );
	update_option( 'WPLANG', '' );
	update_option( 'users_can_register', 0 );
	switch_to_locale( 'en_US' );
	wp_update_post( [ 'ID' => $page->ID, 'post_title' => 'Instructor Registration' ] );
	$tutor = get_option( 'tutor_option', [] );
	$tutor['instructor_auto_approve'] = false;
	$tutor['sv_test_custom_setting'] = 'retain';
	update_option( 'tutor_option', $tutor );
	$check( function_exists( 'sv_maybe_configure_ux' ), 'Deployment runs a versioned UX setup without a manual CLI step' );
	sv_maybe_configure_ux();
	$check( 'ko_KR' === get_option( 'WPLANG' ), 'Existing English install becomes Korean' );
	$check( 'ko_KR' === determine_locale() && 'ko_KR' === get_locale(), 'First migration request renders in Korean without a test locale override' );
	$check( 1 === (int) get_option( 'users_can_register' ), 'Expert registration is enabled' );
	$check( '전문가 등록' === get_post( $page->ID )->post_title, 'Default expert page title is Korean' );
	$tutor = get_option( 'tutor_option' );
	$check( false === $tutor['instructor_auto_approve'] && 'retain' === $tutor['sv_test_custom_setting'], 'Approval and unrelated Tutor policies are preserved' );
	wp_set_current_user( 0 );
	$html = do_shortcode( '[tutor_instructor_registration_form]' );
	$check( str_contains( $html, 'name="tutor_action"' ) && str_contains( $html, '전문가로 등록하기' ), 'Guest can open the real Korean expert form' );
	$member_id = wp_insert_user( [ 'user_login' => 'sv_ux_test_' . wp_generate_password( 10, false ), 'user_pass' => wp_generate_password( 32 ), 'role' => 'subscriber' ] );
	$check( ! is_wp_error( $member_id ), 'Create isolated member fixture' );
	wp_set_current_user( $member_id );
	$html = do_shortcode( '[tutor_instructor_registration_form]' );
	$check( str_contains( $html, '전문가로 활동하고 싶으신가요?' ) && str_contains( $html, '신청하기' ), 'Existing member sees Korean application action' );
	update_user_meta( $member_id, '_is_tutor_instructor', time() );
	update_user_meta( $member_id, '_tutor_instructor_status', 'pending' );
	$html = do_shortcode( '[tutor_instructor_registration_form]' );
	$check( str_contains( $html, '전문가 신청이 접수되었습니다.' ) && ! str_contains( $html, 'Please hang tight' ), 'Pending expert sees Korean review status' );
	$check( ! tutor_utils()->is_instructor( $member_id, true ), 'Pending expert is not granted approved access' );
	wp_set_current_user( 0 );
	update_option( 'users_can_register', 0 );
	wp_update_post( [ 'ID' => $page->ID, 'post_title' => '맞춤 입점 안내' ] );
	sv_maybe_configure_ux();
	$check( 0 === (int) get_option( 'users_can_register' ) && '맞춤 입점 안내' === get_post( $page->ID )->post_title, 'Later operator settings survive subsequent requests' );
	$html = do_shortcode( '[tutor_instructor_registration_form]' );
	$check( str_contains( $html, '접근할 수 없는 화면입니다' ) && str_contains( $html, '홈으로' ), 'Disabled registration gives Korean guidance' );
	$check( ! preg_match( '/Ooh! Access Denied|system\s+administrator|alt="disabled"/', $html ), 'No English error or decorative disabled image label' );
	// Exercise the production case where the official Korean pack is not yet installed.
	remove_filter( 'locale', 'sv_ux_korean_locale' ); remove_filter( 'determine_locale', 'sv_ux_korean_locale' );
	delete_option( 'sv_frontend_locale' );
	restore_current_locale();
	switch_to_locale( 'en_US' );
	update_option( 'WPLANG', '' );
	$no_korean_pack = function ( $languages ) { return array_values( array_diff( $languages, [ 'ko_KR' ] ) ); };
	add_filter( 'get_available_languages', $no_korean_pack );
	// WP_Locale_Switcher caches available languages; locale switching can still fail.
	$locale_switcher = $GLOBALS['wp_locale_switcher'];
	$available = new ReflectionProperty( $locale_switcher, 'available_languages' );
	$original_available = $available->getValue( $locale_switcher );
	$available->setValue( $locale_switcher, [ 'en_US' ] );
	try {
		delete_option( 'sv_ux_setup_version' );
		sv_maybe_configure_ux();
		$check( 'ko_KR' === get_locale() && 'ko_KR' === determine_locale(), 'First response language is Korean even without translation packs' );
		$html = do_shortcode( '[tutor_instructor_registration_form]' );
		$check( str_contains( $html, '전문가로 등록하기' ), 'Pack-free deployment still renders the Korean expert form' );
		remove_filter( 'locale', 'sv_ux_korean_locale' ); remove_filter( 'determine_locale', 'sv_ux_korean_locale' );
		restore_current_locale();
		$GLOBALS['locale'] = 'en_US'; // Fresh request cache when WPLANG is still empty.
		sv_maybe_configure_ux();
		$check( 'ko_KR' === determine_locale(), 'Korean frontend survives later requests when WordPress rejects pack-free WPLANG writes' );
	} finally { $available->setValue( $locale_switcher, $original_available ); remove_filter( 'get_available_languages', $no_korean_pack ); }
} finally {
	if ( $member_id && ! is_wp_error( $member_id ) ) { require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( $member_id ); }
	foreach ( $saved as $key => $value ) { null === $value ? delete_option( $key ) : update_option( $key, $value ); }
	foreach ( $saved_posts as $post ) { wp_update_post( $post ); }
	if ( $term && ! is_wp_error( $term ) ) { wp_update_term( $term->term_id, 'product_cat', [ 'name' => $term->name ] ); }
	foreach ( $saved_visuals as $id => $values ) {
		delete_post_meta( $id, 'sv_demo_visual' );
		foreach ( $values as $value ) { add_post_meta( $id, 'sv_demo_visual', $value ); }
	}
	remove_filter( 'locale', 'sv_ux_korean_locale' ); remove_filter( 'determine_locale', 'sv_ux_korean_locale' );
	restore_current_locale();
	$GLOBALS['locale'] = $original_locale;
}
echo "{$checks} deployment and expert registration checks passed\n";
