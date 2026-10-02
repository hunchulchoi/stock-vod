<?php
// Feed fixtures do not depend on the remote publisher or its current headlines.
$check = function ( $condition, $message ) {
	if ( ! $condition ) { throw new RuntimeException( $message ); }
	echo "PASS {$message}\n";
};
$check( function_exists( 'sv_parse_news' ), 'Korean news parser exists' );
$xml = '<rss><channel><item><title>투자 뉴스 &amp; 전망</title><link>https://www.mk.co.kr/news/stock/123</link><pubDate>Fri, 02 Oct 2026 01:00:00 GMT</pubDate></item><item><title>unsafe</title><link>javascript:alert(1)</link></item><item><title>missing date</title><link>https://www.mk.co.kr/news/stock/456</link></item><item><title>foreign</title><link>https://evil.example/news</link><pubDate>Fri, 02 Oct 2026 01:00:00 GMT</pubDate></item></channel></rss>';
$items = sv_parse_news( $xml );
$check( count( $items ) === 1, 'Untrusted URL and undated headline are excluded' );
$check( $items[0]['title'] === '투자 뉴스 & 전망', 'Korean title and entities preserved' );
$check( sv_parse_news( '<broken' ) === [], 'Malformed feed returns empty result' );
$check( sv_parse_news( '<?xml version="1.0"?><!DOCTYPE rss [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><rss><channel><item><title>&xxe;</title></item></channel></rss>' ) === [], 'XML entities are rejected' );
$fixture = function () use ( $items ) { return $items; };
add_filter( 'pre_transient_sv_korean_news', $fixture );
try {
	$html = sv_render_news();
	$check( str_contains( $html, '매일경제' ) && str_contains( $html, '<time' ), 'Source and actual publication time rendered' );
	$check( ! str_contains( $html, 'Top Stories' ), 'No English widget on the Korean news panel' );
} finally { remove_filter( 'pre_transient_sv_korean_news', $fixture ); }
