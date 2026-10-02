<?php
/** Versioned storefront configuration, with no persistent test mutations. */
$keys = [ 'woocommerce_coming_soon', 'sv_storefront_setup_version' ];
$saved = [];
foreach ( $keys as $key ) { $saved[$key] = get_option( $key, null ); }
try {
 if ( '전자책 1개' !== apply_filters( 'gettext_woocommerce', 'Showing the single result', 'Showing the single result', 'woocommerce' ) ) { throw new RuntimeException( 'Single-product result count must be Korean without a language pack' ); }
 echo "PASS single-product count is Korean without a language pack\n";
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
