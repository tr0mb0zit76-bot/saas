/**
 * Capture real CRM UI screenshots for Traklo Pro showcase rail.
 *
 * Usage:
 *   node scripts/_playwright/capture-showcase-feature-shots.mjs
 *   SHOT_KEYS=orders,payments,leads node scripts/_playwright/capture-showcase-feature-shots.mjs
 *
 * Writes PNGs to public/showcase-shots/{variant}.png (and optional PROOF_DIR).
 * Login uses classic form POST to avoid Inertia/XHR 419 in Playwright.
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
const OUT = process.env.SHOT_OUT || path.join(ROOT, 'public', 'showcase-shots');
const PROOF_DIR = process.env.PROOF_DIR || '';

const SHOTS = {
  leads: '/leads',
  orders: '/orders',
  payments: '/finance',
  print: '/settings/templates',
  documents: '/documents',
  scripts: '/scripts',
  salesbook: '/sales-assistant/book',
  howmuchfits: '/modules/how-much-fits',
  payroll: '/finance/salary',
  mobile: '/mobile/shell/orders',
  rbac: '/settings/roles',
  ai: '/dashboard',
  accounting: '/finance/management-accounting',
  budgeting: '/budgeting',
  companyplanning: '/company-planning',
  aianalytics: '/settings/ai-analytics',
  loadboard: '/load-board',
  fleet: '/fleet/vehicles',
  disposition: '/disposition',
  integrations: '/settings/integrations',
  customdomain: '/settings/users',
};

const wanted = (process.env.SHOT_KEYS || Object.keys(SHOTS).join(','))
  .split(',')
  .map((s) => s.trim())
  .filter(Boolean);

fs.mkdirSync(OUT, { recursive: true });
if (PROOF_DIR) {
  fs.mkdirSync(PROOF_DIR, { recursive: true });
}

const browser = await chromium.launch({ headless: true });
const context = await browser.newContext({
  viewport: { width: 1440, height: 900 },
  locale: 'ru-RU',
  deviceScaleFactor: 1,
});
const page = await context.newPage();
page.setDefaultTimeout(45000);

async function login() {
  await page.goto(`${BASE}/login`, { waitUntil: 'domcontentloaded' });
  const token = await page.locator('input[name="_token"]').inputValue().catch(() => null);
  if (token) {
    await page.evaluate(
      async ({ url, email, password, token }) => {
        const body = new URLSearchParams();
        body.set('_token', token);
        body.set('email', email);
        body.set('password', password);
        await fetch(url, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
            'X-Requested-With': 'XMLHttpRequest',
          },
          body,
          credentials: 'same-origin',
          redirect: 'follow',
        });
      },
      { url: `${BASE}/login`, email: EMAIL, password: PASSWORD, token },
    );
    await page.goto(`${BASE}/dashboard`, { waitUntil: 'domcontentloaded' });
    return;
  }

  await page.fill('#email, input[name="email"], input[type="email"]', EMAIL);
  await page.fill('#password, input[name="password"], input[type="password"]', PASSWORD);
  await Promise.all([
    page.waitForURL((u) => !String(u).includes('/login'), { timeout: 30000 }).catch(() => null),
    page.locator('button[type="submit"], button:has-text("Войти")').first().click(),
  ]);
}

await login();
if (page.url().includes('/login')) {
  console.error('LOGIN_FAILED', page.url());
  await browser.close();
  process.exit(1);
}
console.log('LOGIN_OK', page.url());

const results = [];
for (const key of wanted) {
  const route = SHOTS[key];
  if (!route) {
    console.warn('SKIP_UNKNOWN', key);
    continue;
  }

  const target = `${BASE}${route}`;
  try {
    const response = await page.goto(target, { waitUntil: 'domcontentloaded', timeout: 45000 });
    // Integrations/settings sometimes paint after Inertia hydrate — wait for title text.
    const waitText = {
      integrations: 'Интеграц',
      disposition: 'Диспозиция',
      fleet: 'Авто',
      loadboard: 'Биржа',
      companyplanning: 'План',
      payroll: 'Зарплат',
      howmuchfits: 'Сколько',
      scripts: 'Скрипт',
    }[key];
    if (waitText) {
      await page.getByText(waitText).first().waitFor({ timeout: 15000 }).catch(() => null);
      await page.waitForTimeout(800);
    } else {
      await page.waitForTimeout(1200);
    }
    const status = response?.status() ?? 0;
    const stillLogin = page.url().includes('/login');
    const dest = path.join(OUT, `${key}.png`);
    await page.screenshot({ path: dest, fullPage: false });
    if (PROOF_DIR) {
      fs.copyFileSync(dest, path.join(PROOF_DIR, `${key}.png`));
    }
    const ok = status >= 200 && status < 400 && !stillLogin;
    results.push({ key, status, ok, path: dest });
    console.log(ok ? 'SHOT_OK' : 'SHOT_WARN', key, status, page.url());
  } catch (err) {
    results.push({ key, status: 0, ok: false, error: String(err) });
    console.error('SHOT_FAIL', key, err);
  }
}

await browser.close();
const okCount = results.filter((r) => r.ok).length;
console.log(JSON.stringify({ out: OUT, proof: PROOF_DIR || null, okCount, total: results.length, results }, null, 2));
process.exit(okCount > 0 ? 0 : 1);
