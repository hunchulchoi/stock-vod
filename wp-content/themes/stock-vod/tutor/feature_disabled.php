<?php
/** Tutor access guidance; the illustration is decorative and needs no spoken label. */
defined( 'ABSPATH' ) || exit;
?>
<div class="tutor-disabled-wrapper">
	<div class="tutor-disabled-content-wrapper">
		<?php if ( ! empty( $image_path ) ) : ?>
			<div><img src="<?php echo esc_url( $image_path ); ?>" alt=""></div>
		<?php endif; ?>
		<div>
			<?php if ( ! empty( $title ) ) : ?><h3><?php echo esc_html( $title ); ?></h3><?php endif; ?>
			<?php if ( ! empty( $description ) ) : ?><p><?php echo wp_kses_post( $description ); ?></p><?php endif; ?>
		</div>
		<?php if ( ! empty( $button['url'] ) && ! empty( $button['text'] ) ) : ?>
			<div><a href="<?php echo esc_url( $button['url'] ); ?>" class="<?php echo esc_attr( $button['class'] ?? 'tutor-btn' ); ?>"><?php echo esc_html( $button['text'] ); ?></a></div>
		<?php endif; ?>
	</div>
</div>
