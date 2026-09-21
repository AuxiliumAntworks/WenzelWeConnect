'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true});
 try {
  const page=await browser.newPage(),errors=[];page.on('pageerror',e=>errors.push(e.message));
  let companyId=2,fail=false,releaseLeads,releaseContacts,hold=false;
  await page.route('**/*',async route=>{
   const url=new URL(route.request().url()),kind=url.searchParams.get('kind'),cid=url.searchParams.get('customer_id');
   if(url.pathname==='/mail/assign/search'){
    if(kind==='customer')return fail?route.fulfill({status:503,body:'offline'}):route.fulfill({json:{ok:true,items:[{id:companyId,name:'Özlem <script>',subline:'K002 · Wien'}]}});
    if(kind==='lead'){
     if(hold&&cid==='2')await new Promise(resolve=>{releaseLeads=resolve;});
     return route.fulfill({json:{ok:true,items:[{id:url.searchParams.get('page')==='2'?71:70,name:'#70 · Lead'}],more:url.searchParams.get('page')!=='2'}});
    }
    if(kind==='contact'){
     if(hold&&cid==='2')await new Promise(resolve=>{releaseContacts=resolve;});
     if(cid==='5')return route.fulfill({status:503,body:'offline'});
     return route.fulfill({json:{ok:true,items:[{id:41,name:'Jörg Müller',email:'joerg@example.test'},{id:42,name:'Andere Person',email:cid==='4'?'joerg@example.test':'other@example.test'}]}});
    }
   }
   if(url.pathname==='/')return route.fulfill({contentType:'text/html',body:`<!doctype html><html><head><meta charset="utf-8"><script src="/assets/admin/company-picker.js"></script><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><link rel="stylesheet" href="/assets/admin/company-picker.css"></head><body><form><div id="weMailAssignmentPicker" data-contact-addresses='["joerg@example.test"]'>
    <label for="assignCompanySearch">Unternehmen</label><input id="assignCompanySearch" required value="Müller"><input id="assignCompanyId" type="hidden" value="1"><button id="assignCompanyClear" type="button">Löschen</button><div id="assignCompanyResults" hidden></div><p id="assignCompanyStatus"></p>
    <input id="assignLeadSearch"><select id="assignLeadId"><option value="31" selected>#31 · Vorbelegt</option></select><p id="assignLeadStatus"></p><button type="button" id="assignLeadMore">Mehr</button>
    <input id="assignCustomerTarget" type="hidden" value="1"><select id="assignContactId"><option value="">Beibehalten</option></select><p id="assignContactStatus"></p><button>Speichern</button></div></form><script src="/assets/admin/wemail-assignment.js"></script></body></html>`});
   const file=path.join(__dirname,'../public',url.pathname);return fs.existsSync(file)?route.fulfill({path:file}):route.abort();
  });
  await page.goto('http://mail.test/');await page.locator('#assignLeadId option[value="70"]').waitFor({state:'attached'});
  assert.equal(await page.locator('#assignLeadId').inputValue(),'31','Explicit preselection outside page retained');
  const search=page.locator('#assignCompanySearch'),results=page.locator('[data-picker-kind=company] .wc-company-picker__results');
  async function choose(id){companyId=id;await search.fill('Firma '+id);await results.getByRole('option').waitFor();await search.press('ArrowDown');await search.press('Enter');await page.waitForFunction(id=>document.getElementById('assignCompanyId').value===String(id),id);}
  hold=true;await choose(2);await page.waitForFunction(()=>document.getElementById('assignLeadStatus').textContent.includes('geladen'));
  await choose(3);await page.waitForFunction(()=>document.getElementById('assignContactId').value==='41');
  assert.equal(await page.locator('.wc-company-picker__selected script').count(),0,'Names are rendered as text');
  assert.match(await page.locator('[data-picker-kind=company] .wc-company-picker__selected').innerText(),/Özlem <script>/);
  releaseLeads();releaseContacts();hold=false;
  assert.equal(await page.locator('#assignContactId').inputValue(),'41','Unique mail contact preselected');
  assert.equal(await page.locator('#assignLeadId').inputValue(),'','Lead requires explicit selection');
  await page.locator('#assignLeadId').selectOption('70');await page.locator('#assignLeadMore').click();await page.locator('#assignLeadId option[value="71"]').waitFor({state:'attached'});
  assert.equal(await page.locator('#assignLeadId').inputValue(),'70','Pagination preserves selected lead');
  await page.locator('#assignContactId-search').fill('Andere Person');await page.locator('[data-picker-kind=contact] .wc-company-picker__result').click();await page.locator('#assignLeadSearch').fill('Lead');assert.equal(await page.locator('#assignContactId').inputValue(),'42','Lead search preserves manual contact');
  await choose(4);await page.waitForFunction(()=>document.getElementById('assignContactStatus').textContent.includes('auswählen oder'));
  assert.equal(await page.locator('#assignContactId').inputValue(),'','Ambiguous match needs manual selection');
  await choose(5);await page.locator('#assignContactStatus').getByText(/nicht geladen/).waitFor();
  await page.getByRole('button',{name:'Unternehmen entfernen'}).click();assert.equal(await page.locator('#assignCustomerTarget').inputValue(),'');assert.equal(await page.locator('#assignContactId').inputValue(),'');
  fail=true;await search.fill('Offline');await results.getByText(/nicht verfügbar/).waitFor();
  assert.equal(await search.evaluate(el=>el.checkValidity()),false,'Free text cannot be submitted as a company');
  assert.deepEqual(errors,[]);console.log('wemail assignment browser tests passed');
 } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
