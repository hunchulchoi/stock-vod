const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('/private/tmp/stock-vod-ux/browser/node_modules/playwright');
const script = path.join(__dirname, '../wp-content/plugins/stock-vod-core/assets/player-recovery.js');
const css = path.join(__dirname, '../wp-content/themes/stock-vod/assets/player-recovery.css');
const source = 'https://vimeo.com/345199890';
const embed = 'https://player.vimeo.com/video/345199890';
async function fixture(browser, width = 390, mode = 'pending', native = false) {
 const page = await browser.newPage({ viewport: { width, height: 1000 } });
 await page.route('https://player.vimeo.com/**', route => route.fulfill({ body: '<html><body>controlled player</body></html>', contentType: 'text/html' }));
 await page.clock.install();
 await page.setContent(`<html><body style="margin:16px;background:#0B0E14"><div class="${native ? 'tutor-video-player-wrapper' : 'sv-lightbox__dialog'}"><iframe title="강의 영상" src="${embed}" style="width:100%;height:220px"></iframe>${native ? '' : `<div class="sv-lightbox__source"><a href="${source}">Vimeo 원본 보기</a></div>`}</div></body></html>`);
 await page.evaluate(({ mode, native, source }) => {
  window.svPlayerRecovery = native ? { source: { url: source, author: 'candlemaster' }, sources: [source] } : { sources: [source] };
  window.mockPlayers = [];
  window.Vimeo = { Player: class {
   constructor(frame) { this.frame = frame; this.events = {}; window.mockPlayers.push(this); }
   on(event, fn) { (this.events[event] ||= new Set()).add(fn); }
   off(event, fn) { this.events[event]?.delete(fn); }
   ready() { return mode === 'ready' ? Promise.resolve() : mode === 'reject' ? Promise.reject(new Error('private internal error')) : new Promise(() => {}); }
   emit(event, data) { this.events[event]?.forEach(fn => fn(data)); }
  }};
 }, { mode, native, source });
 await page.addStyleTag({ path: css });
 await page.addScriptTag({ path: script });
 return page;
}
(async () => {
 const browser = await chromium.launch({ executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: true });
 try {
  // TDD: loading an absent recovery asset fails before implementation.
  assert(fs.existsSync(script), 'player recovery implementation is missing');
  for (const width of [390, 768, 1440]) {
   const page = await fixture(browser, width);
   const box = page.locator('.sv-player-recovery');
   assert.equal(await box.isVisible(), false);
   await page.clock.fastForward(16000);
   await box.waitFor({ state: 'visible' });
   assert.match(await box.innerText(), /연결이 지연/);
   const link = box.getByRole('link', { name: 'Vimeo 원본 보기' });
   assert.equal(await link.getAttribute('href'), source);
   assert.equal(await link.getAttribute('rel'), 'noopener noreferrer');
   assert((await link.boundingBox()).height >= 48);
   const retry = box.getByRole('button', { name: '다시 시도' });
   await retry.click();
   assert.equal(await box.isVisible(), false);
   assert.equal(await page.locator('iframe').getAttribute('src'), embed);
   await page.evaluate(() => window.mockPlayers[0].emit('error', { message: 'stale error' }));
   assert.equal(await box.isVisible(), false, 'old player callback must not alter a retried player');
   await page.evaluate(() => window.mockPlayers.at(-1).emit('error', { name: 'PrivacyError', message: '<script>private</script>' }));
   await box.waitFor({ state: 'visible' });
   assert.match(await box.innerText(), /영상을 불러오지 못/);
   assert(!/private|script|PrivacyError/.test(await box.innerText()), 'raw provider errors must not leak');
   await page.evaluate(() => window.mockPlayers.at(-1).emit('playing'));
   assert.equal(await box.isVisible(), false);
   await page.evaluate(() => document.querySelector('iframe').removeAttribute('src'));
   await page.evaluate(() => window.mockPlayers.at(-1).emit('error'));
   assert.equal(await page.locator('.sv-player-recovery').count(), 0, 'close clears panel and stale callbacks');
   assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false);
   await page.close();
   console.log('PASS', width, 'timeout, Korean error, retry, recovery, stale events and responsive controls');
  }
  const healthy = await fixture(browser, 390, 'ready', true);
  await healthy.clock.fastForward(16000);
  assert.equal(await healthy.locator('.sv-player-recovery').isVisible(), false, 'ready without autoplay is healthy');
  await healthy.evaluate(() => window.mockPlayers[0].emit('error'));
  assert.equal(await healthy.locator('.sv-player-recovery a').getAttribute('href'), source);
  await healthy.close();
  const rejected = await fixture(browser, 390, 'reject', true);
  await rejected.locator('.sv-player-recovery').waitFor({ state: 'visible' });
  assert.match(await rejected.locator('.sv-player-recovery').innerText(), /영상을 불러오지 못/);
  await rejected.close();
  const paid = await fixture(browser, 390, 'pending', true);
  await paid.evaluate(() => { window.svPlayerRecovery.source = null; document.querySelector('iframe').src = 'https://player.vimeo.com/video/999999'; });
  await paid.clock.fastForward(16000);
  assert.equal(await paid.locator('.sv-player-recovery').count(), 0, 'unverified/private videos cannot acquire public source links');
  await paid.close();
  const forged = await fixture(browser);
  await forged.evaluate(() => { document.querySelector('.sv-lightbox__source a').href = 'https://vimeo.com/999999'; document.querySelector('iframe').src = 'https://player.vimeo.com/video/999999'; });
  await forged.clock.fastForward(16000);
  assert.equal(await forged.locator('.sv-player-recovery').count(), 0, 'a matching iframe/source pair still needs server-approved public metadata');
  await forged.close();
  const blocked = await fixture(browser, 390, 'pending');
  await blocked.evaluate(() => { window.Vimeo = null; document.querySelector('iframe').removeAttribute('src'); });
  await blocked.evaluate(() => document.querySelector('iframe').setAttribute('src', 'https://player.vimeo.com/video/345199890'));
  await blocked.clock.fastForward(16000);
  await blocked.locator('.sv-player-recovery').waitFor({ state: 'visible' });
  assert.match(await blocked.locator('.sv-player-recovery').innerText(), /연결이 지연/);
  await blocked.close();
  console.log('PASS ready without autoplay, readiness error, native source, private source exclusion and blocked SDK');
  if (process.env.SV_BASE_URL) {
   const live = await browser.newPage();
   await live.goto(process.env.SV_BASE_URL + '/courses/public-vimeo-345199890/', { waitUntil: 'domcontentloaded' });
   assert(await live.locator('iframe[src*="player.vimeo.com/video/345199890"]').count() > 0);
   await live.locator('.sv-player-recovery').waitFor({ state: 'attached' });
   assert.equal(await live.evaluate(() => window.svPlayerRecovery.source.url), source);
   await live.goto(process.env.SV_BASE_URL + '/courses/public-vimeo-345199890/lessons/' + encodeURIComponent('캔들매매의-배경과-원리') + '/', { waitUntil: 'domcontentloaded' });
   assert.equal(await live.evaluate(() => window.svPlayerRecovery.source.url), source);
   assert(await live.locator('iframe[src*="player.vimeo.com/video/345199890"]').count() > 0);
   await live.locator('.sv-player-recovery').waitFor({ state: 'attached' });
   console.log('PASS actual Tutor iframe and deployed recovery integration (actual video playback not asserted)');
   await live.close();
  }
 } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exit(1); });
