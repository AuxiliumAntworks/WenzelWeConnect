'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const base = {quantity:'1',loading_unit_code:'',length_cm:'',width_cm:'',height_cm:'',weight_kg:'',description:'',source:'',warning:''};
const empty = {name:'',street:'',country:'',zip:'',city:'',customer_matched:false};
const sample = 'Von Zeltweg\nNach D-14774 Brandenburg an der Havel\n7 ldm // 4 to\nDie ldm müssen durchgehend sein';
const cases = [
  [sample, [{quantity:'7',loading_unit_code:'LDM',weight_kg:'4000',description:'Die ldm müssen durchgehend sein'}]],
  ['- 1x 120*80*70cm - 40 kg\n- 1x 120*80*180cm - 72 kg', [{length_cm:'120',width_cm:'80',height_cm:'70',weight_kg:'40'}, {length_cm:'120',width_cm:'80',height_cm:'180',weight_kg:'72'}]],
  ['2x EU Pal 1200x800x1600 mm - je 62kg\n1x EU Pal 1200x800x2100 mm - 75 kg', [{quantity:'2',loading_unit_code:'EUR',length_cm:'120',width_cm:'80',height_cm:'160',weight_kg:'124'}, {loading_unit_code:'EUR',length_cm:'120',width_cm:'80',height_cm:'210',weight_kg:'75'}]],
  ['2x 1200x800x1150 mm\nGesamtgewicht ca. 102 kg', [{quantity:'2',length_cm:'120',width_cm:'80',height_cm:'115',weight_kg:'102',description:'Gesamtgewicht ca. 102 kg'}]],
  ['1 Bund, 4750 x 200 x 200 mm, 300 kg', [{loading_unit_code:'BUND',length_cm:'475',width_cm:'20',height_cm:'20',weight_kg:'300'}]],
  ['1 EWP 60x36x40 cm\n41 kg', [{loading_unit_code:'EWP',length_cm:'60',width_cm:'36',height_cm:'40',weight_kg:'41'}]],
  ['3 Stellplätze (120x80x240 cm) – Gesamtgewicht: ca. 510 kg', [{quantity:'3',loading_unit_code:'STELL',length_cm:'120',width_cm:'80',height_cm:'240',weight_kg:'510',description:'Gesamtgewicht ca. 510 kg'}]],
];
(async () => {
 const browser = await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
 try {
  const page = await browser.newPage(); const errors=[];page.on('pageerror',e=>errors.push(e.message));
  let result, delay=0, failure=false, requests=0;
  await page.route('**/*',async route=>{
   const url = new URL(route.request().url());
   if (url.pathname === '/fixture') {
    let html=execFileSync('php',[path.join(__dirname,'support/intermodal_fixed_page.php'),'block-spot','ltl'],{encoding:'utf8',env:{...process.env,CONTACT_SIGNATURE_AI_ENABLED:'1',CONTACT_SIGNATURE_OPENAI_API_KEY:'synthetic-test-key'}});
    // Same production view, with additional catalog options for the supplied examples.
    html=html.replace(/const luOpts=(.*?);/, (_,json)=>'const luOpts='+JSON.stringify(JSON.parse(json)+'<option value="LDM">Lademeter</option><option value="EWP">Einwegpalette</option><option value="BUND">Bund</option><option value="STELL">Stellplatz</option>')+';');
    return route.fulfill({contentType:'text/html; charset=utf-8',body:html});
   }
   if(url.pathname === '/system/offers/loading-import/extract') {
    requests++;
    const post=new URLSearchParams(route.request().postData());
    assert.ok(post.get('_csrf') && post.get('offer_id') && post.get('block_id'));
    assert.ok(!post.has('customer_id') && !post.has('api_key'));
    const response=JSON.stringify(failure?{ok:false,error:'Testfehler'}:{ok:true,result});
    if(delay) await new Promise(resolve=>setTimeout(resolve,delay));
    return route.fulfill({status:failure?502:200,contentType:'application/json',body:response});
   }
   if(url.hostname !== 'fixture.invalid') return route.abort();
   const asset=path.join(__dirname,'../public',url.pathname);
   return fs.existsSync(asset)&&fs.statSync(asset).isFile()?route.fulfill({path:asset}):route.abort();
  });
  const values = loc => loc.locator('[name]').evaluateAll(inputs=>inputs.map(i=>[i.name,i.value]));
  for(const width of [1440,390]) {
   await page.setViewportSize({width,height:1050}); await page.goto('https://fixture.invalid/fixture');
   const untouched=await values(page.locator('.js-spot-ltl-relation').first());
   for(const [text,rows] of cases) {
    result={rows:rows.map(r=>({...base,...r,source:text})),sender:empty,recipient:empty,warning:''};
    if(text===sample) {result.sender={name:'Testkunde',street:'Teststraße 1',country:'AT',zip:'8740',city:'Zeltweg',customer_matched:true};result.recipient={...empty,country:'DE',zip:'14774',city:'Brandenburg an der Havel'};}
    await page.locator('#addSpotLtlRelation').click();
    const relation=page.locator('.js-spot-ltl-relation').last();
    await relation.getByRole('button',{name:'Lademittel importieren'}).click();
    const dialog=page.getByRole('dialog'); await dialog.locator('[data-import-text]').fill(text);
    await dialog.locator('[data-import-ai]').click(); await dialog.locator('[data-ai-row]').first().waitFor();
    assert.equal(await dialog.locator('[data-import-apply]').isEnabled(),true);
    if(text===sample) {
     assert.equal(await dialog.locator('[data-ai-address-apply="sender"]').isChecked(),true);
     await page.screenshot({path:'/tmp/offer-loading-ai-'+width+'.png'});
     const bounds=await dialog.boundingBox();assert.ok(bounds.x>=0&&bounds.x+bounds.width<=width);
    }
    await dialog.locator('[data-import-apply]').click();
    const positions=relation.locator('.js-ltl-position'); assert.equal(await positions.count(),rows.length);
    for(let i=0;i<rows.length;i++) {
     const expected={...base,...rows[i]};
     for(const field of ['quantity','loading_unit_code','height_cm','weight_kg','description']) assert.equal(await positions.nth(i).locator('[name$="['+field+']"]').inputValue(),expected[field]);
     assert.equal(await positions.nth(i).locator('[name$="[dimensions]"]').inputValue(),expected.length_cm?expected.length_cm+' x '+expected.width_cm+' cm':'');
    }
    if(text===sample) {
     assert.equal(await relation.locator('[name$="[sender_stops][0][name]"]').inputValue(),'Testkunde');
     assert.equal(await relation.locator('[name$="[recipient_stops][0][country]"]').inputValue(),'DE');
    }
   }
   assert.deepEqual(await values(page.locator('.js-spot-ltl-relation').first()),untouched,'Existing relation unchanged');
   const relation=page.locator('.js-spot-ltl-relation').last();
   // Existing addresses require explicit replacement; concurrent edits block that replacement.
   await relation.locator('[name$="[sender_stops][0][name]"]').fill('Manuell');
   await relation.getByRole('button',{name:'Lademittel importieren'}).click();
   const addressDialog=page.getByRole('dialog');
   result={rows:[{...base,quantity:'1'}],sender:{...empty,name:'Testkunde',country:'AT',city:'Zeltweg'},recipient:empty,warning:''};
   await addressDialog.locator('[data-import-text]').fill('Von Zeltweg');await addressDialog.locator('[data-import-ai]').click();await addressDialog.locator('[data-ai-row]').waitFor();
   assert.equal(await addressDialog.locator('[data-ai-address-apply="sender"]').isChecked(),false);
   await addressDialog.locator('[data-ai-address-apply="sender"]').check();
   await addressDialog.locator('[data-ai-address-field="country"]').selectOption('');
   assert.equal(await addressDialog.locator('[data-import-apply]').isDisabled(),true,'Unknown country cannot silently become Austria');
   await addressDialog.locator('[data-ai-address-field="country"]').selectOption('AT');
   await relation.locator('[name$="[sender_stops][0][name]"]').evaluate(el=>{el.value='Während Erkennung geändert';});
   await addressDialog.locator('[data-import-apply]').click();
   assert.match(await addressDialog.locator('[data-import-feedback]').textContent(),/inzwischen geändert/);
   await page.keyboard.press('Escape');
   const before=await values(relation);
   await relation.getByRole('button',{name:'Lademittel importieren'}).click();
   const dialog=page.getByRole('dialog');
   result={rows:[{...base,quantity:'',source:'<img src=x onerror=alert(1)>',description:'<script>bad()</script>'}],sender:empty,recipient:empty,warning:''};
   await dialog.locator('[data-import-text]').fill('unklar');await dialog.locator('[data-import-ai]').click();await dialog.locator('[data-ai-row]').waitFor();
   assert.equal(await dialog.locator('[data-import-apply]').isDisabled(),true);
   assert.equal(await dialog.locator('img,script').count(),0);
   await dialog.locator('[data-ai-field="quantity"]').fill('2');
   assert.equal(await dialog.locator('[data-import-apply]').isEnabled(),true);
   await dialog.locator('[data-ai-field="length_cm"]').fill('120');
   assert.equal(await dialog.locator('[data-import-apply]').isDisabled(),true,'Partial dimensions not dropped');
   await dialog.locator('[data-ai-field="width_cm"]').fill('80');
   assert.equal(await dialog.locator('[data-import-apply]').isEnabled(),true);
   await page.keyboard.press('Escape'); assert.deepEqual(await values(relation),before);
   await relation.getByRole('button',{name:'Lademittel importieren'}).click();
   await dialog.locator('[data-import-text]').fill('neuer Text'); failure=true;
   await dialog.locator('[data-import-ai]').click();await dialog.getByText('Testfehler',{exact:true}).waitFor();assert.equal(await dialog.locator('[data-import-apply]').isDisabled(),true);failure=false;
   delay=350;await dialog.locator('[data-import-ai]').click();await dialog.locator('[data-import-text]').fill('inzwischen geändert');
   await page.waitForTimeout(450);assert.equal(await dialog.locator('[data-ai-row]').count(),0);assert.equal(await dialog.locator('[data-import-apply]').isDisabled(),true);delay=0;
   await page.keyboard.press('Escape');
   assert.deepEqual(await values(relation),before);
   // Verify the actual save parser preserves quantity/total weight/height and descriptions.
   const posted=await page.locator('[data-block-edit-form]').evaluate(form=>[...new FormData(form).entries()]);
   const saved=JSON.parse(execFileSync('php',['-r','require $argv[1]; parse_str(stream_get_contents(STDIN), $post); echo json_encode(\\App\\Services\\OfferFreightSpotService::ltlGroups(\\App\\Services\\OfferFreightSpotService::rowsFromPost($post,["EUR"=>"Europalette","LDM"=>"Lademeter","EWP"=>"Einwegpalette","BUND"=>"Bund","STELL"=>"Stellplatz"])));',path.join(__dirname,'support/offer_freight_spot_bootstrap.php')],{input:new URLSearchParams(posted).toString(),encoding:'utf8'}));
   assert.equal(saved.at(-1).positions[0].quantity,'3');assert.equal(saved.at(-1).positions[0].weight_kg,'510');assert.equal(saved.at(-1).positions[0].pallet_height_cm,'240');
  }
  assert.ok(requests>=20);assert.deepEqual(errors,[]);console.log('Loading AI browser: all seven examples, desktop/mobile, form/save integration, cancellation, validation, stale replies and errors passed.');
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
