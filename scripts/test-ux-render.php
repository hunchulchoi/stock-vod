<?php
/** Render empty content and membership CTA states without altering stored data. */
$checks = 0;
$check = function ( bool $ok, string $label ) use ( &$checks ) {
	if ( ! $ok ) { throw new RuntimeException( $label ); }
	$checks++;
	echo "PASS {$label}\n";
};
$empty = function ( $posts, $query ) {
	return 'courses' === $query->get( 'post_type' ) ? [] : $posts;
};
add_filter( 'posts_pre_query', $empty, 10, 2 );
try {
	$html = sv_render_free_courses();
	$check( str_contains( $html, 'id="sv-courses"' ), 'Empty courses preserve hero anchor' );
	$check( str_contains( $html, '무료 특강을 준비하고 있어요' ), 'Empty courses show Korean next-state copy' );
	$check( ! str_contains( $html, 'data-video' ), 'Empty courses do not expose a fake playback action' );
} finally { remove_filter( 'posts_pre_query', $empty, 10 ); }
wp_set_current_user( 0 );
$check( str_contains( sv_pdf_cta(), '가입하고 무료 PDF 받기' ), 'Guest gets signup CTA' );
$admins = get_users( [ 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ] );
wp_set_current_user( (int) $admins[0] );
$check( str_contains( sv_pdf_cta(), 'download>무료 PDF' ), 'Member gets download CTA' );
$missing_pdf = function () { return ''; };
add_filter( 'pre_option_sv_lead_pdf_url', $missing_pdf );
try {
	$html = sv_pdf_cta();
	$check( str_contains( $html, '준비 중' ) && ! str_contains( $html, 'href=' ), 'Missing PDF has honest status instead of signup loop' );
} finally { remove_filter( 'pre_option_sv_lead_pdf_url', $missing_pdf ); }
$check( substr_count( sv_render_hero(), '<h1' ) === 1, 'Hero has one page heading' );
$_GET['sv_return'] = 'pdf';
$check( apply_filters( 'woocommerce_login_redirect', home_url( '/my-account/' ), wp_get_current_user() ) === home_url( '/' ) . '#sv-benefits', 'PDF login returns to the download section' );
$check( apply_filters( 'woocommerce_registration_redirect', home_url( '/my-account/' ) ) === home_url( '/' ) . '#sv-benefits', 'PDF signup returns to the download section' );
$_GET['sv_return'] = 'https://evil.example/';
$check( apply_filters( 'woocommerce_registration_redirect', home_url( '/my-account/' ) ) === home_url( '/my-account/' ), 'Return marker never accepts external redirects' );
unset( $_GET['sv_return'] );
echo "{$checks} render checks passed\n";
