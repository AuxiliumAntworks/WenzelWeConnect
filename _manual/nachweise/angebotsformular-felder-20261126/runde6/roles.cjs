const assert=require('node:assert/strict');const {chromium}=require(process.env.WC+'/node_modules/playwright');
(async()=>{const b=await chromium.launch({executablePath:process.env.PWX});
for(const [w,tag] of [[1440,'desktop'],[390,'mobil']])for(const q of ['','&prodorder=1']){const p=await b.newPage({viewport:{width:w,height:900}});
await p.goto('http://127.0.0.1:8731/system/offers/create?ai=1'+q);await p.waitForLoadState('networkidle');
const g=p.locator('[data-offer-contact-group]');const n=await g.count();assert.ok(n>=3);
for(let i=0;i<n;i++){const grp=g.nth(i);
 const lbl=grp.locator('.wc-company-picker__label > span:not(.wc-company-picker__badge)');
 assert.ok((await lbl.boundingBox()).width<=1,'label visually hidden');
 assert.equal(await grp.locator('.wc-company-picker__badge').isVisible(),true);
 const h=await grp.locator('.wc-field__label[id^="offer-role-"]').evaluate(e=>parseFloat(getComputedStyle(e).fontSize));assert.equal(h,16,'heading 16px');
 const name=await grp.locator('[data-offer-contact-search]').evaluate(i=>{const id=i.getAttribute('aria-labelledby');return id?document.getElementById(id).textContent:'';});
 const head=(await grp.locator('.wc-field__label[id^="offer-role-"]').innerText()).replace(/\s*\*\s*$/,'');assert.equal(name,head,'accessible name = role');
 const badge=await grp.locator('.wc-company-picker__badge').boundingBox(),input=await grp.locator('[data-offer-contact-search]').boundingBox();
 assert.ok(Math.abs(badge.x+badge.width-(input.x+input.width))<2,'badge right-aligned');
 const hb=await grp.locator('.wc-field__label[id^="offer-role-"]').boundingBox();
 assert.ok(Math.abs((hb.y+hb.height/2)-(badge.y+badge.height/2))<2,'heading on badge height '+(hb.y+hb.height/2)+'/'+(badge.y+badge.height/2));
 assert.ok(hb.x+hb.width<=badge.x+1,'heading left of badge');
 assert.equal(await grp.locator('.wc-company-picker__label .wc-field__label[id^="offer-role-"]').count(),1,'heading inside label row');}
assert.equal(await p.getByText('Ansprechpartner hinzufügen',{exact:true}).filter({visible:true}).count(),0);
await p.locator('.w-offer-internal-contacts').screenshot({path:`${process.env.SHOTS}/rollen-${tag}${q?'-prodorder':''}.png`});await p.close();}
await b.close();console.log('ROLES OK');})().catch(e=>{console.error(e);process.exit(1)});
