/** Verified public Vimeo recovery; never derives an original URL from a private embed. */
(() => {
 'use strict';
 const start = () => {
  const sessions = new Map();
  const timeoutMs = 15000;
  const publicId = url => typeof url === 'string' && /^https:\/\/vimeo\.com\/(\d+)$/.exec(url)?.[1];
  const frameId = frame => /^https:\/\/player\.vimeo\.com\/video\/(\d+)(?:[?].*)?$/.exec(frame.getAttribute('src') || '')?.[1];
  const sourceFor = frame => {
   const modal = frame.closest('.sv-lightbox');
   if (modal && modal.hidden) return null;
   const dialog = frame.closest('.sv-lightbox__dialog');
   const link = dialog?.querySelector('.sv-lightbox__source:not([hidden]) a[href]');
   const url = dialog ? link?.getAttribute('href') : window.svPlayerRecovery?.source?.url;
   const approved = dialog ? window.svPlayerRecovery?.sources?.includes(url) : url === window.svPlayerRecovery?.source?.url;
   return approved && publicId(url) === frameId(frame) && publicId(url) ? url : null;
  };
  const stop = session => {
   session.active = false;
   clearTimeout(session.timer);
   clearInterval(session.sdkTimer);
   if (session.player) {
    Object.entries(session.handlers).forEach(([event, handler]) => session.player.off(event, handler));
   }
   session.panel.remove();
   sessions.delete(session.frame);
  };
  const attach = (frame, source, retry = false) => {
   const src = frame.getAttribute('src');
   const session = { frame, src, source, active: true, player: null, handlers: {} };
   const panel = document.createElement('div');
   panel.className = 'sv-player-recovery';
   panel.hidden = true;
   const message = document.createElement('p');
   message.setAttribute('role', 'status');
   message.setAttribute('aria-live', 'polite');
   const help = document.createElement('p');
   help.className = 'sv-player-recovery__help';
   help.textContent = '다시 시도하거나 Vimeo 원본에서 확인해 주세요. 외부 영상의 공개 설정이나 연결 환경에 따라 재생이 제한될 수 있습니다.';
   const actions = document.createElement('div');
   actions.className = 'sv-player-recovery__actions';
   const button = document.createElement('button');
   button.type = 'button';
   button.textContent = '다시 시도';
   const link = document.createElement('a');
   link.href = source;
   link.target = '_blank';
   link.rel = 'noopener noreferrer';
   link.textContent = 'Vimeo 원본 보기';
   actions.append(button, link);
   panel.append(message, help, actions);
   const container = frame.closest('.sv-lightbox__frame') || frame.closest('.tutor-video-player-wrapper') || frame.closest('.tutor-course-thumbnail') || frame.parentElement;
   container.after(panel);
   session.panel = panel;
   sessions.set(frame, session);
   const current = () => session.active && frame.isConnected && frame.getAttribute('src') === src && sourceFor(frame) === source;
   const hide = () => {
    if (!current()) return;
    clearTimeout(session.timer);
    panel.hidden = true;
   };
   const show = text => {
    if (!current()) return;
    clearTimeout(session.timer);
    message.textContent = text;
    panel.hidden = false;
   };
   session.timer = setTimeout(() => {
    clearInterval(session.sdkTimer);
    show('영상 연결이 지연되고 있습니다.');
   }, timeoutMs);
   button.addEventListener('click', () => {
    if (!current()) return;
    stop(session);
    // Keep Tutor's original iframe and its learning/progress integration intact.
    frame.setAttribute('src', src);
    attach(frame, source, true);
   });
   const bind = () => {
    if (!current() || !window.Vimeo?.Player) return false;
    clearInterval(session.sdkTimer);
    try {
     session.player = new window.Vimeo.Player(frame);
     session.handlers = {
      error: () => show('영상을 불러오지 못했습니다.'),
      loaded: hide,
      playing: hide,
     };
     Object.entries(session.handlers).forEach(([event, handler]) => session.player.on(event, handler));
     // A ready embed awaiting a manual play is healthy; do not require autoplay.
     // On retry the SDK may reuse an already-ready instance; await new loaded/playing instead.
     if (!retry) session.player.ready().then(hide, () => show('영상을 불러오지 못했습니다.'));
    } catch (_) { show('영상을 불러오지 못했습니다.'); }
    return true;
   };
   if (!bind()) session.sdkTimer = setInterval(bind, 250);
  };
  const scan = () => {
   sessions.forEach(session => {
    if (!session.frame.isConnected || session.frame.getAttribute('src') !== session.src || sourceFor(session.frame) !== session.source) stop(session);
   });
   document.querySelectorAll('iframe[src]').forEach(frame => {
    const source = sourceFor(frame);
    if (source && !sessions.has(frame)) attach(frame, source);
   });
  };
  const observer = new MutationObserver(scan);
  observer.observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['src', 'href', 'hidden'] });
  scan();
  window.addEventListener('pagehide', () => {
   observer.disconnect();
   sessions.forEach(stop);
  }, { once: true });
 };
 if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true });
 else start();
})();
