const {chromium}=require(process.env.WC+'/node_modules/playwright');
(async()=>{const b=await chromium.launch({executablePath:process.env.PWX});const p=await b.newPage({viewport:{width:1440,height:900}});
for(const q of ['','&prodorder=1']){await p.goto('http://127.0.0.1:8731/system/offers/create?ai=1'+q);await p.waitForLoadState('networkidle');
const r=await p.evaluate(()=>[...document.querySelectorAll('[data-offer-contact-group] .wc-company-picker__input, #offer-customer-search')].map(i=>{const icon=i.parentElement.querySelector('.wc-company-picker__search-icon,.w-offer-search-control__icon');const ib=icon?icon.getBoundingClientRect():null;const pl=parseFloat(getComputedStyle(i).paddingLeft);const textStart=i.getBoundingClientRect().left+pl;return {id:i.id||i.name,pl,iconRight:ib?Math.round(ib.right):null,textStart:Math.round(textStart),overlap:ib?textStart<ib.right:null};}));
console.log(q||'testorder',JSON.stringify(r));
const g=p.locator('[data-offer-contact-group]').first();await g.screenshot({path:process.env.SHOTS+'/lupe'+(q?'-prodorder':'')+'.png'});}
await b.close();})();
