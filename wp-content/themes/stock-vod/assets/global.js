/**
 * Stock VOD 글로벌 스크립트
 * - 고정 하단 바(.sv-bottom-bar) 존재 시 본문 여백 자동 확보 (DESIGN.md §4)
 * - 증시 전광판: REST 갱신·항목 재구성·변동 플래시·일시정지·마퀴 폭 정규화
 */
document.addEventListener( 'DOMContentLoaded', () => {
	// Tutor's default login fields only have placeholders. Keep names visible while typing.
	document.querySelectorAll( '#tutor-login-form input[name="log"], #tutor-login-form input[name="pwd"]' ).forEach( ( input ) => {
		const password = input.name === 'pwd';
		input.id = input.id || ( password ? 'sv-tutor-password' : 'sv-tutor-username' );
		input.autocomplete = password ? 'current-password' : 'username';
		if ( input.form.querySelector( `label[for="${ input.id }"]` ) ) return;
		const label = document.createElement( 'label' );
		label.className = 'sv-label';
		label.htmlFor = input.id;
		label.textContent = password ? '비밀번호' : '아이디 또는 이메일';
		( input.closest( '.tutor-input-field' ) || input ).before( label );
	} );

	const syncBottomBar = () => {
		const bars = [ ...document.querySelectorAll( '.sv-bottom-bar' ) ];
		const purchaseBar = bars.some( ( bar ) => bar.getClientRects().length && getComputedStyle( bar ).display !== 'none' );
		document.body.classList.toggle( 'sv-has-purchase-bar', purchaseBar );
		document.body.classList.toggle( 'sv-has-bottom-bar', purchaseBar );
		document.body.classList.toggle( 'sv-has-mobile-nav', !! document.querySelector( '.sv-mobile-nav' ) );
	};
	syncBottomBar();
	window.addEventListener( 'resize', syncBottomBar );
	new MutationObserver( syncBottomBar ).observe( document.body, { childList: true, subtree: true } );

	const menu = document.querySelector( '.sv-header__mobile-menu' );
	if ( menu ) {
		document.addEventListener( 'keydown', ( event ) => {
			if ( event.key === 'Escape' && menu.open ) {
				menu.open = false;
				menu.querySelector( 'summary' ).focus();
			}
		} );
		document.addEventListener( 'click', ( event ) => {
			if ( menu.open && ! menu.contains( event.target ) ) menu.open = false;
		} );
	}

	// 다크 / 라이트 테마 토글
	const initTheme = () => {
		const applyTheme = ( theme ) => {
			const isLight = theme === 'light';
			document.documentElement.setAttribute( 'data-theme', theme );
			document.documentElement.classList.toggle( 'light-theme', isLight );
			document.body.classList.toggle( 'light-theme', isLight );
			try {
				localStorage.setItem( 'sv_theme', theme );
			} catch ( e ) {}

			const label = isLight ? '다크 모드로 전환' : '라이트 모드로 전환';
			document.querySelectorAll( '.sv-theme-toggle' ).forEach( ( btn ) => {
				btn.setAttribute( 'aria-label', label );
				btn.setAttribute( 'title', label );
				btn.classList.toggle( 'is-light', isLight );
			} );
		};

		const current = document.documentElement.getAttribute( 'data-theme' ) || ( localStorage.getItem( 'sv_theme' ) || 'dark' );
		applyTheme( current );

		document.querySelectorAll( '.sv-theme-toggle' ).forEach( ( btn ) => {
			btn.addEventListener( 'click', () => {
				const active = document.documentElement.getAttribute( 'data-theme' ) === 'light' ? 'dark' : 'light';
				applyTheme( active );
			} );
		} );
	};
	initTheme();


	document.querySelectorAll( '.sv-ticker' ).forEach( ( ticker ) => {
		const track = ticker.querySelector( '.sv-ticker__track' );
		const pauseBtn = ticker.querySelector( '.sv-ticker__pause' );
		const lastPrices = {};

		if ( pauseBtn ) {
			pauseBtn.addEventListener( 'click', () => {
				const paused = ticker.classList.toggle( 'sv-ticker--paused' );
				pauseBtn.setAttribute( 'aria-pressed', String( paused ) );
				pauseBtn.setAttribute( 'aria-label', paused ? '전광판 재생' : '전광판 일시정지' );
				pauseBtn.textContent = paused ? '▶' : '⏸';
			} );
		}

		const renderItem = ( q ) => {
			const dir = q.changePct > 0 ? 'rise' : ( q.changePct < 0 ? 'fall' : 'flat' );
			const arrow = dir === 'rise' ? '▲' : ( dir === 'fall' ? '▼' : '' );
			const sign = q.changePct > 0 ? '+' : '';
			const price = Number( q.price ).toLocaleString( 'ko-KR', { minimumFractionDigits: 2 } );
			const prev = lastPrices[ q.symbol ];
			const flash = ( prev !== undefined && prev !== q.price )
				? ( dir === 'fall' ? ' sv-tick--flash-down' : ' sv-tick--flash-up' ) : '';
			lastPrices[ q.symbol ] = q.price;
			const esc = ( s ) => String( s ).replace( /[&<>"']/g, ( c ) => ( {
				'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
			}[ c ] ) );
			return `<span class="sv-tick sv-tick--${ dir }${ flash }" data-symbol="${ esc( q.symbol ) }">`
				+ `<span class="sv-tick__name">${ esc( q.label ) }</span> `
				+ `<span class="sv-tick__price sv-num">${ price }</span> `
				+ `<span class="sv-tick__chg sv-num">${ arrow } ${ sign }${ q.changePct.toFixed( 2 ) }%</span></span>`;
		};

		// 한 세트가 컨테이너의 2배 이상 되도록 복사본 수를 조정 — -50% 루프 정합성
		const normalizeCopies = ( setHtml ) => {
			track.innerHTML = setHtml + setHtml;
			const setWidth = track.scrollWidth / 2;
			if ( setWidth <= 0 ) return;
			let copies = Math.max( 2, Math.ceil( ( ticker.clientWidth * 2 ) / setWidth ) );
			if ( copies % 2 ) copies += 1;   // -50% 경계 정합을 위해 짝수 유지
			track.innerHTML = setHtml.repeat( copies );
		};

		const refresh = async () => {
			try {
				const api = ( window.svSettings && window.svSettings.tickerApi ) || '/wp-json/sv/v1/ticker';
				const res = await fetch( api );
				if ( ! res.ok ) throw new Error( res.status );
				const body = await res.json();
				const items = Array.isArray( body ) ? body : ( body.items || [] );
				if ( ! items.length ) throw new Error( 'empty' );
				ticker.classList.remove( 'sv-ticker--failed' );
				normalizeCopies( items.map( renderItem ).join( '' ) );
			} catch ( e ) {
				ticker.classList.add( 'sv-ticker--failed' );
			}
		};

		// 초기 렌더 후 폭 정규화(서버 마크업 2회 반복 기준) + 60초 주기 갱신
		if ( track && track.children.length ) {
			const half = Math.ceil( track.children.length / 2 );
			const setHtml = [ ...track.children ].slice( 0, half ).map( ( c ) => c.outerHTML ).join( '' );
			normalizeCopies( setHtml );
		}
		setInterval( refresh, 60000 );
		if ( ticker.dataset.refresh === '1' ) refresh();
	} );

	// 외부 위젯(.sv-widget) 공통 실패 감지
	// - 8초 내 iframe 미생성 → 폴백 표시
	// - 지연 생성된 iframe은 MutationObserver로 감지해 폴백 해제(복구)
	// - iframe 로드 error 이벤트도 실패로 처리
	document.querySelectorAll( '.sv-widget' ).forEach( ( w ) => {
		const sync = () => {
			const ifr = w.querySelector( 'iframe' );
			w.classList.toggle( 'sv-widget--failed', ! ifr );
			if ( ifr && ! ifr.dataset.svWatched ) {
				ifr.dataset.svWatched = '1';
				ifr.addEventListener( 'error', () => w.classList.add( 'sv-widget--failed' ) );
			}
		};
		setTimeout( sync, 8000 );
		new MutationObserver( sync ).observe( w, { childList: true, subtree: true } );
	} );
} );

