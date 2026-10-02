<?php
/** Recover the existing managed landing and retire untouched starter content once. */
defined( 'ABSPATH' ) || exit;
function sv_backlog_home_content( string $content ): string {
 if ( ! has_shortcode( $content, 'sv_market_section' ) && ! has_shortcode( $content, 'sv_free_courses' ) ) { return $content; }
 if ( ! has_shortcode( $content, 'sv_hero' ) ) { $content = "[sv_hero]\n\n" . $content; }
 if ( ! has_shortcode( $content, 'sv_free_courses' ) ) { $content .= "\n\n[sv_free_courses]"; }
 if ( ! has_shortcode( $content, 'sv_benefits' ) ) { $content .= "\n\n[sv_benefits]"; }
 return $content;
}
function sv_backlog_starter_post( WP_Post $post ): bool {
 if ( 'publish' !== $post->post_status ) { return false; }
 $content = trim( wp_strip_all_tags( preg_replace( '/<!--.*?-->/s', '', $post->post_content ) ) );
 if ( 'post' === $post->post_type && 'hello-world' === $post->post_name && in_array( $post->post_title, [ 'Hello world!', '안녕하세요!' ], true ) ) {
  return in_array( $content, [ 'Welcome to WordPress. This is your first post. Edit or delete it, then start writing!', '워드프레스에 오신 것을 환영합니다. 이것은 첫 글입니다. 이 글을 고치거나 지운 후 글쓰기를 시작하세요!' ], true );
 }
 if ( 'page' !== $post->post_type ) { return false; }
 if ( 'sample-page' === $post->post_name && 'Sample Page' === $post->post_title ) {
  // Fingerprint of the verified untouched WordPress starter page; edited pages survive.
  return hash( 'sha256', trim( $post->post_content ) ) === 'b58d73893c35459b0ed1c08bf3b11544d72a27ecdfa79684b43b4fd17b484195';
 }
 foreach ( [ 'cart' => 'woocommerce_cart', 'checkout' => 'woocommerce_checkout' ] as $slug => $shortcode ) {
  if ( $post->post_name !== $slug . '-2' || in_array( $post->ID, [ (int) get_option( 'woocommerce_cart_page_id' ), (int) get_option( 'woocommerce_checkout_page_id' ) ], true ) ) { continue; }
  if ( ! in_array( $post->post_title, [ 'Cart', 'Checkout', '장바구니', '결제' ], true ) ) { return false; }
  return in_array( $content, [ '[' . $shortcode . ']', '' ], true );
 }
 return false;
}
function sv_backlog_setup(): void {
 if ( '1' === get_option( 'sv_backlog_setup_version' ) ) { return; }
 $front = get_post( (int) get_option( 'page_on_front' ) );
 if ( $front instanceof WP_Post ) {
  $content = sv_backlog_home_content( $front->post_content );
  if ( $content !== $front->post_content ) { wp_update_post( [ 'ID' => $front->ID, 'post_content' => $content ] ); }
 }
 foreach ( get_posts( [ 'post_type' => [ 'post', 'page' ], 'post_status' => 'publish', 'numberposts' => -1, 'post_name__in' => [ 'hello-world', 'sample-page', 'cart-2', 'checkout-2' ] ] ) as $post ) {
  if ( sv_backlog_starter_post( $post ) ) { wp_trash_post( $post->ID ); }
 }
 update_option( 'sv_backlog_setup_version', '1', false );
}
add_action( 'init', 'sv_backlog_setup', 25 );
