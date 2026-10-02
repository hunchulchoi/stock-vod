/**
 * Stock VOD 글로벌 스크립트
 * - 고정 하단 바(.sv-bottom-bar) 존재 시 본문 여백 자동 확보 (DESIGN.md §4)
 * - 증시 전광판: 60초 주기 REST 갱신, 변동 시 플래시, 일시정지 토글
 */
document.addEventListener( 'DOMContentLoaded', () => {
	if ( document.querySelector( '.sv-bottom-bar' ) ) {
		document.body.classList.add( 'sv-has-bottom-bar' );
	}

	document.querySelectorAll( '.sv-ticker' ).forEach( ( ticker ) => {
		const pauseBtn = ticker.querySelector( '.sv-ticker__pause' );
		if ( pauseBtn ) {
			pauseBtn.addEventListener( 'click', () => {
				const paused = ticker.classList.toggle( 'sv-ticker--paused' );
				pauseBtn.setAttribute( 'aria-pressed', String( paused ) );
				pauseBtn.textContent = paused ? '▶' : '⏸';
			} );
		}

		// 60초 주기 갱신 — 서버는 60초 transient 캐시로 보호됨
		setInterval( async () => {
			try {
				const res = await fetch( '/wp-json/sv/v1/ticker' );
				if ( ! res.ok ) throw new Error( res.status );
				const quotes = await res.json();
				if ( ! quotes.length ) throw new Error( 'empty' );
				ticker.classList.remove( 'sv-ticker--failed' );

				quotes.forEach( ( q ) => {
					ticker.querySelectorAll( `[data-symbol="${ CSS.escape( q.symbol ) }"]` )
						.forEach( ( el ) => {
							const dir = q.changePct > 0 ? 'rise' : ( q.changePct < 0 ? 'fall' : 'flat' );
							const arrow = dir === 'rise' ? '▲' : ( dir === 'fall' ? '▼' : '' );
							const sign = q.changePct > 0 ? '+' : '';
							const priceEl = el.querySelector( '.sv-tick__price' );
							const chgEl = el.querySelector( '.sv-tick__chg' );
							const newPrice = Number( q.price ).toLocaleString( 'ko-KR', { minimumFractionDigits: 2 } );
							const newChg = `${ arrow } ${ sign }${ q.changePct.toFixed( 2 ) }%`;
							if ( priceEl.textContent !== newPrice ) {
								priceEl.textContent = newPrice;
								el.classList.remove( 'sv-tick--flash-up', 'sv-tick--flash-down' );
								void el.offsetWidth; // 애니메이션 재시작
								el.classList.add( dir === 'fall' ? 'sv-tick--flash-down' : 'sv-tick--flash-up' );
							}
							chgEl.textContent = newChg;
							el.classList.remove( 'sv-tick--rise', 'sv-tick--fall', 'sv-tick--flat' );
							el.classList.add( `sv-tick--${ dir }` );
						} );
				} );
			} catch ( e ) {
				ticker.classList.add( 'sv-ticker--failed' );
			}
		}, 60000 );
	} );
} );
