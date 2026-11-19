'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.resolve(__dirname, '..');
(async () => {
  const cases = ['edit', 'new', 'empty', 'restricted', 'populated'];
  const pages = Object.fromEntries(cases.map(scenario => [scenario, execFileSync('php', ['-r', '$_GET["scenario"]=$argv[1]; $_GET["sales_contacts"]=in_array($argv[1],["edit","restricted"],true); require "tests/support/customer_form_sections_page.php";', scenario], {cwd:root, encoding:'utf8'})]));
  pages['access-saved']=execFileSync('php',['-r','$_GET["scenario"]="populated"; $_GET["access_saved"]=1; require "tests/support/customer_form_sections_page.php";'],{cwd:root,encoding:'utf8'});
  const browser = await chromium.launch({headless:true, channel:process.env.PLAYWRIGHT_CHANNEL || 'chrome'});
  try {
    const page = await browser.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/*', route => {
      const url = new URL(route.request().url());
      if (pages[url.pathname.slice(1)]) return route.fulfill({contentType:'text/html', body:pages[url.pathname.slice(1)]});
      const file = path.join(root, 'public', url.pathname);
      return fs.existsSync(file) && fs.statSync(file).isFile() ? route.fulfill({path:file}) : route.abort();
    });
    const choose = async key => page.locator('#customer-edit-tab-'+key).click();
    const panel = key => page.locator('[data-customer-edit-section="'+key+'"]');
    for (const width of [1440,800,390,320]) {
      await page.setViewportSize({width,height:1000});
      for (const scenario of cases) {
        await page.goto('http://customer-form.test/'+scenario);
        await page.getByRole('tab',{name:'Stammdaten',exact:true}).waitFor();
        assert.equal(await page.locator('h1').count(),1);
        const expectedName=scenario==='empty'?'Unternehmen #42':'Testunternehmen mit langer Firmenbezeichnung und internationalen Niederlassungen GmbH';
        assert.equal(await page.locator('h1').innerText(),scenario==='new'?'Kunde anlegen':expectedName);
        assert.equal(await page.locator('.wc-page-header__kicker').textContent(),scenario==='new'?'Kunden':scenario==='empty'?'Noch keine Kundennummer':'K00042');
        assert.equal(await page.locator('#customerEditForm > .wc-actionbar').count(),0,'Duplicate identity bar removed');
        assert.equal(await page.locator('.wc-page-header__actions button[form="customerEditForm"]').count(),1,'Save remains in shared header');
        assert.equal(await page.getByLabel('Kundenbezeichnung *',{exact:true}).count(),1);
        const numberField=page.getByLabel('Hauptkundennummer',{exact:true});
        if(scenario!=='new') {
          assert.equal(await numberField.evaluate(el=>el.readOnly),true,'Number remains read-only');
          assert.equal(await numberField.inputValue(),scenario==='empty'?'':'K00042');
          assert.equal(await numberField.evaluate(el=>new FormData(el.form).has('main_customer_number')),false,'Number is not submitted');
          const style=await numberField.evaluate(el=>{
            const keys=['fontFamily','fontSize','fontWeight','height','padding','borderRadius','backgroundColor','borderColor'];
            const actual=getComputedStyle(el),reference=getComputedStyle(document.querySelector('[name=name]'));
            return keys.filter(key=>actual[key]!==reference[key]);
          });
          assert.deepEqual(style,[],'Read-only number uses the same input formatting');
          await numberField.focus();
          await page.keyboard.press('X');
          assert.equal(await numberField.inputValue(),scenario==='empty'?'':'K00042','Typing cannot change the number');
        }
        const fields=['name','main_customer_number','legal_name','name_addition','customer_type_code'];
        const boxes=[];
        for(const field of fields) boxes.push(await (field==='main_customer_number'?numberField:page.locator('[name="'+field+'"]')).boundingBox());
        assert.equal(await page.locator('[name=legal_name]').evaluate(el=>el.required),true);
        if(width>=800) {
          assert.equal(boxes[0].y,boxes[1].y,'Name and number in row one');
          assert.equal(boxes[2].y,boxes[3].y,'Legal and additional names in row two');
          assert.ok(boxes[2].y>boxes[0].y && boxes[4].y>boxes[2].y,'Customer type in row three');
        } else {
          for(let i=1;i<boxes.length;i++) assert.ok(boxes[i].y>boxes[i-1].y,'Mobile field order');
        }

        const headerSave=page.getByRole('button',{name:'Speichern',exact:true});
        await headerSave.focus();
        const visibleSave=await headerSave.evaluate(el=>{
          const button=el.getBoundingClientRect(),header=el.closest('.wc-page-header').getBoundingClientRect();
          return button.top>=header.top && button.bottom<=header.bottom && button.left>=header.left && button.right<=header.right;
        });
        assert.equal(visibleSave,true,'Header save reachable by keyboard even with long mobile title');
        if(scenario==='edit' && width===390) await page.screenshot({path:'/private/tmp/customer-header-actions-390.png'});
        await page.locator('.wc-page-header').evaluate(el=>{el.scrollTop=0;});
        assert.equal(await page.getByRole('link',{name:'Zur Übersicht',exact:true}).getAttribute('href'),scenario==='new'?'/system/customers':'/system/customers/show?id=42');
        assert.equal(await page.getByRole('link',{name:'Abbrechen',exact:true}).count(),0);
        assert.equal(await page.locator('details[data-customer-edit-section]').count(),0);
        assert.equal(await page.locator('[data-field-count]').count(),0);
        assert.equal(await page.getByRole('tabpanel').count(),1,'Only selected panel exposed');
        const keys=['master','register','relationships','offers','logistics','status',...(scenario==='new'?[]:['access'])];
        assert.equal(await page.getByRole('tab').count(),keys.length);
        for(const key of keys) {
          await choose(key);
          assert.equal(await panel(key).isVisible(),true);
          assert.equal(await page.locator('[role=tabpanel]:visible').count(),key==='access'?2:1);
          assert.equal(await page.locator('#customer-edit-tab-'+key).getAttribute('aria-selected'),'true');
          assert.equal(await page.locator('[name=customer_form_tab]').inputValue(),key);
          assert.equal(await panel(key).evaluate(el=>el.scrollWidth<=el.clientWidth+1),true,`Panel overflow: ${key}/${scenario}/${width}`);
          assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),true,`Page overflow: ${key}/${scenario}/${width}`);
          if(scenario==='edit' && [1440,390].includes(width)) {
            await page.locator('h1').scrollIntoViewIfNeeded();
            await page.screenshot({path:`/private/tmp/customer-tabs-${key}-${width}.png`});
          }
        }
        if (['edit','restricted'].includes(scenario)) {
          await choose('offers');
          const sales=page.getByRole('combobox',{name:'Kundenbetreuer Standard',exact:true});
          assert.equal(await sales.isEnabled(),scenario==='edit','Prepared assignment permission controls the shared contact picker');
          assert.equal(await page.getByRole('link',{name:'Änderung anfordern',exact:true}).count(),scenario==='restricted'?1:0);
          if (scenario==='edit') {
            await sales.fill('max@example.test');
            await page.getByRole('option',{name:/Mustermann mit langem Familiennamen/}).waitFor();
            await sales.press('ArrowDown');
            await sales.press('Enter');
            assert.equal(await page.locator('[name=default_sales_contact_id]').inputValue(),'8');
            await page.getByRole('button',{name:'Ansprechpartner entfernen',exact:true}).click();
            assert.equal(await page.locator('[name=default_sales_contact_id]').inputValue(),'0');
            await sales.press('Escape');
          }
        }
        if(scenario!=='new') assert.equal(await page.getByRole('tab',{name:'Zugänge',exact:true}).count(),1);
        await choose('master');
        await page.locator('#customer-edit-tab-master').press('ArrowRight');
        assert.equal(await panel('register').isVisible(),true);
        await page.locator('#customer-edit-tab-register').press('End');
        assert.equal(await panel(keys.at(-1)).isVisible(),true);
        await page.locator('#customer-edit-tab-'+keys.at(-1)).press('Home');
        assert.equal(await panel('master').isVisible(),true);
        await choose('register');
        const section=panel('register');
        for(const name of ['company_register_number','industry','bmd_debitor_number','financial_data_source','general_info','financial_data','payment_terms_days','invoice_cycle']) {
          const field=section.locator('[name="'+name+'"]');
          assert.equal(await field.isVisible(),true,name);
          assert.equal(await field.evaluate(el=>new FormData(el.form).get(el.name)),await field.inputValue());
        }
        const tiers=section.locator('.w-payment-discount-row');
        const count=scenario==='empty'?0:2;
        assert.equal(await tiers.count(),count);
        if(scenario!=='empty') {
          assert.equal(await section.locator('[name=bmd_debitor_number]').inputValue(),'000123');
          assert.deepEqual(await tiers.locator('[name="payment_discount_percent[]"]').evaluateAll(els=>els.map(el=>el.value)),['2.00','1.00']);
          assert.deepEqual(await tiers.locator('[name="payment_discount_days[]"]').evaluateAll(els=>els.map(el=>el.value)),['10','20']);
        }
        await page.locator('#customerPaymentDiscountAdd').click();
        await tiers.last().locator('[name="payment_discount_days[]"]').fill('25');
        assert.deepEqual(await section.evaluate(el=>new FormData(el.closest('form')).getAll('payment_discount_days[]')),scenario==='empty'?['25']:['10','20','25']);
        await tiers.last().getByRole('button',{name:'Skontostufe entfernen'}).click();
        assert.equal(await tiers.count(),count);
        await choose('logistics');
        const logistics=panel('logistics');
        for(const [name,value] of Object.entries({shippingnet_customer_number:'00081',system_TL:'00042',shippingnet_address_number:'SN-ADDRESS-0042',translogica_address_number:'TL-ADDRESS-0042'})) {
          assert.equal(await logistics.locator('[name="'+name+'"]').inputValue(),scenario==='empty'?'':value);
        }
        await choose('master');
        await page.evaluate(()=>{location.hash='customer-load-securing';});
        await logistics.waitFor({state:'visible'});
        await page.evaluate(()=>{location.hash='customerPaymentDiscountTiers';});
        await section.waitFor({state:'visible'});
        assert.equal(await page.locator('[name=uid_number]').evaluate(el=>el.closest('[data-customer-edit-section]').dataset.customerEditSection),scenario==='new'?'master':'register');
        await choose('offers');
        if(scenario==='restricted') {
          assert.equal(await page.locator('#customerDefaultSales').isEnabled(),false);
          assert.equal(await page.locator('#customerDefaultSales-search').isEnabled(),false);
          assert.equal(await page.getByRole('link',{name:'Änderung anfordern'}).count(),1);
        }
        if(scenario==='populated') {
          await choose('access');
          assert.equal(await page.locator('form form').count(),0);
          assert.equal(await page.locator('[name=pickup_address_id]').first().inputValue(),'0');
          assert.equal(await page.locator('[name=delivery_address_id]').first().inputValue(),'7');
          await page.getByRole('tab',{name:'Preislisten',exact:true}).click();
          await page.locator('#customer-price-lists td details').first().locator('summary').click();
          assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),true);
        }
        assert.equal(await page.getByRole('button',{name:'Änderungen speichern',exact:true}).evaluate(el=>el.form.id),'customerEditForm');
        // Switching tabs preserves all customer controls in their original form.
        assert.equal(await page.locator('[name=name]').evaluate(el=>el.form.id),'customerEditForm');
        await page.goto('http://customer-form.test/'+scenario+'#customer-company-hierarchy');
        await panel('relationships').waitFor({state:'visible'});
      }
    }
    await page.goto('http://customer-form.test/access-saved');
    await panel('access').waitFor({state:'visible'});
    await choose('master');
    await choose('register');
    await page.goBack();
    await panel('master').waitFor({state:'visible'});
    await page.goForward();
    await panel('register').waitFor({state:'visible'});
    await page.goto('http://customer-form.test/edit#%invalid');
    await panel('master').waitFor({state:'visible'});
    assert.deepEqual(errors,[]);
    console.log('Customer tabs: 4 widths, 5 states, keyboard, deep links, values, independent forms and permissions passed.');
  } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
