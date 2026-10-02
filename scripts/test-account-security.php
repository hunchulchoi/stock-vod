<?php
/** Local WP-CLI integration tests. Temporary users and posts are always removed. */
$module = WP_PLUGIN_DIR . '/stock-vod-core/includes/account-security.php';
if ( is_file( $module ) ) { require_once $module; }
$GLOBALS['sv_account_test_failures'] = 0;
function sv_account_check( bool $ok, string $label ): void {
	WP_CLI::line( ( $ok ? 'PASS ' : 'FAIL ' ) . $label );
	if ( ! $ok ) { ++$GLOBALS['sv_account_test_failures']; }
}
$fixture_users = []; $fixture_posts = []; $fixture_attachments = [];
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
	$embedded_post = $fixture_posts[0];
	$upload = wp_upload_bits( 'sv-oembed-test-' . wp_generate_password( 12, false ) . '.png', null, file_get_contents( get_stylesheet_directory() . '/assets/favicon.png' ) );
	if ( $upload['error'] ) { throw new RuntimeException( 'Could not create an isolated thumbnail fixture.' ); }
	$attachment = wp_insert_attachment( [ 'post_mime_type' => 'image/png', 'post_title' => '임시 임베드 검증 이미지', 'post_status' => 'inherit' ], $upload['file'], $embedded_post );
	$fixture_attachments[] = $attachment;
	$dimensions = getimagesize( $upload['file'] );
	wp_update_attachment_metadata( $attachment, [ 'width' => $dimensions[0], 'height' => $dimensions[1], 'file' => _wp_relative_upload_path( $upload['file'] ) ] );
	set_post_thumbnail( $embedded_post, $attachment );
	$expected_title = get_the_title( $embedded_post );
	$embed_url = get_permalink( $embedded_post );
	$embed_direct = get_oembed_response_data( $embedded_post, 480 );
	sv_account_check( is_array( $embed_direct ) && ! array_key_exists( 'author_name', $embed_direct ) && ! array_key_exists( 'author_url', $embed_direct ), 'WordPress native oEmbed response omits account-identifying fields' );
	sv_account_check( $expected_title === ( $embed_direct['title'] ?? '' ) && ! empty( $embed_direct['html'] ) && ! empty( $embed_direct['thumbnail_url'] ) && 480 === ( $embed_direct['width'] ?? 0 ), 'Native oEmbed keeps title, HTML, thumbnail and requested dimensions' );
	$embed_local_url = get_oembed_response_data_for_url( $embed_url, [ 'width' => 480 ] );
	sv_account_check( is_object( $embed_local_url ) && ! property_exists( $embed_local_url, 'author_name' ) && ! property_exists( $embed_local_url, 'author_url' ), 'Local URL oEmbed resolution uses the same privacy protection' );
	$embed_request = new WP_REST_Request( 'GET', '/oembed/1.0/embed' );
	$embed_request->set_param( 'url', $embed_url );
	$embed_request->set_param( 'maxwidth', 480 );
	$embed_rest = rest_do_request( $embed_request );
	$embed_rest_data = $embed_rest->get_data();
	sv_account_check( 200 === $embed_rest->get_status() && ! array_key_exists( 'author_name', $embed_rest_data ) && ! array_key_exists( 'author_url', $embed_rest_data ), 'Public REST oEmbed preserves success without account-identifying fields' );
	$embed_http = wp_remote_get( add_query_arg( [ 'url' => $embed_url, 'maxwidth' => 480 ], 'http://nginx/wp-json/oembed/1.0/embed' ) );
	if ( is_wp_error( $embed_http ) ) { throw new RuntimeException( 'Local HTTP oEmbed verification could not connect.' ); }
	$embed_http_data = json_decode( wp_remote_retrieve_body( $embed_http ), true );
	sv_account_check( 200 === wp_remote_retrieve_response_code( $embed_http ) && is_array( $embed_http_data ) && ! array_key_exists( 'author_name', $embed_http_data ) && ! array_key_exists( 'author_url', $embed_http_data ), 'Actual anonymous HTTP JSON oEmbed hides account identity' );
	sv_account_check( $expected_title === ( $embed_http_data['title'] ?? '' ) && ! empty( $embed_http_data['html'] ) && ! empty( $embed_http_data['thumbnail_url'] ), 'Actual anonymous HTTP JSON oEmbed still embeds the article and its image' );
	$embed_xml = wp_remote_get( add_query_arg( [ 'rest_route' => '/oembed/1.0/embed', 'url' => $embed_url, 'format' => 'xml' ], 'http://nginx/' ) );
	$embed_xml_body = is_wp_error( $embed_xml ) ? '' : wp_remote_retrieve_body( $embed_xml );
	sv_account_check( ! is_wp_error( $embed_xml ) && 200 === wp_remote_retrieve_response_code( $embed_xml ) && str_contains( $embed_xml_body, '<oembed>' ) && ! str_contains( $embed_xml_body, '<author_name>' ) && ! str_contains( $embed_xml_body, '<author_url>' ), 'Actual query-route XML oEmbed hides identity while remaining valid' );
	foreach ( [ '/wp/v2/users', '/wp/v2/users/' . $editor, '/wp/v2/users/me', '/wp/v2/users?search=sv-account' ] as $route ) {
		$request = new WP_REST_Request( 'GET', strtok( $route, '?' ) );
		if ( str_contains( $route, '?' ) ) { $request->set_param( 'search', 'sv-account' ); }
		$response = rest_do_request( $request );
		sv_account_check( 401 === $response->get_status(), 'Anonymous user directory request is refused: ' . strtok( $route, '?' ) );
	}
	wp_set_current_user( $editor );
	sv_account_check( 200 === rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/users/me' ) )->get_status(), 'Authenticated editor retains own-user API' );
	sv_account_check( 200 === rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/users' ) )->get_status(), 'Authenticated editor retains public-author API' );
	$editor_self = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/users/me' ) )->get_data();
	sv_account_check( $editor === ( $editor_self['id'] ?? 0 ) && get_userdata( $editor )->display_name === ( $editor_self['name'] ?? '' ), 'Authenticated editor identity remains intact in the protected user API' );
	$editor_embed = rest_do_request( $embed_request )->get_data();
	sv_account_check( ! array_key_exists( 'author_name', $editor_embed ) && ! array_key_exists( 'author_url', $editor_embed ) && $expected_title === ( $editor_embed['title'] ?? '' ), 'Public oEmbed stays identity-free even when generated for an editor' );
	wp_update_post( [ 'ID' => $embedded_post, 'post_status' => 'draft' ] );
	sv_account_check( false === get_oembed_response_data( $embedded_post, 480 ) && 404 === rest_do_request( $embed_request )->get_status(), 'Unpublished content remains unavailable to public oEmbed, including for editors' );
	wp_update_post( [ 'ID' => $embedded_post, 'post_status' => 'publish' ] );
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
	foreach ( $fixture_attachments as $id ) { wp_delete_attachment( $id, true ); }
	foreach ( $fixture_posts as $id ) { wp_delete_post( $id, true ); }
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $fixture_users as $id ) { wp_delete_user( $id ); }
}
if ( $GLOBALS['sv_account_test_failures'] ) { WP_CLI::error( $GLOBALS['sv_account_test_failures'] . ' account/security assertions failed.' ); }
WP_CLI::success( 'Account navigation, session notices and directory privacy passed.' );
