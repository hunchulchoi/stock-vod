/* Local-only integration checks. Never creates production accounts or logs credentials. */
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { createHash } = require('node:crypto');
const { chromium } = require('/private/tmp/stock-vod-ux/browser/node_modules/playwright');
const base = 'http://localhost:8080';
const wp = code => execFileSync('docker', ['compose', '-f', 'docker-compose.yml', 'exec', '-T', 'wpcli', 'wp', 'eval', code], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] });
let fixture;
const revokedVerifiers = [];
(async () => {
  fixture = JSON.parse(wp(`$p=wp_generate_password(30,true); $id=wp_insert_user(['user_login'=>'sv-security-browser-'.wp_generate_password(16,false),'user_pass'=>$p,'role'=>'subscriber','display_name'=>'임시 화면 검증 사용자']); if(is_wp_error($id)){throw new RuntimeException('Fixture creation failed');} update_user_meta($id,'sv_account_browser_fixture','yes'); $post=wp_insert_post(['post_title'=>'임시 보안 화면 검증','post_content'=>'Temporary local fixture','post_author'=>$id,'post_status'=>'publish']); echo wp_json_encode(['id'=>$id,'post'=>$post,'login'=>get_userdata($id)->user_login,'slug'=>get_userdata($id)->user_nicename,'password'=>$p]);`));
  const browser = await chromium.launch({ executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: true });
  try {
    const request = await browser.newContext();
    for (const route of ['/wp-json/wp/v2/users', '/wp-json/wp/v2/users/' + fixture.id, '/?rest_route=/wp/v2/users']) {
      const response = await request.request.get(base + route);
      assert.equal(response.status(), 401, 'Anonymous user directory returns a real HTTP 401');
      assert.equal((await response.json()).code, 'sv_private_user_directory');
    }
    for (const route of ['/author/' + fixture.slug + '/', '/?author=' + fixture.id, '/wp-sitemap-users-1.xml']) {
      const response = await request.request.get(base + route, { maxRedirects: 0 });
      assert.equal(response.status(), 404, 'User discovery URL returns 404 instead of revealing a slug');
      assert.equal(response.headers().location, undefined, 'Blocked author request never redirects to an account slug');
    }
    const sitemap = await request.request.get(base + '/wp-sitemap.xml');
    assert.equal((await sitemap.text()).includes('wp-sitemap-users'), false);
    console.log('PASS HTTP user directory privacy, REST query variant, author archive/query and user sitemap');
    await request.close();
    for (const width of [390, 1440]) {
      const first = await browser.newContext({ viewport: { width, height: 900 } });
      const second = await browser.newContext({ viewport: { width, height: 900 } });
      const page = await first.newPage();
      const other = await second.newPage();
      const login = async p => {
        await p.goto(base + '/my-account/', { waitUntil: 'domcontentloaded' });
        await p.locator('#username').fill(fixture.login);
        await p.locator('#password').fill(fixture.password);
        await p.locator('button[name="login"]').click();
        await p.locator('.woocommerce-MyAccount-navigation-link--customer-logout').waitFor();
      };
      await login(page);
      const sessionCookie = (await first.cookies()).find(cookie => cookie.name.startsWith('wordpress_logged_in_'));
      assert(sessionCookie, 'A real signed WordPress browser session must exist');
      revokedVerifiers.push(createHash('sha256').update(decodeURIComponent(sessionCookie.value).split('|')[2]).digest('hex'));
      assert.equal(await page.locator('.woocommerce-MyAccount-navigation-link--downloads').count(), 0);
      assert.equal(await page.locator('.woocommerce-MyAccount-navigation-link--edit-address').count(), 0);
      assert.equal(await page.locator('.woocommerce-MyAccount-navigation-link--ebook-library').count(), 1);
      await page.goto(base + '/my-account/downloads/', { waitUntil: 'domcontentloaded' });
      assert.match(page.url(), /\/my-account\/ebook-library\/$/);
      assert.match(await page.locator('.sv-library').innerText(), /보관함이 비어 있습니다/);
      await page.goto(base + '/my-account/edit-address/', { waitUntil: 'domcontentloaded' });
      assert.match(page.url(), /\/my-account\/edit-account\/$/);
      await login(other);
      assert.equal(await other.locator('.sv-session-notice').count(), 0);
      const expiredApi = await first.request.get(base + '/wp-json/wp/v2/users/me');
      assert.equal(expiredApi.status(), 401);
      assert.equal((await expiredApi.json()).code, 'sv_session_ended');
      await page.goto(base + '/my-account/', { waitUntil: 'domcontentloaded' });
      const notice = page.locator('.sv-session-notice');
      await notice.waitFor({ state: 'visible' });
      assert.match(await notice.innerText(), /다른 기기에서 로그인되어 접속이 종료되었습니다/);
      assert.equal(await page.locator('.woocommerce-MyAccount-navigation-link--customer-logout').count(), 0);
      assert.equal(await page.locator('#username').count(), 1);
      const action = notice.getByRole('link', { name: '다시 로그인' });
      assert.equal(await action.getAttribute('href'), base + '/my-account/');
      assert((await action.boundingBox()).height >= 48);
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false);
      console.log('PASS', width, 'real two-browser session invalidation notice and consolidated account navigation');
      await first.close(); await second.close();
      wp(`WP_Session_Tokens::get_instance(${fixture.id})->destroy_all();`);
    }
  } finally { await browser.close(); }
})().catch(error => { console.error(error.message); process.exitCode = 1; }).finally(() => {
  if (fixture) {
    const cleanup = revokedVerifiers.map(verifier => `delete_transient(sv_session_revoked_key('${verifier}'));`).join('');
    wp(`$id=${Number(fixture.id)}; if('yes'!==get_user_meta($id,'sv_account_browser_fixture',true)){throw new RuntimeException('Fixture ownership check failed');} ${cleanup} wp_delete_post(${Number(fixture.post)},true); require_once ABSPATH.'wp-admin/includes/user.php'; wp_delete_user($id);`);
  }
});
