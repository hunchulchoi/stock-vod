<?php
/** Public catalog results; the backend scopes the WordPress main search query. */
defined( 'ABSPATH' ) || exit;
get_header();
global $wp_query;
$sv_search_term = trim( get_search_query( false ) );
$sv_has_results = '' !== $sv_search_term && have_posts();
$sv_course_archive = get_post_type_archive_link( 'courses' ) ?: home_url( '/courses/' );
$sv_product_archive = get_post_type_archive_link( 'product' ) ?: home_url( '/shop/' );
?>
<main id="primary" class="sv-search" aria-labelledby="sv-search-title">
	<header class="sv-search__heading">
		<p class="sv-search__eyebrow">강의와 전자책을 한곳에서</p>
		<h1 id="sv-search-title">검색 결과</h1>
		<p class="sv-search__summary">
			<?php if ( '' !== $sv_search_term ) : ?>
				<span>‘<?php echo esc_html( $sv_search_term ); ?>’</span> 검색 결과 <?php echo esc_html( number_format_i18n( (int) $wp_query->found_posts ) ); ?>건
			<?php else : ?>
				배우고 싶은 주제나 상품명을 검색해 보세요.
			<?php endif; ?>
		</p>
	</header>
	<?php if ( $sv_has_results ) : ?>
		<div class="sv-card-grid sv-search__results">
			<?php while ( have_posts() ) : the_post();
				$sv_type = get_post_type();
				// Defense in depth: never render accounts, lessons or protected posts.
				if ( ! in_array( $sv_type, [ 'courses', 'product' ], true ) || 'publish' !== get_post_status() || '' !== get_post_field( 'post_password', get_the_ID() ) ) { continue; }
				$sv_is_course = 'courses' === $sv_type;
				$sv_visual = $sv_is_course ? sv_demo_course_visual( (int) get_the_ID() ) : '';
				// Only the editorial introduction is public; never derive it from paid content or run shortcodes.
				$sv_intro = wp_trim_words( wp_strip_all_tags( strip_shortcodes( get_post_field( 'post_excerpt', get_the_ID() ) ) ), 28, '…' );
				if ( '' === trim( $sv_intro ) ) { $sv_intro = $sv_is_course ? '강의 소개와 커리큘럼을 확인해 보세요.' : '전자책 소개와 이용 안내를 확인해 보세요.'; }
			?>
				<a class="sv-card sv-search-card<?php echo $sv_is_course ? '' : ' sv-search-card--ebook'; ?>" href="<?php echo esc_url( get_permalink() ); ?>">
					<div class="sv-search-card__media" aria-hidden="true">
						<?php if ( $sv_visual ) : ?>
							<img src="<?php echo esc_url( $sv_visual ); ?>" alt="" loading="lazy">
						<?php elseif ( has_post_thumbnail() ) : ?>
							<?php echo get_the_post_thumbnail( get_the_ID(), 'medium_large', [ 'alt' => '', 'loading' => 'lazy' ] ); ?>
						<?php else : ?>
							<span class="sv-search-card__placeholder"><?php echo sv_icon( $sv_is_course ? 'play' : 'book' ); ?></span>
						<?php endif; ?>
					</div>
					<span class="sv-badge"><?php echo $sv_is_course ? '강의' : '전자책'; ?></span>
					<h2 class="sv-card__title"><?php echo esc_html( get_the_title() ); ?></h2>
					<p class="sv-search-card__intro"><?php echo esc_html( $sv_intro ); ?></p>
					<span class="sv-search-card__action">상세 보기 <?php echo sv_icon( 'arrow' ); ?></span>
				</a>
			<?php endwhile; ?>
		</div>
		<?php the_posts_pagination( [ 'mid_size' => 1, 'prev_text' => '이전', 'next_text' => '다음', 'screen_reader_text' => '검색 결과 페이지', 'add_args' => [ 's' => get_search_query( false ), 'sv_catalog' => '1' ] ] ); ?>
	<?php else : ?>
		<section class="sv-search__empty" aria-labelledby="sv-search-empty-title">
			<span class="sv-search__empty-icon" aria-hidden="true"><?php echo sv_icon( 'book' ); ?></span>
			<h2 id="sv-search-empty-title"><?php echo '' === $sv_search_term ? '검색어를 입력해 주세요' : '검색 결과가 없어요'; ?></h2>
			<p><?php echo '' === $sv_search_term ? '위 검색창에서 강의와 전자책을 찾아보세요.' : '검색어의 띄어쓰기나 철자를 확인하거나 다른 단어로 검색해 보세요.'; ?></p>
		</section>
	<?php endif; ?>
	<nav class="sv-search__catalog-links" aria-label="콘텐츠 목록으로 이동">
		<a class="sv-btn sv-btn--secondary" href="<?php echo esc_url( $sv_course_archive ); ?>">강의 목록으로</a>
		<a class="sv-btn sv-btn--secondary" href="<?php echo esc_url( $sv_product_archive ); ?>">전자책 목록으로</a>
	</nav>
</main>
<?php get_footer(); ?>
