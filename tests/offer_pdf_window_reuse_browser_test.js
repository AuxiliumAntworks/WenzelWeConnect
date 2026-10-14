'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const http = require('node:http');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.resolve(__dirname, '..');
const links = JSON.parse(execFileSync('php', [path.join(__dirname, 'support/offer_pdf_window_links.php')], {encoding:'utf8'}));
assert.equal(links.length,10);
const pages = links.map((link,i)=>`<div data-case="${i}">${link.html}</div>`).join('');
const html = `<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><body class="wc-design-system"><main>${pages}<a id="other" href="/system/offers/pdf?id=703" target="wc-offer-pdf-703">Angebot 703</a><iframe src="/frame"></iframe></main>`;
const hits=[];
let pdfMode=false;
function syntheticPdf() {
 const objects=['<< /Type /Catalog /Pages 2 0 R >>','<< /Type /Pages /Kids [3 0 R] /Count 1 >>','<< /Type /Page /Parent 2 0 R /MediaBox [0 0 200 200] /Contents 4 0 R >>','<< /Length 0 >>\nstream\nendstream'];
 let data='%PDF-1.4\n', offsets=[0];
 objects.forEach((o,i)=>{offsets.push(Buffer.byteLength(data));data+=`${i+1} 0 obj\n${o}\nendobj\n`;});
 const start=Buffer.byteLength(data);data+='xref\n0 5\n0000000000 65535 f \n';
 data+=offsets.slice(1).map(o=>String(o).padStart(10,'0')+' 00000 n \n').join('');
 return Buffer.from(data+`trailer\n<< /Size 5 /Root 1 0 R >>\nstartxref\n${start}\n%%EOF\n`);
}
const server=http.createServer((req,res)=>{
  const url=new URL(req.url,'http://localhost');
  if(url.pathname==='/system/offers/pdf') {
    hits.push(url.search);res.setHeader('Cache-Control','no-store');
    if(pdfMode){res.setHeader('Content-Type','application/pdf');res.setHeader('Content-Disposition','inline');return res.end(syntheticPdf());}
    res.setHeader('Content-Type','text/html');
    return res.end(`<title>PDF response ${url.searchParams.get('id')}</title>Isolierte PDF-Zielantwort ${hits.length}`);
  }
  if(url.pathname.startsWith('/assets/')) {
    const file=path.join(root,'public',url.pathname);
    if(fs.existsSync(file)){res.setHeader('Content-Type','text/css');return res.end(fs.readFileSync(file));}
  }
  res.setHeader('Content-Type','text/html');res.end(url.pathname==='/frame'?links[0].html:html);
});
(async()=>{
 await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve));
 const base=`http://127.0.0.1:${server.address().port}`;
 
 const browser=await chromium.launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL || 'chrome'});
 try {
  for(const mode of [false,true]) for(const width of [1440,390]) {
   pdfMode=mode;
   const context=await browser.newContext({viewport:{width,height:900}});
   context.setDefaultTimeout(10000);context.setDefaultNavigationTimeout(10000);
   const page=await context.newPage();await page.goto(base);
   for(let i=0;i<links.length;i++) {
    const a=page.locator(`[data-case="${i}"] a`);
    assert.equal(await a.getAttribute('target'),'wc-offer-pdf-702',links[i].source);
    assert.ok(!/noopener|noreferrer/.test(await a.getAttribute('rel')||''),links[i].source);
   }
   const before=await page.screenshot({fullPage:true});
   if(process.env.PDF_TEST_ARTIFACTS)fs.writeFileSync(path.join(process.env.PDF_TEST_ARTIFACTS,`links-${width}.png`),before);
   await page.locator('a[target="wc-offer-pdf-702"]').evaluateAll(anchors=>anchors.forEach(a=>a.target='_blank'));
   const after=await page.screenshot({fullPage:true});assert.deepEqual(before,after,'Target change affects appearance');
   await page.reload();
   const [pdf702]=await Promise.all([context.waitForEvent('page'),page.locator('[data-case="0"] a').click()]);
   await pdf702.waitForLoadState();assert.equal(context.pages().length,2);
   for(let i=0;i<links.length;i++) {
    await Promise.all([pdf702.waitForEvent('framenavigated'),page.locator(`[data-case="${i}"] a`).evaluate(a=>a.click())]);
    assert.equal(context.pages().length,2,'Repeated 702 creates another page: '+links[i].source);
    assert.equal(new URL(pdf702.url()).searchParams.get('id'),'702');
   }
   const [pdf703]=await Promise.all([context.waitForEvent('page'),page.locator('#other').click()]);
   await pdf703.waitForLoadState();assert.equal(context.pages().length,3);
   await Promise.all([pdf703.waitForEvent('framenavigated'),page.locator('#other').click()]);
   assert.equal(context.pages().length,3,'Repeated 703 creates another page');
   await Promise.all([pdf702.waitForEvent('framenavigated'),page.frameLocator('iframe').locator('a').click()]);
   assert.equal(context.pages().length,3,'Embedded detail creates duplicate PDF');
   await pdf702.close();
   const [reopened]=await Promise.all([context.waitForEvent('page'),page.locator('[data-case="0"] a').click()]);
   await reopened.waitForLoadState();assert.equal(context.pages().length,3,'Closed PDF cannot reopen');
   assert.equal(new URL(pdf703.url()).searchParams.get('id'),'703');
   await context.close();
   console.log(`PASS ${mode?'PDF':'HTML'} ${width}px: ten real view links, 702 reuse, 703 separation/reuse, iframe, close/reopen, pixel-identical links`);
  }
  assert.ok(hits.some(query=>query.includes('tenant=7')),'Tenant query dropped');
 } finally {await browser.close();server.close();}
})().catch(error=>{console.error(error);server.close();process.exitCode=1;});
