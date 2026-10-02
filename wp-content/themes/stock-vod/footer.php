<?php defined( 'ABSPATH' ) || exit; ?>
<?php astra_content_bottom(); ?>
</div></div>
<?php astra_content_after(); astra_footer_before(); ?>
<footer class="sv-footer">
	<div class="sv-footer__inner">
		<div><p class="sv-footer__brand"><?php bloginfo( 'name' ); ?></p><p class="sv-footer__note">시장을 이해하고, 나만의 투자 기준을 만드는 공부</p></div>
		<nav class="sv-footer__links" aria-label="이용 안내">
			<a href="<?php echo esc_url( sv_navigation_links()['courses']['url'] ); ?>">강의 둘러보기</a>
			<a href="<?php echo esc_url( sv_navigation_links()['ebooks']['url'] ); ?>">전자책 둘러보기</a>
			<?php if ( get_privacy_policy_url() ) : ?><a href="<?php echo esc_url( get_privacy_policy_url() ); ?>">개인정보 처리방침</a><?php endif; ?>
		</nav>
		<p class="sv-footer__note">© <?php echo esc_html( wp_date( 'Y' ) ); ?> <?php bloginfo( 'name' ); ?>. 모든 권리 보유.</p>
	</div>
</footer>
<?php astra_footer_after(); ?>
<nav class="sv-mobile-nav" aria-label="하단 메뉴">
	<?php foreach ( sv_navigation_links() as $item ) { echo sv_navigation_anchor( $item, 'sv-mobile-nav__link' ); } ?>
</nav>
</div>
<?php astra_body_bottom(); wp_footer(); ?>
</body></html>
