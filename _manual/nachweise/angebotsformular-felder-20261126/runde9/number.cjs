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
const db=await p.locator('input[name="offer_date"]').boundingBox(),pb=await p.locator('input[name="project_name"]').boundingBox();
const nl=await p.getByText('Angebotsnummer',{exact:true}).boundingBox(),dl=await p.getByText('Angebotsdatum',{exact:true}).boundingBox();
if(w>=800){assert.ok(Math.abs(dl.y-nl.y)<1,'labels on one line '+dl.y+'/'+nl.y);assert.ok(Math.abs(db.y-ob.y)<1&&Math.abs(db.height-ob.height)<1,'date/number aligned '+db.y+'/'+ob.y);assert.ok(Math.abs(db.x-pb.x)<1&&Math.abs(db.width-pb.width)<1,'date column = project column');}
else assert.ok(db.y>ob.y,'mobile: date below number');
const order=await p.locator('#offer-form .wc-section').first().locator('input[name="offer_date"],input[name="title"],input[name="valid_from"],input[name="valid_until"]').evaluateAll(es=>es.map(e=>e.name));
assert.deepEqual(order,['offer_date','title','valid_from','valid_until']);
const fd=await p.locator('#offer-form').evaluate(f=>Object.fromEntries(new FormData(f)));assert.ok('offer_number_display' in fd);assert.equal(fd.currency,'EUR');assert.ok('status' in fd);
await p.locator('.wc-section').filter({has:p.locator('h3',{hasText:'Angebotsdaten'})}).screenshot({path:`${process.env.SHOTS}/nummer-${tag}${q.replace(/[&=]/g,'-')}.png`});await p.close();}
await b.close();console.log('NUMBER OK');})().catch(e=>{console.error(e);process.exit(1)});
