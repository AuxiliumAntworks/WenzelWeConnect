'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.resolve(__dirname, '..');

(async () => {
  const browser = await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    for (const width of [1280,375]) {
      const page = await browser.newPage({viewport:{width,height:950},hasTouch:width===375});
      page.setDefaultTimeout(5000);
      const errors=[]; page.on('pageerror',e=>errors.push(e.message));
      let saved = null;
      await page.route('**/*', route => {
        const request=route.request(), url=new URL(request.url());
        if(url.hostname!=='spot-country.test') return route.abort();
        if(url.pathname==='/fixture' || request.method()==='POST') {
          if(request.method()==='POST') saved=request.postData();
          const html=execFileSync('php',[path.join(__dirname,'support/intermodal_fixed_page.php'),'block-spot',saved?'country-roundtrip':'mixed'],{input:saved||'',encoding:'utf8'});
          return route.fulfill({contentType:'text/html; charset=utf-8',body:html.replace('</body>','<script src="/assets/admin/country-select.js"></script></body>')});
        }
        const file=path.join(root,'public',url.pathname);
        return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
      });
      await page.goto('http://spot-country.test/fixture');
      const first=page.locator('.js-spot-ftl-relation').first();
      const catalog=await first.locator('select[data-spot-options="country"]').first().evaluate(el=>Array.from(el.options,o=>o.value).sort());
      assert.ok(catalog.length>1);
      if(process.env.SPOT_COUNTRY_EVIDENCE) {
        fs.mkdirSync(process.env.SPOT_COUNTRY_EVIDENCE,{recursive:true});
        if(await first.locator('.js-toggle-relation').getAttribute('aria-expanded')==='false') await first.locator('.js-toggle-relation').click();
        await first.screenshot({path:path.join(process.env.SPOT_COUNTRY_EVIDENCE,`existing-${width}.png`)});
      }
      if(process.env.SPOT_COUNTRY_VISUAL_ONLY) { await page.close(); continue; }
      // Actual add-address buttons, including an existing and a newly added full-load relation.
      await page.locator('#addSpotFtlRelation').click();
      await page.locator('#addSpotLtlRelation').click();
      const newLtl=page.locator('.js-spot-ltl-relation').last();
      await newLtl.locator('[name$="[spot_type]"]').selectOption('ltl');
      await newLtl.locator('[name$="[loading_unit_code]"]').selectOption('EUR');
      await newLtl.locator('[name$="[price]"]').fill('125');
      const cards=[first,page.locator('.js-spot-ftl-relation').last(),page.locator('.js-spot-ltl-relation').first(),newLtl];
      for(const card of cards) {
        if(await card.locator('.js-toggle-relation').getAttribute('aria-expanded')==='false') await card.locator('.js-toggle-relation').click();
        for(const side of ['sender','recipient']) {
          const editor=card.locator('.w-spot-stop-editor[data-stop-side="'+side+'"]');
          await editor.locator('.js-spot-stop-add').click();
          const row=editor.locator('.js-spot-stop').last();
          const select=row.locator('select');
          assert.deepEqual(await select.evaluate(el=>Array.from(el.options,o=>o.value).sort()),catalog,'Added '+side+' receives the complete catalog');
          const input=row.locator('.w-country-combobox-input');
          await input.fill('Deutsch');
          await row.getByRole('option',{name:/Deutschland/}).click();
          assert.equal(await select.inputValue(),'DE');
          if(width===375) await input.tap(); else await input.click();
          assert.equal(await row.getByRole('listbox').isVisible(),true);
          await input.press('Escape');
        }
      }
      // Duplicated relations retain chosen countries and still create complete new address fields.
      await first.getByRole('button',{name:'Relation duplizieren',exact:true}).click();
      const copy=page.locator('.js-spot-ftl-relation').nth(1);
      assert.equal(await copy.locator('[name$="[recipient_stops][1][country]"]').inputValue(),'DE');
      const copyEditor=copy.locator('.w-spot-stop-editor[data-stop-side="recipient"]');
      await copyEditor.locator('.js-spot-stop-add').click();
      assert.deepEqual(await copyEditor.locator('.js-spot-stop').last().locator('select').evaluate(el=>Array.from(el.options,o=>o.value).sort()),catalog);
      if(process.env.SPOT_COUNTRY_EVIDENCE) {
        if(await first.locator('.js-toggle-relation').getAttribute('aria-expanded')==='false') await first.locator('.js-toggle-relation').click();
        await first.screenshot({path:path.join(process.env.SPOT_COUNTRY_EVIDENCE,`added-${width}.png`)});
      }
      const expected=await page.locator('select[name$="[country]"]').evaluateAll(nodes=>nodes.map(n=>({name:n.name,value:n.value})));
      assert.equal(expected.filter(x=>x.value==='DE').length>=8,true);
      await page.getByRole('button',{name:'Baustein speichern',exact:true}).click();
      await page.waitForURL('**/system/offers/block-edit/');
      assert.ok(saved,'Synthetic POST reached the test handler');
      // Real rowsFromPost + normalize + view render in the fixture, with no production database.
      assert.deepEqual(await page.locator('select[name$="[country]"]').evaluateAll(nodes=>nodes.map(n=>({name:n.name,value:n.value}))),expected);
      assert.deepEqual(errors,[]);
      await page.close();
    }
    console.log(process.env.SPOT_COUNTRY_VISUAL_ONLY ? 'SPOT baseline screenshots captured.' : 'SPOT added-address country tests passed: existing/new/copied FTL, existing/new LTL, both sides, desktop/touch, POST and re-render.');
  } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
