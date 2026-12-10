/**
 * Capture real Traklo mobile CRM UI for showcase (phone-framed).
 *
 *   node scripts/_playwright/capture-showcase-mobile-shot.mjs
 *
 * Uses /mobile/login → /mobile/messenger (not JSON /mobile/shell/*).
 */
import { chromium } from 'playwright';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const ROOT = path.resolve(__dirname, '../..');
const BASE = process.env.SHOT_BASE_URL || 'http://saas.local';
const EMAIL = process.env.SHOT_EMAIL || 'admin@saas.local';
const PASSWORD = process.env.SHOT_PASSWORD || 'password';
const OUT = process.env.SHOT_OUT || path.join(ROOT, 'public', 'showcase-shots', 'mobile.png');
const PROOF_DIR = process.env.PROOF_DIR || '';
const RAW = path.join(ROOT, 'storage', 'app', 'mobile-raw-shot.png');

fs.mkdirSync(path.dirname(OUT), { recursive: true });
fs.mkdirSync(path.dirname(RAW), { recursive: true });
if (PROOF_DIR) {
  fs.mkdirSync(PROOF_DIR, { recursive: true });
}

const browser = await chromium.launch({ headless: true });
const phone = await browser.newContext({
  viewport: { width: 390, height: 844 },
  deviceScaleFactor: 2,
  locale: 'ru-RU',
  isMobile: true,
  hasTouch: true,
  userAgent:
    'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1',
});
const page = await phone.newPage();
page.setDefaultTimeout(45000);

await page.goto(`${BASE}/mobile/login`, { waitUntil: 'domcontentloaded' });
await page.waitForTimeout(600);

await page.locator('#email, input[name="email"], input[type="email"]').first().fill(EMAIL);
await page.locator('#password, input[name="password"], input[type="password"]').first().fill(PASSWORD);
await Promise.all([
  page.waitForURL((u) => !String(u).includes('/mobile/login'), { timeout: 30000 }).catch(() => null),
  page.locator('button[type="submit"], button:has-text("Войти")').first().click(),
]);

console.log('AFTER_LOGIN', page.url());

if (page.url().includes('/mobile/login')) {
  console.error('MOBILE_LOGIN_FAILED');
  await browser.close();
  process.exit(1);
}

// Land on messenger UI (skip pin if redirected there).
if (!page.url().includes('/mobile/messenger')) {
  await page.goto(`${BASE}/mobile/messenger`, { waitUntil: 'domcontentloaded' });
}
await page.waitForTimeout(1500);

if (page.url().includes('/mobile/login')) {
  console.error('MESSENGER_REDIRECT_LOGIN');
  await browser.close();
  process.exit(1);
}

// Prefer Orders tab — denser CRM content than empty chats.
const ordersTab = page.getByText('Заказы', { exact: true }).last();
try {
  await ordersTab.click({ timeout: 8000 });
  await page.waitForTimeout(1800);
} catch {
  console.warn('ORDERS_TAB_CLICK_SKIPPED');
}

const bodyText = (await page.locator('body').innerText()).replace(/\s+/g, ' ').slice(0, 320);
console.log('UI_SNIP', bodyText);
if (bodyText.includes('"orders"') && bodyText.includes('order_number')) {
  console.error('CAPTURED_JSON_NOT_UI');
  await browser.close();
  process.exit(1);
}

await page.screenshot({ path: RAW, fullPage: false });

const frame = await browser.newPage();
await frame.setViewportSize({ width: 900, height: 1200 });
const rawB64 = fs.readFileSync(RAW).toString('base64');
const html = `<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="utf-8" />
<style>
  html, body { margin: 0; height: 100%; }
  body {
    background: linear-gradient(165deg, #0b1220 0%, #111827 55%, #0f172a 100%);
    font-family: ui-sans-serif, system-ui, sans-serif;
  }
  .wrap {
    min-height: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 56px 40px;
  }
  .phone {
    width: 340px;
    border-radius: 40px;
    padding: 14px;
    background: #0a0a0a;
    box-shadow:
      0 40px 80px rgb(0 0 0 / 0.55),
      0 0 0 1px rgb(255 255 255 / 0.08);
  }
  .bezel {
    position: relative;
    border-radius: 30px;
    overflow: hidden;
    background: #09090b;
  }
  .notch {
    position: absolute;
    top: 10px;
    left: 50%;
    transform: translateX(-50%);
    width: 118px;
    height: 26px;
    border-radius: 999px;
    background: #000;
    z-index: 2;
  }
  img {
    display: block;
    width: 100%;
    height: auto;
  }
</style>
</head>
<body>
  <div class="wrap">
    <div class="phone">
      <div class="bezel">
        <div class="notch" aria-hidden="true"></div>
        <img src="data:image/png;base64,${rawB64}" alt="Traklo mobile" />
      </div>
    </div>
  </div>
</body>
</html>`;

await frame.setContent(html, { waitUntil: 'domcontentloaded' });
await frame.waitForTimeout(400);
await frame.screenshot({ path: OUT, fullPage: false });

if (PROOF_DIR) {
  fs.copyFileSync(OUT, path.join(PROOF_DIR, 'mobile.png'));
}

console.log('MOBILE_SHOT_OK', OUT, fs.statSync(OUT).size);
await browser.close();
