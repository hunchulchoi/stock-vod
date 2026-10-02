<?php
/** Digital-account navigation, revoked-session guidance and private user-directory protection. */
defined( 'ABSPATH' ) || exit;

/** Leave normal WordPress capabilities in charge of authenticated editor requests. */
add_filter( 'rest_pre_dispatch', function ( $result, $server, $request ) {
	if ( ! is_user_logged_in() && preg_match( '#^/wp/v2/users(?:/|$)#', $request->get_route() ) ) {
		return new WP_Error( 'sv_private_user_directory', '사용자 정보는 로그인 후 이용할 수 있습니다.', [ 'status' => 401 ] );
	}
	return $result;
}, 10, 3 );

/** Own-site oEmbed responses are public metadata and can be shared across login states. */
add_filter( 'oembed_response_data', function ( array $data ): array {
	unset( $data['author_name'], $data['author_url'] );
	return $data;
}, PHP_INT_MAX );

add_filter( 'wp_sitemaps_add_provider', function ( $provider, $name ) {
	return 'users' === $name ? false : $provider;
}, 10, 2 );

// WordPress author archives are account directories, not the curated instructor profiles.
add_filter( 'author_link', function ( $url ) { return home_url( '/courses/' ); } );
add_action( 'template_redirect', function () {
	if ( is_author() || ( isset( $_GET['author'] ) && ctype_digit( (string) $_GET['author'] ) ) ) {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
		remove_action( 'template_redirect', 'redirect_canonical' );
	}
}, 0 );

/** Consolidate the stock WooCommerce digital-download destination. */
add_filter( 'woocommerce_account_menu_items', function ( array $items ): array {
	unset( $items['downloads'], $items['edit-address'] );
	if ( ! isset( $items['ebook-library'] ) ) { $items['ebook-library'] = '전자책 보관함'; }
	return $items;
}, 100 );

function sv_account_endpoint_redirect( string $endpoint ): string {
	$destination = [ 'downloads' => 'ebook-library', 'edit-address' => 'edit-account' ][ $endpoint ] ?? '';
	return $destination ? wc_get_account_endpoint_url( $destination ) : '';
}

add_action( 'template_redirect', function () {
	if ( ! function_exists( 'is_account_page' ) || ! is_account_page() || ! WC()->query ) { return; }
	$url = sv_account_endpoint_redirect( (string) WC()->query->get_current_endpoint() );
	if ( $url ) { wp_safe_redirect( $url, 302 ); exit; }
}, 5 );

/** Snapshot hashed session verifiers before the installed Loggedin plugin removes them. */
add_filter( 'check_password', function ( $check, $password, $hash, $user_id ) {
	if ( $check && $user_id ) {
		$sessions = get_user_meta( (int) $user_id, 'session_tokens', true );
		$GLOBALS['sv_session_before_login'][ (int) $user_id ] = is_array( $sessions ) ? $sessions : [];
	}
	return $check;
}, 9, 4 );

function sv_session_revoked_key( string $verifier ): string {
	return 'sv_session_revoked_' . $verifier;
}

/** Only the sessions confirmed removed by Loggedin get the other-device reason. */
function sv_record_loggedin_revocation( int $user_id ): void {
	$before = $GLOBALS['sv_session_before_login'][ $user_id ] ?? [];
	$after = get_user_meta( $user_id, 'session_tokens', true );
	$after = is_array( $after ) ? $after : [];
	foreach ( array_diff_key( $before, $after ) as $verifier => $session ) {
		$ttl = min( 14 * DAY_IN_SECONDS, (int) ( $session['expiration'] ?? 0 ) - time() );
		if ( $ttl > 0 && preg_match( '/^[a-f0-9]{64}$/', (string) $verifier ) ) {
			set_transient( sv_session_revoked_key( $verifier ), 'other_device', $ttl );
		}
	}
	unset( $GLOBALS['sv_session_before_login'][ $user_id ] );
}
add_action( 'loggedin_destroy_oldest_session', 'sv_record_loggedin_revocation' );
add_action( 'loggedin_destroy_all_sessions', 'sv_record_loggedin_revocation' );

// Core calls this only after checking the cookie signature; never trust a client-supplied reason.
add_action( 'auth_cookie_bad_session_token', function ( array $elements ): void {
	if ( 'other_device' === get_transient( sv_session_revoked_key( hash( 'sha256', (string) ( $elements['token'] ?? '' ) ) ) ) ) {
		$GLOBALS['sv_session_notice_reason'] = 'other_device';
	}
} );

function sv_session_notice_html(): string {
	if ( 'other_device' !== ( $GLOBALS['sv_session_notice_reason'] ?? '' ) ) { return ''; }
	$login = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : wp_login_url();
	return '<aside class="sv-notice sv-session-notice" role="alert"><strong>접속이 종료되었습니다</strong>'
		. '<p>다른 기기에서 로그인되어 접속이 종료되었습니다. 계속 이용하려면 다시 로그인해 주세요.</p>'
		. '<a class="sv-btn sv-btn--primary" href="' . esc_url( $login ) . '">다시 로그인</a></aside>';
}

add_action( 'wp_body_open', function (): void {
	// Resolving the current user also validates the browser's cookie.
	if ( is_user_logged_in() ) { return; }
	$html = sv_session_notice_html();
	if ( $html ) { echo '<div class="sv-container">' . $html . '</div>'; }
} );

add_action( 'send_headers', function (): void {
	if ( ! is_user_logged_in() && ! empty( $GLOBALS['sv_session_notice_reason'] ) ) { nocache_headers(); }
} );

add_filter( 'login_message', function ( $message ) {
	return $message . sv_session_notice_html();
} );

add_filter( 'rest_authentication_errors', function ( $result ) {
	if ( null === $result && 'other_device' === ( $GLOBALS['sv_session_notice_reason'] ?? '' ) ) {
		return new WP_Error( 'sv_session_ended', '다른 기기에서 로그인되어 접속이 종료되었습니다. 다시 로그인해 주세요.', [ 'status' => 401 ] );
	}
	return $result;
}, 5 );
