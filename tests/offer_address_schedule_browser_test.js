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
    const errors=[];
    page.on('pageerror', error=>errors.push(error.message));
    await page.route('**/*', async route => {
      const url = new URL(route.request().url());
      if(url.pathname==='/fixture') return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',[path.join(__dirname,'support/offer_address_schedule_page.php')]).toString()});
      if(url.pathname==='/system/offers/address-search') {
        await new Promise(resolve=>setTimeout(resolve,150));
        return route.fulfill({json:{ok:true,items:[{id:21,display:'Neue Niederlassung'}],schedule_hints:{0:'Mittwoch: 09:00–11:00 Uhr',21:'Nur nach telefonischer Voranmeldung\nTor 2'}}});
      }
      if(url.pathname.startsWith('/system/')) return route.fulfill({json:{ok:true,items:[]}});
      const asset=path.join(__dirname,'../public',url.pathname);
      return fs.existsSync(asset)&&fs.statSync(asset).isFile()?route.fulfill({path:asset}):route.abort();
    });
    for(const width of [1440,390]) {
      await page.setViewportSize({width,height:950});
      await page.goto('https://fixture.invalid/fixture');
      const hint=page.locator('#offer-address-schedule-hint');
      assert.deepEqual(await hint.evaluate(el=>{const s=getComputedStyle(el);return [s.paddingTop,s.paddingRight,s.paddingBottom,s.paddingLeft];}),['16px','16px','16px','16px']);
      await page.evaluate(()=>document.documentElement.style.setProperty('--w-alert-padding','24px'));
      assert.equal(await hint.evaluate(el=>getComputedStyle(el).paddingLeft),'24px');
      await page.evaluate(()=>document.documentElement.style.removeProperty('--w-alert-padding'));
      assert.match(await hint.innerText(),/Montag: 08:00–12:00/);
      assert.equal(await hint.isVisible(),true);
      assert.match(await hint.innerText(),/Voranmeldung nötig/);
      assert.match(await hint.innerText(),/<script>/);
      assert.equal(await page.evaluate(()=>window.loadingNoteExecuted),undefined);
      await page.selectOption('#offer-address-select','11');
      assert.doesNotMatch(await hint.innerText(),/Voranmeldung nötig/);
      assert.match(await hint.innerText(),/Dienstag: 06:00–09:00, 13:00–16:00/);
      assert.match(await hint.innerText(),/Freitag/);
      await page.selectOption('#offer-address-select','12');
      assert.equal(await hint.isVisible(),true);
      assert.equal(await hint.locator('[data-loading-schedule-text]').innerText(),'Für die gewählte Adresse sind keine Lade- & Entladezeiten hinterlegt.');
      await page.selectOption('#offer-address-select','0');
      assert.equal(await hint.isVisible(),true);
      assert.match(await hint.innerText(),/Montag: 08:00–12:00/);
      // Empty main-address schedules receive the same hint.
      await page.evaluate(()=>{const s=document.querySelector('#offer-address-select');s.selectedOptions[0].dataset.loadingSchedule='';s.dispatchEvent(new Event('change'));});
      assert.equal(await hint.isVisible(),true);
      assert.match(await hint.innerText(),/keine Lade- & Entladezeiten hinterlegt/);
      await page.evaluate(()=>{const s=document.querySelector('#offer-customer-select');s.add(new Option('Kunde 2','2'));s.value='2';s.dispatchEvent(new Event('change'));});
      assert.equal(await hint.isVisible(),false);
      await page.waitForFunction(()=>document.querySelector('#offer-address-schedule-hint').textContent.includes('Mittwoch'));
      await page.selectOption('#offer-address-select','21');
      assert.match(await hint.innerText(),/Nur nach telefonischer Voranmeldung/);
      assert.match(await hint.innerText(),/Tor 2/);
      assert.doesNotMatch(await hint.innerText(),/keine Lade/);
      await page.click('#offer-customer-clear');
      assert.equal(await hint.isVisible(),false);
      // A late response must not restore a removed customer's schedule.
      await page.evaluate(()=>{const s=document.querySelector('#offer-customer-select');s.value='2';s.dispatchEvent(new Event('change'));});
      await page.locator('#offer-customer-clear').evaluate(button=>button.click());
      await page.waitForTimeout(250);
      assert.equal(await hint.isVisible(),false);
      assert.equal(await page.inputValue('[name="title"]'),'Ungespeicherter Entwurf');
    }
    assert.deepEqual(errors,[]);
    console.log('offer address schedule browser test passed (desktop/mobile)');
  } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exit(1);});
