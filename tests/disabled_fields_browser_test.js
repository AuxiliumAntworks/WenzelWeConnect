'use strict';
const assert = require('node:assert/strict');
const path = require('node:path');
const {chromium} = require('playwright');

(async () => {
  const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    const page = await browser.newPage();
    await page.setContent(`<body class="wc-design-system"><form style="padding:24px;display:grid;gap:16px">
      <label>Empfängerland<select class="uk-select" data-country-select="1" disabled><option value="AT">Österreich</option></select></label>
      <label>Frachtart<select id="freight" class="uk-select" name="freight" disabled><option>Stückgut</option></select></label>
      <label>Typkategorie<select class="wc-select" disabled><option>Laufzeit</option></select></label>
      <fieldset disabled><input class="uk-input" value="Automatisch ermittelt"></fieldset>
      <textarea class="uk-textarea" disabled>Übernommener Hinweis</textarea>
      <input class="wc-input" disabled value="Vorgegebener Wert">
      <button type="button">Weiter</button>
    </form></body>`);
    for (const asset of ['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css']) {
      await page.addStyleTag({path:path.join(__dirname,'../public',asset)});
    }
    await page.addScriptTag({path:path.join(__dirname,'../public/assets/admin/country-select.js')});
    await page.evaluate(()=>document.dispatchEvent(new Event('DOMContentLoaded')));
    await page.locator('.w-country-combobox-input').waitFor();
    await page.waitForFunction(()=>Array.from(document.querySelectorAll('input:disabled,textarea:disabled,select:disabled:not(.w-country-original-select)')).every(el=>getComputedStyle(el).backgroundColor==='rgb(242, 244, 247)'));
    for (const width of [1440,390]) {
      await page.setViewportSize({width,height:720});
      const styles = await page.locator('input:disabled,textarea:disabled,select:disabled:not(.w-country-original-select)').evaluateAll(nodes => nodes.map(el => {
        const s=getComputedStyle(el);
        return {image:s.backgroundImage,background:s.backgroundColor,color:s.color,opacity:s.opacity,cursor:s.cursor};
      }));
      for (const style of styles) {
        assert.equal(style.image,'none','Disabled fields have no tiled dropdown decoration');
        assert.equal(style.background,'rgb(242, 244, 247)');
        assert.equal(style.color,'rgb(102, 112, 133)');
        assert.equal(style.opacity,'1','Text is not faded again by the browser');
        assert.equal(style.cursor,'not-allowed');
      }
      assert.equal(await page.locator('.w-country-combobox').evaluate(el=>getComputedStyle(el,'::after').content),'none');
      assert.equal(await page.locator('#freight').isDisabled(),true);
      assert.equal(await page.locator('form').evaluate(el=>new FormData(el).has('freight')),false);
      assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
      await page.screenshot({path:`/tmp/weconnect-disabled-fields-${width}.png`});
    }
    await page.locator('#freight').evaluate(el=>el.disabled=false);
    assert.equal(await page.locator('#freight').isEnabled(),true);
    assert.equal(await page.locator('form').evaluate(el=>new FormData(el).get('freight')),'Stückgut');
    await page.locator('[data-country-select]').evaluate(el=>el.disabled=false);
    await page.waitForFunction(()=>!document.querySelector('.w-country-combobox-input').disabled);
    assert.notEqual(await page.locator('.w-country-combobox').evaluate(el=>getComputedStyle(el,'::after').content),'none');
    await page.locator('.w-country-combobox-input').fill('Öster');
    await page.locator('.w-country-combobox-option').waitFor({state:'visible'});
    console.log('OK: disabled fields, inherited fieldset state, mobile layout and reactivation');
  } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exit(1);});
