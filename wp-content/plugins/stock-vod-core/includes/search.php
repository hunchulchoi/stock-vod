<?php
/** Relevanssi stores/ranks catalog content; Nori analyzes Korean via OpenSearch. */
defined( 'ABSPATH' ) || exit;

function sv_nori_tokenize_text( string $text ): string {
	// English retains Relevanssi's tokenizer. Bound work on large editor content.
	if ( ! preg_match( '/[\x{AC00}-\x{D7A3}]/u', $text ) || strlen( $text ) > 32000 ) { return $text; }
	$url = (string) apply_filters( 'sv_nori_analyze_url', getenv( 'NORI_ANALYZE_URL' ) ?: '' );
	if ( ! $url || get_transient( 'sv_nori_unavailable' ) ) { return $text; }
	$key = hash( 'sha256', $url . '|mixed-pos-lowercase-v1|' . $text );
	$cached = wp_cache_get( $key, 'sv_nori_tokens' );
	if ( is_string( $cached ) ) { return $cached; }
	$response = wp_remote_post( $url, [
		'timeout' => 1.5, 'redirection' => 0, 'limit_response_size' => 524288,
		'headers' => [ 'Content-Type' => 'application/json' ],
		'body' => wp_json_encode( [
			'tokenizer' => [ 'type' => 'nori_tokenizer', 'decompound_mode' => 'mixed' ],
			'filter' => [ 'nori_part_of_speech', 'lowercase' ], 'text' => $text,
		] ),
	] );
	$words = [];
	if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( is_array( $data['tokens'] ?? null ) && count( $data['tokens'] ) <= 8192 ) {
			// POS filters may legitimately remove every word (for example a particle).
			if ( [] === $data['tokens'] ) { return $text; }
			foreach ( $data['tokens'] as $item ) {
				$word = $item['token'] ?? null;
				if ( ! is_string( $word ) || ! preg_match( '/^[\p{L}\p{N}_-]{1,100}$/u', $word ) ) { $words = []; break; }
				$words[] = $word;
			}
		}
	}
	if ( ! $words ) {
		// Store only availability, never query text or service credentials.
		set_transient( 'sv_nori_unavailable', 1, 60 );
		return $text;
	}
	$result = implode( ' ', $words );
	wp_cache_set( $key, $result, 'sv_nori_tokens', 300 );
	return $result;
}

// Both indexing and searching use Nori. Keep native index tokens as well so
// existing documents still match unanalysed queries during an analyzer outage.
function sv_relevanssi_nori_text( string $text ): string {
	$GLOBALS['sv_nori_original_text'] = $text;
	return sv_nori_tokenize_text( $text );
}
add_filter( 'relevanssi_remove_punctuation', 'sv_relevanssi_nori_text', 11 );
add_filter( 'relevanssi_indexing_tokens', function ( array $tokens, string $context ): array {
	$original = $GLOBALS['sv_nori_original_text'] ?? '';
	unset( $GLOBALS['sv_nori_original_text'] );
	if ( ! $original ) { return $tokens; }
	remove_filter( 'relevanssi_remove_punctuation', 'sv_relevanssi_nori_text', 11 );
	try {
		$native = relevanssi_tokenize( $original, 'content' === $context ? 'body' : true, (int) get_option( 'relevanssi_min_word_length', 2 ), 'indexing' );
	} finally { add_filter( 'relevanssi_remove_punctuation', 'sv_relevanssi_nori_text', 11 ); }
	// Array union avoids double-counting tokens shared by both analyzers.
	return $tokens + $native;
}, 20, 2 );

function sv_catalog_post_is_public( int $id ): bool {
	$post = get_post( $id );
	if ( ! $post || 'publish' !== $post->post_status || $post->post_password || ! in_array( $post->post_type, [ 'courses', 'product' ], true ) ) { return false; }
	if ( 'product' === $post->post_type && function_exists( 'wc_get_product' ) ) {
		$product = wc_get_product( $id );
		return $product && in_array( $product->get_catalog_visibility(), [ 'visible', 'search' ], true );
	}
	return true;
}
add_filter( 'relevanssi_valid_status', fn() => [ 'publish' ] );
add_filter( 'relevanssi_do_not_index', fn( $exclude, $id ) => $exclude || ! sv_catalog_post_is_public( (int) $id ), 20, 2 );
add_filter( 'relevanssi_post_ok', fn( $allowed, $id ) => $allowed && sv_catalog_post_is_public( (int) $id ), 20, 2 );

// Woo saves visibility terms after save_post. Sync once all product data is saved,
// including visibility-only edits that never trigger WordPress's save_post hook.
add_action( 'woocommerce_after_product_object_save', function ( $product ) {
	if ( ! $product instanceof WC_Product || ! function_exists( 'relevanssi_index_doc' ) ) { return; }
	$id = (int) $product->get_id();
	if ( ! $id ) { return; }
	relevanssi_remove_doc( $id );
	if ( sv_catalog_post_is_public( $id ) ) { relevanssi_index_doc( $id, false, '', true ); }
}, 20 );

