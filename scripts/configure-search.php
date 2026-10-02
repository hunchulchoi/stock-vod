<?php
/** Run with WP-CLI after activating Relevanssi; never from public web requests. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { throw new RuntimeException( 'WP-CLI required' ); }
if ( ! function_exists( 'relevanssi_build_index' ) ) { WP_CLI::error( 'Activate Relevanssi before configuring search.' ); }
sv_configure_catalog_search();
if ( getenv( 'NORI_ANALYZE_URL' ) && '주식 투자' === sv_nori_tokenize_text( '주식투자를' ) ) {
	WP_CLI::success( 'Nori Korean analysis is available.' );
} elseif ( getenv( 'NORI_ANALYZE_URL' ) ) {
	WP_CLI::error( 'Nori analysis check failed. Check the internal service before rebuilding the index.' );
} else {
	WP_CLI::warning( 'No Nori endpoint configured; native Relevanssi tokenization will be used.' );
}
relevanssi_build_index( false, false, null, false );
WP_CLI::success( 'Published course and ebook index rebuilt.' );
