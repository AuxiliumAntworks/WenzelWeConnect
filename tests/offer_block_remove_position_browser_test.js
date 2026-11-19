'use strict';
// Nutzerauftrag 12.11.2026: Nach „Baustein entfernen“ springt die neu geladene Angebotsansicht an die Stelle des entfernten Bausteins.
const assert = require('node:assert/strict');
const path = require('node:path');
const {chromium} = require('playwright');
const http = require('node:http');
const fs = require('node:fs');
const script = path.join(__dirname, '../public/assets/admin/offer-block-remove-position.js');
function html(ids, hidden) {
 const rows = ids.map(id => `<tr id="moved-${id}"${hidden.includes(id) ? ' style="display:none"' : ''}><td>${id}</td><td>Baustein ${id}</td><td><div class="w-table-actions"><a href="/system/offers/block-edit/?offer_id=826&id=${id}">Bearbeiten</a><a class="rm" title="Baustein entfernen" href="/system/offers/remove-block?offer_id=826&id=${id}"><span>X</span></a></div></td></tr>`).join('');
 return `<!doctype html><html><head><style>body{margin:0;font:16px sans-serif}td{height:90px;border-bottom:1px solid #ccc}</style></head><body><div style="height:700px">Kopf</div><div id="offer-blocks" data-offer-id="826"><table><tbody>${rows}</tbody></table></div><div style="height:1500px">Fuß</div><script src="/assets/admin/offer-block-remove-position.js"></script></body></html>`;
}
(async () => {
 const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
 let failures = 0;
 const check = async (name, fn) => { try { await fn(); console.log('ok  ' + name); } catch (e) { failures++; console.log('FAIL ' + name + ': ' + e.message); } };
 try {
  for (const viewport of [{width:1440,height:900},{width:390,height:780}]) {
   for (const tenant of [false, true]) {
    const label = `${viewport.width}px ${tenant ? 'Mandant (#offer-blocks)' : 'Wenzel'}`;
    const ctx = await browser.newContext({viewport, reducedMotion:'reduce'});
    const page = await ctx.newPage();
    const errors = []; page.on('pageerror', e => errors.push(e.message));
    let ids = [], hidden = [], refreshOnly = false;
    const server = http.createServer((req, res) => {
     const url = new URL(req.url, 'http://127.0.0.1');
     if (url.pathname === '/assets/admin/offer-block-remove-position.js') { res.writeHead(200, {'content-type':'text/javascript'}); return res.end(fs.readFileSync(script)); }
     if (url.pathname === '/system/offers/remove-block') {
      const id = Number(url.searchParams.get('id'));
      if (refreshOnly) { res.writeHead(303, {location:'/system/offers/show?tenant=5&id=826&remove_link_refreshed=1#offer-blocks'}); return res.end(); }
      ids = ids.filter(x => x !== id);
      res.writeHead(tenant ? 303 : 302, {location: tenant ? '/system/offers/show?tenant=5&id=826&saved=1#offer-blocks' : '/system/offers/show?id=826&saved=1'}); return res.end();
     }
     res.writeHead(200, {'content-type':'text/html; charset=utf-8'}); res.end(html(ids, hidden));
    });
    await new Promise(r => server.listen(0, '127.0.0.1', r));
    const base = 'http://127.0.0.1:' + server.address().port;
    const rowTop = id => page.locator('#moved-' + id).evaluate(el => Math.round(el.getBoundingClientRect().top));
    const removeAndMeasure = async (id) => {
     await page.locator('#moved-' + id).scrollIntoViewIfNeeded();
     await page.evaluate(() => window.scrollBy(0, -150));
     const before = await rowTop(id);
     await Promise.all([page.waitForURL(/saved=1|remove_link_refreshed=1/), page.locator('#moved-' + id + ' a.rm').click()]);
     await page.waitForLoadState('load'); await page.waitForTimeout(150);
     return before;
    };
    await check(label + ': nachfolgender Baustein steht an alter Position', async () => {
     ids = [1,2,3,4,5,6,7,8,9,10,11,12]; hidden = []; refreshOnly = false;
     await page.goto(base + '/system/offers/show?id=826');
     const before = await removeAndMeasure(6);
     assert.equal(await page.locator('#moved-6').count(), 0);
     assert.ok(Math.abs(await rowTop(7) - before) <= 1, `Zeile 7 bei ${await rowTop(7)}, erwartet ${before}`);
     assert.equal(await page.evaluate(() => sessionStorage.length), 0, 'Merker wurde nicht verbraucht');
    });
    await check(label + ': letzter Baustein -> vorheriger, versteckte Zeilen übersprungen', async () => {
     ids = [1,2,3,4,5,6,7,8]; hidden = [7]; refreshOnly = false;
     await page.goto(base + '/system/offers/show?id=826');
     await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
     const before = await removeAndMeasure(8);
     const top6 = await rowTop(6);
     assert.ok(top6 >= 0 && top6 < viewport.height, `Zeile 6 nicht sichtbar (${top6})`);
     assert.ok(Math.abs(top6 - before) <= 1, `Zeile 6 bei ${top6}, erwartet ${before}`);
    });
    await check(label + ': nicht entfernt (aktualisierter Link) -> derselbe Baustein', async () => {
     ids = [1,2,3,4,5,6,7,8,9,10]; hidden = []; refreshOnly = true;
     await page.goto(base + '/system/offers/show?id=826');
     const before = await removeAndMeasure(5);
     assert.ok(Math.abs(await rowTop(5) - before) <= 1);
    });
    await check(label + ': normales Neuladen ohne Entfernen springt nicht', async () => {
     ids = [1,2,3,4,5,6,7,8,9,10]; hidden = []; refreshOnly = false;
     await page.goto(base + '/system/offers/show?id=826&saved=1');
     await page.waitForTimeout(100);
     assert.equal(await page.evaluate(() => window.scrollY), 0);
     // veralteter Merker wird ignoriert
     await page.evaluate(() => sessionStorage.setItem('wcOfferBlockRemovePosition:826', JSON.stringify({removed:'moved-9',anchor:'moved-9',top:100,ts:Date.now()-600000})));
     await page.goto(base + '/system/offers/show?id=826&saved=1');
     await page.waitForTimeout(100);
     assert.equal(await page.evaluate(() => window.scrollY), 0);
     // Merker eines anderen Angebots greift nicht
     await page.evaluate(() => sessionStorage.setItem('wcOfferBlockRemovePosition:999', JSON.stringify({removed:'moved-9',anchor:'moved-9',top:100,ts:Date.now()})));
     await page.goto(base + '/system/offers/show?id=826&saved=1');
     await page.waitForTimeout(100);
     assert.equal(await page.evaluate(() => window.scrollY), 0);
    });
    await check(label + ': keine JS-Fehler', async () => assert.deepEqual(errors, []));
    await ctx.close(); server.close();
   }
  }
 } finally { await browser.close(); }
 if (failures) { console.log(failures + ' Fehler'); process.exit(1); }
 console.log('alle Prüfungen bestanden');
})().catch(e => { console.error(e); process.exit(1); });
