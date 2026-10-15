'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.resolve(__dirname, '..');
(async () => {
  const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  const out = process.env.DASHBOARD_SCREENSHOTS || '/tmp/weconnect-dashboard-compact';
  fs.mkdirSync(out, {recursive:true});
  try {
    const page = await browser.newPage();
    let mode = [], pins = [], revision = 0;
    const errors = [], measurements = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/*', async route => {
      const url = new URL(route.request().url());
      if (url.pathname.startsWith('/system/workspace/')) {
        assert.equal(url.searchParams.get('tenant'), '1');
        assert.equal(url.searchParams.get('workspace'), 'dashboard-test');
        if (route.request().method() === 'POST') {
          const body = new URLSearchParams(route.request().postData());
          assert.equal(body.get('_csrf'), 'synthetic-dashboard-csrf');
          pins = JSON.parse(body.get('items')); revision++;
        }
        return route.fulfill({contentType:'application/json',body:JSON.stringify({ok:true,items:pins.map(pin=>({...pin,title:'Synthetischer Datensatz',url:'/system/customers/show?id='+pin.id})),revision:String(revision),date:'15.10.2026',unavailable:[],more:false})});
      }
      if (url.pathname === '/') return route.fulfill({contentType:'text/html',body:execFileSync('php',[path.join(__dirname,'support/dashboard_lists_page.php'),...mode])});
      const file = path.join(root,'public',url.pathname);
      return fs.existsSync(file) && fs.statSync(file).isFile() ? route.fulfill({path:file}) : route.abort();
    });
    for (const variant of [[],['no-news'],['no-pins'],['empty']]) {
      mode = variant;
      for (const width of [320,390,640,768,1100,1200,1440,1800,2560]) {
        await page.setViewportSize({width,height:1000});
        await page.goto('http://dashboard.test/');
        if (!mode.includes('empty') && !mode.includes('no-pins')) await page.locator('.w-dashboard-list-item .wc-pin-action').first().waitFor();
        await page.locator('.w-dashboard-lists-section').scrollIntoViewIfNeeded();
        await page.waitForTimeout(120); // UIkit grid/icon mutation settles.
        const rows = await page.locator('.w-dashboard-lists .w-dashboard-list-item').evaluateAll(elements => elements.map(row => {
          const b = el => { const r=el.getBoundingClientRect(); return {x:r.x,y:r.y,right:r.right,bottom:r.bottom,width:r.width,height:r.height}; };
          const main=row.querySelector('.w-dashboard-list-main');
          return {row:b(row),main:{...b(main),right:b(main).right-parseFloat(getComputedStyle(main).paddingRight),width:b(main).width-parseFloat(getComputedStyle(main).paddingRight)},status:b(row.querySelector('.w-dashboard-list-status')),actions:b(row.querySelector('.w-dashboard-list-actions')),controls:[...row.querySelectorAll('a,button')].map(b),overflow:row.scrollWidth>row.clientWidth+1};
        }));
        const label = `${width}-${mode.join('-') || 'news-pins'}`;
        measurements.push({label,rows});
        if ([390,1200,1440,1800].includes(width)) await page.locator('.w-dashboard-lists-section').screenshot({path:path.join(out,`${label}.png`)});
        // A short list must end after its own records, not stretch to its neighbour.
        const cards = await page.locator('.w-dashboard-lists .w-dashboard-list-card').evaluateAll(cards => cards.map(card => ({height:card.getBoundingClientRect().height, content:card.firstElementChild.getBoundingClientRect().height})));
        for (const card of cards) assert.ok(Math.abs(card.height-card.content)<=2, `${label}: no stretched empty card area`);
        for (const row of rows) {
          assert.ok(row.main.width >= Math.min(180,row.row.width-90), `${label}: readable text width (${row.main.width})`);
          for (const control of row.controls) assert.ok(control.height>=44 && control.width>=44, `${label}: accessible action size`);
          assert.equal(row.overflow,false,`${label}: no card overflow`);
          for (const box of [row.main,row.status,row.actions,...row.controls]) {
            assert.ok(box.x >= row.row.x-1 && box.right <= row.row.right+1,`${label}: content contained horizontally`);
            assert.ok(box.y >= row.row.y-1 && box.bottom <= row.row.bottom+1,`${label}: content contained vertically`);
          }
          const overlap=(a,b)=>Math.min(a.right,b.right)-Math.max(a.x,b.x)>1 && Math.min(a.bottom,b.bottom)-Math.max(a.y,b.y)>1;
          for (const box of [row.status,...row.controls]) assert.equal(overlap(row.main,box),false,`${label}: text does not overlap actions`);
          for (let i=0;i<row.controls.length;i++) for(let j=i+1;j<row.controls.length;j++) assert.equal(overlap(row.controls[i],row.controls[j]),false,`${label}: controls do not overlap`);
        }
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false,`${label}: no document overflow`);
        if (mode.includes('empty')) assert.equal(await page.locator('.w-dashboard-lists .w-empty').count(),2);
        else {
          assert.equal(rows.length,4);
          assert.equal(await page.locator('.w-dashboard-lists h2').nth(1).innerText(),'Meine aktuellen Kunden');
          assert.equal(await page.locator('.w-dashboard-lists a[href="/system/offers/edit?id=901"]').count(),1);
          if (width>=1200 && !mode.includes('no-news')) assert.ok(rows[1].row.height<=160, `${label}: compact short customer record`);
          assert.equal(await page.locator('.w-dashboard-lists a[href="/system/offers/create?customer_id=902"]').count(),1);
        }
      }
    }
    mode=[]; await page.setViewportSize({width:1440,height:1000}); await page.goto('http://dashboard.test/');
    const pin=page.locator('.w-dashboard-list-item .wc-pin-action').first();
    await pin.click(); assert.deepEqual(pins,[{type:'offer',id:901}]);
    await pin.focus(); assert.equal(await pin.evaluate(el=>document.activeElement===el),true);
    assert.equal(await page.locator('.w-dashboard-list-item[draggable="true"]').count(),4);
    assert.deepEqual(errors,[]);
    fs.writeFileSync(path.join(out,'measurements.json'),JSON.stringify(measurements,null,2));
    console.log('Dashboard lists: 36 viewport/state combinations, geometry, links, pin/drag/focus, empty states passed.');
  } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