// Live auto-scrolling ticker for financial news feed
document.addEventListener( 'DOMContentLoaded', () => {
	const initLiveNews = () => {
		const list = document.querySelector( '.sv-news__list' );
		if ( ! list || list.dataset.svLiveInit ) return;
		list.dataset.svLiveInit = 'true';

		let isPaused = false;
		let pauseTimeout = null;

		const pause = () => {
			isPaused = true;
			if ( pauseTimeout ) clearTimeout( pauseTimeout );
		};
		const resume = ( delay = 0 ) => {
			if ( pauseTimeout ) clearTimeout( pauseTimeout );
			if ( delay > 0 ) {
				pauseTimeout = setTimeout( () => { isPaused = false; }, delay );
			} else {
				isPaused = false;
			}
		};

		list.addEventListener( 'mouseenter', pause );
		list.addEventListener( 'mouseleave', () => resume( 500 ) );
		list.addEventListener( 'focusin', pause );
		list.addEventListener( 'focusout', () => resume( 500 ) );
		list.addEventListener( 'wheel', () => { pause(); resume( 2500 ); }, { passive: true } );
		list.addEventListener( 'touchstart', pause, { passive: true } );
		list.addEventListener( 'touchend', () => resume( 3000 ), { passive: true } );

		let lastTime = ( typeof performance !== 'undefined' && performance.now ) ? performance.now() : Date.now();
		const step = ( now ) => {
			const delta = now - lastTime;
			lastTime = now;

			if ( ! isPaused && typeof window.matchMedia === 'function' && ! window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
				if ( list.scrollHeight > list.clientHeight + 10 ) {
					// 1초에 약 20px씩 천천히 위로 스크롤 (읽기 편안한 속도)
					list.scrollTop += ( delta * 0.02 );
					if ( list.scrollTop >= ( list.scrollHeight - list.clientHeight - 2 ) ) {
						// 끝에 도달하면 2초간 멈춘 후 상단으로 리셋
						pause();
						setTimeout( () => {
							list.scrollTo( { top: 0, behavior: 'smooth' } );
							setTimeout( () => resume(), 1200 );
						}, 2000 );
					}
				}
			}
			if ( typeof requestAnimationFrame !== 'undefined' ) {
				requestAnimationFrame( step );
			}
		};
		if ( typeof requestAnimationFrame !== 'undefined' ) {
			requestAnimationFrame( step );
		}
	};

	initLiveNews();
	const newsWrap = document.querySelector( '.sv-news' );
	if ( newsWrap && typeof MutationObserver !== 'undefined' ) {
		new MutationObserver( () => {
			const list = document.querySelector( '.sv-news__list' );
			if ( list && ! list.dataset.svLiveInit ) initLiveNews();
		} ).observe( newsWrap, { childList: true } );
	}
} );

// RSS headlines retain the publisher's title/date; refresh without disturbing focus.
document.addEventListener( 'DOMContentLoaded', () => {
	const news = document.querySelector( '.sv-news' );
	if ( ! news ) return;
	const refresh = async () => {
		if ( news.contains( document.activeElement ) || document.hidden ) return;
		try {
			const response = await fetch( window.svSettings.apiBase + 'news' );
			if ( ! response.ok ) return;
			const data = await response.json();
			if ( news.contains( document.activeElement ) || document.hidden ) return;
			if ( typeof data.html === 'string' ) news.innerHTML = data.html;
		} catch ( error ) { /* Keep dated headlines available until the next refresh. */ }
	};
	setInterval( refresh, 300000 );
	if ( news.dataset?.refresh === '1' ) refresh();
} );
