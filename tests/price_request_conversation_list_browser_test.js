'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
const root=path.resolve(__dirname,'..');
(async()=>{
  const pages=Object.fromEntries(['open','answered','reopened','error'].map(mode=>[mode,execFileSync('php',['tests/support/price_request_conversation_list_page.php',mode],{cwd:root,encoding:'utf8'})]));
  const browser=await chromium.launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL||'chrome'});
  try {
    const page=await browser.newPage(), errors=[];
    page.on('pageerror',error=>errors.push(error.message));
    await page.route('**/*',route=>{
      const url=new URL(route.request().url());
      if(pages[url.pathname.slice(1)]) return route.fulfill({contentType:'text/html',body:pages[url.pathname.slice(1)]});
      if(url.pathname.startsWith('/system/workspace/')) return route.fulfill({contentType:'application/json',body:JSON.stringify({ok:true,items:[],revision:'0'})});
      if(url.pathname.endsWith('/show')) return route.fulfill({contentType:'text/html',body:'<section id="rueckfragen">Gespräch</section>'});
      const file=path.join(root,'public',url.pathname);
      return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
    });
    for(const width of [1440,390,320]) {
      await page.setViewportSize({width,height:1000});
      await page.goto('http://conversation-list.test/open');
      const cards=page.locator('.w-spot-request-card');
      assert.equal(await cards.count(),3);
      assert.equal(await page.locator('form[action="/system/offers/price-requests/delete"]').count(),0,'Overview must not offer deletion even to superadmins');
      const pin=cards.first().getByRole('button',{name:'Preisanfrage #18 anheften',exact:true});
      await pin.waitFor();
      await pin.locator('svg').waitFor();
      const pinBox=await pin.boundingBox();
      for(const label of ['Öffnen','Bearbeiten']) {
        const buttonBox=await cards.first().getByRole('link',{name:label,exact:true}).boundingBox();
        assert.ok(pinBox.height<=buttonBox.height+1,`Pin must not exceed ${label} button height at ${width}px`);
        if(width>700) assert.ok(Math.abs(pinBox.y-buttonBox.y)<=1,'Desktop pin aligns with neighboring buttons');
      }
      const badge=page.getByRole('link',{name:'Offene Rückfrage'});
      assert.equal(await badge.count(),1);
      assert.equal(await badge.isVisible(),true);
      const completed=page.getByRole('link',{name:'Rückfragen abgeschlossen',exact:true});
      assert.equal(await completed.count(),1);
      assert.equal(await completed.isVisible(),true);
      assert.equal(await completed.getAttribute('href'),'/system/offers/price-requests/show?id=19#rueckfragen');
      assert.equal(await page.getByRole('link',{name:'Keine Rückfragen',exact:true}).count(),1);
      assert.equal(await cards.first().getByRole('link',{name:'Offene Rückfrage'}).count(),1);
      assert.equal(await badge.getAttribute('href'),'/system/offers/price-requests/show?id=18#rueckfragen');
      assert.equal(await page.getByRole('link',{name:'Öffnen',exact:true}).count(),3);
      assert.equal(await page.getByRole('link',{name:'Bearbeiten',exact:true}).count(),3);
      assert.equal(await page.locator('.w-spot-request-status').count(),3);
      assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'No horizontal overflow');
      await page.screenshot({path:`/private/tmp/price-request-conversation-list-${width}.png`,fullPage:true});
      await badge.click();
      await page.waitForURL('**/show?id=18#rueckfragen');
      await page.goto('http://conversation-list.test/answered');
      assert.equal(await page.getByRole('link',{name:'Offene Rückfrage'}).count(),0,'Explicit completion removes marker');
      assert.equal(await completed.count(),2,'Completed conversations keep a visible status');
      await page.goto('http://conversation-list.test/reopened');
      assert.equal(await badge.count(),1,'Reopening restores the open status');
      assert.equal(await completed.count(),1,'Other completed conversations remain completed');
      await page.goto('http://conversation-list.test/error');
      assert.equal(await page.locator('.w-pr-conversation__status').count(),0,'Load errors must not claim empty or completed conversations');
      assert.match(await page.getByRole('alert').innerText(),/Rückfragestatus konnte nicht geladen/);
      assert.equal(await page.locator('.w-spot-request-card').count(),3,'List stays usable on status failure');
    }
    assert.deepEqual(errors,[]);
    console.log('Price request overview markers: desktop/mobile, conversation link, open/completed/empty/reopened status and failure passed.');
  } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
