// Runner-local browser smoke test. Never use against a deployed service.
import assert from 'node:assert/strict';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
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
    assert.equal(new URL(page.url()).pathname, new URL(route, base).pathname, 'Unexpected redirect');
    await page.evaluate(() => document.fonts.ready);
}

async function assertNoOverflow(page, width) {
    const scrollWidth = await page.evaluate(() => document.documentElement.scrollWidth);
    assert.ok(scrollWidth <= width + 1, `Horizontal overflow: ${scrollWidth}px at ${width}px`);
}

const fixture = JSON.parse(readFileSync('wt-report-fixture.json', 'utf8'));
assert.ok(Number.isInteger(fixture.yearId));
assert.match(fixture.vatPeriod, /^\d{4}-\d{2}-\d{2}$/);
const normalise = text => text.replace(/[\s\u00a0\u202f]+/g, ' ').trim();

async function assertRowLast(page, first, amount) {
    const row = page.locator('main tr').filter({
        has: page.locator('td:first-child').filter({ hasText: first }),
    });
    assert.equal(await row.count(), 1, 'Expected one report row: ' + first);
    await row.waitFor({ state: 'visible' });
    assert.equal(normalise(await row.locator('td').last().innerText()), amount);
}

async function reportPdf(page, name, rows = []) {
    assert.equal(await page.locator('body[data-wt-report-print]').count(), 1);
    const mark = page.locator('[data-wt-report-print-mark]');
    assert.equal(await mark.count(), 1);
    assert.equal(await mark.isVisible(), false, 'Print mark should be hidden on screen');
    assert.ok(await page.locator('[data-sticky-bar]:visible').count() > 0);
    await page.emulateMedia({ media: 'print', colorScheme: 'light' });
    try {
        await mark.waitFor({ state: 'visible' });
        await page.locator('[data-wt-print-shell]').waitFor({ state: 'visible' });
        assert.equal(await page.locator('[data-sticky-bar]:visible').count(), 0);
        assert.equal(await page.locator('[data-wt-print-shell] > footer:visible').count(), 0);
        assert.equal(await page.locator('[data-guide-tips]').count(), 0);
        await mark.locator('img').evaluate(img => img.decode());
        assert.match(await mark.locator('img').getAttribute('src'), /wt-redovisning\.svg$/);
        assert.match(await page.locator('main').innerText(), /Demo AB/);
        for (const [first, amount] of rows) await assertRowLast(page, first, amount);
        if (name === 'verifikationer') {
            const heads = page.locator('[data-wt-report-card] table thead');
            assert.equal(await heads.count(), 2);
            for (const head of await heads.all()) {
                assert.equal(await head.isVisible(), true);
                const bounds = await head.boundingBox();
                assert.ok(bounds && bounds.height > 10 && bounds.width > 100, 'Voucher column headers must be visible in print');
                assert.match(await head.innerText(), /Debet\s+Kredit\s+Kontosaldo/);
            }
        }
        const pdf = await page.pdf({ path: out + '/' + name + '.pdf', format: 'A4', printBackground: true });
        assert.equal(pdf.subarray(0, 5).toString(), '%PDF-');
        assert.ok(pdf.length > 1000, 'Unexpectedly small PDF');
        // Chromium's uncompressed page dictionaries: short fixed fixtures must
        // fit on one page, with no trailing blank viewport page.
        if (['saldobalans', 'balans', 'moms', 'verifikationer', 'resultat', 'huvudbok'].includes(name)) {
            assert.equal((pdf.toString('latin1').match(/\/Type\s*\/Page\b/g) || []).length, 1, 'Expected one page: ' + name);
        }
    } finally {
        await page.emulateMedia({ media: 'screen' });
        assert.ok(await page.locator('[data-sticky-bar]:visible').count() > 0);
    }
}

async function csv(page, name, expected) {
    const href = await page.getByRole('link', { name: 'Ladda ner för Excel (CSV)' }).getAttribute('href');
    const url = new URL(href, base);
    assert.equal(url.origin, base);
    assert.equal(url.pathname, '/rapporter/csv');
    const response = await page.request.get(url.href, { maxRedirects: 0 });
    assert.equal(response.status(), 200);
    assert.match(response.headers()['content-type'], /text\/csv/);
    const bytes = await response.body();
    assert.equal(bytes.subarray(0, 3).toString('hex'), 'efbbbf');
    const rows = bytes.subarray(3).toString('utf8').split(/\r?\n/);
    for (const pattern of expected) {
        assert.ok(rows.some(row => pattern.test(row)), 'Missing expected CSV row for ' + name + ': ' + pattern);
    }
    writeFileSync(out + '/' + name + '.csv', bytes);
}

async function reports(page, label, width) {
    const allReports = [
        ['saldobalans', 'Saldobalans', [[/^1930\b/, '1 000,00']], [/^1930;.*;0,00;1250,00;250,00;1000,00$/]],
        ['resultat', 'Resultatrapport', [[/^Beräknat resultat$/, '800,00']], [/^"Beräknat resultat";;;800,00;$/]],
        ['balans', 'Balansrapport', [[/^Summa tillgångar$/, '1 000,00'], [/^Summa eget kapital och skulder$/, '1 000,00']], [/^.*;1930;.*;0,00;1000,00;1000,00$/, /^"Beräknat resultat, ännu inte bokfört";;;0,00;800,00;800,00$/]],
        ['huvudbok', 'Huvudbok', [], [/^1930;.*;1250,00;0,00;1250,00$/, /^1930;.*;0,00;250,00;1000,00$/]],
        ['verifikationer', 'Verifikationslista', [], [/"WT rapporttest försäljning";1930;.*;1250,00;0,00;;$/, /"WT rapporttest inköp";1930;.*;0,00;250,00;;$/]],
    ];
    // Exercise every report on desktop; also verify the trial balance and VAT
    // screens at all four existing light/dark and mobile/desktop viewports.
    for (const [key, title, rows, patterns] of (label === 'desktop-light' ? allReports : allReports.slice(0, 1))) {
        await visit(page, '/rapporter?ar=' + fixture.yearId + '&rapport=' + key);
        await page.getByRole('heading', { name: title, exact: true }).waitFor();
        for (const [first, amount] of rows) await assertRowLast(page, first, amount);
        if (key === 'verifikationer') {
            assert.match(await page.locator('main').innerText(), /WT rapporttest försäljning/);
            assert.match(await page.locator('main').innerText(), /WT rapporttest inköp/);
        }
        await assertNoOverflow(page, width);
        await page.screenshot({ path: out + '/' + key + '-' + label + '.png', fullPage: true });
        if (label === 'desktop-light') {
            await csv(page, key, patterns);
            await reportPdf(page, key, rows);
        }
    }
    await visit(page, '/moms?ar=' + fixture.yearId + '&period=' + fixture.vatPeriod);
    const vatRows = [['05', '1 000'], ['10', '250'], ['48', '50'], ['49', '200']]
        .map(([box, amount]) => [new RegExp('^' + box + '$'), amount]);
    for (const [first, amount] of vatRows) await assertRowLast(page, first, amount);
    await assertNoOverflow(page, width);
    await page.screenshot({ path: out + '/moms-' + label + '.png', fullPage: true });
    if (label === 'desktop-light') await reportPdf(page, 'moms', vatRows);
    console.log('PASS: ' + label + ' reports and VAT' + (label === 'desktop-light' ? ' + CSV + PDF' : ''));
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
            await reports(page, label, width);
        } finally {
            await context.close();
        }
    }
} finally {
    await browser.close();
}
