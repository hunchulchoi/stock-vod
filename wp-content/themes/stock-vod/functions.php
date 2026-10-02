<?php
/**
 * Stock VOD — Astra 차일드 테마 (TASK-0202)
 * DESIGN.md §3 디자인 토큰 기반 다크 글로벌 스타일.
 */

defined( 'ABSPATH' ) || exit;

define( 'STOCK_VOD_VERSION', '0.2.18' );

add_action( 'wp_enqueue_scripts', function () {
	// Pretendard Variable (CDN)
	wp_enqueue_style(
		'pretendard',
		'https://cdn.jsdelivr.net/gh/orioncactus/pretendard@v1.3.9/dist/web/variable/pretendardvariable-dynamic-subset.min.css',
		[],
		'1.3.9'
	);

	wp_enqueue_style(
		'stock-vod-global',
		get_stylesheet_directory_uri() . '/assets/global.css',
		[ 'pretendard' ],
		STOCK_VOD_VERSION
	);

	wp_enqueue_style( 'stock-vod-ux', get_stylesheet_directory_uri() . '/assets/ux-polish.css', [ 'stock-vod-global' ], STOCK_VOD_VERSION );

	wp_enqueue_script(
		'stock-vod-global',
		get_stylesheet_directory_uri() . '/assets/global.js',
		[],
		STOCK_VOD_VERSION,
		true
	);
	wp_localize_script( 'stock-vod-global', 'svSettings', [
		'tickerApi' => esc_url_raw( rest_url( 'sv/v1/ticker' ) ),
		'apiBase'   => esc_url_raw( rest_url( 'sv/v1/' ) ),
		'nonce'     => wp_create_nonce( 'wp_rest' ),
		'loggedIn'  => is_user_logged_in(),
	] );
	wp_enqueue_script( 'stock-vod-search-autocomplete', get_stylesheet_directory_uri() . '/assets/search-autocomplete.js', [ 'stock-vod-global' ], STOCK_VOD_VERSION, true );
}, 20 );

