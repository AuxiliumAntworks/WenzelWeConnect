const assert=require('node:assert/strict');const {chromium}=require(process.env.WC+'/node_modules/playwright');
(async()=>{const b=await chromium.launch({executablePath:process.env.PWX});
for(const [w,tag] of [[1440,'desktop'],[390,'mobil']])for(const q of ['','&edit=1','&multi=1','&multi=1&edit=1']){const p=await b.newPage({viewport:{width:w,height:900}});
await p.goto('http://127.0.0.1:8731/system/offers/create?ai=1&prodorder=1'+q);await p.waitForLoadState('networkidle');
const o=p.locator('#offer-number-preview');assert.equal(await o.evaluate(e=>e.tagName),'OUTPUT');assert.ok((await o.innerText()).trim().length>0);
assert.equal(await p.locator('input#offer-number-preview').count(),0,'no input');
assert.equal(await p.getByText('Währung',{exact:true}).count(),0,'no currency label');
assert.equal(await p.locator('input[name="currency"]').getAttribute('type'),'hidden');
const ob=await o.boundingBox(),tb=await p.locator('input[name="title"]').boundingBox();
if(w>=800)assert.ok(Math.abs(ob.width-tb.width)<1&&Math.abs(ob.x-tb.x)<1,'number column = title column');
const fd=await p.locator('#offer-form').evaluate(f=>Object.fromEntries(new FormData(f)));assert.ok('offer_number_display' in fd);assert.equal(fd.currency,'EUR');assert.ok('status' in fd);
await p.locator('.wc-section').filter({has:p.locator('h3',{hasText:'Angebotsdaten'})}).screenshot({path:`${process.env.SHOTS}/nummer-${tag}${q.replace(/[&=]/g,'-')}.png`});await p.close();}
await b.close();console.log('NUMBER OK');})().catch(e=>{console.error(e);process.exit(1)});
