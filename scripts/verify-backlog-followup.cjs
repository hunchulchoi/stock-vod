/* Public read-only regression checks for Plane #49 and #50. */
const assert = require('node:assert/strict');
const { chromium } = require('/private/tmp/stock-vod-ux/browser/node_modules/playwright');
const base = process.env.SV_BASE_URL || 'http://localhost:8080';

(async () => {
  const browser = await chromium.launch({
    executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
    headless: true,
  });
  let failures = 0;
  const check = async (label, fn) => {
    try { await fn(); console.log('PASS', label); }
    catch (error) { failures++; console.error('FAIL', label, error.message); }
  };
  try {
    for (const width of [320, 390, 768, 1440]) {
      const page = await browser.newPage({ viewport: { width, height: 1000 } });
      const response = await page.goto(base + '/nonexistent-backlog-followup/', { waitUntil: 'domcontentloaded' });
      await check(width + ' 404 search has readable input and usable controls', async () => {
        assert.equal(response.status(), 404);
        const input = page.locator('#sv-404-search');
        await input.fill('투자 공부');
        const inputBox = await input.boundingBox();
        assert(inputBox.width >= 160, 'search input must have at least 160px of visible width');
        assert(inputBox.height >= 48);
        const form = input.locator('..').locator('..');
        const button = page.locator('main form button[type="submit"]');
        const buttonBox = await button.boundingBox();
        assert(buttonBox.width >= 48 && buttonBox.height >= 48);
        assert(Math.abs(inputBox.y - buttonBox.y) < 2, 'input and button share one control row');
        assert(buttonBox.x >= inputBox.x + inputBox.width, 'controls must not overlap');
        assert.equal(await input.inputValue(), '투자 공부');
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false);
        assert.equal(await form.locator('input[name="sv_catalog"]').getAttribute('value'), '1');
        await button.click();
        await page.waitForURL(url => url.searchParams.get('s') === '투자 공부');
        assert.equal(new URL(page.url()).searchParams.get('sv_catalog'), '1');
        assert(await page.locator('.sv-search').isVisible(), '404 search reaches the catalog search results');
      });
      await page.goto(base + '/courses/?course_order=rating', { waitUntil: 'domcontentloaded' });
      await check(width + ' course archive document title is Korean', async () => {
        const title = await page.title();
        assert.match(title, /^투자 강의\s+[–—-]\s+/);
        assert.doesNotMatch(title, /Courses/i);
        assert(await page.getByRole('heading', { name: '투자 강의', exact: true }).isVisible());
      });
      await check(width + ' header search remains readable', async () => {
        const box = await page.locator('#sv-header-search').boundingBox();
        assert(box.width >= 100 && box.height >= 48);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false);
      });
      await page.close();
    }
    const page = await browser.newPage();
    await page.goto(base + '/courses/public-vimeo-345199890/', { waitUntil: 'domcontentloaded' });
    await check('individual course title is preserved', async () => {
      assert(!(await page.title()).startsWith('투자 강의 –'));
      assert(await page.locator('h1').first().innerText());
    });
    await page.goto(base + '/shop/', { waitUntil: 'domcontentloaded' });
    await check('ebook archive title is preserved', async () => assert(!(await page.title()).startsWith('투자 강의 –')));
  } finally { await browser.close(); }
  if (failures) process.exitCode = 1;
})().catch(error => { console.error(error); process.exitCode = 1; });
