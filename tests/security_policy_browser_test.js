const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');

(async () => {
    const headers = JSON.parse(execFileSync('php', ['-r',
        "require 'app/bootstrap.php'; echo json_encode(App\\Core\\SecurityHeaders::values([]));"
    ], {cwd: path.join(__dirname, '..'), encoding: 'utf8'}));
    const apache = fs.readFileSync(path.join(__dirname, '../public/.htaccess'), 'utf8');
    const svgPolicy = apache.match(/Header always set Content-Security-Policy "(sandbox;[^"]+)"/)[1];
    const browser = await chromium.launch({headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
    try {
        const page = await browser.newPage();
        const foreignRequests = [];
        await page.route('**/*', route => {
            const url = new URL(route.request().url());
            if (url.origin !== 'http://security.test') {
                foreignRequests.push(url.href);
                return route.abort();
            }
            if (url.pathname === '/unsafe.svg') {
                return route.fulfill({contentType: 'image/svg+xml', headers: {'Content-Security-Policy': svgPolicy}, body:
                    '<svg xmlns="http://www.w3.org/2000/svg" width="30" height="30"><script>window.svgExecuted=true</script><rect width="30" height="30" fill="green"/></svg>'});
            }
            return route.fulfill({headers, contentType: 'text/html', body: `<!doctype html>
                <script>window.violations=[];window.inlineWorks=true;document.addEventListener('securitypolicyviolation', e => violations.push(e.effectiveDirective));</script>
                <base href="http://foreign.test/">
                <object data="http://foreign.test/active.html" type="text/html"></object>
                <form action="http://foreign.test/receive" method="post"><button>Foreign</button></form>
                <form action="/saved" method="post"><button>Local</button></form>`});
        });
        await page.goto('http://security.test/');
        assert(await page.evaluate(() => window.inlineWorks), 'Legacy inline UI remains usable');
        assert.equal(await page.evaluate(() => document.baseURI), 'http://security.test/');
        await page.getByRole('button', {name: 'Foreign', exact: true}).click({noWaitAfter: true});
        await page.waitForFunction(() => ['base-uri', 'object-src', 'form-action'].every(d => violations.includes(d)));
        assert.deepEqual(foreignRequests, [], 'Enforced restrictions stop requests, not just report them');
        await page.evaluate(() => document.querySelector('form[action="/saved"]').requestSubmit());
        await page.waitForURL('http://security.test/saved');
        await page.goto('http://security.test/unsafe.svg');
        assert.equal(await page.evaluate(() => window.svgExecuted), undefined, 'Direct SVG scripts are sandboxed');
        assert.equal(await page.locator('rect').count(), 1, 'SVG graphics remain present');
        console.log('security policy browser tests passed');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exit(1); });
