'use strict';
const assert=require('node:assert/strict');const fs=require('node:fs');const path=require('node:path');const {execFileSync}=require('node:child_process');const {chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true});
 try {
  const page=await browser.newPage();const errors=[];page.on('pageerror',error=>errors.push(error.message));let writes=0;const requests=[];
  const target={customer_id:42,address_id:0,customer_name:'Firma GmbH',label:'Hauptadresse',fields:{name:'Firma GmbH',legal_name:'Firma Gesellschaft m.b.H.',name_addition:'Logistik',street:'Viesstraße 1',zip:'8055',city:'Graz',country_code:'AT',uid_number:'ATU12345678',shippingnet_number:'SN2'},address_display:'Viesstraße 1\n8055 Graz,\nÖsterreich'};
  await page.route('**/*',async route=>{
   const url=new URL(route.request().url());
   if(url.pathname.startsWith('/assets/')||url.pathname.startsWith('/vendor/'))return route.fulfill({body:fs.readFileSync(path.join('public',url.pathname)),contentType:url.pathname.endsWith('.css')?'text/css':'text/javascript'});
   if(url.pathname.endsWith('/vies'))return route.fulfill({json:{ok:false,message:'Fixture: kein externer Aufruf'}});
   if(url.pathname.endsWith('/decision')){
    const body=new URLSearchParams(route.request().postData());requests.push(body);assert.equal(body.get('_csrf'),'fixture-csrf');
    if(body.get('mode')==='apply'){writes++;assert.equal(body.get('token'),'server-preview');assert.equal(body.has('street'),false);return route.fulfill({json:{ok:true,result:{customer_id:42,address_id:0},comparison:{customer:target,addresses:[]}}});}
    assert.equal(body.get('decision'),'preserve_vies');assert.equal(body.get('line'),'2');
    return route.fulfill({json:{ok:true,token:'server-preview',plan:{label:'Hauptadresse korrigieren und erhalten',target_address:target.address_display,notes:['Bisherige Adresse bleibt als Niederlassung erhalten.'],operations:[{table:'customers',before:{street:'Alte Straße 9',legal_name:'Alt'},values:{street:'Viesstraße 1',country_code:'AT',legal_name:'<script>Registry</script>'}},{table:'customer_addresses',before:null,values:{street:'Alte Straße 9',city:'Graz',country_code:'AT'}}]}}});
   }
   if(url.pathname.endsWith('/comparison'))return route.fulfill({json:{customer:target,addresses:[]}});
   if(url.pathname.endsWith('/search'))return route.fulfill({json:{results:[]}});
   return route.fulfill({body:execFileSync('php',['tests/support/shippingnet_address_page.php','field=1'],{encoding:'utf8'}),contentType:'text/html'});
  });
  await page.goto('https://fixture.invalid/system/settings/shippingnet-companies');
  const box=page.locator('.sn-decision').first();
  await box.locator('.sn-decision-preview').click();assert.equal(requests.length,0);assert.ok((await box.locator('.sn-decision-feedback').innerText()).includes('Offen gelassen'));
  await box.locator('.sn-decision-action').selectOption('preserve_vies');await box.locator('.sn-decision-preview').click();await box.locator('.sn-decision-apply').waitFor({state:'visible'});
  assert.equal(writes,0,'Preview does not save');assert.equal(await box.locator('.sn-decision-result script').count(),0,'Server values displayed as text');assert.ok((await box.locator('.sn-decision-result').innerText()).includes('Österreich'));
  await box.locator('.sn-decision-action').selectOption('new_branch');assert.equal(await box.locator('.sn-decision-apply').isVisible(),false,'Changing decision invalidates token');
  await box.locator('.sn-decision-action').selectOption('preserve_vies');await box.locator('.sn-decision-preview').click();await box.locator('.sn-decision-apply').waitFor({state:'visible'});
  await page.setViewportSize({width:390,height:844});assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false,'Preview fits mobile');
  await box.screenshot({path:'/tmp/weconnect-shippingnet-decision.png'});
  await box.locator('.sn-decision-apply').click();await page.waitForFunction(()=>document.querySelector('.sn-decision-feedback').textContent.includes('Entscheidung gespeichert'));
  assert.equal(writes,1);assert.equal(await box.locator('.sn-decision-apply').isVisible(),false);assert.equal(await page.locator('article').first().locator('[data-field=legal_name] .sn-local-value').innerText(),'Firma Gesellschaft m.b.H.');
  assert.deepEqual(errors,[]);console.log('shippingnet decision browser tests passed');
 } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exit(1);});
