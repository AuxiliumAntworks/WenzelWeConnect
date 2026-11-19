// Browserprüfung input-limit-guard.js (Nutzerauftrag 13.11.2026): zu große Formulare werden nicht gesendet,
// Eingaben bleiben stehen, rote Systemmeldung; Formulare innerhalb der Grenze werden normal gesendet.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const http = require('node:http');
const {chromium} = require('playwright');

const root = path.resolve(__dirname, '..');
const asset = name => fs.readFileSync(path.join(root, 'public/assets/admin', name), 'utf8');
const page = `<!doctype html><html><head><meta charset="utf-8"></head><body>
<form id="f" method="post" action="/save"><input name="_csrf" value="t">
<div id="rows"></div><input id="note" name="note" value=""><button id="go" type="submit">Speichern</button></form>
<form id="g" method="get" action="/search"><div id="grows"></div><button id="ggo">Suchen</button></form>
<script src="/global-toast.js"></script><script src="/guard.js" data-max-input-vars="20"></script>
<script>function rows(id,n,name){var h='';for(var i=0;i<n;i++)h+='<input name="'+name+'['+i+']" value="v">';document.getElementById(id).innerHTML=h;}</script>
</body></html>`;

(async () => {
  let posted = 0;
  const server = http.createServer((req, res) => {
    if (req.url === '/') { res.writeHead(200, {'Content-Type': 'text/html'}); return res.end(page); }
    if (req.url === '/global-toast.js') { res.writeHead(200, {'Content-Type': 'text/javascript'}); return res.end(asset('global-toast.js')); }
    if (req.url === '/guard.js') { res.writeHead(200, {'Content-Type': 'text/javascript'}); return res.end(asset('input-limit-guard.js')); }
    if (req.url === '/save') { posted++; res.writeHead(200, {'Content-Type': 'text/html'}); return res.end('<p id="ok">gespeichert</p>'); }
    if (req.url.startsWith('/search')) { res.writeHead(200, {'Content-Type': 'text/html'}); return res.end('<p id="found">gesucht</p>'); }
    res.writeHead(404); res.end();
  });
  await new Promise(r => server.listen(0, '127.0.0.1', r));
  const base = `http://127.0.0.1:${server.address().port}`;
  const browser = await chromium.launch({headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  const shots = process.env.INPUT_LIMIT_SHOTS || '';
  try {
    for (const viewport of [{width: 1440, height: 900}, {width: 390, height: 844}]) {
      const p = await browser.newPage({viewport});
      // 1) zu groß: 1 (_csrf) + 19 + note = 21 > 20 → nicht senden, Eingabe bleibt, Meldung sichtbar
      await p.goto(base + '/');
      await p.evaluate(() => rows('rows', 19, 'r'));
      await p.fill('#note', 'Ungespeicherte Eingabe');
      await p.click('#go');
      await p.waitForSelector('.w-toast-stack, #w-toast-stack', {timeout: 3000});
      const toast = await p.textContent('#w-toast-stack');
      assert.match(toast, /Formular zu groß/);
      assert.match(toast, /21 Felder/);
      assert.match(toast, /höchstens 20/);
      assert.equal(await p.inputValue('#note'), 'Ungespeicherte Eingabe');
      assert.equal(posted, 0, 'zu großes Formular darf nicht gesendet werden');
      if (shots) await p.screenshot({path: path.join(shots, `zu-gross-${viewport.width}.png`)});
      // 2) programmatisches form.submit() ebenfalls angehalten
      await p.evaluate(() => document.getElementById('f').submit());
      await p.waitForTimeout(300);
      assert.equal(posted, 0, 'form.submit() darf zu großes Formular nicht senden');
      assert.equal(p.url(), base + '/');
      // 3) GET-Formulare unberührt
      await p.evaluate(() => rows('grows', 30, 'q'));
      await Promise.all([p.waitForURL(/\/search/), p.click('#ggo')]);
      assert.ok(await p.$('#found'));
      // 4) genau an der Grenze: 1 + 18 + note = 20 → senden
      await p.goto(base + '/');
      await p.evaluate(() => rows('rows', 18, 'r'));
      await Promise.all([p.waitForURL(/\/save/), p.click('#go')]);
      assert.ok(await p.$('#ok'));
      assert.equal(posted, 1);
      posted = 0;
      await p.close();
    }
    console.log('OK input_limit_guard_browser_test (Desktop + Mobil)');
  } finally {
    await browser.close();
    server.close();
  }
})().catch(e => { console.error(e); process.exit(1); });
