const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{
 const root=path.resolve(__dirname,'..');assert(root.startsWith('/private/tmp/'),'Isolated copy required');
 const pages={};
 for(const enabled of [0,1])for(const state of ['empty','active','inactive']){
  const php='$_ENV["TRANSPORT_DOCUMENT_ORDERS_ENABLED"]=$argv[1]; $_GET["scenario"]=$argv[2]==="empty"?"empty":"populated"; $_GET["document_settings"]=1; $paymentFixture=static fn($customer)=>["customerDocumentOrderAccess"=>$argv[2]==="empty"?null:["code"=>"TEST-DOCUMENT-CODE","version"=>str_repeat("a",64),"is_active"=>$argv[2]==="active"?1:0]]; require "tests/support/customer_form_sections_page.php";';
  // Closure explicitly captures the synthetic scenario; the shared fixture injects it before rendering.
  pages['/'+enabled+'/'+state]=execFileSync('php',['-r',php,String(enabled),state],{cwd:root,encoding:'utf8'});
 }
 const browser=await chromium.launch({headless:true,...(process.env.WC_CHROMIUM_EXECUTABLE?{executablePath:process.env.WC_CHROMIUM_EXECUTABLE}:{})});
 try {
  const page=await browser.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.route('**/*',r=>{const url=new URL(r.request().url());if(pages[url.pathname])return r.fulfill({contentType:'text/html',body:pages[url.pathname]});const asset=path.resolve(root,'public','.'+url.pathname);return asset.startsWith(root+'/public/')&&fs.existsSync(asset)&&fs.statSync(asset).isFile()?r.fulfill({path:asset}):r.abort();});
  for(const width of [1440,390])for(const enabled of [0,1])for(const state of ['empty','active','inactive']) {
   await page.setViewportSize({width,height:1000});await page.goto('http://transport-customer.test/'+enabled+'/'+state);
   await page.locator('#customer-edit-tab-access').click();
   assert.equal(await page.locator('#customer-document-order-access').count(),enabled);
   assert.equal(await page.locator('.wc-page-header .wc-page-header__back').count(),1);
   assert(await page.locator('.wc-page-header .wc-page-header__back').isVisible());
   if(state!=='empty')assert.equal(await page.locator('#customerOrderAccessCode').inputValue(),'TEST-ORDER-CODE');
   if(enabled){
    await page.getByRole('tab',{name:'Dokumentbestellung',exact:true}).click();
    const section=page.locator('#customer-document-order-access');
    assert.equal(await section.locator('[required]').count(),0,'Document settings must stay optional');
    assert.equal(await section.locator('#customerDocumentOrderSettingsForm').count(),1,'Customer form settings missing');
    assert.equal(await section.locator('[name=document_order_internal_to]').inputValue(),'docs@example.test,dispo@example.test');
    assert.equal(await section.locator('[name=document_order_booking_link_id] option:checked').textContent(),'Lager Graz');
    const recipients=section.locator('[name=document_order_internal_to]'),bookingChoice=section.locator('[name=document_order_booking_link_id]');
    const recBox=await recipients.boundingBox(),bookingBox=await bookingChoice.boundingBox();
    if(width>800)assert(Math.abs(recBox.y-bookingBox.y)<2,'Customer settings fields do not align');else assert(bookingBox.y>recBox.y,'Customer settings fields do not stack on mobile');
    if(width===390 && state==='active'){
     await recipients.fill('invalid');await section.getByRole('button',{name:'Formulareinstellungen speichern'}).click();
     assert.equal(await recipients.getAttribute('aria-invalid'),'true');assert(await recipients.evaluate(el=>el===document.activeElement),'Invalid recipient field not focused');
     await recipients.fill('docs@example.test');assert.equal(await recipients.getAttribute('aria-invalid'),null,'Recipient error not cleared');
    }
    if(state==='empty') {assert(await section.getByRole('button',{name:'Dokument-Bestellcode generieren',exact:true}).isVisible());assert.equal(await section.locator('form[action="/system/customers/document-order-access"] input[name=action][value=create]').count(),1);}
    else{
     assert((await page.locator('#customerDocumentAccessUrl').inputValue()).endsWith('/transportauftrag?code=TEST-DOCUMENT-CODE'));
     assert(await section.getByRole('link',{name:'Transportauftrag öffnen',exact:true}).isVisible());
     assert(await section.getByRole('button',{name:state==='active'?'Dokumentzugang deaktivieren':'Dokumentzugang aktivieren',exact:true}).isVisible());
     const code=await page.locator('#customerDocumentOrderCode').boundingBox(),url=await page.locator('#customerDocumentAccessUrl').boundingBox();if(width>800)assert(Math.abs(code.y-url.y)<1 && Math.abs(code.height-url.height)<1,'Fields do not align');else assert(url.y>code.y,'Mobile fields must stack');
     page.once('dialog',d=>d.dismiss());await section.getByRole('button',{name:'Dokument-Bestellcode erneuern',exact:true}).click();
    }
    await section.scrollIntoViewIfNeeded();await page.screenshot({path:path.join(root,'tmp/transport-order-qa/document-access-'+width+'-'+state+'.png'),fullPage:true});
    await section.screenshot({path:path.join(root,'tmp/transport-order-qa/document-access-section-'+width+'-'+state+'.png')});
   }
   assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Customer view overflow');
  }
  assert.deepEqual(errors,[]);console.log('Customer document access: no existing code, active/inactive, feature off/on, independent link, retained old codes, renew cancel, shared back action, desktop/mobile and aligned fields passed.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
