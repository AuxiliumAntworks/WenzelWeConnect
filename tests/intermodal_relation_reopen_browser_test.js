'use strict';
/* Intermodal-Baustein, Nutzerauftrag 27.11.2026 (alle Mandanten): Geöffnete Relationen bleiben nach dem Speichern offen,
   die Seite springt zur zuletzt geöffneten Relation. Ohne „saved=1“ und bei Speicherfehler kein Wiederherstellen.
   Aufruf: NODE_PATH=<Playwright>/node_modules node tests/intermodal_relation_reopen_browser_test.js */
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
const fixture=path.join(__dirname,'support/intermodal_relation_page.php');
(async()=>{const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});try{
 for(const viewport of [{width:1440,height:800},{width:390,height:800}]){
  const page=await browser.newPage({viewport}),errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.route('**/*',route=>{const u=new URL(route.request().url());
   if(u.pathname==='/save')return route.fulfill({contentType:'text/html',body:'<p>Gespeichert</p>'});
   if(u.pathname==='/system/offers/block-edit/')return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',[fixture,'form',u.searchParams.get('mode')||'three'])});
   const file=path.join(__dirname,'../public',u.pathname);
   return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  const url=q=>'http://intermodal.test/system/offers/block-edit/?offer_id=1098&id=15934'+q;
  const rels=()=>page.locator('[data-intermodal-relation]');
  const openState=()=>rels().evaluateAll(e=>e.map(x=>x.open));
  const submit=async()=>{await Promise.all([page.waitForURL('**/save'),page.evaluate(()=>{const f=document.querySelector('form');f.requestSubmit?f.requestSubmit():f.submit();})]);};
  await page.goto(url(''));
  assert.deepEqual(await openState(),[false,false,false],viewport.width+': gespeicherte Relationen zugeklappt');
  // Relation 3 und danach Relation 1 öffnen, dann Relation 3 erneut als zuletzt geöffnete.
  await rels().nth(2).locator('summary').click();
  await rels().nth(0).locator('summary').click();
  await submit();
  await page.goto(url('&saved=1'));
  assert.deepEqual(await openState(),[true,false,true],viewport.width+': alle vorher offenen wieder offen');
  await page.waitForTimeout(300);
  const top1=await rels().nth(0).evaluate(x=>Math.round(x.getBoundingClientRect().top));
  assert.ok(Math.abs(top1)<=2,viewport.width+': Sprung zur zuletzt geöffneten Relation 1, top='+top1);
  // Nur Relation 3 offen → nach dem Speichern dort.
  await rels().nth(0).locator('summary').click();
  await submit();
  await page.goto(url('&saved=1'));
  assert.deepEqual(await openState(),[false,false,true],viewport.width+': nur Relation 3 offen');
  await page.waitForTimeout(300);
  const top3=await rels().nth(2).evaluate(x=>Math.round(x.getBoundingClientRect().top));
  const maxScroll=await page.evaluate(()=>document.documentElement.scrollHeight-innerHeight-scrollY);
  assert.ok(Math.abs(top3)<=2||maxScroll<=1,viewport.width+': Sprung zu Relation 3, top='+top3);
  // Ohne „saved=1“ (z. B. normales Öffnen) kein Wiederherstellen; der Merker wird verbraucht.
  await rels().nth(1).locator('summary').click();
  await submit();
  await page.goto(url(''));
  assert.deepEqual(await openState(),[false,false,false],viewport.width+': ohne saved=1 nichts wiederhergestellt');
  await page.goto(url('&saved=1'));
  assert.deepEqual(await openState(),[false,false,false],viewport.width+': Merker nach einmaligem Laden verbraucht');
  // Speicherfehler: bestehende Regel (fehlerhafte Relation öffnen) hat Vorrang.
  await rels().nth(2).locator('summary').click();
  await submit();
  await page.goto(url('&saved=1&mode=three-error'));
  assert.deepEqual(await openState(),[false,true,false],viewport.width+': Speicherfehler öffnet nur Relation 2');
  assert.deepEqual(errors,[],'Keine Skriptfehler');
  await page.close();
 }
 console.log('intermodal relation reopen browser tests passed');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exit(1);});
