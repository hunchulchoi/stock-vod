/* Anonymous JSON/XML oEmbed checks without account or content fixtures. */
const assert = require('node:assert/strict');
const { chromium } = require('/private/tmp/stock-vod-ux/browser/node_modules/playwright');
const base = process.env.SV_BASE_URL || 'http://localhost:8080';

(async () => {
  const browser = await chromium.launch({
    executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
    headless: true,
  });
  let failures = 0;
  try {
    const context = await browser.newContext();
    const url = encodeURIComponent(base + '/courses/public-vimeo-345199890/');
    for (const route of ['/wp-json/oembed/1.0/embed?url=', '/?rest_route=/oembed/1.0/embed&url=']) {
      for (const format of ['json', 'xml']) {
        try {
          const response = await context.request.get(base + route + url + '&format=' + format);
          assert.equal(response.status(), 200);
          if (format === 'json') {
            const data = await response.json();
            assert(!Object.hasOwn(data, 'author_name') && !Object.hasOwn(data, 'author_url'), 'oEmbed must not return account identifiers');
            assert.equal(data.type, 'rich');
            assert.equal(typeof data.title, 'string');
            assert(data.title.length > 0);
            assert.match(data.html, /<iframe/);
            assert.equal(typeof data.thumbnail_url, 'string');
          } else {
            const xml = await response.text();
            assert(!/<author_(?:name|url)[\s>]/.test(xml), 'XML oEmbed must not return account identifiers');
            assert.match(xml, /<title>/);
            assert.match(xml, /<html>/);
            assert.match(xml, /<thumbnail_url>/);
          }
          console.log('PASS anonymous oEmbed privacy and embedding metadata:', route.startsWith('/wp-json') ? 'REST' : 'query route', format);
        } catch (error) {
          failures++;
          console.error('FAIL oEmbed privacy:', format, error.message);
        }
      }
    }
  } finally { await browser.close(); }
  if (failures) process.exitCode = 1;
})().catch(error => { console.error(error.message); process.exitCode = 1; });
