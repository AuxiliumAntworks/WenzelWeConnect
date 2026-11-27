const assert=require('node:assert/strict');const {chromium}=require(process.env.WC+'/node_modules/playwright');
(async()=>{const b=await chromium.launch({executablePath:process.env.PWX});const out=[];
for(const [w,tag] of [[1440,'desktop'],[800,'tablet'],[390,'mobil'],[320,'schmal']]){const p=await b.newPage({viewport:{width:w,height:900}});
await p.goto('http://127.0.0.1:8731/system/offers/create?ai=1');await p.waitForLoadState('networkidle');
for(const t of ['Unternehmen','Interne Ansprechpartner']){const sec=p.locator('#offer-form .wc-section').filter({has:p.locator('.wc-section__title',{hasText:new RegExp('^'+t+'$')})});
const title=await sec.locator('.wc-section__title').boundingBox(),aside=await sec.locator('.wc-section__header > .uk-width-1-1').boundingBox();
const overlap=!(aside.x>=title.x+title.width||aside.y>=title.y+title.height||title.x>=aside.x+aside.width||title.y>=aside.y+aside.height);
assert.ok(!overlap,`${tag} ${t}: overlap`);out.push(`${tag} ${t}: ${aside.y>title.y+title.height-1?'Aktion unter Titel':'Aktion rechts'}`);
await sec.locator('.wc-section__header').screenshot({path:`${process.env.SHOTS}/kopf-${t.replace(/ /g,'-')}-${tag}.png`});}
assert.ok(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),tag+' hscroll');await p.close();}
await b.close();console.log(out.join('\n'));console.log('HEAD OK');})().catch(e=>{console.error(e);process.exit(1)});
