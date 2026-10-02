/**
 * Stock VOD 글로벌 스크립트 — 고정 하단 바(.sv-bottom-bar)가 있을 때
 * 본문 하단 여백을 자동 확보해 콘텐츠 가림을 방지한다. (DESIGN.md §4)
 */
document.addEventListener( 'DOMContentLoaded', () => {
	if ( document.querySelector( '.sv-bottom-bar' ) ) {
		document.body.classList.add( 'sv-has-bottom-bar' );
	}
} );
