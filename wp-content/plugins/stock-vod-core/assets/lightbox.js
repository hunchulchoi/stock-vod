/**
 * 공용 라이트박스 + LMS 게이트 (TASK-0303/0404/0405, DESIGN.md §5)
 * - [data-video] 직접 재생(공개 무료 영상) / [data-lesson-id]는 서버 게이트
 *   POST /sv/v1/lesson-open 으로 권한·일일 한도 판정 후 URL 발급 — 유료 영상
 *   URL은 DOM에 노출되지 않는다
 * - Esc·오버레이·닫기 버튼으로 닫고 재생 중지, 포커스 트랩, 포커스 복귀
 * - "수강 완료로 표시" → POST /sv/v1/progress → 행에 완료 표시 + 진도율 갱신
 * - 주의: 영상 iframe에 포커스가 들어가면 외부 도메인이라 Esc가 부모에 전달되지
 *   않음(브라우저 한계) — 닫기 버튼은 항상 보이게 유지한다.
 */
document.addEventListener( 'DOMContentLoaded', () => {
	const lb      = document.querySelector( '.sv-lightbox' );
	const frame   = lb && lb.querySelector( 'iframe' );
	const frameW  = lb && lb.querySelector( '.sv-lightbox__frame' );
	const titleEl = lb && lb.querySelector( '.sv-lightbox__title' );
	const notice  = lb && lb.querySelector( '.sv-lightbox__notice' );
	const doneBtn = lb && lb.querySelector( '.sv-lightbox__done' );
	const dialog  = lb && lb.querySelector( '.sv-lightbox__dialog' );
	const source  = lb && lb.querySelector( '.sv-lightbox__source' );
	if ( ! lb || ! frame || ! dialog ) return;

	const cfg = window.svSettings || {};
	let lastFocus = null;
	let curLesson = 0;
	const setSource = ( trigger ) => {
		if ( ! source ) return;
		const url = trigger && trigger.dataset.sourceUrl;
		const valid = typeof url === 'string' && /^https:\/\/vimeo\.com\/[0-9]+$/.test( url );
		source.hidden = ! valid;
		const link = source.querySelector( 'a' );
		if ( valid ) link.href = url;
		else link.removeAttribute( 'href' );
		source.querySelector( '.sv-lightbox__publisher' ).textContent = valid ? `원본 제작: ${ trigger.dataset.sourceAuthor || 'Vimeo 공개 영상' }` : '';
	};

	const api = ( path, body ) => fetch( cfg.apiBase + path, {
		method: 'POST',
		headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce || '' },
		body: JSON.stringify( body ),
	} ).then( ( r ) => r.json() );

	const open = ( trigger, video ) => {
		lastFocus = trigger;
		setSource( trigger );
		frame.src = video;
		frameW.hidden = false;
		notice.hidden = true;
		titleEl.textContent = trigger.dataset.title || '';
		lb.hidden = false;
		document.body.style.overflow = 'hidden';
		lb.querySelector( '.sv-lightbox__close' ).focus();
	};

	const openDenied = ( trigger, msg, resetAt ) => {
		lastFocus = trigger;
		setSource( null );
		frame.removeAttribute( 'src' );
		frameW.hidden = true;
		notice.textContent = msg + ( resetAt ? ` 다음 강의는 ${ new Date( resetAt ).toLocaleString( 'ko-KR' ) }에 열립니다.` : '' );
		notice.hidden = false;
		titleEl.textContent = trigger.dataset.title || '';
		lb.hidden = false;
		document.body.style.overflow = 'hidden';
		lb.querySelector( '.sv-lightbox__close' ).focus();
	};

	const close = () => {
		lb.hidden = true;
		frame.removeAttribute( 'src' );   // 재생 중지
		document.body.style.overflow = '';
		curLesson = 0;
		setSource( null );
		if ( lastFocus ) lastFocus.focus();
	};

	document.addEventListener( 'click', async ( e ) => {
		const t = e.target.closest( '[data-video], [data-lesson-id]' );
		if ( ! t ) return;

		if ( t.dataset.video ) {            // 무료 맛보기 등 공개 영상
			curLesson = +t.dataset.lessonId || 0;
			doneBtn.hidden = ! ( cfg.loggedIn && curLesson );
			open( t, t.dataset.video );
			return;
		}
		if ( t.dataset.lessonId ) {         // 유료 강의 — 서버 게이트
			const res = await api( 'lesson-open', { lesson_id: +t.dataset.lessonId } );
			if ( res && res.ok ) {
				curLesson = res.lesson_id;
				doneBtn.hidden = ! cfg.loggedIn;
				open( t, res.video );
				if ( res.title ) titleEl.textContent = res.title;
			} else {
				openDenied( t, ( res && res.message ) || '이용할 수 없습니다.', res && res.reset_at );
			}
		}
	} );

	// 수강 완료 표시 → 진도율·행 배지 갱신
	doneBtn.addEventListener( 'click', async () => {
		if ( ! curLesson ) return;
		const lid = curLesson;   // 응답 도착 전 다른 강의로 바뀔 수 있어 고정
		doneBtn.disabled = true;
		const res = await api( 'progress', { lesson_id: lid } ).catch( () => null );
		doneBtn.disabled = false;
		if ( res && res.ok ) {
			document.querySelectorAll( `[data-lesson-id="${ lid }"]` ).forEach( ( el ) => {
				el.classList.add( 'sv-lesson--done' );
				const meta = el.querySelector( '.sv-lesson__meta' );
				if ( meta && ! meta.querySelector( '.sv-badge--done' ) ) {
					meta.insertAdjacentHTML( 'afterbegin', '<span class="sv-badge sv-badge--done">✓ 완료</span>' );
				}
			} );
			const bar = document.querySelector( '.sv-progress' );
			if ( bar && res.pct !== undefined ) {
				bar.setAttribute( 'aria-valuenow', res.pct );
				bar.querySelector( '.sv-progress__bar' ).style.width = res.pct + '%';
				bar.querySelector( '.sv-progress__pct' ).textContent = res.pct + '%';
			}
		}
	} );

	lb.addEventListener( 'click', ( e ) => {
		if ( e.target.closest( '[data-lb-close]' ) ) close();
	} );

	document.addEventListener( 'keydown', ( e ) => {
		if ( lb.hidden ) return;
		if ( e.key === 'Escape' ) { close(); return; }
		if ( e.key !== 'Tab' ) return;
		const focusables = [ ...dialog.querySelectorAll( 'button, a[href], iframe, [tabindex]:not([tabindex="-1"])' ) ].filter( ( el ) => el.getClientRects().length && ! el.disabled );
		if ( ! focusables.length ) return;
		const first = focusables[ 0 ];
		const last  = focusables[ focusables.length - 1 ];
		if ( e.shiftKey && document.activeElement === first ) { last.focus(); e.preventDefault(); }
		else if ( ! e.shiftKey && document.activeElement === last ) { first.focus(); e.preventDefault(); }
	} );
} );
