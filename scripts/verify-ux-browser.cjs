/** Real Chrome checks. Install Playwright; see docs/ux-polish.md for invocation. */
const assert = require('node:assert/strict');
const { chromium } = require(process.env.SV_PLAYWRIGHT_PATH || 'playwright');
const base = process.env.SV_BASE_URL || 'http://localhost:8080';
const launch = { headless: true };
if (process.env.SV_CHROME_PATH) launch.executablePath = process.env.SV_CHROME_PATH;
(async () => {
 const browser = await chromium.launch(launch);
 try {
  for (const width of [320,390,768,1440]) {
   const page = await browser.newPage({viewport:{width,height:900}});
   await page.route('**/*youtube*', route => route.fulfill({status:200,body:''}));
   await page.goto(base,{waitUntil:'domcontentloaded'});
   await page.waitForTimeout(500);
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false,`home overflow at ${width}`);
   assert.equal(await page.locator('html').getAttribute('lang'),'ko-KR');
   const nav=page.locator('.sv-mobile-nav');
   assert.equal(await nav.isVisible(),width<768,`mobile nav at ${width}`);
   assert.equal(await page.locator('.sv-hero__title').count(),1);
   if(width>=1200) {
    const buttons=await page.locator('.sv-hero__actions > a').all();
    const first=await buttons[0].boundingBox(), second=await buttons[1].boundingBox();
    assert.equal(Math.round(first.y),Math.round(second.y),'desktop CTA buttons should share a row');
   }
   if(width<768) {
    const toggle=page.locator('.sv-header__toggle');
    await toggle.click();
    assert.equal(await page.locator('.sv-header__mobile-links').isVisible(),true);
    await page.keyboard.press('Escape');
    assert.equal(await page.locator('.sv-header__mobile-links').isVisible(),false);
    await assert.doesNotReject(()=>toggle.evaluate(el=>{if(document.activeElement!==el)throw Error('menu focus did not return');}));
   }
   await page.locator('.sv-card--course').first().click();
   assert.equal(await page.locator('.sv-lightbox').isVisible(),true);
   await page.keyboard.press('Escape');
   assert.equal(await page.locator('.sv-lightbox').isVisible(),false);
   assert.equal(await page.locator('.sv-lightbox iframe').getAttribute('src'),null);
   assert.equal(await page.locator('.sv-card--course').first().evaluate(el=>el===document.activeElement),true);
   await page.emulateMedia({reducedMotion:'reduce'});
   assert.equal(await page.locator('.sv-ticker__track').evaluate(el=>getComputedStyle(el).animationName),'none');
   for(const path of ['/my-account/','/shop/','/courses/','/instructor-registration/']) {
    await page.goto(base+path,{waitUntil:'domcontentloaded'});
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false,`${path} overflow at ${width}`);
    const text=await page.locator('#content').innerText();
    assert.doesNotMatch(text,/Your personal data|Ooh! Access Denied|Uncategorized|All Courses/);
    const input=page.locator('input[type="text"]:visible,input[type="email"]:visible,input[type="password"]:visible').first();
    if(await input.count()) assert.ok((await input.boundingBox()).height>=48,'input touch target');
   }
   await page.close();
   console.log(`PASS ${width}px: Korean pages, no overflow, navigation, lightbox, forms, reduced motion`);
  }
 } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
