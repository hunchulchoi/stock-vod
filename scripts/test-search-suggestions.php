<?php
/** Public autocomplete contract and catalog privacy integration tests. */
$ids = []; $user = get_current_user_id(); $failures = 0;
function sv_suggest_check( $ok, $label ) { global $failures; echo ( $ok ? 'PASS ' : 'FAIL ' ) . $label . "\n"; if ( ! $ok ) { ++$failures; } }
function sv_suggest_request( $term ) {
	$r = new WP_REST_Request( 'GET', '/sv/v1/search-suggestions' ); $r->set_param( 'term', $term );
	return rest_do_request( $r );
}
try {
	wp_set_current_user( 0 );
	$r = sv_suggest_request( '차트' );
	sv_suggest_check( 200 === $r->get_status(), 'Anonymous users can request suggestions' );
	if ( 200 !== $r->get_status() ) { throw new RuntimeException( 'Autocomplete route is unavailable' ); }
	foreach ( [ '', '한', str_repeat( '한', 61 ) ] as $term ) {
		$r = sv_suggest_request( $term ); sv_suggest_check( [] === $r->get_data()['items'], 'Blank, short, and oversized queries do not search' );
	}
	$marker = 'SVAUTO' . wp_generate_password( 8, false );
	foreach ( [ [ 'courses', 'publish', '' ], [ 'product', 'publish', '' ], [ 'courses', 'private', '' ], [ 'courses', 'draft', '' ], [ 'courses', 'publish', 'secret' ], [ 'lesson', 'publish', '' ] ] as $fixture ) {
		$id = wp_insert_post( [ 'post_type' => $fixture[0], 'post_status' => $fixture[1], 'post_password' => $fixture[2], 'post_title' => "$marker 차트", 'post_content' => 'CONFIDENTIAL BODY MUST NOT LEAK' ] );
		$ids[] = $id; relevanssi_index_doc( $id, true );
	}
	$hidden = new WC_Product_Simple(); $hidden->set_name( "$marker 차트" ); $hidden->set_status( 'publish' ); $hidden->set_catalog_visibility( 'hidden' ); $ids[] = $hidden->save();
	$items = sv_suggest_request( $marker )->get_data()['items'];
	$hits = array_column( $items, 'id' ); sort( $hits ); $expected = array_slice( $ids, 0, 2 ); sort( $expected );
	sv_suggest_check( $hits === $expected, 'Only public courses and searchable ebooks are suggested' );
	sv_suggest_check( [ '강의', '전자책' ] === array_values( array_unique( array_column( $items, 'type' ) ) ) || [ '전자책', '강의' ] === array_values( array_unique( array_column( $items, 'type' ) ) ), 'Both catalog types have Korean labels' );
	foreach ( $items as $item ) {
		$keys = array_keys( $item ); sort( $keys );
		sv_suggest_check( [ 'id', 'title', 'type', 'url' ] === $keys && get_permalink( $item['id'] ) === $item['url'], 'Response exposes only public title, type, id, and real detail link' );
	}
	for ( $i = 0; $i < 8; ++$i ) { $id = wp_insert_post( [ 'post_type' => 'product', 'post_status' => 'publish', 'post_title' => "$marker $i" ] ); $ids[] = $id; relevanssi_index_doc( $id, true ); }
	sv_suggest_check( 6 === count( sv_suggest_request( $marker )->get_data()['items'] ), 'Suggestions are capped at six' );
	$hidden->set_catalog_visibility( 'visible' ); $hidden->save();
	$hidden->set_catalog_visibility( 'hidden' ); $hidden->save();
	sv_suggest_check( ! in_array( $hidden->get_id(), array_column( sv_suggest_request( $marker )->get_data()['items'], 'id' ), true ), 'Visibility changes take effect without stale public suggestions' );
	sv_suggest_check( 'off' === get_option( 'relevanssi_log_queries' ), 'Autocomplete does not enable query logging' );
} catch ( Throwable $e ) { echo $e->getMessage() . "\n"; ++$failures; }
finally {
	foreach ( $ids as $id ) { relevanssi_remove_doc( $id ); if ( 'courses' === get_post_type( $id ) ) { wp_update_post( [ 'ID' => $id, 'post_type' => 'post' ] ); } wp_delete_post( $id, true ); }
	wp_set_current_user( $user );
}
if ( $failures ) { WP_CLI::error( "$failures autocomplete assertions failed" ); }
WP_CLI::success( 'Public autocomplete contract passed' );
