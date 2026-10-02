const assert=require('node:assert/strict');
const {chromium}=require(process.env.SV_PLAYWRIGHT_PATH||'playwright');
const base=process.env.SV_BASE_URL||'http://localhost:8080';
(async()=>{
 const browser=await chromium.launch({headless:true,...(process.env.SV_CHROME_PATH?{executablePath:process.env.SV_CHROME_PATH}:{})});
 try {
  const page=await browser.newPage({viewport:{width:390,height:900}});
  await page.goto(base+'/dashboard/');
  const title=page.locator('.tutor-login-wrap').first();
  assert.equal(await title.locator('label.sv-label').count(),2,'guest LMS inputs need visible labels');
  assert.equal(await title.evaluate(el=>getComputedStyle(el.querySelector('h1,h2,h3,.tutor-fs-5')||el).color),'rgb(248, 250, 252)','guest LMS heading must be readable');
  await page.goto(base+'/my-account/');
  await page.locator('#username').fill(process.env.SV_TEST_USER||'demostudent');
  await page.locator('#password').fill(process.env.SV_TEST_PASSWORD||'demo-pass-1234');
  await page.locator('button[name="login"]').click();
  await page.goto(base+'/dashboard/');
  assert.equal(await page.locator('.sv-header').isVisible(),true,'member dashboard must retain site shell');
  assert.doesNotMatch(await page.locator('body').innerText(),/Hi,|Time Spent|See All|% Complete|\bStart\b|\bExplore\b|Take the Tour|\bSkip\b|\bof\b/,'member dashboard must be Korean');
  assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false);
  assert.equal(await page.locator('body').evaluate(el=>getComputedStyle(el).backgroundColor),'rgb(11, 14, 20)');
  assert.equal(await page.locator('body').evaluate(el=>getComputedStyle(el).getPropertyValue('--tutor-text-primary-inverse').trim()),'#F8FAFC','inverse text on Tutor brand buttons must remain light');
  const skip=page.getByText('건너뛰기',{exact:true});
  if(await skip.count()) {
   const contrast=await skip.first().evaluate(el=>{
    const button=el.closest('button,a')||el;
    const values=value=>value.match(/[\d.]+/g).slice(0,3).map(Number);
    const luminance=rgb=>rgb.map(v=>{v/=255;return v<=.04045?v/12.92:((v+.055)/1.055)**2.4;}).reduce((n,v,i)=>n+v*[.2126,.7152,.0722][i],0);
    const fg=luminance(values(getComputedStyle(el).color));
    const bg=luminance(values(getComputedStyle(button).backgroundColor));
    return (Math.max(fg,bg)+.05)/(Math.min(fg,bg)+.05);
   });
   assert.ok(contrast>=4.5,`Tutor skip button contrast ${contrast}`);
  }
  await page.goto(base+'/my-account/ebook-library/');
  assert.match(await page.locator('#content').innerText(),/잔여.*다운로드/s);
  assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false);
  const pdfPage=await browser.newPage({viewport:{width:390,height:900}});
  await pdfPage.goto(base+'/my-account/?sv_return=pdf');
  await pdfPage.locator('#username').fill(process.env.SV_TEST_USER||'demostudent');
  await pdfPage.locator('#password').fill(process.env.SV_TEST_PASSWORD||'demo-pass-1234');
  await pdfPage.locator('button[name="login"]').click();
  await pdfPage.waitForURL(base+'/#sv-benefits');
  assert.equal(await pdfPage.locator('#sv-benefits a[download]').isVisible(),true);
  console.log('PASS guest LMS labels/contrast, member dashboard Korean/theme, ebook library, PDF return flow');
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
