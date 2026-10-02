<?php
/** Curated videos credit the original publisher instead of the site editor. */
defined( 'ABSPATH' ) || exit;
$credit = function_exists( 'sv_public_vimeo_source_html' ) ? sv_public_vimeo_source_html( get_the_ID(), true ) : '';
if ( $credit ) { echo $credit; } // phpcs:ignore -- escaped by helper
else { require tutor()->path . 'templates/loop/meta.php'; }
