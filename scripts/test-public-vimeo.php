<?php
/** Run after copying scripts/assets and the seeder to /tmp/sv-public-vimeo. */
if ( ! function_exists( 'sv_public_vimeo_source_html' ) ) { WP_CLI::error( 'Public Vimeo attribution is not implemented.' ); }
define( 'SV_VIMEO_SEED_LIBRARY', true );
require '/tmp/sv-public-vimeo/seed-public-vimeo-courses.php';
$rows = json_decode( file_get_contents( '/tmp/sv-public-vimeo/assets/public-vimeo/catalog.json' ), true );
$scope = 'test-' . wp_generate_password( 10, false ); $created = []; $GLOBALS['sv_vimeo_test_failures'] = 0;
function sv_vimeo_check( $ok, $label ) { echo ( $ok ? 'PASS ' : 'FAIL ' ) . $label . "\n"; if ( ! $ok ) { ++$GLOBALS['sv_vimeo_test_failures']; } }
try {
	$first = sv_seed_public_vimeo_courses( array_slice( $rows, 0, 1 ), '/tmp/sv-public-vimeo/assets/public-vimeo', $scope );
	$course = $first[0]['course_id']; $lesson = $first[0]['lesson_id']; $topic = $first[0]['topic_id']; $cover = $first[0]['cover_id']; $created = [ $lesson, $topic, $cover, $course ];
	sv_vimeo_check( 'publish' === get_post_status( $course ) && 'courses' === get_post_type( $course ), 'Curated course is published in the real course catalog' );
	sv_vimeo_check( 'free' === get_post_meta( $course, '_tutor_course_price_type', true ) && 'yes' === get_post_meta( $course, '_tutor_is_public_course', true ), 'Public source videos remain free and publicly accessible' );
	sv_vimeo_check( 1 === count( sv_course_lesson_ids( $course ) ) && $course === sv_lesson_course_id( $lesson ), 'Course, chapter and lesson form a valid curriculum' );
	sv_vimeo_check( '1' === get_post_meta( $lesson, 'sv_lesson_free', true ) && sv_lesson_access( $lesson, $course ), 'Visitors can open the public reference lesson' );
	$expected = 'https://player.vimeo.com/video/' . $rows[0]['video_id'];
	sv_vimeo_check( $expected === get_post_meta( $course, 'sv_video_url', true ) && $expected === get_post_meta( $lesson, 'sv_video_url', true ), 'Home preview and lesson use the real Vimeo embed address' );
	$video = get_post_meta( $course, '_video', true );
	sv_vimeo_check( 'vimeo' === $video['source'] && $rows[0]['source_url'] === $video['source_vimeo'], 'Tutor native player is configured for Vimeo' );
	sv_vimeo_check( '16:23' === get_post_meta( $course, 'sv_duration', true ) && has_post_thumbnail( $course ) && is_file( get_attached_file( $cover ) ), 'Real runtime and an existing original cover are stored' );
	$credit = sv_public_vimeo_source_html( $course );
	sv_vimeo_check( str_contains( $credit, 'candlemaster' ) && str_contains( $credit, $rows[0]['source_url'] ) && str_contains( $credit, '공개 참고 영상' ), 'Source creator and original video are disclosed' );
	sv_vimeo_check( str_contains( sv_free_course_card( get_post( $course ) ), 'data-source-url="' . $rows[0]['source_url'] . '"' ), 'Home preview passes the original source to the player' );
	sv_vimeo_check( str_contains( sv_course_curriculum( $course ), 'data-source-author="candlemaster"' ), 'Curriculum preview retains original publisher attribution' );
	sv_vimeo_check( str_contains( sv_public_vimeo_source_html( $lesson ), 'candlemaster' ), 'Lesson attribution resolves the parent course source' );
	$owner_profile = tutor_utils()->profile_url( (int) get_post_field( 'post_author', $course ), true );
	global $post; $previous = $post; $post = get_post( $course ); setup_postdata( $post );
	foreach ( [ 'loop.meta', 'single.course.instructors' ] as $template ) {
		ob_start(); tutor_load_template( $template ); $html = ob_get_clean();
		sv_vimeo_check( str_contains( $html, 'candlemaster' ) && str_contains( $html, $rows[0]['source_url'] ) && ! str_contains( $html, esc_url( $owner_profile ) ), "Tutor $template attributes original publisher" );
	}
	$original_source = get_post_meta( $course, 'sv_public_vimeo_source', true );
	delete_post_meta( $course, 'sv_public_vimeo_source' );
	ob_start(); tutor_load_template( 'loop.meta' ); $regular = ob_get_clean();
	sv_vimeo_check( str_contains( $regular, esc_url( $owner_profile ) ) && ! str_contains( $regular, 'sv-video-source' ), 'Non-curated courses keep the original Tutor author template' );
	update_post_meta( $course, 'sv_public_vimeo_source', $original_source );
	$post = $previous; wp_reset_postdata();
	$source = get_post_meta( $course, 'sv_public_vimeo_source', true ); $source['author'] = '<img src=x onerror=alert(1)>'; update_post_meta( $course, 'sv_public_vimeo_source', $source );
	sv_vimeo_check( ! str_contains( sv_public_vimeo_source_html( $course ), '<img' ), 'Publisher text is escaped before output' );
	update_post_meta( $course, 'sv_public_vimeo_source', [ 'url' => 'https://example.invalid/private', 'author' => 'wrong' ] );
	sv_vimeo_check( '' === sv_public_vimeo_source_html( $course ), 'Invalid non-Vimeo source metadata is not rendered' );
	update_post_meta( $course, 'sv_public_vimeo_source', $source );
	wp_update_post( [ 'ID' => $course, 'post_title' => '관리자 수정 유지', 'post_status' => 'draft' ] );
	$second = sv_seed_public_vimeo_courses( array_slice( $rows, 0, 1 ), '/tmp/sv-public-vimeo/assets/public-vimeo', $scope );
	sv_vimeo_check( $course === $second[0]['course_id'] && $cover === $second[0]['cover_id'] && $lesson === $second[0]['lesson_id'], 'A rerun creates no duplicate course, lesson or cover' );
	sv_vimeo_check( 'draft' === get_post_status( $course ) && '관리자 수정 유지' === get_the_title( $course ), 'A rerun preserves administrator edits and publication choice' );
	try { sv_seed_public_vimeo_courses( $rows, '/missing-covers', $scope . '-missing' ); sv_vimeo_check( false, 'Missing assets refuse import' ); }
	catch ( InvalidArgumentException $e ) { sv_vimeo_check( true, 'Missing assets refuse import before writing data' ); }
} finally {
	foreach ( $created as $id ) {
		if ( 'attachment' === get_post_type( $id ) ) { wp_delete_attachment( $id, true ); continue; }
		if ( function_exists( 'relevanssi_remove_doc' ) ) { relevanssi_remove_doc( $id ); }
		if ( 'courses' === get_post_type( $id ) ) { wp_update_post( [ 'ID' => $id, 'post_type' => 'post' ] ); }
		wp_delete_post( $id, true );
	}
}
if ( $GLOBALS['sv_vimeo_test_failures'] ) { WP_CLI::error( $GLOBALS['sv_vimeo_test_failures'] . ' public Vimeo assertions failed' ); }
WP_CLI::success( 'Public Vimeo course import and attribution passed' );
