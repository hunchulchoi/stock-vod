<?php
/** wp eval-file - < scripts/test-search.php; fixtures and options are restored. */
if ( ! function_exists( 'sv_nori_tokenize_text' ) ) {
	throw new RuntimeException( 'Nori tokenization bridge is missing' );
}
function sv_search_assert( $condition, string $message ): void {
	if ( ! $condition ) { throw new RuntimeException( $message ); }
	echo "PASS $message\n";
}
$ids = [];
$breaker = get_transient( 'sv_nori_unavailable' );
$endpoint = fn() => 'http://nori.test/_analyze';
$mode = 'success'; $calls = 0; $request = [];
$http = function ( $pre, $args, $url ) use ( &$mode, &$calls, &$request ) {
	if ( 'http://nori.test/_analyze' !== $url ) { return $pre; }
	++$calls; $request = json_decode( $args['body'], true );
	if ( 'error' === $mode ) { return new WP_Error( 'offline', 'Offline test' ); }
	if ( 'status' === $mode ) { return [ 'response' => [ 'code' => 503 ], 'body' => '{}' ]; }
	if ( 'malformed' === $mode ) { return [ 'response' => [ 'code' => 200 ], 'body' => 'not-json' ]; }
	$words = preg_split( '/\s+/u', str_replace( [ '회계자료를', '회계자료', '재무제표를' ], [ '회계 자료', '회계 자료', '재무제표 재무 제표' ], $request['text'] ) );
	$tokens = array_map( fn( $word ) => [ 'token' => $word ], array_filter( $words ) );
	if ( 'empty' === $mode ) { $tokens = []; }
	if ( 'invalid' === $mode ) { $tokens = [ [ 'token' => [ 'not-a-string' ] ] ]; }
	return [ 'response' => [ 'code' => 200 ], 'body' => wp_json_encode( [ 'tokens' => $tokens ] ) ];
};
add_filter( 'sv_nori_analyze_url', $endpoint );
add_filter( 'pre_http_request', $http, 10, 3 );
delete_transient( 'sv_nori_unavailable' );
try {
	sv_search_assert( '재무제표 재무 제표' === sv_nori_tokenize_text( '재무제표를' ), 'Korean particles and compounds are analyzed' );
	sv_search_assert( 'nori_tokenizer' === $request['tokenizer']['type'] && 'mixed' === $request['tokenizer']['decompound_mode'], 'Nori mixed decomposition retains compound terms' );
	sv_search_assert( in_array( 'nori_part_of_speech', $request['filter'], true ), 'Korean particles are removed by POS filtering' );
	$before = $calls;
	sv_nori_tokenize_text( '재무제표를' );
	sv_search_assert( $before === $calls, 'Duplicate analysis within a request is cached' );
	sv_search_assert( 'ETF basics' === sv_nori_tokenize_text( 'ETF basics' ) && $calls === $before, 'Non-Korean text keeps native tokenization without network calls' );
	foreach ( [ 'error', 'status', 'malformed', 'empty', 'invalid' ] as $failure ) {
		$mode = $failure; delete_transient( 'sv_nori_unavailable' );
		$text = '차트 장애 ' . $failure;
		sv_search_assert( $text === sv_nori_tokenize_text( $text ), "$failure analysis falls back to original text" );
		$before = $calls;
		if ( 'empty' === $failure ) {
			sv_search_assert( '새로운 주식 공부' === sv_nori_tokenize_text( '새로운 주식 공부' ) && $calls === $before + 1, 'A valid empty token list does not disable analysis for other searches' );
		} else {
			sv_search_assert( '새로운 주식 공부' === sv_nori_tokenize_text( '새로운 주식 공부' ) && $calls === $before, 'Circuit breaker prevents repeated unavailable-service calls' );
		}
	}
	$mode = 'success'; delete_transient( 'sv_nori_unavailable' );
	$long = str_repeat( '한글 ', 15000 );
	$before = $calls;
	sv_search_assert( $long === sv_nori_tokenize_text( $long ) && $calls === $before, 'Oversized documents keep native tokens and avoid unbounded analyze requests' );
	sv_search_assert( [ 'courses', 'product' ] === get_option( 'relevanssi_index_post_types' ), 'Only course and ebook post types are indexed' );
	sv_search_assert( 'off' === get_option( 'relevanssi_log_queries' ) && 'off' === get_option( 'relevanssi_log_queries_with_ip' ), 'Search query and IP logging are disabled' );
	sv_search_assert( 'off' === get_option( 'relevanssi_expand_shortcodes' ) && 'on' === get_option( 'relevanssi_index_excerpt' ), 'Public introductions are indexed without executing shortcodes' );
	$marker = 'SVSEARCH' . wp_generate_password( 8, false );
	foreach ( [ [ 'courses', 'publish', '' ], [ 'product', 'publish', '' ], [ 'courses', 'private', '' ], [ 'courses', 'draft', '' ], [ 'courses', 'publish', 'secret' ], [ 'lesson', 'publish', '' ] ] as $fixture ) {
		$id = wp_insert_post( [ 'post_type' => $fixture[0], 'post_status' => $fixture[1], 'post_password' => $fixture[2], 'post_title' => "$marker 회계자료", 'post_content' => '공개 소개' ], true );
		if ( is_wp_error( $id ) ) { throw new RuntimeException( $id->get_error_message() ); }
		$ids[] = $id; relevanssi_index_doc( $id, true );
	}
	$hidden = new WC_Product_Simple(); $hidden->set_name( "$marker 회계자료" ); $hidden->set_status( 'publish' ); $hidden->set_catalog_visibility( 'hidden' );
	$ids[] = $hidden->save(); relevanssi_index_doc( end( $ids ), true );
	$query = new WP_Query( [ 's' => '회계자료를', 'post_type' => [ 'courses', 'product' ], 'post_status' => 'publish', 'posts_per_page' => 100 ] );
	relevanssi_do_query( $query );
	$hits = array_values( array_intersect( $ids, wp_list_pluck( $query->posts, 'ID' ) ) ); sort( $hits );
	$expected = [ $ids[0], $ids[1] ]; sort( $expected );
	sv_search_assert( $hits === $expected, 'Real Relevanssi search finds inflected Korean terms and excludes private, draft, password, lessons, hidden products' );
	global $wpdb, $relevanssi_variables;
	$blocked = array_slice( $ids, 2 );
	$rows = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $relevanssi_variables['relevanssi_table'] . ' WHERE doc IN (' . implode( ',', array_map( 'intval', $blocked ) ) . ')' );
	sv_search_assert( 0 === $rows, 'Protected content is excluded from the index itself' );
	$mode = 'error'; delete_transient( 'sv_nori_unavailable' );
	$offline_query = new WP_Query( [ 's' => '회계자료', 'post_type' => [ 'courses', 'product' ], 'post_status' => 'publish', 'posts_per_page' => 100 ] );
	relevanssi_do_query( $offline_query );
	$offline_hits = array_values( array_intersect( $ids, wp_list_pluck( $offline_query->posts, 'ID' ) ) ); sort( $offline_hits );
	sv_search_assert( $offline_hits === $expected, 'Already-indexed compound terms remain searchable while Nori is offline' );
	$mode = 'success'; delete_transient( 'sv_nori_unavailable' );
	$dynamic = new WC_Product_Simple(); $dynamic->set_name( '회계자료 저장 동기화' ); $dynamic->set_status( 'publish' ); $dynamic->set_catalog_visibility( 'visible' );
	$ids[] = $dynamic->save();
	$indexed = fn() => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . $relevanssi_variables['relevanssi_table'] . ' WHERE doc = %d', $dynamic->get_id() ) );
	sv_search_assert( $indexed() > 0, 'WooCommerce product is automatically indexed after complete object save' );
	$dynamic->set_catalog_visibility( 'hidden' ); $dynamic->save();
	sv_search_assert( 0 === $indexed(), 'Visibility-only change to hidden removes existing index rows' );
	$dynamic->set_catalog_visibility( 'visible' ); $dynamic->save();
	sv_search_assert( $indexed() > 0, 'Visibility-only change back to visible restores the index' );
	global $wp_the_query;
	$original = $wp_the_query;
	try {
		$q = new WP_Query(); $q->is_search = true; $wp_the_query = $q;
		$q->set( 'post_type', 'lesson' ); $q->set( 'post_status', 'private' );
		sv_restrict_catalog_search( $q );
		sv_search_assert( [ 'courses', 'product' ] === $q->get( 'post_type' ) && 'publish' === $q->get( 'post_status' ) && false === $q->get( 'has_password' ), 'Public search overrides unsafe post types, statuses and password visibility' );
	} finally { $wp_the_query = $original; }
} finally {
 foreach ( $ids as $id ) {
  // Minimal course fixtures do not have Tutor's complete course-related tables.
  // Remove their index first, then use a neutral post type for generic cleanup.
  relevanssi_remove_doc( $id );
  if ( 'courses' === get_post_type( $id ) ) { wp_update_post( [ 'ID' => $id, 'post_type' => 'sv_search_fixture' ] ); }
  wp_delete_post( $id, true );
 }
	remove_filter( 'sv_nori_analyze_url', $endpoint ); remove_filter( 'pre_http_request', $http, 10 );
	delete_transient( 'sv_nori_unavailable' );
 if ( false !== $breaker ) { set_transient( 'sv_nori_unavailable', $breaker, 60 ); }
 if ( $ids ) {
  $remaining = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $wpdb->term_relationships . ' WHERE object_id IN (' . implode( ',', array_map( 'intval', $ids ) ) . ')' );
  sv_search_assert( 0 === $remaining, 'Fixture cleanup leaves no product taxonomy relationships' );
 }
}
