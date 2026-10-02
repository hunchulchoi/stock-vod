<?php
/** Attribution for curated, freely accessible external reference videos. */
defined( 'ABSPATH' ) || exit;

function sv_public_vimeo_source_data( int $id ): array {
	if ( 'lesson' === get_post_type( $id ) ) { $id = sv_lesson_course_id( $id ); }
	$source = get_post_meta( $id, 'sv_public_vimeo_source', true );
	if ( ! is_array( $source ) || ! is_string( $source['url'] ?? null ) || ! is_string( $source['author'] ?? null )
		|| ! preg_match( '#^https://vimeo\.com/[0-9]+$#', $source['url'] ) ) { return []; }
	return $source;
}

function sv_public_vimeo_source_attrs( int $id ): string {
	$source = sv_public_vimeo_source_data( $id );
	return $source ? ' data-source-url="' . esc_attr( $source['url'] ) . '" data-source-author="' . esc_attr( $source['author'] ) . '"' : '';
}

function sv_public_vimeo_source_html( int $id, bool $compact = false ): string {
	$source = sv_public_vimeo_source_data( $id );
	if ( ! $source ) { return ''; }
	$html = '<div class="sv-video-source' . ( $compact ? ' sv-video-source--compact tutor-meta' : '' ) . '" aria-label="원본 영상 출처">'
		. '<span class="sv-badge">공개 참고 영상</span>'
		. '<p>원본 제작: <strong>' . esc_html( $source['author'] ) . '</strong> · Vimeo</p>';
	if ( ! $compact ) {
		$html .= '<p>외부 제작자가 공개한 한국어 영상입니다. 원본 영상은 제작자의 Vimeo 플레이어로 재생합니다.</p>';
	}
	return $html . '<a href="' . esc_url( $source['url'] ) . '" target="_blank" rel="noopener noreferrer">Vimeo 원본 보기 <span aria-hidden="true">↗</span></a></div>';
}
