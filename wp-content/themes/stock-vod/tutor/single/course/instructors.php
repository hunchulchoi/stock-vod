<?php
/** A curated public video is not taught by the account that registered it. */
defined( 'ABSPATH' ) || exit;
$credit = function_exists( 'sv_public_vimeo_source_html' ) ? sv_public_vimeo_source_html( get_the_ID() ) : '';
if ( $credit ) { echo $credit; } // phpcs:ignore -- escaped by helper
else { require tutor()->path . 'templates/single/course/instructors.php'; }
