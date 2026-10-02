/** Public catalog combobox. Native GET search remains available without JS. */
(() => {
  const input = document.getElementById('sv-header-search');
  const panel = document.getElementById('sv-search-hints');
  const list = document.getElementById('sv-search-suggestions');
  const status = document.getElementById('sv-search-status');
  if (!input || !panel || !list || !status || !window.svSettings) return;
  const form = input.form;
  let timer, controller, generation = 0, composing = false, active = -1;
  input.setAttribute('role', 'combobox');
  input.setAttribute('aria-autocomplete', 'list');
  input.setAttribute('aria-controls', list.id);
  input.setAttribute('aria-expanded', 'false');
  input.setAttribute('autocomplete', 'off');
  const options = () => [...list.querySelectorAll('[role="option"]')];
  function cancel() {
    clearTimeout(timer);
    controller?.abort();
    generation++;
  }
  function close() {
    cancel(); panel.hidden = true; list.replaceChildren(); active = -1;
    input.setAttribute('aria-expanded', 'false');
    input.removeAttribute('aria-activedescendant');
  }
  function show(message) {
    panel.hidden = false; status.textContent = message;
    input.setAttribute('aria-expanded', 'true');
  }
  function select(index) {
    const links = options(); active = index;
    links.forEach((link, i) => link.setAttribute('aria-selected', String(i === index)));
    if (links[index]) {
      input.setAttribute('aria-activedescendant', links[index].id);
      links[index].scrollIntoView({block: 'nearest'});
    } else input.removeAttribute('aria-activedescendant');
  }
  async function load(term, version) {
    controller = new AbortController();
    const signal = controller.signal;
    show('검색 후보를 찾고 있어요.');
    try {
      const url = new URL('search-suggestions', svSettings.apiBase);
      url.searchParams.set('term', term);
      const response = await fetch(url, {signal, credentials: 'same-origin', cache: 'no-store'});
      if (!response.ok) throw new Error('Search unavailable');
      const data = await response.json();
      if (version !== generation || signal.aborted) return;
      const fragment = document.createDocumentFragment();
      for (const item of (Array.isArray(data.items) ? data.items : []).slice(0, 6)) {
        if (typeof item.title !== 'string' || typeof item.url !== 'string' || !['강의', '전자책'].includes(item.type)) continue;
        let destination;
        try { destination = new URL(item.url); } catch { continue; }
        if (destination.origin !== location.origin || !['http:', 'https:'].includes(destination.protocol)) continue;
        const row = document.createElement('li'); row.setAttribute('role', 'presentation');
        const link = document.createElement('a');
        link.id = `sv-search-option-${fragment.childNodes.length}`;
        link.href = destination.href; link.tabIndex = -1;
        link.setAttribute('role', 'option'); link.setAttribute('aria-selected', 'false');
        const type = document.createElement('span'); type.className = 'sv-search-hints__type'; type.textContent = item.type;
        const title = document.createElement('span'); title.textContent = item.title;
        link.append(type, title); row.append(link); fragment.append(row);
      }
      list.replaceChildren(fragment); active = -1;
      show(options().length ? `${options().length}개의 후보 · 방향키로 선택할 수 있어요.` : '검색 후보가 없어요. 검색 버튼으로 전체 결과를 확인해 보세요.');
    } catch (error) {
      if (signal.aborted || version !== generation) return;
      list.replaceChildren(); show('후보를 불러오지 못했어요. 검색 버튼으로 검색해 주세요.');
    }
  }
  function schedule() {
    close();
    const term = input.value.trim();
    if (composing || [...term].length < 2 || [...term].length > 60) return;
    const version = generation;
    timer = setTimeout(() => load(term, version), 250);
  }
  input.addEventListener('input', schedule);
  input.addEventListener('focus', schedule);
  input.addEventListener('compositionstart', () => { composing = true; close(); });
  input.addEventListener('compositionend', () => { composing = false; schedule(); });
  input.addEventListener('keydown', event => {
    if (composing || event.isComposing) return;
    if (event.key === 'Escape') { event.preventDefault(); close(); return; }
    const links = options();
    if (panel.hidden || !links.length) return;
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
      event.preventDefault();
      const step = event.key === 'ArrowDown' ? 1 : -1;
      select(active < 0 ? (step > 0 ? 0 : links.length - 1) : (active + step + links.length) % links.length);
    } else if (event.key === 'Enter' && active >= 0) {
      event.preventDefault(); location.assign(links[active].href);
    } else if (event.key === 'Tab') close();
  });
  list.addEventListener('pointerdown', event => { if (event.target.closest('[role="option"]')) event.preventDefault(); });
  input.addEventListener('blur', close);
  form.addEventListener('submit', close);
  document.addEventListener('pointerdown', event => { if (!form.contains(event.target)) close(); });
})();