/** Shared destinations use the real WooCommerce/Tutor pages, including custom slugs. */
function sv_navigation_links(): array {
	$dashboard_id = function_exists( 'tutor_utils' ) ? (int) tutor_utils()->get_option( 'tutor_dashboard_page_id' ) : 0;
	$links = [
		'home' => [ 'label' => '홈', 'url' => home_url( '/' ), 'icon' => 'home', 'current' => is_front_page() ],
		'courses' => [ 'label' => '강의', 'url' => get_post_type_archive_link( 'courses' ) ?: home_url( '/courses/' ), 'icon' => 'play', 'current' => is_post_type_archive( 'courses' ) || is_singular( 'courses' ) ],
		'ebooks' => [ 'label' => '전자책', 'url' => function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/shop/' ), 'icon' => 'book', 'current' => function_exists( 'is_shop' ) && ( is_shop() || is_product() || is_product_taxonomy() ) ],
		'classroom' => [ 'label' => '내 강의실', 'url' => $dashboard_id ? get_permalink( $dashboard_id ) : home_url( '/my-account/' ), 'icon' => 'user', 'current' => $dashboard_id && is_page( $dashboard_id ) ],
	];
	return $links;
}

/** One line-icon family; caller only supplies an internal, allowlisted name. */
function sv_icon( string $name ): string {
	$paths = [
		'home' => '<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-8H9v8H4a1 1 0 0 1-1-1z"/>',
		'play' => '<rect x="3" y="4" width="18" height="16" rx="3"/><path d="m10 8 6 4-6 4z"/>',
		'book' => '<path d="M12 5c-3-2-6-2-9-1v15c3-1 6-1 9 1 3-2 6-2 9-1V4c-3-1-6-1-9 1Zm0 0v15"/>',
		'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/>',
		'arrow' => '<path d="M5 12h14m-6-6 6 6-6 6"/>',
		'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
		'sun' => '<circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/>',
		'moon' => '<path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>',
	];
	return '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . ( $paths[ $name ] ?? $paths['arrow'] ) . '</svg>';
}

function sv_navigation_anchor( array $item, string $class = '' ): string {
	return '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $item['url'] ) . '"' . ( $item['current'] ? ' aria-current="page"' : '' ) . '>'
		. ( $class ? sv_icon( $item['icon'] ) : '' ) . '<span>' . esc_html( $item['label'] ) . '</span></a>';
}

// Keep the front page focused on its hero rather than a redundant “홈” heading.
add_filter( 'astra_the_title_enabled', function ( $enabled ) { return is_front_page() ? false : $enabled; } );
add_filter( 'woocommerce_page_title', function ( $title ) { return is_shop() ? '전자책' : $title; } );
add_filter( 'document_title_parts', function ( array $parts ): array {
	if ( is_post_type_archive( 'courses' ) ) { $parts['title'] = '투자 강의'; }
	return $parts;
} );
add_filter( 'woocommerce_breadcrumb_defaults', function ( array $defaults ): array { $defaults['home'] = '홈'; return $defaults; } );

// Korean packs are primary; supplement untranslated Tutor frontend strings only.
add_filter( 'gettext_tutor', function ( $translated, $text ) {
	if ( is_admin() || 'ko_KR' !== determine_locale() ) { return $translated; }
	$labels = [
		'Find quiz attempts inside your courses' => '강의에서 퀴즈 기록을 확인하세요', 'Access all your lesson & video notes in one place' => '강의와 영상 노트를 한곳에서 확인하세요', 'Everything about your account now lives in one place' => '계정 정보를 한곳에서 관리하세요', 'Switch between dark and light mode whenever you like' => '화면 설정을 확인해 보세요', 'Time Spent' => '학습 시간', 'See All' => '전체 보기', 'Home' => '홈', 'Explore' => '둘러보기', 'Start' => '수강 시작', 'Skip' => '건너뛰기', 'Take the Tour' => '이용 방법 보기', 'Your learning experience just got a whole lot better' => '새로운 강의실 이용 방법을 살펴보세요', '%1$s%% Complete' => '%1$s%% 완료', 'Ooh! Access Denied' => '접근할 수 없는 화면입니다', 'All Courses' => '전체 강의', 'Courses' => '강의', 'Course' => '강의', 'Course Info' => '강의 소개',
		'Course Content' => '커리큘럼', 'About Course' => '강의 소개', 'What Will You Learn?' => '이런 내용을 배워요',
		'Student Ratings & Reviews' => '수강생 후기', 'Ratings & Reviews' => '수강생 후기', 'No Review Yet' => '아직 등록된 후기가 없어요',
		'Free' => '무료', 'Free ' => '무료', 'Enroll Now' => '수강 신청', 'Start Learning' => '수강 시작', 'Continue Learning' => '이어서 수강',
		'Course Progress' => '수강 진도', 'Complete Course' => '수강 완료', 'Mark as Complete' => '완료로 표시',
		'Dashboard' => '내 강의실', 'My Profile' => '내 프로필', 'Enrolled Courses' => '수강 중인 강의', 'Wishlist' => '관심 강의',
		'Reviews' => '후기', 'My Quiz Attempts' => '퀴즈 기록', 'Purchase History' => '구매 내역', 'Settings' => '계정 설정', 'Logout' => '로그아웃',
		'Login' => '로그인', 'Register' => '회원가입', 'Sign In' => '로그인', 'Sign Up' => '회원가입',
		'Username or Email Address' => '아이디 또는 이메일', 'Username or Email' => '아이디 또는 이메일',
		'Password' => '비밀번호', 'Remember Me' => '로그인 상태 유지', 'Forgot Password?' => '비밀번호를 잊으셨나요?',
		"Don't have an account?" => '아직 회원이 아니신가요?', 'Register Now' => '회원가입',
		'First Name' => '이름', 'Last Name' => '성', 'User Name' => '아이디', 'Username' => '아이디',
		'E-Mail' => '이메일', 'Email' => '이메일', 'Password confirmation' => '비밀번호 확인', 'Password Confirmation' => '비밀번호 확인',
		'Become an Instructor' => '전문가 등록', 'Register as instructor' => '전문가로 등록하기', 'Instructor' => '강사',
		'You do not have access to this area of the application. Please refer to your system  administrator.' => '현재 이 화면을 이용할 수 없습니다. 등록이 제한된 경우 운영자에게 문의해 주세요.',
		'Go to Home' => '홈으로', 'Go to Dashboard' => '내 강의실로', 'Instructor Application Received' => '전문가 신청 접수',
		'Instructor Application' => '전문가 신청', 'Do you want to start your career as an instructor?' => '전문가로 활동하고 싶으신가요?',
		'Tell us your qualifications, show us your passion, and begin teaching with us!' => '전문가 입점을 신청하고 투자 경험을 나눠 주세요.', 'Apply Now' => '신청하기',
		'First name field is required' => '이름을 입력해 주세요.', 'Last name field is required' => '성을 입력해 주세요.',
		'E-Mail field is required' => '이메일을 입력해 주세요.', 'User Name field is required' => '아이디를 입력해 주세요.',
		'Password field is required' => '비밀번호를 입력해 주세요.', 'Password Confirmation field is required' => '비밀번호 확인을 입력해 주세요.',
		'Valid E-Mail is required' => '올바른 이메일 주소를 입력해 주세요.',
		'Your passwords should match each other. Please recheck.' => '비밀번호가 일치하지 않습니다. 다시 확인해 주세요.',
		'By signing up, you agree to the ' => '가입 시 다음 약관에 동의합니다: ', 'Terms and Conditions' => '이용약관',
		'You have been rejected from being an instructor.' => '전문가 신청이 반려되었습니다.',
		'Your application will be reviewed and the results will be sent to you by email.' => '전문가 신청을 검토하고 있습니다.',
		'Thank you for registering as an instructor! ' => '전문가 신청이 접수되었습니다.',
		"We've received your application, and we will review it soon. Please hang tight!" => '검토가 완료될 때까지 기다려 주세요.',
		'Your application has been accepted. Further necessary details have been sent to your registered email account.' => '전문가 신청이 승인되었습니다. 내 강의실에서 다음 단계를 확인해 주세요.',
		'Congratulations! You are now registered as an instructor.' => '전문가 등록이 완료되었습니다.',
		'Start building your first course today and let your eLearning journey begin.' => '내 강의실에서 강의를 관리할 수 있습니다.',
		'You have been blocked from being an instructor.' => '전문가 이용이 제한되었습니다.',
		'Unfortunately, your instructor status has been removed.' => '전문가 권한이 해제되었습니다.',
		'Please contact the site administrator for further information.' => '자세한 내용은 운영자에게 문의해 주세요.',
		'Categories' => '분야', 'Category' => '분야', 'Level' => '난이도', 'All Levels' => '모든 수준',
		'Beginner' => '입문', 'Intermediate' => '중급', 'Expert' => '고급', 'Price' => '가격', 'Paid' => '유료',
		'Search' => '검색', 'Search Courses...' => '강의 검색', 'Search Courses' => '강의 검색',
		'Release Date (newest first)' => '최신순', 'Release Date (oldest first)' => '오래된 순', 'Course Title (a-z)' => '제목순', 'Course Title (z-a)' => '제목 역순',
		'No Data Available in this Section' => '아직 표시할 내용이 없어요', 'No courses found' => '등록된 강의가 없어요',
		'Duration' => '수강 시간', 'Total Enrolled' => '수강 인원', 'Last Updated' => '마지막 업데이트',
		'A course by' => '강사 소개', 'Material Includes' => '제공 자료', 'Requirements' => '수강 준비', 'Audience' => '수강 대상',
	];
	return $labels[ $text ] ?? $translated;
}, 10, 2 );

require_once get_stylesheet_directory() . '/includes/backlog-ux.php';

/** Theme-owned editorial illustrations are placeholders, not book-cover claims. */
function sv_demo_course_visual( int $post_id ): string {
	$visual = get_post_meta( $post_id, 'sv_demo_visual', true );
	return in_array( $visual, [ 'chart', 'strategy', 'risk' ], true )
		? get_stylesheet_directory_uri() . '/assets/illustrations/' . $visual . '.svg' : '';
}
add_filter( 'post_thumbnail_html', function ( $html, $post_id ) {
	$url = sv_demo_course_visual( (int) $post_id );
	return $url ? '<img src="' . esc_url( $url ) . '" alt="" loading="lazy" class="sv-card__thumb">' : $html;
}, 10, 2 );
add_filter( 'woocommerce_placeholder_img_src', function () { return get_stylesheet_directory_uri() . '/assets/illustrations/ebook.svg'; } );

add_filter( 'gettext_with_context_tutor', function ( $translated, $text ) {
	return ! is_admin() && 'ko_KR' === determine_locale() && 'Hi,' === $text ? '안녕하세요,' : $translated;
}, 10, 2 );
add_filter( 'ngettext_tutor', function ( $translated, $single ) {
	return ! is_admin() && 'ko_KR' === determine_locale() && '%1$s of %2$s %3$s' === $single ? '전체 %2$s %3$s 중 %1$s 완료' : $translated;
}, 10, 2 );
add_filter( 'tutor_theme_header_selector', function () { return '.sv-header'; } );

add_filter( 'body_class', function ( array $classes ): array {
	$post = get_queried_object();
	if ( $post instanceof WP_Post && has_shortcode( $post->post_content, 'tutor_instructor_registration_form' ) ) { $classes[] = 'sv-expert-registration'; }
	return $classes;
} );
add_action( 'tutor_before_instructor_reg_form', function () {
	echo '<div class="sv-form-intro">'
		. '<div class="sv-form-intro__badge">전문가 파트너십</div>'
		. '<h2>전문가 입점 신청</h2>'
		. '<p class="sv-form-intro__desc">투자 경험을 강의와 전자책으로 나눠 주세요. 계정을 등록하면 입점 신청을 신속히 검토합니다.</p>'
		. '<div class="sv-expert-steps">'
			. '<div class="sv-expert-step sv-expert-step--active"><span class="sv-expert-step__num">1</span><span class="sv-expert-step__label">계정 등록</span></div>'
			. '<div class="sv-expert-step__divider"></div>'
			. '<div class="sv-expert-step"><span class="sv-expert-step__num">2</span><span class="sv-expert-step__label">입점 심사</span></div>'
			. '<div class="sv-expert-step__divider"></div>'
			. '<div class="sv-expert-step"><span class="sv-expert-step__num">3</span><span class="sv-expert-step__label">판매 시작</span></div>'
		. '</div>'
	. '</div>';
} );

// Image deployments may not include the official WooCommerce language pack yet.
add_filter( 'gettext_woocommerce', function ( $translated, $text ) {
	if ( is_admin() || 'ko_KR' !== determine_locale() ) { return $translated; }
	$labels = [ 'Add to cart' => '장바구니 담기', 'Read more' => '자세히 보기', 'Select options' => '옵션 선택',
		'Showing the single result' => '전자책 1개',
		'Default sorting' => '기본 정렬', 'Sort by popularity' => '인기순', 'Sort by average rating' => '평점순', 'Sort by latest' => '최신순',
		'Sort by price: low to high' => '낮은 가격순', 'Sort by price: high to low' => '높은 가격순',
		'Description' => '상세 설명', 'Additional information' => '추가 정보', 'Reviews (%d)' => '후기 (%d)',
		'Related products' => '함께 보면 좋은 전자책', 'Category:' => '분야:', 'SKU:' => '상품 번호:',
		'No products were found matching your selection.' => '등록된 전자책을 준비하고 있습니다.', 'Quantity' => '수량',
	];
	return $labels[ $text ] ?? $translated;
}, 10, 2 );
add_filter( 'ngettext_woocommerce', function ( $translated, $single ) {
	if ( is_admin() || 'ko_KR' !== determine_locale() ) { return $translated; }
	$labels = [ 'Showing all %d result' => '전자책 %d개',
		'Showing %1$d&ndash;%2$d of %3$d result' => '전체 %3$d개 중 %1$d–%2$d개',
		'Category:' => '분야:',
	];
	return $labels[ $single ] ?? $translated;
}, 10, 2 );

/**
 * Automatically register the stock-vod Site Icon in WordPress core if not configured.
 */
function sv_ensure_core_site_icon(): void {
	if ( (int) get_option( 'site_icon' ) > 0 ) {
		return;
	}
	$icon_file = get_stylesheet_directory() . '/assets/favicon.png';
	if ( ! file_exists( $icon_file ) ) {
		return;
	}
	require_once ABSPATH . 'wp-admin/includes/image.php';
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';

	$upload = wp_upload_bits( 'stock-vod-site-icon.png', null, (string) file_get_contents( $icon_file ) );
	if ( ! empty( $upload['error'] ) ) {
		return;
	}

	$attachment = [
		'post_mime_type' => 'image/png',
		'post_title'     => 'Stock VOD Site Icon',
		'post_content'   => '',
		'post_status'    => 'inherit',
	];
	$attach_id = wp_insert_attachment( $attachment, $upload['file'] );
	if ( ! is_wp_error( $attach_id ) && $attach_id ) {
		$attach_data = wp_generate_attachment_metadata( $attach_id, $upload['file'] );
		wp_update_attachment_metadata( $attach_id, $attach_data );
		update_option( 'site_icon', $attach_id );
	}
}
add_action( 'init', 'sv_ensure_core_site_icon' );

/**
 * Fallback site icon links for front, login and admin pages.
 */
add_action( 'wp_head', function () {
	if ( ! function_exists( 'has_site_icon' ) || ! has_site_icon() ) {
		$uri = esc_url( get_stylesheet_directory_uri() );
		echo '<link rel="icon" type="image/svg+xml" href="' . $uri . '/assets/favicon.svg">' . "\n";
		echo '<link rel="alternate icon" href="' . $uri . '/assets/favicon.ico">' . "\n";
		echo '<link rel="apple-touch-icon" href="' . $uri . '/assets/favicon.png">' . "\n";
	}
}, 1 );
