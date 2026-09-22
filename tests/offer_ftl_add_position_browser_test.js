'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
(async () => {
  const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    const page = await browser.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    let submitted;
    await page.route('**/*', route => {
      const request = route.request(), url = new URL(request.url());
      if (request.method() === 'POST') {
        submitted = new URLSearchParams(request.postData());
        return route.fulfill({contentType:'text/html', body:'Gespeichert'});
      }
      if (url.pathname === '/fixture') return route.fulfill({contentType:'text/html; charset=utf-8', body:execFileSync('php',[path.join(__dirname,'support/intermodal_fixed_page.php'),'block-spot'])});
      if (url.hostname !== 'fixture.invalid') return route.abort();
      const asset = path.join(__dirname, '../public', url.pathname);
      return fs.existsSync(asset) && fs.statSync(asset).isFile() ? route.fulfill({path:asset}) : route.abort();
    });
    await page.goto('https://fixture.invalid/fixture');
    const cards = page.locator('.js-spot-ftl-relation');
    assert.equal(await cards.count(), 1);
    const addressNames = await cards.first().locator('[name*="_stops]"]').evaluateAll(fields=>fields.map(f=>f.name));
    await cards.first().getByRole('button',{name:'Weitere Frachtposition hinzufügen',exact:true}).click();
    assert.equal(await cards.count(), 1, 'Adding freight must not add a relation');
    const positions = cards.first().locator('.js-ftl-position');
    assert.equal(await positions.count(), 2);
    assert.equal(await positions.nth(1).locator('[name$="[trailer]"]').inputValue(),'Katalog-Megatrailer', 'New freight position must use the configured catalog default');
    assert.deepEqual(await cards.first().locator('[name*="_stops]"]').evaluateAll(fields=>fields.map(f=>f.name)), addressNames, 'Addresses must occur only once');
    assert.deepEqual(await positions.nth(1).locator('[name]').evaluateAll(fields=>fields.map(f=>f.name.split('][').at(-1))), ['quantity]','trailer]','loading_type]','price]','loading_type_other]']);
    await positions.nth(1).locator('[name$="[trailer]"]').fill('Megatrailer');
    await positions.nth(1).locator('[name$="[price]"]').fill('275');
    await positions.nth(1).locator('[name$="[loading_type]"]').selectOption('other');
    await positions.nth(1).locator('[name$="[loading_type_other]"]').fill('Mitnahmestapler');
    assert.equal(await positions.first().locator('[name$="[trailer]"]').inputValue(),'Planentrailer');
    assert.equal(await positions.first().locator('[name$="[price]"]').inputValue(),'150');
    await cards.first().getByRole('button',{name:'Weitere Frachtposition hinzufügen',exact:true}).click();
    assert.equal(await positions.count(), 3);
    await positions.nth(2).getByRole('button',{name:'Frachtposition entfernen'}).click();
    await page.locator('#addSpotFtlRelation').click();
    assert.equal(await cards.count(), 2);
    assert.equal(await cards.nth(1).locator('.js-ftl-position').count(),1);
    assert.equal(await cards.nth(1).locator('[name$="[trailer]"]').inputValue(),'Katalog-Megatrailer', 'New relation must use the configured default');
    assert.equal(await cards.nth(1).locator('[name$="[sender_stops][0][zip]"]').inputValue(),'');
    await cards.nth(1).getByRole('button',{name:'Weitere Frachtposition hinzufügen',exact:true}).click();
    assert.equal(await cards.nth(1).locator('.js-ftl-position').count(),2);
    await cards.nth(1).locator('.js-remove-ftl-relation').click();
    await cards.first().screenshot({path:'/private/tmp/weconnect-ftl-positions.png'});
    await page.getByRole('button',{name:'Baustein speichern',exact:true}).click();
    await page.waitForURL('**/system/offers/block-edit/');
    assert.equal(submitted.get('spot_ftl_relations[0][sender_stops][0][zip]'),'8401');
    assert.equal(submitted.get('spot_ftl_relations[0][recipient_stops][0][zip]'),'80331');
    assert.equal(submitted.get('spot_ftl_relations[0][positions][1][trailer]'),'Megatrailer');
    assert.equal(submitted.get('spot_ftl_relations[0][positions][1][price]'),'275');
    assert.equal(submitted.get('spot_ftl_relations[0][positions][1][loading_type_other]'),'Mitnahmestapler');
    assert.equal([...submitted.keys()].some(name=>name.startsWith('spot_ftl_relations[1]')),false);
    assert.deepEqual(errors,[]);
    console.log('offer FTL add position browser test passed');
  } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
