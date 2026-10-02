const assert = require('node:assert/strict');
const { chromium } = require('/private/tmp/stock-vod-ux/browser/node_modules/playwright');
const base = process.env.SV_BASE_URL || 'http://localhost:8080';
(async () => {
 const browser = await chromium.launch({executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',headless:true});
 try {
  for (const width of [390,768,1440]) {
   const page = await browser.newPage({viewport:{width,height:1000}});
   await page.goto(base, {waitUntil:'domcontentloaded'});
   const input = page.locator('#sv-header-search');
   await input.fill('차트');
   const options = page.locator('#sv-search-suggestions [role=option]');
   await options.first().waitFor({timeout:10000});
   assert(await options.count() <= 6);
   const destination = await options.first().getAttribute('href');
   assert(await options.first().evaluate(e=>e.getBoundingClientRect().height>=48));
   assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
   await input.press('ArrowUp');
   assert.equal(await input.getAttribute('aria-activedescendant'), await options.last().getAttribute('id'));
   await input.press('Escape');
   await input.fill('차트  '); await options.first().waitFor();
   await input.press('ArrowDown');
   assert.equal(await input.getAttribute('aria-activedescendant'),await options.first().getAttribute('id'));
   await input.press('Escape');
   assert.equal(await input.getAttribute('aria-expanded'),'false');
   await input.fill('차트 '); await options.first().waitFor();
   await input.press('ArrowDown'); await input.press('Enter');
   await page.waitForURL(destination);
   console.log('PASS actual suggestions, keyboard navigation, detail link, touch height, overflow',width);
   await page.close();
  }
  const page = await browser.newPage();
  await page.goto(base,{waitUntil:'domcontentloaded'});
  let requests=0;
  await page.route('**/search-suggestions?*', async route => {
   requests++;
   const term=new URL(route.request().url()).searchParams.get('term');
   if(term==='오류') return route.fulfill({status:500,body:'{}'});
   if(term==='이전') await new Promise(r=>setTimeout(r,700));
   await route.fulfill({json:{items:[{id:1,type:'전자책',title:term==='<img' ? '<img src=x onerror=alert(1)>' : term+' 후보',url:base+'/shop/'}]}});
  });
  const input=page.locator('#sv-header-search');
  await input.dispatchEvent('compositionstart'); await input.fill('한글'); await page.waitForTimeout(400);
  assert.equal(requests,0);
  await input.dispatchEvent('compositionend'); await page.locator('[role=option]').waitFor();
  assert.equal(requests,1);
  await input.fill('이전'); await page.waitForTimeout(300); await input.fill('최근');
  await page.locator('[role=option]').filter({hasText:'최근 후보'}).waitFor(); await page.waitForTimeout(900);
  assert.equal(await page.locator('[role=option]').textContent(),'전자책최근 후보');
  await input.fill('<img'); await page.locator('[role=option]').filter({hasText:'<img src='}).waitFor();
  assert.equal(await page.locator('#sv-search-suggestions img').count(),0);
  await input.fill('오류'); await page.locator('#sv-search-status').filter({hasText:'검색 버튼'}).waitFor();
  await input.press('Enter'); await page.waitForURL(url=>url.searchParams.get('s')==='오류');
  console.log('PASS IME, stale requests, safe text, failure preserves full search');
  await page.close();
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exit(1)});
