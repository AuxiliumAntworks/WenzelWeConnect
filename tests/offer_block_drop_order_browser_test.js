// Maus-Umsortierung der Angebotsbausteine (Leistungsgruppen): echte Zeigerbewegung im Browser,
// Ablage vor/hinter Geschwistern, Gruppen untereinander, unveränderte Gruppenzuordnung, Escape.
// Isoliert: Seite aus tests/support/tenant_offer_group_overview_preview.php, keine Datenbank.
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{
 const out=process.env.DROP_ORDER_VISUAL_DIR;assert.ok(out,'DROP_ORDER_VISUAL_DIR erforderlich');fs.mkdirSync(out,{recursive:true});
 const browser=await chromium.launch({headless:true});
 try{
  const page=await browser.newPage(),errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.route('**/*',async route=>{
   const u=new URL(route.request().url());
   if(u.pathname==='/system/offers/show'){
    const html=execFileSync('php',[path.join(__dirname,'support/tenant_offer_group_overview_preview.php'),JSON.stringify(Object.fromEntries(u.searchParams))],{encoding:'utf8'});
    assert.ok(!/Warning:|Fatal error:/.test(html),html);return route.fulfill({contentType:'text/html',body:html});
   }
   const file=path.join(__dirname,'../public',u.pathname);return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  for(const width of [1440,390]){
   await page.setViewportSize({width,height:1000});
   await page.goto('http://groups.test/system/offers/show?tenant=1&drop_siblings=1');await page.waitForLoadState('networkidle');
   await page.evaluate(()=>{window.captured=[];document.querySelectorAll('form').forEach(f=>{f.onsubmit=null;f.addEventListener('submit',e=>{e.preventDefault();window.captured.push(Object.fromEntries(new FormData(f,e.submitter)));});});});
   const last=()=>page.evaluate(()=>window.captured.at(-1)),count=()=>page.evaluate(()=>window.captured.length);
   const drag=async(from,to,part,shot)=>{
    const handle=page.locator(`[data-service-row="${from}"] [data-service-handle]`),target=page.locator(`[data-service-row="${to}"]`);
    await target.evaluate(r=>r.scrollIntoView({block:'center',behavior:'instant'}));const a=await handle.boundingBox();
    await page.mouse.move(a.x+a.width/2,a.y+a.height/2);await page.mouse.down();
    // Der Statustext über der Tabelle erscheint beim Zieh-Start (Bestand); Ziel danach messen.
    const b=await target.boundingBox();
    await page.mouse.move(b.x+Math.min(120,b.width/2),b.y+b.height*part,{steps:12});
    const state=await target.evaluate(r=>({cls:[...r.classList].filter(c=>c.startsWith('is-drop')),status:document.querySelector('[data-service-group-status]').textContent,border:getComputedStyle(r).borderTopWidth+'/'+getComputedStyle(r).borderBottomWidth}));
    if(shot)await page.screenshot({path:path.join(out,`${shot}-${width}.png`),animations:'disabled',caret:'hide'});
    await page.mouse.up();return state;
   };
   let s=await drag(34,30,.25,'drop-before');assert.deepEqual(s.cls,['is-drop-before']);assert.match(s.status,/^Einfügen vor: Lagerleistungen/);assert.match(s.border,/^3px\//);
   let p=await last();assert.equal(p.action,'move_drop');assert.equal(p.block_id,'34');assert.equal(p.target_id,'30');assert.equal(p.position,'before');assert.ok(p._csrf&&p.tenant_context&&p.tenant_signature&&p.revision&&p.offer_id==='9');
   s=await drag(30,34,.75,'drop-after');assert.deepEqual(s.cls,['is-drop-after']);assert.match(s.status,/^Einfügen nach: Inventur/);assert.match(s.border,/\/3px$/);
   p=await last();assert.deepEqual([p.action,p.block_id,p.target_id,p.position],['move_drop','30','34','after']);
   s=await drag(21,20,.25,'group-before');assert.deepEqual(s.cls,['is-drop-before']);
   p=await last();assert.deepEqual([p.action,p.block_id,p.target_id,p.position],['move_drop','21','20','before']);
   s=await drag(20,21,.75);assert.deepEqual(s.cls,['is-drop-after']);
   p=await last();assert.deepEqual([p.action,p.block_id,p.target_id,p.position],['move_drop','20','21','after']);
   // Bestehende Zuordnung in eine andere Gruppe bleibt unverändert.
   s=await drag(30,31,.5);assert.deepEqual(s.cls,['is-drop-before']);p=await last();assert.deepEqual([p.action,p.block_id,p.group_id,p.before_id,p.target_id,p.position],['assign','30','21','31','','']);
   s=await drag(33,21,.5);assert.deepEqual(s.cls,['is-drop-target']);p=await last();assert.deepEqual([p.action,p.block_id,p.group_id,p.before_id],['assign','33','21','0']);
   // Gruppe auf Baustein: kein Ziel, keine Übermittlung.
   let n=await count();s=await drag(20,31,.5);assert.deepEqual(s.cls,[]);assert.equal(await count(),n);
   // Escape bricht ab.
   const h=page.locator('[data-service-row="34"] [data-service-handle]'),t=page.locator('[data-service-row="30"]');const a=await h.boundingBox();
   n=await count();await page.mouse.move(a.x+a.width/2,a.y+a.height/2);await page.mouse.down();const b=await t.boundingBox();await page.mouse.move(b.x+60,b.y+b.height*.25,{steps:6});await page.keyboard.press('Escape');await page.mouse.up();
   assert.equal(await count(),n);assert.equal(await t.evaluate(r=>[...r.classList].filter(c=>c.startsWith('is-drop')).length),0);
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1),'Horizontaler Seitenüberlauf');
   await page.screenshot({path:path.join(out,`page-${width}.png`),fullPage:true,animations:'disabled',caret:'hide'});
  }
  assert.deepEqual(errors,[]);
  console.log('PASS: Desktop 1440 und Mobil 390 – Ablage vor/hinter Geschwistern, Gruppen vor/hinter Gruppen, Markierung oben/unten, signierte Felder, bestehende Gruppenzuordnung, Gruppe nicht auf Baustein, Escape, kein Seitenüberlauf.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
