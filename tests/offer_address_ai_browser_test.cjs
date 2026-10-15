'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root=path.resolve(__dirname,'..');
const output=path.join(root,'_docs/pruefnachweise/adresserkennung');fs.mkdirSync(output,{recursive:true});
const env={...process.env,CONTACT_SIGNATURE_AI_ENABLED:'1',CONTACT_SIGNATURE_OPENAI_API_KEY:'synthetic-key'};
const assets=['/vendor/editorjs/editorjs.umd.js','/vendor/editorjs/header.umd.js','/vendor/editorjs/list.umd.js','/assets/admin/editor-variables.js','/assets/admin/editorjs-init.js','/assets/admin/country-select.js'];
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});
 try {
 const page=await browser.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
 let savedPost=null;
 let result={name:'Muster & Söhne – Internationale Logistik und Warenhandelsgesellschaft mbH',street:'Musterstraße 12a',country:'DE',zip:'01234',city:'Musterstadt'}, failure=false, requests=[], delay=false;
 await page.route('**/*',async route=>{
  const url=new URL(route.request().url());
  if(url.pathname==='/system/offers/address-ai/extract'){
   requests.push(Object.fromEntries(new URLSearchParams(route.request().postData())));
   if(delay)await new Promise(r=>setTimeout(r,300));
   return route.fulfill({status:failure?502:200,contentType:'application/json',body:JSON.stringify(failure?{ok:false,error:'Synthetischer Anbieterfehler'}:{ok:true,result})});
  }
  if(url.pathname==='/settings-fixture'){return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',[path.join(__dirname,'support/ai_settings_page.php')],{env,encoding:'utf8'})});}
  if(url.pathname==='/fixture'){
   let html=execFileSync('php',[path.join(__dirname,'support/intermodal_fixed_page.php'),'block-spot',savedPost?'custom-name':'mixed'],{env,encoding:'utf8',input:savedPost||''});
   html=html.replace('</head>','<link rel="stylesheet" href="/assets/admin/editor-variables.css"></head>').replace('</body>',assets.map(s=>'<script src="'+s+'"></script>').join('')+'</body>');
   return route.fulfill({contentType:'text/html; charset=utf-8',body:html});
  }
  if(url.hostname!=='fixture.invalid')return route.abort();
  const asset=path.join(root,'public',url.pathname);return fs.existsSync(asset)&&fs.statSync(asset).isFile()?route.fulfill({path:asset}):route.abort();
 });
 const values=loc=>loc.locator('[name]').evaluateAll(nodes=>nodes.map(n=>[n.name,n.value]));
 const dialog=page.locator('#spotAddressAiDialog');
 async function enter(text='Musterfirma GmbH\nMusterstraße 12a\n01234 Musterstadt\nDeutschland'){
  const editor=dialog.locator('.ce-paragraph').first();await editor.fill('');
  for(const [i,line] of text.split('\n').entries()){if(i)await page.keyboard.press('Shift+Enter');await page.keyboard.insertText(line);}
 }
 async function recognize(){await dialog.locator('[data-address-ai-extract]').click();await dialog.locator('[data-address-ai-preview]').waitFor({state:'visible'});}
 for(const width of [1440,390]){
  savedPost=null;await page.setViewportSize({width,height:1000});  await page.goto('https://fixture.invalid/fixture');
  await page.waitForFunction(()=>document.querySelector('#spotAddressAiText')._wenzelEditorJS?.isReady);
  assert.equal(await dialog.isVisible(),false,'Closed modal must remain hidden');
  const rows=page.locator('#spotLtlRelations .js-spot-stop, #spotFtlRelations .js-spot-stop');
  assert.equal(await rows.count(),8);assert.equal(await page.locator('[data-address-ai-open]').count(),8);
  const sender=rows.nth(0),recipient=rows.nth(1),before=await values(recipient);
  assert.equal(await page.locator('.wc-page-header a').filter({hasText:'Zurück zur Übersicht'}).count(),1);
  assert((await sender.locator('[data-address-ai-open]').boundingBox()).height>=44,'Button click target');
  await sender.screenshot({path:path.join(output,'after-address-'+width+'.png')});
  await sender.locator('[data-address-ai-open]').click();await enter();
  assert.equal(await dialog.locator('[data-editor-variable-button]').count(),1,'Standard editor has variable selection');
  await dialog.locator('[data-editor-variable-button]').click();await page.getByRole('dialog',{name:'Variable einfügen',exact:true}).waitFor();await page.keyboard.press('Escape');
  await recognize();
  const bounds=await dialog.boundingBox();assert(bounds.x>=0&&bounds.x+bounds.width<=width+1,'Modal fits viewport');
  assert(await dialog.evaluate(el=>el.scrollWidth<=el.clientWidth+1),'No modal horizontal overflow');
  const pairs=await dialog.locator('[data-address-ai-field="name"], [data-address-ai-field="street"]').evaluateAll(ns=>ns.map(n=>n.getBoundingClientRect().y));
  if(width>800)assert.equal(pairs[0],pairs[1],'Preview fields aligned');
  await page.screenshot({path:path.join(output,'modal-'+width+'.png')});
  const countrySearch=dialog.getByRole('combobox',{name:'Land',exact:true});await countrySearch.fill('Österreich');await dialog.getByRole('option',{name:'Österreich',exact:true}).click();
  assert.equal(await dialog.locator('[data-address-ai-field=country]').inputValue(),'AT');assert.equal(await dialog.locator('[data-address-ai-preview]').isVisible(),true);
  await countrySearch.fill('Deutschland');await dialog.getByRole('option',{name:'Deutschland',exact:true}).click();
  await dialog.locator('[data-address-ai-apply]').scrollIntoViewIfNeeded();await page.screenshot({path:path.join(output,'modal-bottom-'+width+'.png')});
  await dialog.locator('[data-address-ai-apply]').click();
  assert.equal(await sender.locator('[name$="[zip]"]').inputValue(),'01234');
  assert.equal(await sender.locator('[name$="[country]"]').inputValue(),'DE');
  assert.deepEqual(await values(recipient),before,'Recipient unaffected');
  assert.equal(requests.at(-1).text,'Musterfirma GmbH\nMusterstraße 12a\n01234 Musterstadt\nDeutschland','Plain text sent, no editor JSON');
  assert.deepEqual(Object.keys(requests.at(-1)).sort(),['_csrf','block_id','offer_id','text']);
  // Cancel, failure, empty/unknown fields and explicit corrections.
  const saved=await values(sender);
  await sender.locator('[data-address-ai-open]').click();await enter('Other');await page.keyboard.press('Escape');assert.deepEqual(await values(sender),saved);
  await recipient.locator('[data-address-ai-open]').click();await enter();failure=true;
  await dialog.locator('[data-address-ai-extract]').click();await dialog.getByText('Synthetischer Anbieterfehler',{exact:true}).waitFor();assert(await dialog.locator('[data-address-ai-apply]').isDisabled());failure=false;
  result={name:'Empfänger GmbH',street:'',country:'',zip:'',city:'Zielort'};await recognize();
  await dialog.locator('[data-address-ai-field="street"]').fill('Korrigierte Straße 7');await dialog.locator('[data-address-ai-apply]').click();
  assert.equal(await recipient.locator('[name$="[country]"]').inputValue(),'DE','Missing country preserves existing');
  assert.equal(await recipient.locator('[name$="[street]"]').inputValue(),'Korrigierte Straße 7');
  // FTL and additional stops, new and cloned relations.
  const ftl=page.locator('#spotFtlRelations .js-spot-stop').first();await page.locator('#spotFtlRelations .js-toggle-relation').first().click();await ftl.locator('[data-address-ai-open]').click();await enter();await recognize();await dialog.locator('[data-address-ai-apply]').click();
  await page.locator('#addSpotLtlRelation').click();const fresh=page.locator('#spotLtlRelations .js-spot-ltl-relation').last();await fresh.locator('[name$="[spot_type]"]').selectOption('piecegut');
  await fresh.locator('.js-spot-stop-add').first().click();assert.equal(await fresh.locator('[data-address-ai-open]').count(),3);
  await fresh.locator('[data-address-ai-open]').nth(1).click();await enter();await recognize();await dialog.locator('[data-address-ai-apply]').click();
  assert.equal(await fresh.locator('.js-spot-stop').nth(1).locator('[name$="[name]"]').inputValue(),'Empfänger GmbH');
  await fresh.getByRole('button',{name:'Relation duplizieren',exact:true}).click();
  const copy=page.locator('#spotLtlRelations .js-spot-ltl-relation').last();assert.equal(await copy.locator('[data-address-ai-open]').count(),3);
  // In-flight cancel never applies a stale result.
  await copy.locator('[data-address-ai-open]').first().click();await enter();delay=true;
  await dialog.locator('[data-address-ai-extract]').click();await page.keyboard.press('Escape');delay=false;
  await page.locator('#spotLtlRelations .js-toggle-relation').first().click();await sender.locator('[data-address-ai-open]').click();assert(await dialog.locator('[data-address-ai-apply]').isDisabled());await page.keyboard.press('Escape');
  const posted=await page.locator('#offerBlockEditForm').evaluate(form=>[...new FormData(form).entries()]);
  assert(!posted.some(([name])=>name.startsWith('spotAddressAi')),'Modal helpers not submitted');
  // Existing production normalization and rendering path round-trip with synthetic form data.
  const stored=JSON.parse(execFileSync('php',['-r','require $argv[1]; parse_str(stream_get_contents(STDIN),$post); echo json_encode(\\App\\Services\\OfferFreightSpotService::ltlGroups(\\App\\Services\\OfferFreightSpotService::rowsFromPost($post,["EUR"=>"Europalette"])));',path.join(__dirname,'support/offer_freight_spot_bootstrap.php')],{input:new URLSearchParams(posted).toString(),encoding:'utf8'}));
  assert.equal(stored[0].sender_stops[0].zip,'01234');assert.equal(stored[0].recipient_stops[0].street,'Korrigierte Straße 7');
  await page.screenshot({path:path.join(output,'page-'+width+'.png'),fullPage:true});
  await sender.screenshot({path:path.join(output,'address-'+width+'.png')});
  savedPost=new URLSearchParams(posted).toString();await page.goto('https://fixture.invalid/fixture');
  assert.equal(await page.locator('#spotLtlRelations .js-spot-stop').first().locator('[name$="[zip]"]').inputValue(),'01234','Reload rendered leading zeros');
  await page.goto('https://fixture.invalid/settings-fixture');await page.getByRole('tab',{name:'Adresserkennung',exact:true}).click();
  const settings=page.locator('[data-ai-recognition=offer_address]');assert(await settings.isVisible());
  await settings.locator('[name="recognitions[offer_address][instructions]"]').fill('Eigene Adressregel');
  assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
  await page.screenshot({path:path.join(output,'settings-'+width+'.png'),fullPage:true});
  result={name:'Muster & Söhne – Internationale Logistik und Warenhandelsgesellschaft mbH',street:'Musterstraße 12a',country:'DE',zip:'01234',city:'Musterstadt'};
 }
 assert.deepEqual(errors,[]);console.log('Address AI browser: desktop/mobile, real editor/variables, isolated targets, FTL/LTL, dynamic stops/clones, cancel/errors and POST normalization passed.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1)});
