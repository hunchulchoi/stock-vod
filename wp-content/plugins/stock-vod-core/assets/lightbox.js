/**
 * 무료 특강 라이트박스 (TASK-0303, DESIGN.md §5)
 * - 카드 클릭 → 페이지 이동 없이 iframe 영상 즉시 재생
 * - Esc·오버레이·닫기 버튼으로 닫고 재생 중지(iframe 제거)
 * - 포커스 트랩 유지, 닫은 뒤 원래 카드로 포커스 복귀
 * - 주의: 영상 iframe에 포커스가 들어가면 외부 도메인이라 Esc가 부모에 전달되지
 *   않음(브라우저 한계) — 닫기 버튼은 항상 보이게 유지한다.
 */
document.addEventListener( 'DOMContentLoaded', () => {
	document.querySelectorAll( '.sv-courses' ).forEach( ( section ) => {
		const lb      = section.querySelector( '.sv-lightbox' );
		const frame   = lb && lb.querySelector( 'iframe' );
		const titleEl = lb && lb.querySelector( '.sv-lightbox__title' );
		const dialog  = lb && lb.querySelector( '.sv-lightbox__dialog' );
		if ( ! lb || ! frame || ! dialog ) return;

		let lastFocus = null;

		const open = ( card ) => {
			lastFocus = card;
			frame.src = card.dataset.video;
			titleEl.textContent = card.dataset.title || '';
			lb.hidden = false;
			document.body.style.overflow = 'hidden';
			lb.querySelector( '.sv-lightbox__close' ).focus();
		};

		const close = () => {
			lb.hidden = true;
			frame.removeAttribute( 'src' );   // 재생 중지
			document.body.style.overflow = '';
			if ( lastFocus ) lastFocus.focus();
		};

		section.querySelectorAll( '.sv-card--course' ).forEach( ( card ) =>
			card.addEventListener( 'click', () => card.dataset.video && open( card ) )
		);

		lb.addEventListener( 'click', ( e ) => {
			if ( e.target.closest( '[data-lb-close]' ) ) close();
		} );

		document.addEventListener( 'keydown', ( e ) => {
			if ( lb.hidden ) return;
			if ( e.key === 'Escape' ) { close(); return; }
			if ( e.key !== 'Tab' ) return;
			// 포커스 트랩
			const focusables = dialog.querySelectorAll( 'button, iframe, [tabindex]:not([tabindex="-1"])' );
			if ( ! focusables.length ) return;
			const first = focusables[ 0 ];
			const last  = focusables[ focusables.length - 1 ];
			if ( e.shiftKey && document.activeElement === first ) { last.focus(); e.preventDefault(); }
			else if ( ! e.shiftKey && document.activeElement === last ) { first.focus(); e.preventDefault(); }
		} );
	} );
} );
