const assert=require('node:assert/strict');
const {chromium}=require(process.env.SV_PLAYWRIGHT_PATH||'/private/tmp/stock-vod-ux/browser/node_modules/playwright');
const base=process.env.SV_BASE_URL||'http://localhost:8080';
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.SV_CHROME_PATH||'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'});
 try {
  for(const width of [390,768,1440]){
   const page=await browser.newPage({viewport:{width,height:1000}});
   await page.goto(base+'/instructor-registration/',{waitUntil:'domcontentloaded'});
   const form=page.locator('#tutor-registration-form');
   await form.waitFor();
   const heading=await page.locator('.entry-title').boundingBox();
   const card=await page.locator('#tutor-registration-wrap').boundingBox();
   assert.ok(Math.abs(heading.x-card.x)<2,'page title and expert form must align');
   assert.match(await page.locator('#content').innerText(),/입점 신청.*검토/s,'purpose and review guidance');
   const fields=await form.locator('input:not([type="hidden"])').evaluateAll(inputs=>inputs.filter(i=>i.type!=='checkbox').map(i=>({name:i.name,type:i.type,required:i.required,id:i.id,label:i.labels?.length,font:parseFloat(getComputedStyle(i).fontSize),height:i.getBoundingClientRect().height})));
   assert.equal(fields[0].name,'last_name','Korean names use family name before given name');
   assert.equal(fields[1].name,'first_name');
   for(const field of fields){assert.ok(field.label>0,field.name+' needs an associated label');assert.ok(field.height>=48);assert.ok(field.font>=16);assert.ok(field.required);}
   assert.equal(fields.find(i=>i.name==='email').type,'email');
   assert.ok((await form.locator('button[type="submit"]').boundingBox()).height>=48);
   await form.locator('input[name="password"]').fill('test-visible-password');
   const toggle=form.getByRole('button',{name:'비밀번호 보기',exact:true});
   await toggle.click();
   assert.equal(await form.locator('input[name="password"]').getAttribute('type'),'text');
   await form.getByRole('button',{name:'비밀번호 숨기기',exact:true}).click();
   assert.equal(await form.locator('input[name="password"]').getAttribute('type'),'password');
   await form.locator('input[name="password"]').fill('');
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false);
   await page.screenshot({path:'/tmp/sv-after-expert-'+width+'.png',fullPage:true});
   await page.goto(base+'/shop/',{waitUntil:'domcontentloaded'});
   assert.equal(await page.locator('[data-block-name="woocommerce/coming-soon"]').count(),0,'published ebooks must not be hidden behind coming-soon');
   assert.doesNotMatch(await page.locator('#content').innerText(),/Great things|Something big|Add to cart|Default sorting|Showing the single result|\bHome\b/);
   if(!await page.locator('li.product').count()&&process.env.SV_ALLOW_EMPTY_CATALOG==='1') {
    assert.match(await page.locator('.sv-empty-catalog').innerText(),/전자책을 준비하고 있어요/);
    assert.ok(await page.locator('.sv-empty-catalog a.sv-btn').isVisible());
    await page.screenshot({path:'/tmp/sv-after-shop-'+width+'.png',fullPage:true});
    await page.close();
    console.log('PASS '+width+'px: expert form and honest Korean empty ebook catalog');
    continue;
   }
   assert.ok(await page.locator('li.product').count()>0,'seeded catalog is visible');
   const grid=await page.locator('ul.products').first().evaluate(el=>({columns:getComputedStyle(el).gridTemplateColumns.split(' ').length,width:el.getBoundingClientRect().width,card:el.querySelector('li.product').getBoundingClientRect().width}));
   assert.equal(grid.columns,width<768?1:width<1200?2:4,'ebook grid must follow mobile/tablet/desktop layout');
   if(width<768) assert.ok(grid.card>=grid.width-1,'mobile ebook card must use the full row');
   const link=page.locator('li.product a.woocommerce-LoopProduct-link').first();
   assert.ok((await page.locator('li.product .button').first().boundingBox()).height>=48,'ebook CTA touch target');
   await page.screenshot({path:'/tmp/sv-after-shop-'+width+'.png',fullPage:true});
   await link.click();
   assert.ok(await page.locator('.product_title').isVisible());
   await page.waitForTimeout(400);
   assert.ok((await page.locator('.single_add_to_cart_button').boundingBox()).height>=48);
   assert.doesNotMatch(await page.locator('#content').innerText(),/Add to cart|Description|Related products|Category:/);
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false);
   await page.screenshot({path:'/tmp/sv-after-product-'+width+'.png',fullPage:true});
   console.log('PASS '+width+'px: aligned Korean expert form, labelled 16px/48px fields, ebook catalog/detail and buttons');
   await page.close();
  }
  const noJS=await browser.newContext({javaScriptEnabled:false});
  const plain=await noJS.newPage();
  await plain.goto(base+'/instructor-registration/');
  assert.equal(await plain.locator('input[name="password"]').getAttribute('type'),'password','password is hidden before JavaScript loads');
  assert.ok(await plain.locator('input[name="_tutor_nonce"]').count());
  await noJS.close();
  console.log('PASS expert nonce and password masking without JavaScript');
  if(base.startsWith('http://localhost:')) {
   const invalid=await browser.newPage();
   await invalid.goto(base+'/?s=sv_no_matching_ebook_test&post_type=product');
   assert.match(await invalid.locator('.sv-empty-catalog').innerText(),/조건에 맞는 전자책이 없어요/);
   assert.equal(await invalid.locator('.sv-empty-catalog a.sv-btn').getAttribute('href'),base+'/shop/');
   await invalid.goto(base+'/instructor-registration/');
   const fields={last_name:'홍',first_name:'길동',user_login:'sv_validation_only',email:'validation@example.invalid',password:'TestPassword123!',password_confirmation:'DifferentPassword123!'};
   for(const [name,value] of Object.entries(fields)) await invalid.locator('input[name="'+name+'"]').fill(value);
   await Promise.all([invalid.waitForResponse(res=>res.request().method()==='POST'&&res.url().startsWith(base)),invalid.locator('#tutor-registration-form button[type="submit"]').click()]);
   await invalid.getByText('비밀번호가 일치하지 않습니다. 다시 확인해 주세요.',{exact:true}).waitFor();
   assert.equal(await invalid.locator('input[name="first_name"]').inputValue(),'길동','validation retains entered values');
   const denied=await invalid.request.post(base+'/instructor-registration/',{form:{tutor_action:'tutor_register_instructor',...fields}});
   const rejected=await denied.json();
   assert.equal(rejected.success,false,'Tutor rejects registration POST without a nonce');
   assert.ok(rejected.data.message,'nonce rejection explains the failure');
   await invalid.close();
   console.log('PASS server password confirmation, retained input, missing nonce rejection');
  }
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
