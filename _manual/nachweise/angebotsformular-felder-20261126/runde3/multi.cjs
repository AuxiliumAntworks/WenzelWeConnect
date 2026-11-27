const assert=require('node:assert/strict');const {chromium}=require(process.env.WC+'/node_modules/playwright');
(async()=>{const b=await chromium.launch({executablePath:process.env.PWX});
for(const [w,tag] of [[1440,'desktop'],[390,'mobil']]){const p=await b.newPage({viewport:{width:w,height:1000}});
for(const q of ['','&edit=1']){await p.goto('http://127.0.0.1:8731/system/offers/create?multi=1'+q);await p.waitForLoadState('networkidle');
const sec=p.locator('.w-form-section').filter({has:p.locator('h3',{hasText:'Angebotsdaten'})});
assert.equal(await sec.locator('#offer-company-select').count(),1,'company select in Angebotsdaten');
await p.locator('#offer-company-select').evaluate(s=>{s.value='2';s.dispatchEvent(new Event('change',{bubbles:true}));});
if(!q)assert.equal(await p.locator('#offer-number-preview').inputValue(),'WEC26-001','number preview follows company');
const sw=await p.evaluate(()=>document.documentElement.scrollWidth);assert.ok(sw<=w,'no hscroll');
await sec.screenshot({path:`${process.env.SHOTS}/angebotsdaten-mehrere-${q?'bearbeiten':'neu'}-${tag}.png`});}
await p.close();}
await b.close();console.log('MULTI OK');})().catch(e=>{console.error(e);process.exit(1)});
