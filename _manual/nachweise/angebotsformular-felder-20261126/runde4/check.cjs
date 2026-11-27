const assert=require('node:assert/strict');
const {chromium}=require(process.env.WC+'/node_modules/playwright');
const base='http://127.0.0.1:8731/system/offers/create';
(async()=>{
 const b=await chromium.launch({executablePath:process.env.PWX});
 const res=[];
 for(const [w,h,tag] of [[1440,1000,'desktop'],[390,844,'mobil']]){
  const p=await b.newPage({viewport:{width:w,height:h}});
  for(const [q,name] of [['?ai=1','neu'],['?ai=1&edit=1','bearbeiten'],['?ai=1&base=1','neu-vorher'],['?ai=1&edit=1&base=1','bearbeiten-vorher']]){
   await p.goto(base+q);await p.waitForLoadState('networkidle');
   await p.screenshot({path:`${process.env.SHOTS}/${name}-${tag}.png`,fullPage:true});
   if(name.endsWith('vorher'))continue;
   const form=p.locator('form').filter({has:p.locator('[name="customer_note"]')});
   const heads=await p.locator('#offer-form > .wc-section .wc-section__title, #offer-form > div > .wc-section .wc-section__title, #offer-form .wc-accordion > summary .wc-accordion__title').allTextContents();
   assert.deepEqual(heads,['Angebotsdaten','Umsatzplanung','Unternehmen','Interne Ansprechpartner','Notizen','PDF-Darstellungen','KI-Auswertung'],name+': order '+heads.join('|'));
   assert.equal(await p.locator('#offer-form .w-form-section').count(),0,'no legacy w-form-section');
   assert.equal(await p.getByText('Änderung anfordern').count(),0,'no change request button');
   assert.equal((await p.locator('#offer-form > .w-actionbar h2').innerText()).trim(),'Angebot');
   const fd=await form.evaluate(f=>Object.fromEntries(new FormData(f)));
   assert.equal(fd.status,'draft',name+': status submitted');
   assert.ok('customer_reminder_days' in fd,name+': reminder submitted');
   assert.equal(await p.locator('input[name="customer_reminder_days"]').getAttribute('type'),'hidden');
   assert.equal(await p.getByText('Reminder Kunde nach Tagen').count(),0);
   assert.equal(await p.locator('select[name="status"]').count(),0,name+': status select');assert.equal(await p.getByText('Status',{exact:true}).count(),0,name+': status label');
   assert.equal(await p.locator('#offer-customer-note-hint').innerText(),'Kunde kann im Portal diese Info sehen.');
   assert.equal(await p.locator('#offer-internal-note-hint').innerText(),'Kann Kunde nicht sehen.');
   assert.equal(await p.locator('#offer-ai-note-accordion').evaluate(d=>d.open),false,name+': ai closed');
   assert.equal(await p.locator('#offer-ai-assistant-note').isVisible(),false);
   await p.locator('#offer-ai-note-accordion summary').click();
   assert.equal(await p.locator('#offer-ai-assistant-note').isVisible(),true);
   await p.locator('#offer-ai-note-accordion summary').focus();await p.keyboard.press('Enter');
   assert.equal(await p.locator('#offer-ai-note-accordion').evaluate(d=>d.open),false,'keyboard toggle');
   const tpl=await p.locator('#offer-pdf-template').boundingBox(),kb=await p.locator('input[name="sales_reminder_days"]').boundingBox();
   res.push(`${tag} ${name}: Vorlage y=${tpl.y.toFixed(1)} h=${tpl.height} | Reminder KB y=${kb.y.toFixed(1)} h=${kb.height} x=${kb.x.toFixed(0)} w=${kb.width.toFixed(0)}`);
   const sib=await p.locator('#offer-customer-note-hint').boundingBox(),ta=await p.locator('[name="customer_note"]').boundingBox(),ib=await p.locator('#offer-internal-note-hint').boundingBox();
   res.push(`  Hinweise: kunde y=${sib.y.toFixed(0)} intern y=${ib.y.toFixed(0)} textarea bottom=${(ta.y+ta.height).toFixed(0)}`);
   const sw=await p.evaluate(()=>document.documentElement.scrollWidth);res.push(`  scrollWidth=${sw}`);
  }
  await p.goto(base+'?ai=1&error=ai_note_invalid');await p.waitForLoadState('networkidle');
  assert.equal(await p.locator('#offer-ai-note-accordion').evaluate(d=>d.open),true,'opens on ai error');
  await p.close();
 }
 await b.close();console.log(res.join('\n'));console.log('ALL CHECKS PASSED');
})().catch(e=>{console.error(e);process.exit(1);});
