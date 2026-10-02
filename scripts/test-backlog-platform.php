<?php
$check = static function ( bool $ok, string $label ) { if ( ! $ok ) { throw new RuntimeException( $label ); } echo "PASS {$label}\n"; };
$check( function_exists( 'sv_backlog_home_content' ), 'Home recovery implementation exists' );
$old = "소개 문구\n[sv_market_section]\n[sv_free_courses]\n운영자 추가 문구";
$home = sv_backlog_home_content( $old );
$check( str_contains( $home, '소개 문구' ) && str_contains( $home, '운영자 추가 문구' ), 'Home recovery preserves custom copy' );
$check( 1 === substr_count( $home, '[sv_hero]' ) && 1 === substr_count( $home, '[sv_benefits]' ), 'Home hero and signup benefits restored exactly once' );
$check( strpos( $home, '[sv_hero]' ) < strpos( $home, '[sv_market_section]' ) && strpos( $home, '[sv_benefits]' ) > strpos( $home, '[sv_free_courses]' ), 'Restored components respect designed order' );
$check( $home === sv_backlog_home_content( $home ), 'Home recovery is idempotent' );
$check( '<p>맞춤 랜딩</p>' === sv_backlog_home_content( '<p>맞춤 랜딩</p>' ), 'Unmanaged landing pages stay untouched' );
$custom = new WP_Post( (object) [ 'ID' => 987654, 'post_type' => 'post', 'post_name' => 'hello-world', 'post_title' => '고객 맞춤 글', 'post_content' => '운영자가 쓴 실제 콘텐츠', 'post_status' => 'publish' ] );
$check( ! sv_backlog_starter_post( $custom ), 'Custom content at a starter slug is preserved' );
$default = clone $custom; $default->post_title = 'Hello world!'; $default->post_content = '<!-- wp:paragraph --><p>Welcome to WordPress. This is your first post. Edit or delete it, then start writing!</p><!-- /wp:paragraph -->';
$check( sv_backlog_starter_post( $default ), 'Untouched WordPress default content is retired' );
$edited = clone $default; $edited->post_content .= '<p>운영자가 추가한 서비스 안내</p>';
$check( ! sv_backlog_starter_post( $edited ), 'Starter content edited by the operator is preserved' );
$cart = new WP_Post( (object) [ 'ID' => 987655, 'post_type' => 'page', 'post_name' => 'cart-2', 'post_title' => 'Cart', 'post_content' => '[woocommerce_cart]', 'post_status' => 'publish' ] );
$check( sv_backlog_starter_post( $cart ), 'Known inactive duplicate Woo page is retired' );
$saved_cart = get_option( 'woocommerce_cart_page_id' ); update_option( 'woocommerce_cart_page_id', $cart->ID );
try { $check( ! sv_backlog_starter_post( $cart ), 'Configured canonical Woo page is preserved' ); } finally { update_option( 'woocommerce_cart_page_id', $saved_cart ); }
$keys = [ 'sv_korean_news', 'sv_korean_news_last', 'sv_ticker_quotes', 'sv_ticker_quotes_last', 'sv_ticker_lock' ]; $saved=[];
foreach ( $keys as $key ) { $saved[$key]=get_transient($key); delete_transient($key); }
$GLOBALS['sv_platform_http_calls']=0;
$http=static function(){ $GLOBALS['sv_platform_http_calls']++; return new WP_Error('offline_fixture','fixture'); };
add_filter('pre_http_request',$http);
try {
 $news=sv_render_news(); $ticker=sv_render_ticker();
 $check( 0 === $GLOBALS['sv_platform_http_calls'], 'Cold home HTML never waits for external RSS or quote requests' );
 $check( str_contains($news,'다시 시도') && str_contains($ticker,'다시 시도'), 'Missing cache renders an honest retry state' );
 $row=['title'=>'마지막 기사','url'=>'https://www.mk.co.kr/news/stock/123','timestamp'=>time()-3600];
 set_transient('sv_korean_news_last',[$row],300);
 $check( str_contains(sv_render_news(),'마지막 기사') && str_contains(sv_render_news(),'마지막으로 가져온'), 'Stale news keeps publication time and delay notice' );
 set_transient('sv_ticker_quotes_last',[['symbol'=>'^KS11','label'=>'KOSPI','price'=>123,'changePct'=>1]],300);
 $check( str_contains(sv_render_ticker(),'KOSPI'), 'Last available delayed quotes render without network waits' );
 sv_render_news(true); $check( 1 === $GLOBALS['sv_platform_http_calls'], 'News REST refresh can attempt the publisher after initial HTML' );
} finally { remove_filter('pre_http_request',$http); foreach($saved as $key=>$value){delete_transient($key);if(false!==$value)set_transient($key,$value,300);} }
