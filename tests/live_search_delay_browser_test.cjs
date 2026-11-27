// Nutzerauftrag 26.11.2026: Livesuche-Verzögerung. Prüft die Einstellungsseite (Desktop/Mobil, Fehler-/Gespeichert-Zustand)
// und misst, dass die gemeinsame Firmenauswahl die am <html>-Element eingestellte Wartezeit verwendet.
// Aufruf im Projektordner: node tests/live_search_delay_browser_test.cjs [Ausgabeordner für Screenshots]
const path = require('path'), fs = require('fs'), {execFileSync} = require('child_process');
const {chromium} = require(path.join(process.cwd(), 'node_modules/playwright'));
const out = process.argv[2] || '';
const failures = [];
const check = (ok, label) => { if (!ok) failures.push(label); };
const serve = page => page.route('**/*', route => {
    const url = new URL(route.request().url());
    if (url.pathname === '/settings') return route.fulfill({contentType: 'text/html', body: execFileSync('php', ['tests/support/live_search_settings_page.php', url.searchParams.get('mode') || 'default'])});
    if (url.pathname === '/picker') {
        const attr = url.searchParams.has('delay') ? ` data-live-search-delay="${url.searchParams.get('delay')}"` : '';
        return route.fulfill({contentType: 'text/html', body: `<!doctype html><html lang="de"${attr}><head><meta charset="utf-8"><script src="/assets/admin/company-picker.js"></script></head><body>
<input id="q"><input type="hidden" id="v"><script>
window.searchAt = []; window.lastInput = 0;
document.getElementById('q').addEventListener('input', () => { window.lastInput = performance.now(); }, true);
WenzelCompanyPicker.mount({input: document.getElementById('q'), value: document.getElementById('v'), search: async q => { window.searchAt.push({q, t: performance.now()}); return []; }});
</script></body></html>`});
    }
    const local = path.join('public', url.pathname);
    return fs.existsSync(local) && fs.statSync(local).isFile() ? route.fulfill({path: local}) : route.abort();
});
(async () => {
    const browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
    // 1) Einstellungsseite
    for (const width of [1280, 390]) {
        for (const mode of ['default', 'error', 'saved']) {
            const page = await browser.newPage({viewport: {width, height: 900}});
            await serve(page);
            await page.goto('http://x.test/settings?mode=' + mode);
            await page.waitForTimeout(300);
            const overflow = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
            check(overflow <= 0, `${mode} ${width}: kein horizontaler Überlauf (${overflow})`);
            check(await page.locator('h1').count() === 1, `${mode} ${width}: genau eine H1`);
            check(await page.locator('.wc-page-header [data-settings-back]').count() === 1, `${mode} ${width}: Rücksprung genau einmal im Seitenkopf`);
            check(await page.locator('form [data-settings-back], .wc-actions a').count() === 0, `${mode} ${width}: kein Rücksprung in der Formularaktion`);
            const box = await page.locator('#live-search-delay').boundingBox();
            check(box && box.height >= 40, `${mode} ${width}: Eingabe ausreichend hoch`);
            const btn = await page.locator('.wc-actions button').boundingBox();
            check(btn && btn.height >= 44, `${mode} ${width}: Speichern mindestens 44 px hoch (${btn && btn.height})`);
            if (mode === 'error') {
                check(await page.evaluate(() => document.activeElement && document.activeElement.id === 'live-search-delay'), `error ${width}: Fehlerfeld fokussiert`);
                const border = await page.locator('#live-search-delay').evaluate(el => getComputedStyle(el).borderTopColor);
                const danger = await page.evaluate(() => { const p = document.createElement('div'); p.style.color = 'var(--wc-color-danger)'; document.body.append(p); const c = getComputedStyle(p).color; p.remove(); return c; });
                check(border === danger, `error ${width}: roter Rand (${border} / ${danger})`);
                check(await page.locator('#live-search-delay[aria-invalid="true"]').count() === 1, `error ${width}: aria-invalid`);
                check(await page.locator('#live-search-delay-error').isVisible(), `error ${width}: Meldung am Feld sichtbar`);
            }
            if (mode === 'saved') check(await page.locator('.uk-alert-success, .wc-alert--success, [class*="success"]').count() >= 1, `saved ${width}: Erfolgsmeldung`);
            if (out) await page.screenshot({path: path.join(out, `livesuche-${mode}-${width}.png`), fullPage: true});
            await page.close();
        }
    }
    // 2) Wartezeit der gemeinsamen Firmenauswahl
    const measure = async query => {
        const page = await browser.newPage();
        await serve(page);
        await page.goto('http://x.test/picker' + query);
        await page.evaluate(() => { window.searchAt = []; });
        const input = page.locator('#q');
        await input.focus();
        await page.waitForTimeout(1200); // Fokus-Suche ohne Text abwarten (unter zwei Zeichen keine Anfrage)
        await page.evaluate(() => { window.searchAt = []; });
        // Schnelles Tippen: nur eine Suche nach der letzten Eingabe
        await input.pressSequentially('Wen', {delay: 40});
        await page.waitForTimeout(1600);
        const calls = await page.evaluate(() => window.searchAt);
        const typedAt = await page.evaluate(() => window.lastInput);
        await page.close();
        return {count: calls.length, waited: calls.length ? Math.round(calls[0].t - typedAt) : null, q: calls[0] && calls[0].q};
    };
    const results = {};
    for (const [label, query, expected] of [['ohne Attribut', '', 300], ['300', '?delay=300', 300], ['600', '?delay=600', 600], ['100', '?delay=100', 100], ['ungültig', '?delay=abc', 300]]) {
        const r = await measure(query);
        results[label] = r;
        check(r.count === 1 && r.q === 'Wen', `${label}: genau eine Suche nach der letzten Eingabe (${JSON.stringify(r)})`);
        check(r.waited !== null && r.waited >= expected - 5 && r.waited <= expected + 60, `${label}: Wartezeit ≈ ${expected} ms (gemessen ${r.waited})`);
    }
    console.log(JSON.stringify(results));
    await browser.close();
    if (failures.length) { console.error(failures.join('\n')); process.exit(1); }
    console.log('live_search_delay_browser_test: OK');
})().catch(e => { console.error(e); process.exit(1); });