function sv_restrict_catalog_search( WP_Query $query ): void {
	if ( is_admin() || ! $query->is_main_query() || ! $query->is_search() ) { return; }
	$types = array_values( array_intersect( (array) $query->get( 'post_type' ), [ 'courses', 'product' ] ) );
	$query->set( 'post_type', $types ?: [ 'courses', 'product' ] );
	$query->set( 'post_status', 'publish' );
	$query->set( 'has_password', false );
	$query->set( 'posts_per_page', 12 );
	$query->set( 'posts_per_archive_page', 12 );
	// Retain WooCommerce exclusions when Relevanssi is deactivated/unavailable.
	if ( taxonomy_exists( 'product_visibility' ) ) {
		$tax = $query->get( 'tax_query' );
		$visibility = [ 'taxonomy' => 'product_visibility', 'field' => 'slug', 'terms' => [ 'exclude-from-search' ], 'operator' => 'NOT IN' ];
		$query->set( 'tax_query', $tax ? [ 'relation' => 'AND', $tax, $visibility ] : [ $visibility ] );
	}
}
add_action( 'pre_get_posts', 'sv_restrict_catalog_search', 999 );
add_filter( 'relevanssi_modify_wp_query', function ( WP_Query $query ): WP_Query {
	// Astra adjusts search page size after pre_get_posts; keep our 4/2/1 grid
	// pages consistent at Relevanssi's final query boundary.
	if ( ! is_admin() && $query->is_main_query() && $query->is_search() ) { $query->set( 'posts_per_page', 12 ); }
	return $query;
}, 100 );

function sv_configure_catalog_search(): void {
 if ( ! function_exists( 'relevanssi_do_query' ) || '2' === get_option( 'sv_catalog_search_setup_version' ) ) { return; }
	foreach ( [
		'relevanssi_index_post_types' => [ 'courses', 'product' ],
		'relevanssi_min_word_length' => 2,
		'relevanssi_implicit_operator' => 'OR',
		'relevanssi_title_boost' => 5,
		'relevanssi_index_fields' => '', 'relevanssi_index_author' => '',
		'relevanssi_expand_shortcodes' => 'off', 'relevanssi_index_excerpt' => 'on',
		'relevanssi_index_comments' => 'none',
		'relevanssi_log_queries' => 'off', 'relevanssi_log_queries_with_ip' => 'off',
	] as $key => $value ) { update_option( $key, $value ); }
 update_option( 'sv_catalog_search_setup_version', '2' );
}
add_action( 'init', 'sv_configure_catalog_search', 30 );

/** Stateless, public catalog hints; no lesson text or account data is returned. */
function sv_catalog_search_suggestions( WP_REST_Request $request ): WP_REST_Response {
	$term = trim( sanitize_text_field( (string) $request->get_param( 'term' ) ) );
	if ( mb_strlen( $term ) < 2 || mb_strlen( $term ) > 60 ) { return new WP_REST_Response( [ 'items' => [] ] ); }
	$args = [ 's' => $term, 'post_type' => [ 'courses', 'product' ], 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => 6, 'ignore_sticky_posts' => true ];
	if ( taxonomy_exists( 'product_visibility' ) ) {
		$args['tax_query'] = [ [ 'taxonomy' => 'product_visibility', 'field' => 'slug', 'terms' => [ 'exclude-from-search' ], 'operator' => 'NOT IN' ] ];
	}
	$query = new WP_Query( $args );
	if ( function_exists( 'relevanssi_do_query' ) ) { relevanssi_do_query( $query ); }
	$items = [];
	foreach ( $query->posts as $post ) {
		if ( ! sv_catalog_post_is_public( (int) $post->ID ) ) { continue; }
		$items[] = [
			'id' => (int) $post->ID,
			'title' => html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, 'UTF-8' ),
			'type' => 'courses' === $post->post_type ? '강의' : '전자책',
			'url' => esc_url_raw( get_permalink( $post ) ),
		];
		if ( count( $items ) >= 6 ) { break; }
	}
	$response = new WP_REST_Response( [ 'items' => $items ] );
	// Visibility can change between keystrokes. Do not cache public hints in a CDN.
	$response->header( 'Cache-Control', 'no-store' );
	return $response;
}
add_action( 'rest_api_init', function () {
	register_rest_route( 'sv/v1', '/search-suggestions', [
		'methods' => WP_REST_Server::READABLE, 'callback' => 'sv_catalog_search_suggestions', 'permission_callback' => '__return_true',
		'args' => [ 'term' => [ 'type' => 'string', 'default' => '' ] ],
	] );
} );
