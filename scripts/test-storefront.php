<?php
/** Versioned storefront configuration, with no persistent test mutations. */
$keys = [ 'woocommerce_coming_soon', 'sv_storefront_setup_version' ];
$saved = [];
foreach ( $keys as $key ) { $saved[$key] = get_option( $key, null ); }
try {
 if ( '홈' !== apply_filters( 'woocommerce_breadcrumb_defaults', [ 'home' => 'Home' ] )['home'] ) { throw new RuntimeException( 'Breadcrumb home label must be Korean without language packs' ); }
 echo "PASS breadcrumb home label is Korean without a language pack\n";
 if ( '전자책 1개' !== apply_filters( 'gettext_woocommerce', 'Showing the single result', 'Showing the single result', 'woocommerce' ) ) { throw new RuntimeException( 'Single-product result count must be Korean without a language pack' ); }
 echo "PASS single-product count is Korean without a language pack\n";
 $empty_query = function ( $args ) { $args['include'] = [ PHP_INT_MAX ]; return $args; };
 add_filter( 'woocommerce_product_object_query_args', $empty_query );
 try { ob_start(); wc_get_template( 'loop/no-products-found.php' ); $empty_html = ob_get_clean(); }
 finally { remove_filter( 'woocommerce_product_object_query_args', $empty_query ); }
 if ( ! str_contains( $empty_html, '전자책을 준비하고 있어요' ) || ! str_contains( $empty_html, '#sv-courses' ) ) { throw new RuntimeException( 'Empty catalog must explain preparation and offer a real destination' ); }
 echo "PASS empty catalog has Korean preparation guidance and a course destination\n";
 delete_option( 'sv_storefront_setup_version' );
 update_option( 'woocommerce_coming_soon', 'yes' );
 if ( ! function_exists( 'sv_maybe_open_storefront' ) ) { throw new RuntimeException( 'Deployment must configure the visible ebook storefront' ); }
 sv_maybe_open_storefront();
 if ( 'no' !== get_option( 'woocommerce_coming_soon' ) ) { throw new RuntimeException( 'Default coming-soon mode hides published ebooks' ); }
 echo "PASS published storefront is available to guests\n";
 update_option( 'woocommerce_coming_soon', 'yes' );
 sv_maybe_open_storefront();
 if ( 'yes' !== get_option( 'woocommerce_coming_soon' ) ) { throw new RuntimeException( 'Later maintenance setting must survive requests' ); }
 echo "PASS subsequent operator maintenance setting is preserved\n";
} finally {
 foreach ( $saved as $key=>$value ) { null === $value ? delete_option( $key ) : update_option( $key, $value ); }
}
