<?php
/** WP-CLI only. No account, enrollment, order, or rating is fabricated. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { throw new RuntimeException( 'WP-CLI required' ); }

function sv_seed_public_vimeo_courses( array $rows, string $assets, string $scope = 'public-vimeo-v1' ): array {
	// Validate all inputs/assets before touching existing content.
	foreach ( $rows as $row ) {
		if ( ! preg_match( '/^[0-9]+$/', (string) ( $row['video_id'] ?? '' ) )
			|| ( $row['source_url'] ?? '' ) !== 'https://vimeo.com/' . $row['video_id']
			|| ! is_string( $row['author'] ?? null ) || ! $row['author']
			|| empty( $row['title'] ) || empty( $row['description'] ) || empty( $row['duration'] )
			|| ! is_file( $assets . '/vimeo-' . $row['video_id'] . '.png' ) ) {
			throw new InvalidArgumentException( 'Verified source metadata and original cover files are required.' );
		}
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$editors = get_users( [ 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ] );
	$editor = (int) ( $editors[0] ?? get_current_user_id() );
	$results = [];
	foreach ( $rows as $row ) {
		$key = $scope . ':' . $row['video_id'];
		$existing = get_posts( [ 'post_type' => 'courses', 'post_status' => [ 'publish', 'draft', 'pending', 'private', 'future', 'trash' ], 'numberposts' => 1, 'meta_key' => 'sv_public_vimeo_seed', 'meta_value' => $key, 'fields' => 'ids' ] );
		if ( $existing ) {
			$course = (int) $existing[0];
			$lessons = sv_course_lesson_ids( $course ); $lesson = $lessons[0] ?? 0;
			$results[] = [ 'course_id' => $course, 'topic_id' => $lesson ? wp_get_post_parent_id( $lesson ) : 0, 'lesson_id' => $lesson, 'cover_id' => get_post_thumbnail_id( $course ), 'created' => false ];
			continue; // Preserve later editor choices, including drafts and title edits.
		}
		$created = [];
		try {
			$content = '<p>' . esc_html( $row['description'] ) . '</p><h2>공개 영상 안내</h2><p>Vimeo에서 공개된 한국어 참고 영상을 무료로 연결한 강의입니다. 원본 제작자는 ' . esc_html( $row['author'] ) . '이며, 사이트 자체 제작 강의가 아닙니다.</p>';
			$content .= '<p><a href="' . esc_url( $row['source_url'] ) . '" target="_blank" rel="noopener noreferrer">Vimeo 원본 영상 보기</a></p>';
			if ( ! empty( $row['preparation'] ) ) { $content .= '<h2>시청 전 참고</h2><p>' . esc_html( $row['preparation'] ) . '</p>'; }
			$course = wp_insert_post( [ 'post_type' => 'courses', 'post_status' => 'draft', 'post_author' => $editor, 'post_name' => 'public-vimeo-' . $row['video_id'], 'post_title' => $row['title'], 'post_excerpt' => $row['description'] . ' 원본 제작: ' . $row['author'] . '.', 'post_content' => $content, 'comment_status' => 'closed' ], true );
			if ( is_wp_error( $course ) ) { throw new RuntimeException( $course->get_error_message() ); } $created[] = $course;
			$topic = wp_insert_post( [ 'post_type' => 'topics', 'post_status' => 'publish', 'post_parent' => $course, 'post_author' => $editor, 'post_title' => '공개 영상 학습', 'menu_order' => 1 ], true );
			if ( is_wp_error( $topic ) ) { throw new RuntimeException( $topic->get_error_message() ); } $created[] = $topic;
			$lesson = wp_insert_post( [ 'post_type' => 'lesson', 'post_status' => 'publish', 'post_parent' => $topic, 'post_author' => $editor, 'post_title' => $row['lesson_title'], 'post_content' => $content, 'menu_order' => 1, 'comment_status' => 'closed' ], true );
			if ( is_wp_error( $lesson ) ) { throw new RuntimeException( $lesson->get_error_message() ); } $created[] = $lesson;
			$seconds = (int) $row['duration'];
			$runtime = [ 'hours' => (string) intdiv( $seconds, 3600 ), 'minutes' => (string) intdiv( $seconds % 3600, 60 ), 'seconds' => (string) ( $seconds % 60 ) ];
			$video = [ 'source' => 'vimeo', 'source_vimeo' => $row['source_url'], 'runtime' => $runtime ];
			$embed = 'https://player.vimeo.com/video/' . $row['video_id'];
			$duration = intdiv( $seconds, 60 ) . ':' . str_pad( (string) ( $seconds % 60 ), 2, '0', STR_PAD_LEFT );
			foreach ( [ $course, $lesson ] as $id ) { update_post_meta( $id, 'sv_video_url', $embed ); update_post_meta( $id, 'sv_duration', $duration ); update_post_meta( $id, '_video', $video ); }
			update_post_meta( $lesson, 'sv_lesson_free', '1' ); update_post_meta( $lesson, '_is_preview', 'yes' );
			update_post_meta( $course, 'sv_level', '공개 참고' ); update_post_meta( $course, '_tutor_course_level', 'beginner' );
			update_post_meta( $course, '_tutor_course_price_type', 'free' ); update_post_meta( $course, '_tutor_is_public_course', 'yes' );
			update_post_meta( $course, '_tutor_course_duration', $runtime );
			update_post_meta( $course, 'sv_public_vimeo_source', [ 'url' => $row['source_url'], 'author' => $row['author'], 'title' => $row['original_title'], 'duration' => $seconds ] );
			$temp = wp_tempnam( 'vimeo-' . $row['video_id'] . '.png' );
			if ( ! copy( $assets . '/vimeo-' . $row['video_id'] . '.png', $temp ) ) { throw new RuntimeException( 'Could not copy cover.' ); }
			$cover = media_handle_sideload( [ 'name' => 'vimeo-' . $row['video_id'] . '.png', 'tmp_name' => $temp ], $course, $row['title'] . ' · 직접 제작 표지' );
			if ( is_wp_error( $cover ) ) { @unlink( $temp ); throw new RuntimeException( $cover->get_error_message() ); } $created[] = $cover;
			set_post_thumbnail( $course, $cover ); update_post_meta( $cover, '_wp_attachment_image_alt', $row['title'] . ' 공개 참고 영상 표지' );
			update_post_meta( $course, 'sv_public_vimeo_seed', $key );
			$published = wp_update_post( [ 'ID' => $course, 'post_status' => 'publish' ], true );
			if ( is_wp_error( $published ) ) { throw new RuntimeException( $published->get_error_message() ); }
			$results[] = [ 'course_id' => $course, 'topic_id' => $topic, 'lesson_id' => $lesson, 'cover_id' => $cover, 'created' => true ];
		} catch ( Throwable $error ) {
			foreach ( array_reverse( $created ) as $id ) {
				if ( 'attachment' === get_post_type( $id ) ) { wp_delete_attachment( $id, true ); continue; }
				if ( 'courses' === get_post_type( $id ) ) { wp_update_post( [ 'ID' => $id, 'post_type' => 'post' ] ); }
				wp_delete_post( $id, true );
			}
			throw $error;
		}
	}
	return $results;
}

if ( ! defined( 'SV_VIMEO_SEED_LIBRARY' ) ) {
	$assets = __DIR__ . '/assets/public-vimeo';
	$rows = json_decode( file_get_contents( $assets . '/catalog.json' ), true );
	if ( ! is_array( $rows ) ) { WP_CLI::error( 'Verified Vimeo catalog is missing.' ); }
	WP_CLI::line( wp_json_encode( sv_seed_public_vimeo_courses( $rows, $assets ) ) );
	WP_CLI::success( 'Public Korean Vimeo courses are registered.' );
}
