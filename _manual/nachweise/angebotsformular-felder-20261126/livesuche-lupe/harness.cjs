const {chromium}=require(process.env.WC+'/node_modules/playwright');
(async()=>{const b=await chromium.launch({executablePath:process.env.PWX});const out=[];
for(const [w,tag] of [[1440,'desktop'],[390,'mobil']])for(const v of ['base','neu']){const p=await b.newPage({viewport:{width:w,height:900}});
await p.goto('http://127.0.0.1:8731/_picker_harness.html'+(v==='base'?'?base=1':''));await p.waitForLoadState('networkidle');
const measure=()=>p.evaluate(()=>[...document.querySelectorAll('.wc-company-picker__input')].map(i=>{const c=i.closest('.wc-company-picker__control');const ic=c.querySelector('.wc-company-picker__search-icon');const icv=ic&&getComputedStyle(ic).display!=='none'&&!ic.hidden;const ib=ic.getBoundingClientRect();const pl=parseFloat(getComputedStyle(i).paddingLeft),pr=parseFloat(getComputedStyle(i).paddingRight);const ts=i.getBoundingClientRect().left+pl;return `${i.id}:pl=${pl},pr=${pr},iconVisible=${icv},overlap=${icv&&ts<ib.right}`;}).join(' | '));
out.push(`${tag} ${v} leer   : `+await measure());
for(const id of ['a','b','c','d','e']){await p.fill('#'+id,'Mus');}
out.push(`${tag} ${v} Eingabe: `+await measure());
await p.screenshot({path:`${process.env.SHOTS}/harness-${tag}-${v}.png`,fullPage:true});await p.close();}
await b.close();console.log(out.join('\n'));})();
