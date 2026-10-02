const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const {chromium}=require('/private/tmp/stock-vod-ux/browser/node_modules/playwright');
const base=process.env.SV_BASE_URL||'http://localhost:8080';
const rows=JSON.parse(fs.readFileSync(path.join(__dirname,'assets/public-vimeo/catalog.json'),'utf8'));
(async()=>{const browser=await chromium.launch({executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',headless:true});try{
 for(const width of [390,768,1440]){
  const page=await browser.newPage({viewport:{width,height:1000}});
  await page.goto(base,{waitUntil:'domcontentloaded'});
  for(const row of rows){
   const card=page.locator(`.sv-card[data-source-url="${row.source_url}"]`);
   assert.equal(await card.count(),1);assert.match(await card.innerText(),new RegExp(row.title.replace(/[.*+?^${}()|[\]\\]/g,'\\$&')));
   const image=card.locator('img');await image.scrollIntoViewIfNeeded();
   await page.waitForFunction(e=>e.complete&&e.naturalWidth>0,await image.elementHandle(),{timeout:15000});
   await card.click();const modal=page.locator('.sv-lightbox');
   assert.equal(await modal.isVisible(),true);
   assert.equal(await modal.locator('iframe').getAttribute('src'),`https://player.vimeo.com/video/${row.video_id}`);
   assert.match(await modal.locator('.sv-lightbox__publisher').innerText(),new RegExp(row.author));
   assert.equal(await modal.locator('.sv-lightbox__done').isVisible(),false,'visitor cannot see a completion action');
   const original=modal.locator('.sv-lightbox__source').getByRole('link',{name:'Vimeo 원본 보기'});assert.equal(await original.getAttribute('href'),row.source_url);
   assert((await original.boundingBox()).height>=48);
   const focusables=modal.locator('a:visible,button:visible:not([disabled])');await focusables.last().focus();await page.keyboard.press('Tab');assert(await modal.locator('.sv-lightbox__close').evaluate(e=>e===document.activeElement));
   await page.keyboard.press('Escape');assert.equal(await modal.isVisible(),false);assert.equal(await modal.locator('iframe').getAttribute('src'),null);
  }
  assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false);
  await page.goto(base+'/courses/',{waitUntil:'domcontentloaded'});
  assert.equal(await page.locator('.sv-video-source--compact').count(),4);
  assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false);
  if(process.env.SV_SCREENSHOT_DIR){fs.mkdirSync(process.env.SV_SCREENSHOT_DIR,{recursive:true});await page.screenshot({path:path.join(process.env.SV_SCREENSHOT_DIR,`vimeo-courses-${width}.png`),fullPage:true});}
  for(const row of rows){
   await page.goto(base+'/courses/public-vimeo-'+row.video_id+'/',{waitUntil:'domcontentloaded'});
   assert.match(await page.locator('#content').innerText(),/공개 영상 안내/);
   assert.equal(await page.locator('.sv-video-source:not(.sv-video-source--compact)').count(),1);
   assert.equal(await page.locator('.sv-curriculum [data-video]').count(),1);
   assert.equal(await page.locator('.sv-curriculum [data-lesson-id]').getAttribute('data-source-url'),row.source_url);
   assert.equal(await page.locator('.sv-curriculum .sv-lesson--locked').count(),0);
   assert(await page.locator('iframe[src*="player.vimeo.com"]').count()>0,'Tutor native player must use Vimeo');
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false);
  }
  await page.close();console.log('PASS',width,'four public courses, covers, source credits, modal, keyboard, native Vimeo and free curriculum');
 }
 const page=await browser.newPage();await page.goto(base+'/?s='+encodeURIComponent('RSI')+'&sv_catalog=1');
 assert.match(await page.locator('.sv-search-card').innerText(),/RSI/);
 const input=page.locator('#sv-header-search');await input.fill('RSI');await page.locator('#sv-search-suggestions [role=option]').filter({hasText:'RSI'}).waitFor();
 console.log('PASS public Vimeo courses appear in search and autocomplete');await page.close();
 console.log('NOTE iframe integration verified; actual playback is restricted by Vimeo connection security in this test environment.');
}finally{await browser.close()}})().catch(e=>{console.error(e);process.exit(1)});
