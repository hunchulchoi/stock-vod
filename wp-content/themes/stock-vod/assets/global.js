/**
 * Stock VOD 글로벌 스크립트 — 고정 하단 바(.sv-bottom-bar)가 있을 때
 * 본문 하단 여백을 자동 확보해 콘텐츠 가림을 방지한다. (DESIGN.md §4)
 */
document.addEventListener( 'DOMContentLoaded', () => {
	if ( document.querySelector( '.sv-bottom-bar' ) ) {
		document.body.classList.add( 'sv-has-bottom-bar' );
	}

	// 증시 전광판 외부 위젯 실패 감지: 6초 내 iframe 미생성 시 폴백 표시
	document.querySelectorAll( '.sv-ticker' ).forEach( ( ticker ) => {
		setTimeout( () => {
			if ( ! ticker.querySelector( 'iframe' ) ) {
				ticker.classList.add( 'sv-ticker--failed' );
			}
		}, 6000 );
	} );
} );
