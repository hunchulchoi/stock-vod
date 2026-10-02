<?php
/** Local WP-CLI integration tests. Temporary users and posts are always removed. */
$module = WP_PLUGIN_DIR . '/stock-vod-core/includes/account-security.php';
if ( is_file( $module ) ) { require_once $module; }
$GLOBALS['sv_account_test_failures'] = 0;
function sv_account_check( bool $ok, string $label ): void {
	WP_CLI::line( ( $ok ? 'PASS ' : 'FAIL ' ) . $label );
	if ( ! $ok ) { ++$GLOBALS['sv_account_test_failures']; }
}
$fixture_users = []; $fixture_posts = [];
$password = wp_generate_password( 30, true );
try {
	foreach ( [ 'subscriber', 'editor' ] as $role ) {
		$id = wp_insert_user( [ 'user_login' => 'sv-account-test-' . wp_generate_password( 16, false ), 'user_pass' => $password, 'role' => $role, 'display_name' => '임시 검증 사용자' ] );
		if ( is_wp_error( $id ) ) { throw new RuntimeException( 'Could not create an isolated fixture.' ); }
		$fixture_users[] = (int) $id;
	}
	[ $student, $editor ] = $fixture_users;
	$fixture_posts[] = wp_insert_post( [ 'post_title' => '임시 API 권한 검증', 'post_content' => 'Fixture only', 'post_status' => 'publish', 'post_author' => $editor ] );
	wp_set_current_user( 0 );
	foreach ( [ '/wp/v2/users', '/wp/v2/users/' . $editor, '/wp/v2/users/me', '/wp/v2/users?search=sv-account' ] as $route ) {
		$request = new WP_REST_Request( 'GET', strtok( $route, '?' ) );
		if ( str_contains( $route, '?' ) ) { $request->set_param( 'search', 'sv-account' ); }
		$response = rest_do_request( $request );
		sv_account_check( 401 === $response->get_status(), 'Anonymous user directory request is refused: ' . strtok( $route, '?' ) );
	}
	wp_set_current_user( $editor );
	sv_account_check( 200 === rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/users/me' ) )->get_status(), 'Authenticated editor retains own-user API' );
	sv_account_check( 200 === rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/users' ) )->get_status(), 'Authenticated editor retains public-author API' );
	wp_set_current_user( 0 );
	$providers = wp_sitemaps_get_server()->registry->get_providers();
	sv_account_check( ! isset( $providers['users'] ) || false === apply_filters( 'wp_sitemaps_add_provider', $providers['users'], 'users' ), 'Sitemap omits the account directory' );
	sv_account_check( ! str_contains( get_author_posts_url( $editor ), get_userdata( $editor )->user_nicename ), 'Public author URLs do not disclose the private account slug' );
	$menu = apply_filters( 'woocommerce_account_menu_items', [ 'dashboard' => '대시보드', 'orders' => '주문', 'downloads' => '다운로드', 'edit-address' => '주소', 'edit-account' => '계정', 'customer-logout' => '로그아웃' ] );
	sv_account_check( ! isset( $menu['downloads'] ) && ! isset( $menu['edit-address'] ) && isset( $menu['ebook-library'] ), 'Digital account navigation has one ebook library and no address entry' );
	sv_account_check( isset( $menu['orders'], $menu['edit-account'], $menu['customer-logout'] ), 'Order, account and logout navigation remain available' );
	sv_account_check( function_exists( 'sv_account_endpoint_redirect' ) && wc_get_account_endpoint_url( 'ebook-library' ) === sv_account_endpoint_redirect( 'downloads' ), 'Old download URL redirects to the ebook library' );
	sv_account_check( function_exists( 'sv_account_endpoint_redirect' ) && wc_get_account_endpoint_url( 'edit-account' ) === sv_account_endpoint_redirect( 'edit-address' ), 'Old address URL redirects to account details' );
	$manager = WP_Session_Tokens::get_instance( $student );
	$old_token = $manager->create( time() + HOUR_IN_SECONDS );
	$old_cookie = wp_generate_auth_cookie( $student, time() + HOUR_IN_SECONDS, 'logged_in', $old_token );
	$user = get_userdata( $student );
	sv_account_check( wp_check_password( $password, $user->user_pass, $student ), 'Existing Loggedin password pipeline still accepts a valid password' );
	sv_account_check( ! $manager->verify( $old_token ), 'Loggedin actually invalidates the prior session at a new login' );
	unset( $GLOBALS['sv_session_notice_reason'] );
	sv_account_check( false === wp_validate_auth_cookie( $old_cookie, 'logged_in' ), 'A revoked cookie remains unauthenticated' );
	sv_account_check( 'other_device' === ( $GLOBALS['sv_session_notice_reason'] ?? '' ), 'The revoked browser receives the confirmed other-device reason' );
	$notice = function_exists( 'sv_session_notice_html' ) ? sv_session_notice_html() : '';
	sv_account_check( str_contains( $notice, '다른 기기에서 로그인되어 접속이 종료되었습니다.' ) && str_contains( $notice, '다시 로그인' ) && ! str_contains( $notice, $old_token ), 'Session notice explains the cause and next action without exposing tokens' );
	$rest_error = apply_filters( 'rest_authentication_errors', null );
	sv_account_check( is_wp_error( $rest_error ) && 'sv_session_ended' === $rest_error->get_error_code() && 401 === $rest_error->get_error_data()['status'], 'Revoked-session API responds with the same actionable Korean reason' );
	$existing = new WP_Error( 'original_auth_error', 'Original', [ 'status' => 403 ] );
	sv_account_check( $existing === apply_filters( 'rest_authentication_errors', $existing ), 'Existing authentication errors are preserved' );
	unset( $GLOBALS['sv_session_notice_reason'] );
	$fresh_token = $manager->create( time() + HOUR_IN_SECONDS );
	$fresh_cookie = wp_generate_auth_cookie( $student, time() + HOUR_IN_SECONDS, 'logged_in', $fresh_token );
	sv_account_check( $student === wp_validate_auth_cookie( $fresh_cookie, 'logged_in' ) && empty( $GLOBALS['sv_session_notice_reason'] ), 'The current browser remains logged in without a misleading session notice' );
	$fake_cookie = str_replace( '|', '|fake-', $old_cookie );
	wp_validate_auth_cookie( $fake_cookie, 'logged_in' );
	sv_account_check( empty( $GLOBALS['sv_session_notice_reason'] ), 'Invalid cookie signatures do not receive an account-specific reason' );
	$manager->destroy( $fresh_token );
	wp_validate_auth_cookie( $fresh_cookie, 'logged_in' );
	sv_account_check( empty( $GLOBALS['sv_session_notice_reason'] ), 'A manually revoked session is not falsely attributed to another device' );
	if ( function_exists( 'sv_session_revoked_key' ) ) { delete_transient( sv_session_revoked_key( hash( 'sha256', $old_token ) ) ); }
} finally {
	wp_set_current_user( 0 );
	unset( $GLOBALS['sv_session_notice_reason'], $GLOBALS['sv_session_before_login'] );
	foreach ( $fixture_posts as $id ) { wp_delete_post( $id, true ); }
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $fixture_users as $id ) { wp_delete_user( $id ); }
}
if ( $GLOBALS['sv_account_test_failures'] ) { WP_CLI::error( $GLOBALS['sv_account_test_failures'] . ' account/security assertions failed.' ); }
WP_CLI::success( 'Account navigation, session notices and directory privacy passed.' );
