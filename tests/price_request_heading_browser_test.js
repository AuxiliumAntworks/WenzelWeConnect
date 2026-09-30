'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.resolve(__dirname, '..');
(async () => {
  const html = execFileSync('php', ['tests/support/price_request_heading_page.php'], {cwd:root,encoding:'utf8'});
  const browser = await chromium.launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL || 'chrome'});
  try {
    const page = await browser.newPage();
    const errors=[]; page.on('pageerror', error => errors.push(error.message));
    let pins=[], revision=1, writes=0;
    const item={type:'price_request',id:19,title:'FTL Tagespreis',label:'Preisanfrage',meta:'Testkunde',url:'/system/offers/price-requests/show?id=19'};
    await page.route('**/*', route => {
      const url=new URL(route.request().url());
      if (url.pathname==='/system/workspace/pins') {
        assert.equal(url.searchParams.get('workspace'),'legacy');
        if (route.request().method()==='POST') {
          const body=new URLSearchParams(route.request().postData());
          assert.ok(body.get('_csrf'));
          assert.equal(body.get('revision'),String(revision));
          pins=JSON.parse(body.get('items')); revision++; writes++;
          assert.deepEqual(pins,[{type:'price_request',id:19}]);
        }
        return route.fulfill({contentType:'application/json',body:JSON.stringify({ok:true,items:pins.map(()=>item),revision:String(revision)})});
      }
      if(url.pathname==='/system/offers/price-requests') return route.fulfill({contentType:'text/html',body:html});
      if(url.pathname==='/system/offers/price-requests/show') return route.fulfill({contentType:'text/html',body:'<h1>Preisanfrage #19</h1>'});
      const file=path.join(root,'public',url.pathname);
      return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
    });
    for (const width of [1440,390,320]) {
      await page.setViewportSize({width,height:1000});
      await page.goto('http://price-heading.test/system/offers/price-requests');
      const card=page.locator('.w-spot-request-card').nth(1);
      assert.equal(await card.getByRole('heading',{name:'Preisanfrage #19',exact:true}).count(),1);
      assert.equal(await card.locator('.w-spot-request-custom-title').count(),0,'No duplicate generated route title');
      assert.equal(await card.locator('.w-spot-request-route dd').count(),2);
      assert.equal((await card.innerText()).split('Industriestraße 1').length-1,1,'Address appears once');
      assert.match(await card.locator('.w-spot-request-route').innerText(),/Österreich/);
      const edit=card.getByRole('link',{name:'Bearbeiten',exact:true});
      assert.equal((await edit.innerText()).trim(),'');
      assert.equal(await edit.locator('[uk-icon="pencil"] svg').count(),1,'Pencil renders');
      assert.equal(await edit.getAttribute('href'),'/system/offers/price-requests/edit?id=19');
      assert.equal(await page.locator('.w-spot-request-custom-title').first().innerText(),'Anfrage mit Rückfrage','Custom titles preserved');
      assert.equal(await card.getByRole('link',{name:'Rückfragen abgeschlossen',exact:true}).count(),1);
      const statusRight=await card.getByRole('link',{name:'Rückfragen abgeschlossen',exact:true}).evaluate(node=>node.closest('.w-spot-request-card').getBoundingClientRect().right-node.getBoundingClientRect().right);
      assert.ok(Math.abs(statusRight-17)<2,'Conversation status aligns with the right card edge');
      const pin=card.getByRole('button',{name:'Preisanfrage #19 anheften',exact:true});
      await pin.waitFor({state:'visible'});
      assert.equal(await pin.locator('[uk-icon*="plus"] svg').count(),1);
      const pinPosition=await pin.evaluate(node=>{
        const box=node.getBoundingClientRect(), card=node.closest('.w-spot-request-card').getBoundingClientRect();
        return {right:card.right-box.right,top:box.top-card.top};
      });
      assert.ok(Math.abs(pinPosition.right-17)<2 && Math.abs(pinPosition.top-16)<2,'Plus stays at the top right of the card');
      const boxes=await card.evaluate(node=>[...node.querySelectorAll('.w-spot-request-route dd')].map(n=>{const b=n.getBoundingClientRect();return {x:b.x,y:b.y};}));
      assert.equal(width>700?boxes[0].y===boxes[1].y:boxes[0].y<boxes[1].y,true,'Responsive route columns');
      assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'No horizontal overflow');
      await page.screenshot({path:`/private/tmp/price-request-heading-${width}.png`,fullPage:true});
      await pin.click();
      await page.waitForFunction(()=>document.querySelector('[data-workspace-pin-list] a')!==null);
      assert.equal(pins.length,1);
      const beforeRepeat=writes;
      await page.getByRole('button',{name:'Schreibtisch schließen',exact:true}).click();
      await pin.click();
      await page.waitForFunction(()=>document.querySelector('[data-workspace-message]').textContent==='Gespeichert.');
      assert.equal(writes,beforeRepeat+1,'Repeated pinning uses the existing save workflow');
      assert.deepEqual(pins,[{type:'price_request',id:19}],'Repeated pinning does not duplicate');
      await page.reload();
      const saved=page.locator('[data-workspace-pin-list] a');
      await saved.waitFor({state:'attached'});
      assert.equal(await saved.getAttribute('href'),item.url,'Persisted destination');
      await page.locator('[data-price-request-pin="19"] button').click();
      await saved.click();
      await page.waitForURL('**/show?id=19');
    }
    assert.deepEqual(errors,[]);
    console.log('Price request heading: responsive layout, preserved actions, icon labels, pin/reload/open and deduplication passed.');
  } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
