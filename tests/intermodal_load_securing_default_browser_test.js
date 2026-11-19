'use strict';
/* Intermodal-Relation, Nutzerauftrag 05.11.2026: Button „Bausteinstandard laden“ in der Editorleiste (neben „Variablen“)
   von „Ladungssicherung“ und „Besonderheiten“ übernimmt nur dieses Feld der jeweiligen Relation aus der
   Bausteinvorbelegung. Andere Felder/Relationen bleiben unverändert, vorhandener Text nur nach Bestätigung,
   ohne Vorbelegung deaktiviert. Synthetische Fixture, echte Assets. */
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
const fixture=path.join(__dirname,'support/intermodal_relation_page.php');
const out=process.env.INTERMODAL_EVIDENCE||path.join(require('node:os').tmpdir(),'weconnect-intermodal-load-securing');
fs.mkdirSync(out,{recursive:true});
(async()=>{const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});try{
 const open=async(variant,defaults,viewport={width:1440,height:1100})=>{
  const page=await browser.newPage({viewport}),errors=[];page.on('pageerror',e=>errors.push(e.message));const state={result:null,errors,page};
  await page.route('**/*',route=>{const r=route.request(),u=new URL(r.url());
   if(u.pathname==='/save'){state.result=JSON.parse(execFileSync('php',[fixture,'save'],{input:r.postData()}));return route.fulfill({contentType:'text/html',body:'Gespeichert'});}
   if(u.pathname==='/fixture')return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',[fixture,'form',variant,defaults===true?'defaults':(defaults||'')])});
   const file=path.join(__dirname,'../public',u.pathname);
   return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  await page.goto('http://intermodal.test/fixture');
  await page.locator('[data-intermodal-relation] .w-editor-variable-toolbar [data-intermodal-load-default]').first().waitFor({state:'attached'});
  const rel=page.locator('[data-intermodal-relation]').first();
  await rel.evaluate(el=>{el.open=true;});
  return state;
 };
 const holder=(rel,i)=>rel.locator('.w-editorjs-holder').nth(i);
 const btn=(rel,field)=>rel.locator('.w-editor-variable-toolbar [data-intermodal-load-default="'+field+'"]');

 // Ohne Vorbelegung: Buttons in beiden Editorleisten sichtbar, aber deaktiviert.
 let s=await open('legacy',false);
 let rel=s.page.locator('[data-intermodal-relation]').first();
 for(const field of ['load_securing','special_notes']){
  assert.equal(await btn(rel,field).count(),1,'Genau ein Button in der Editorleiste: '+field);
  assert.equal(await btn(rel,field).isDisabled(),true,'Ohne Vorbelegung deaktiviert: '+field);
  assert.match(await btn(rel,field).getAttribute('title'),/Keine Vorbelegung/);
 }
 assert.equal(await rel.locator('.w-editor-variable-toolbar').first().locator('button:not([data-editor-source-toggle])').evaluateAll(b=>b.map(x=>x.textContent.trim())).then(t=>t.join('|')),'{ } Variablen|Bausteinstandard laden','Button direkt neben „Variablen“');
 assert.equal(await rel.locator('.w-editor-variable-toolbar').first().locator('[data-editor-source-toggle]').count(),1,'Quelltext-Umschalter einmal in derselben Leiste');
 await s.page.close();
 // Leer gespeicherter Editor in den Bausteineinstellungen gilt als keine Vorbelegung.
 s=await open('legacy','empty-defaults');
 assert.equal(await btn(s.page.locator('[data-intermodal-relation]').first(),'load_securing').isDisabled(),true,'Leere Editor-Vorbelegung deaktiviert');
 await s.page.close();

 // Bestehende Relation: beide Felder leer. Ladungssicherung laden → Besonderheiten unverändert.
 s=await open('legacy',true);
 const page=s.page;
 rel=page.locator('[data-intermodal-relation]').first();
 assert.doesNotMatch(await holder(rel,0).innerText(),/Vorgabe LS/,'Bestehende Relation ohne nachträgliche Vorbelegung');
 await holder(rel,1).locator('[contenteditable="true"]').first().click();
 await page.keyboard.type('Eigene Besonderheit');
 assert.equal(await btn(rel,'load_securing').isDisabled(),false,'Mit Vorbelegung aktiv');
 assert.match(await btn(rel,'load_securing').getAttribute('title'),/Nur „Ladungssicherung“/);
 let dialogs=0;
 page.on('dialog',d=>{dialogs++;d.accept();});
 await btn(rel,'load_securing').click();
 await page.waitForFunction(()=>/Vorgabe LS aus Baustein/.test(document.querySelector('[data-intermodal-relation] .w-editorjs-holder').innerText));
 assert.equal(dialogs,0,'Leeres Feld ohne Rückfrage befüllt');
 assert.match(await holder(rel,1).innerText(),/Eigene Besonderheit/,'Besonderheiten unverändert');
 assert.doesNotMatch(await holder(rel,1).innerText(),/Vorgabe BS/);
 page.removeAllListeners('dialog');

 // Vorhandener Text: Ersetzen nur nach Bestätigung; Abbrechen lässt den Text stehen.
 await holder(rel,0).locator('[contenteditable="true"]').first().click();await page.keyboard.press('End');await page.keyboard.type(' plus eigener Zusatz');
 page.once('dialog',d=>{dialogs++;assert.match(d.message(),/„Ladungssicherung“ dieser Relation wird/);d.dismiss();});
 await btn(rel,'load_securing').click();await page.waitForTimeout(300);
 assert.match(await holder(rel,0).innerText(),/eigener Zusatz/,'Abbrechen behält eigenen Text');
 page.once('dialog',d=>{dialogs++;d.accept();});
 await btn(rel,'load_securing').click();
 await page.waitForFunction(()=>!/eigener Zusatz/.test(document.querySelector('[data-intermodal-relation] .w-editorjs-holder').innerText));
 // Besonderheiten: Abbrechen behält eigenen Text.
 page.once('dialog',d=>{dialogs++;assert.match(d.message(),/„Besonderheiten“ dieser Relation wird/);d.dismiss();});
 await btn(rel,'special_notes').click();await page.waitForTimeout(300);
 assert.match(await holder(rel,1).innerText(),/Eigene Besonderheit/,'Besonderheiten nach Abbrechen unverändert');
 assert.equal(dialogs,3,'Rückfragen nur bei vorhandenem Text');

 // Neue Relation: vorbelegt, Buttons in der Editorleiste; Besonderheiten dort ersetzen, Ladungssicherung bleibt.
 await page.locator('.js-spot-ftl-add-relation').click();
 const second=page.locator('[data-intermodal-relation]').nth(1);
 await btn(second,'special_notes').waitFor({state:'attached'});
 await page.waitForFunction(()=>/Vorgabe LS aus Baustein/.test(document.querySelectorAll('[data-intermodal-relation]')[1].querySelector('.w-editorjs-holder').innerText));
 await holder(second,1).locator('[contenteditable="true"]').first().click();await page.keyboard.press('End');await page.keyboard.type(' Zusatz zwei');
 page.once('dialog',d=>{dialogs++;d.accept();});
 await btn(second,'special_notes').click();
 await page.waitForFunction(()=>!/Zusatz zwei/.test(document.querySelectorAll('[data-intermodal-relation]')[1].querySelectorAll('.w-editorjs-holder')[1].innerText));
 assert.match(await holder(second,1).innerText(),/Vorgabe BS aus Baustein/);
 assert.match(await holder(second,0).innerText(),/Vorgabe LS aus Baustein/,'Ladungssicherung der neuen Relation unverändert');
 assert.match(await holder(rel,1).innerText(),/Eigene Besonderheit/,'Andere Relation unverändert');
 await holder(second,0).scrollIntoViewIfNeeded();
 await page.waitForTimeout(600);await page.screenshot({path:path.join(out,'ladungssicherung-standard-1440.png'),fullPage:false});

 // Speichern: Relation 1 trägt die Vorbelegung Ladungssicherung, Besonderheiten bleiben eigener Text.
 await second.locator('.js-spot-ftl-remove-relation').click();
 await page.locator('#block-edit-form button[type=submit]').click();
 await page.waitForFunction(()=>document.body.innerText.includes('Gespeichert'));
 const saved=s.result.data.ftl_relations[0];
 assert.match(saved.load_securing,/Vorgabe LS aus Baustein/,'Vorbelegung gespeichert');
 assert.doesNotMatch(saved.load_securing,/eigener Zusatz/);
 assert.match(saved.special_notes,/Eigene Besonderheit/,'Besonderheiten gespeichert');
 assert.equal(saved.quantity,'2','Übrige Relationsdaten erhalten');
 assert.deepEqual(s.errors,[]);
 await page.close();

 // Mobil: Leiste bricht um, kein horizontaler Überlauf.
 s=await open('legacy',true,{width:390,height:844});
 rel=s.page.locator('[data-intermodal-relation]').first();
 const mb=btn(rel,'load_securing');await mb.scrollIntoViewIfNeeded();
 const box=await mb.boundingBox(),hbox=await holder(rel,0).boundingBox();
 assert.ok(box.x>=hbox.x&&box.x+box.width<=hbox.x+hbox.width,'Button innerhalb der Editorbreite');
 assert.equal(await s.page.evaluate(()=>document.documentElement.scrollWidth<=390),true,'Kein Überlauf mobil');
 await s.page.waitForTimeout(400);await s.page.screenshot({path:path.join(out,'ladungssicherung-standard-390.png'),fullPage:false});
 assert.deepEqual(s.errors,[]);
 console.log('intermodal load securing default browser tests passed ('+out+')');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exit(1);});
