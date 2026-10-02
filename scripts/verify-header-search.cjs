/** Header/catalog UI regression checks. Run with the local WordPress stack. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const theme = path.join(__dirname, '../wp-content/themes/stock-vod');
const base = process.env.SV_BASE_URL || 'http://localhost:8080';
const fixtureMode = process.argv.includes('--catalog-fixture');

// Optional isolation for the UI partner while the backend main-query filter is pending.
// This reads local WP content and renders the real template; it never changes WP data.
function catalogFixtures() {
 const { execFileSync } = require('node:child_process');
 const pages = new Map();
 for (const term of ['차트', '\"><img src=x onerror="window.__svXss=1"><script>window.__svXss=1</script>', '', '   ', '결과없음검증984263']) {
  const encoded = Buffer.from(term).toString('base64');
  const code = `$term = base64_decode('${encoded}'); global $wp_query, $wp_the_query; $_SERVER['SERVER_NAME'] = parse_url(home_url(), PHP_URL_HOST); $_SERVER['REQUEST_URI'] = '/?s=' . rawurlencode($term) . '&sv_catalog=1'; $_GET = ['s' => $term, 'sv_catalog' => '1']; $args = ['s' => $term, 'post_type' => ['courses', 'product'], 'post_status' => 'publish', 'has_password' => false]; if (trim($term) === '') { $args['post__in'] = [0]; } $wp_query = new WP_Query($args); $wp_query->is_search = true; $wp_the_query = $wp_query; include get_stylesheet_directory() . '/search.php';`;
  pages.set(term, execFileSync('docker', ['compose', '-f', 'docker-compose.yml', 'exec', '-T', 'wpcli', 'wp', 'eval', code], {cwd:path.join(__dirname,'..'), encoding:'utf8', maxBuffer:8*1024*1024}));
 }
 return pages;
}

function sourceChecks() {
 const header = fs.readFileSync(path.join(theme, 'header.php'), 'utf8');
 assert.match(header, /<form[^>]*role="search"/, 'header needs a native search form');
 assert.match(header, /method="get"/);
 assert.match(header, /home_url\(\s*'\/'\s*\)/);
 assert.match(header, /name="s"/);
 assert.match(header, /name="sv_catalog"\s+value="1"/);
 assert.match(header, /esc_attr\(\s*get_search_query\(\s*false\s*\)\s*\)/, 'escape the raw WP query once');
 const search = fs.readFileSync(path.join(theme, 'search.php'), 'utf8');
 assert.match(search, /have_posts\(\)/);
 assert.match(search, /the_post\(\)/);
 assert.doesNotMatch(search, /new\s+WP_Query|get_posts\(|get_the_author|the_author|the_content\(/, 'use main query without account/full-content output');
 assert.match(search, /esc_html\(\s*get_the_title\(\)/);
 assert.match(search, /esc_url\(\s*get_permalink\(\)/);
 console.log('PASS source: native GET, escaped query/title/link, WP main loop');
}

async function browserChecks() {
 const fixtures = fixtureMode ? catalogFixtures() : null;
 const { chromium } = require(process.env.SV_PLAYWRIGHT_PATH || '/private/tmp/stock-vod-ux/browser/node_modules/playwright');
 const browser = await chromium.launch({headless:true, executablePath:process.env.SV_CHROME_PATH || '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'});
 try {
  if (fixtures) {
   console.log('UI ISOLATION: local WP main query fixture; default GET/backend integration is not verified by this mode');
   // Apply to every page, including the JavaScript-disabled native form check.
   browser.on('context', context => context.route('**/*', route => {
    const request = route.request(), url = new URL(request.url());
    if (request.isNavigationRequest() && url.origin === new URL(base).origin && url.searchParams.get('sv_catalog') === '1' && fixtures.has(url.searchParams.get('s'))) {
     return route.fulfill({status:200, contentType:'text/html; charset=utf-8', body:fixtures.get(url.searchParams.get('s'))});
    }
    return route.continue();
   }));
  }
  for (const width of [390,768,1440]) {
   const page = await browser.newPage({viewport:{width,height:900}});
   await page.goto(base, {waitUntil:'domcontentloaded'});
   const form = page.getByRole('search', {name:'강의·전자책 검색'});
   const input = form.getByRole('searchbox', {name:'검색어'});
   assert.equal(await form.isVisible(), true, `${width}: search always visible`);
   assert.equal(await form.getAttribute('method'), 'get');
   assert.equal(new URL(await form.getAttribute('action')).pathname, '/');
   assert.equal(await form.locator('input[name="sv_catalog"]').inputValue(), '1');
   assert.ok((await input.boundingBox()).height >= 48);
   assert.equal(await input.evaluate(el => getComputedStyle(el).fontSize), '16px');
   assert.ok((await form.getByRole('button', {name:'검색',exact:true}).boundingBox()).height >= 48);
   assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false, `${width}: home overflow`);
   if (width < 1200) {
    // Native summary exposes its name through the accessibility tree.
    const summary = page.locator('summary[aria-label="전체 메뉴"]');
    await summary.focus();
    await page.keyboard.press('Enter');
    const menu = page.getByRole('navigation', {name:'전체 메뉴',exact:true});
    assert.equal(await menu.isVisible(), true);
    assert.equal(await menu.getByRole('link', {name:'강의',exact:true}).isVisible(), true);
    await page.keyboard.press('Escape');
    assert.equal(await menu.isVisible(), false);
    assert.equal(await summary.evaluate(el => el === document.activeElement), true);
    assert.equal(await form.isVisible(), true);
    if (width < 768) {
     const f = await form.boundingBox(), brand = await page.locator('.sv-header__brand').boundingBox();
     assert.ok(f.y >= brand.y + brand.height, 'mobile search needs a new row');
     assert.equal(Math.round(f.width), width - 32, 'mobile search uses the full content width');
     assert.equal(await page.getByRole('navigation', {name:'하단 메뉴'}).getByRole('link', {name:'내 강의실'}).isVisible(), true);
    }
   } else {
    assert.equal(await page.getByRole('navigation', {name:'주요 메뉴'}).isVisible(), true);
   }
   await input.fill('차트');
   await Promise.all([page.waitForURL(url => url.searchParams.get('s') === '차트'), form.getByRole('button', {name:'검색',exact:true}).click()]);
   assert.equal(new URL(page.url()).searchParams.get('sv_catalog'), '1');
   assert.equal(await page.locator('.sv-header input[name="s"]').inputValue(), '차트');
   assert.equal(await page.getByRole('heading', {name:'검색 결과',exact:true,level:1}).count(), 1);
   assert.equal(await page.locator('.site-content > .ast-container').evaluate(el => getComputedStyle(el).paddingLeft), `${width < 768 ? 16 : width < 1200 ? 24 : 32}px`, 'search content follows DESIGN.md side spacing');
   assert.match(await page.locator('.sv-search__summary').innerText(), /차트.*[\d,]+건/s);
   const cards = page.locator('.sv-search-card');
   assert.ok(await cards.count() > 0, '차트 must yield real catalog results');
   const badges = await cards.locator('.sv-badge').allTextContents();
   if (process.env.SV_ALLOW_SINGLE_CATALOG_TYPE === '1') {
    assert.ok(badges.includes('강의') || badges.includes('전자책'), 'available public catalog types appear');
   } else {
    assert.ok(badges.includes('강의') && badges.includes('전자책'), 'integrated results include both catalog types');
   }
   for (const card of await cards.all()) {
    assert.match(await card.locator('.sv-badge').innerText(), /^(강의|전자책)$/);
    assert.ok((await card.locator('h2').innerText()).trim());
    assert.ok((await card.locator('.sv-search-card__intro').innerText()).trim());
    const href = await card.getAttribute('href');
    assert.equal(new URL(href).origin, new URL(base).origin);
    assert.doesNotMatch(href, /my-account|dashboard|wp-admin|customer|order/);
   }
   assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false, `${width}: search overflow`);
   if (process.env.SV_SCREENSHOT_DIR) {
    fs.mkdirSync(process.env.SV_SCREENSHOT_DIR, {recursive:true});
    await page.screenshot({path:path.join(process.env.SV_SCREENSHOT_DIR, `search-${width}.png`), fullPage:true});
   }
   const href = await cards.first().getAttribute('href');
   await cards.first().click();
   await page.waitForLoadState('domcontentloaded');
   assert.equal(new URL(page.url()).pathname, new URL(href).pathname, 'card navigates to its real detail page');
   assert.equal(await page.locator('.sv-header input[name="s"]').isVisible(), true);
   await page.close();
   console.log(`PASS ${width}px: search, Korean results, real links, preserved query, navigation, no overflow`);
  }
  const page = await browser.newPage({javaScriptEnabled:false, viewport:{width:390,height:900}});
  await page.goto(base, {waitUntil:'domcontentloaded'});
  await page.locator('.sv-header input[name="s"]').fill('차트');
  await Promise.all([page.waitForURL(url => url.searchParams.get('s') === '차트'), page.locator('.sv-header button[type="submit"]').click()]);
  assert.ok(await page.locator('.sv-search-card').count() > 0, 'GET search works without JS');
  const xss = '\"><img src=x onerror="window.__svXss=1"><script>window.__svXss=1</script>';
  const response = await page.goto(`${base}/?s=${encodeURIComponent(xss)}&sv_catalog=1`, {waitUntil:'domcontentloaded'});
  const html = await response.text();
  assert.doesNotMatch(html, /<script>window\.__svXss=1<\/script>|<img src=x onerror=/);
  assert.equal(await page.locator('.sv-header input[name="s"]').inputValue(), xss, 'escape attributes once while retaining the query');
  assert.equal(await page.locator('.sv-header input[name="s"]').evaluate(el => el.hasAttribute('onerror')), false);
  assert.equal(await page.locator('.sv-search__summary img,.sv-search__summary script').count(), 0);
  assert.match(await page.locator('.sv-search__empty').innerText(), /검색 결과가 없어요/);
  for (const term of ['', '   ', '결과없음검증984263']) {
   await page.goto(`${base}/?s=${encodeURIComponent(term)}&sv_catalog=1`, {waitUntil:'domcontentloaded'});
   assert.equal(await page.getByRole('heading', {name:'검색 결과',exact:true,level:1}).count(), 1);
   assert.equal(await page.locator('.sv-search-card').count(), 0);
   assert.match(await page.locator('.sv-search__empty').innerText(), term.trim() ? /검색 결과가 없어요/ : /검색어를 입력해 주세요/);
   assert.equal(await page.getByRole('link', {name:'강의 목록으로',exact:true}).isVisible(), true);
   assert.equal(await page.getByRole('link', {name:'전자책 목록으로',exact:true}).isVisible(), true);
   assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false);
  }
  await page.close();
  console.log('PASS JS disabled GET, XSS escaping, empty/whitespace/no-match states, catalog return links');
 } finally { await browser.close(); }
}

(async () => {
 if (!process.argv.includes('--browser-only')) sourceChecks();
 if (!process.argv.includes('--source-only')) await browserChecks();
})().catch(error => { console.error(error); process.exitCode = 1; });
