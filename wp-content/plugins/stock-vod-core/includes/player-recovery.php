<?php
/** Korean recovery actions for verified, public Vimeo reference videos only. */
defined( 'ABSPATH' ) || exit;

add_action( 'wp_enqueue_scripts', function () {
	wp_enqueue_style( 'sv-player-recovery', get_stylesheet_directory_uri() . '/assets/player-recovery.css', [ 'stock-vod-ux' ], '0.2.19' );
	// Load recovery independently so a blocked SDK cannot prevent the timeout guidance.
	wp_enqueue_script( 'sv-vimeo-sdk', 'https://player.vimeo.com/api/player.js', [], null, [ 'in_footer' => true, 'strategy' => 'async' ] );
	wp_enqueue_script( 'sv-player-recovery', plugins_url( 'assets/player-recovery.js', dirname( __DIR__ ) . '/stock-vod-core.php' ), [], '0.2.19', true );
	$id = get_queried_object_id();
	if ( 'lesson' === get_post_type( $id ) ) { $id = sv_lesson_course_id( $id ); }
	$source = sv_public_vimeo_source_data( $id );
	$is_public = 'free' === get_post_meta( $id, '_tutor_course_price_type', true )
		&& 'yes' === get_post_meta( $id, '_tutor_is_public_course', true );
	$public_sources = [];
	foreach ( get_posts( [ 'post_type' => 'courses', 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids', 'meta_query' => [
		[ 'key' => '_tutor_course_price_type', 'value' => 'free' ],
		[ 'key' => '_tutor_is_public_course', 'value' => 'yes' ],
		[ 'key' => 'sv_public_vimeo_source', 'compare' => 'EXISTS' ],
	] ] ) as $course_id ) {
		$public_source = sv_public_vimeo_source_data( (int) $course_id );
		if ( $public_source ) { $public_sources[] = $public_source['url']; }
	}
	wp_localize_script( 'sv-player-recovery', 'svPlayerRecovery', [
		'sources' => array_values( array_unique( $public_sources ) ),
		'source' => $is_public && $source ? [ 'url' => $source['url'], 'author' => $source['author'] ] : null,
	] );
}, 30 );
