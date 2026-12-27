// Back office in a real browser (headless Chromium) under the Content Security
// Policy: signs in, opens the main back-office pages, opens a waiting chat from
// the dashboard and replies to it. Fails on any CSP violation, JavaScript error
// or server error. Requests to other hosts (Google Maps tiles etc.) are ignored.
//
//   node browser-check.js <base url> <username> <password> <chat id>
const { chromium } = require('playwright');

const [BASE, USER, PASS, CHAT_ID] = process.argv.slice(2);
const ORIGIN = new URL(BASE).origin;

const pages = [
  'site_admin/front/default',
  'site_admin/chat/list',
  'site_admin/chat/onlineusers',
  'site_admin/system/configuration',
  'site_admin/user/userlist',
  'site_admin/user/account',
  'site_admin/user/edit/1',
  'site_admin/user/passwordrequirements',
  'site_admin/department/departments',
  'site_admin/department/edit/1',
  'site_admin/chat/startchatformsettings',
  'site_admin/chat/htmlcode',
  'site_admin/theme/index',
  'site_admin/statistic/statistic',
  'site_admin/genericbot/list',
  'site_admin/cannedmsg/listcannedmsg',
  'site_admin/audit/configuration',
  'site_admin/abstract/list/Audit',
  'site_admin/ai/configuration',
  'site_admin/sso/configuration',
  'site_admin/gdpr/configuration',
  'site_admin/gdpr/subject',
  'site_admin/permission/roles',
  'site_admin/chatarchive/archive',
  'site_admin/file/list',
];

(async () => {
  const browser = await chromium.launch();
  const page = await (await browser.newContext({ viewport: { width: 1400, height: 900 } })).newPage();
  const problems = [];
  let current = 'login';
  const ours = url => url.startsWith(ORIGIN);

  await page.addInitScript(() => {
    document.addEventListener('securitypolicyviolation', e => {
      console.error('CSP violation: ' + e.violatedDirective + ' blocked ' + e.blockedURI + ' at ' + e.sourceFile + ':' + e.lineNumber);
    });
  });
  page.on('console', m => {
    const text = m.text();
    if (/CSP violation|Content Security Policy|Refused to/.test(text)) problems.push(`${current}: ${text}`);
    else if (m.type() === 'error' && !/Failed to load resource/.test(text)) problems.push(`${current}: console error: ${text}`);
  });
  page.on('pageerror', e => problems.push(`${current}: JavaScript error: ${e.message}`));
  page.on('response', r => { if (ours(r.url()) && r.status() >= 500) problems.push(`${current}: HTTP ${r.status()} ${r.url()}`); });

  await page.goto(`${BASE}/site_admin/user/login`);
  await page.fill('input[name="Username"]', USER);
  await page.fill('input[name="Password"]', PASS);
  await Promise.all([page.waitForNavigation(), page.click('input[name="Login"], button[name="Login"]')]);
  if (!(await page.content()).includes('user/logout')) throw new Error('login failed');

  for (const path of pages) {
    current = path;
    const res = await page.goto(`${BASE}/${path}`, { waitUntil: 'networkidle', timeout: 30000 });
    const csp = (await res.allHeaders())['content-security-policy'] || '';
    if (!csp.includes('script-src')) problems.push(`${path}: no Content-Security-Policy with script-src (got "${csp}")`);
  }

  current = 'operator opens and answers a chat';
  try {
    await page.goto(`${BASE}/site_admin/front/default`, { waitUntil: 'networkidle' });
    await page.evaluate(id => lhinst.startChat(id, $('#tabs'), 'Visitor'), CHAT_ID);
    const box = page.locator(`#CSChatMessage-${CHAT_ID}`);
    await box.waitFor({ timeout: 15000 });
    await box.fill('Browser check reply');
    await box.press('Enter');
    await page.locator(`#messagesBlock-${CHAT_ID}`).getByText('Browser check reply').waitFor({ timeout: 15000 });
  } catch (e) {
    problems.push(`${current}: ${e.message.split('\n')[0]}`);
  }

  await browser.close();

  if (problems.length) {
    console.error(problems.join('\n'));
    process.exit(1);
  }
  console.log(`browser check passed: ${pages.length} pages and the chat flow, no CSP violations or JavaScript errors`);
})().catch(e => { console.error(e); process.exit(1); });
