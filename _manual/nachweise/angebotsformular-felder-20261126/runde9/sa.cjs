const assert=require('node:assert/strict');const {chromium}=require(process.env.WC+'/node_modules/playwright');
(async()=>{const b=await chromium.launch({executablePath:process.env.PWX});
for(const [w,tag] of [[1440,'desktop'],[390,'mobil']]){const p=await b.newPage({viewport:{width:w,height:900}});
await p.goto('http://127.0.0.1:8731/system/offers/create?ai=1&prodorder=1&edit=1&sa=1');await p.waitForLoadState('networkidle');
assert.equal(await p.locator('select[name="owner_user_id"]').count(),1);
const n=await p.locator('#offer-number-preview').boundingBox(),o=await p.locator('select[name="owner_user_id"]').boundingBox(),d=await p.locator('input[name="offer_date"]').boundingBox();
if(w>=800){assert.ok(Math.abs(n.y-o.y)<1&&Math.abs(n.y-d.y)<1,'one row '+[n.y,o.y,d.y]);assert.ok(n.x<o.x&&o.x<d.x);}
await p.locator('.wc-section').filter({has:p.locator('h3',{hasText:'Angebotsdaten'})}).screenshot({path:`${process.env.SHOTS}/superadmin-${tag}.png`});await p.close();}
await b.close();console.log('SA OK');})().catch(e=>{console.error(e);process.exit(1)});
