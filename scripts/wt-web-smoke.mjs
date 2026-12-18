// Runner-local browser smoke test. Never use against a deployed service.
import assert from 'node:assert/strict';
import { mkdirSync } from 'node:fs';
import { chromium } from 'playwright';

const base = 'http://127.0.0.1:8123';
assert.equal(process.env.APP_ENV, 'local');
assert.equal(process.env.APP_URL, base);
assert.equal(process.env.DB_HOST, '127.0.0.1');
assert.equal(process.env.DB_DATABASE, 'nonox_demo_wt_web');

const out = 'wt-web-preview';
mkdirSync(out, { recursive: true });
const browser = await chromium.launch();

async function visit(page, route) {
    const response = await page.goto(base + route, { waitUntil: 'networkidle' });
    assert.ok(response?.ok(), `HTTP error at ${route}: ${response?.status()}`);
    assert.equal(new URL(page.url()).origin, base, 'Unexpected external navigation');
    assert.equal(new URL(page.url()).pathname, route, 'Unexpected redirect');
    await page.evaluate(() => document.fonts.ready);
}

async function assertNoOverflow(page, width) {
    const scrollWidth = await page.evaluate(() => document.documentElement.scrollWidth);
    assert.ok(scrollWidth <= width + 1, `Horizontal overflow: ${scrollWidth}px at ${width}px`);
}

let authenticatedState;
try {
    for (const [label, width, height, colorScheme] of [
        ['desktop-light', 1440, 1000, 'light'],
        ['desktop-dark', 1440, 1000, 'dark'],
        ['mobile-light', 390, 844, 'light'],
        ['mobile-dark', 390, 844, 'dark'],
    ]) {
        const context = await browser.newContext({
            viewport: { width, height }, colorScheme,
            isMobile: width < 700, hasTouch: width < 700, reducedMotion: 'reduce', serviceWorkers: 'block',
        });
        // Block all browser-side external requests, including accidental tracking.
        await context.route('**/*', route => {
            const url = new URL(route.request().url());
            return url.origin === base ? route.continue() : route.abort();
        });
        await context.addInitScript(() => {
            localStorage.setItem('nonox-consent', JSON.stringify({ version: 1, at: Date.now(), granted: [] }));
        });
        const page = await context.newPage();
        try {
            await visit(page, '/');
            assert.match(await page.title(), /WT Redovisning/);
            assert.match(await page.locator('h1').innerText(), /Mer ordning/);
            await page.locator('.brand img').evaluate(img => img.decode());
            assert.equal(await page.locator('meta[name=robots]').getAttribute('content'), 'noindex, nofollow');
            await assertNoOverflow(page, width);
            await page.screenshot({ path: `${out}/home-${label}.png`, fullPage: true });
            await page.locator('main a.button').click();
            await page.waitForURL(url => url.pathname === '/logga-in');
            await visit(page, '/logga-in');
            const logo = page.locator('picture.wt-logo img');
            await logo.waitFor({ state: 'visible' });
            await logo.evaluate(img => img.decode());
            const src = await logo.evaluate(img => new URL(img.currentSrc).pathname);
            assert.equal(src, colorScheme === 'dark'
                ? '/brand/wt-redovisning-light.svg' : '/brand/wt-redovisning.svg');
            assert.match(await page.title(), /WT Redovisning/);
            assert.match(await page.locator('link[rel=icon]').getAttribute('href'), /wt-redovisning-icon\.svg$/);
            await assertNoOverflow(page, width);
            await page.screenshot({ path: `${out}/login-${label}.png`, fullPage: true });

            // Uses the app's local-only OTP autofill, not a bypass in deployed code.
            if (!authenticatedState) {
                await page.locator('button[type=submit]').first().click();
                await page.waitForURL(url => url.pathname === '/oversikt');
                authenticatedState = await context.storageState();
            } else {
                await context.addCookies(authenticatedState.cookies);
            }
            await visit(page, '/oversikt');
            assert.match(await page.locator('body').textContent(), /Demo AB/);
            assert.ok(await page.locator('[data-wt-brand]').count() > 0);
            if (width >= 700) {
                const sidebar = page.locator('[data-wt-sidebar-brand] img:visible');
                await sidebar.waitFor({ state: 'visible' });
                await sidebar.evaluate(img => img.decode());
                assert.match(await sidebar.getAttribute('src'), /wt-redovisning-light\.svg$/);
            }
            await assertNoOverflow(page, width);
            await page.screenshot({ path: `${out}/dashboard-${label}.png`, fullPage: true });
            await visit(page, '/hjalp');
            assert.match(await page.locator('h1').innerText(), /Hjälp med WT Redovisning/);
            assert.doesNotMatch(await page.locator('body').innerText(), /NONOX|AGPL-3\.0/);
            await assertNoOverflow(page, width);
            await page.screenshot({ path: `${out}/help-${label}.png`, fullPage: true });

            await visit(page, '/dokument/alla');
            assert.match(await page.locator('main').innerText(), /Företagets egna dokument och filerna i övriga delar av WT Redovisning/);
            await assertNoOverflow(page, width);
            await page.screenshot({ path: `${out}/documents-${label}.png`, fullPage: true });
            console.log(`PASS: ${label} login + dashboard + help + documents`);
        } finally {
            await context.close();
        }
    }
} finally {
    await browser.close();
}
