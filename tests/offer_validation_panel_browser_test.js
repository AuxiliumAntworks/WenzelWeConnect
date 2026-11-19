'use strict';
// Nutzerauftrag 10.11.2026: Angebotsprüfung als gruppierte Liste (Desktop/Mobil, viele Punkte, Hinweis ohne Ansprechpartner).
const assert=require('node:assert/strict');const path=require('node:path');const fs=require('node:fs');const {execFileSync}=require('node:child_process');const {chromium}=require('playwright');
const shots=process.env.OFFER_VALIDATION_PANEL_SHOTS||'';
(async()=>{const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});try{
 const errors=[];
 const open=async(mode,width,edit='edit')=>{
  const context=await browser.newContext({viewport:{width,height:900}});
  await context.route('**/*',route=>{const u=new URL(route.request().url());
   if(u.pathname==='/system/offers/show')return route.fulfill({contentType:'text/html',body:execFileSync('php',[path.join(__dirname,'support/offer_validation_panel_page.php'),u.searchParams.get('mode'),u.searchParams.get('edit')])});
   const file=path.join(__dirname,'../public',u.pathname);return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  const page=await context.newPage();page.on('pageerror',e=>errors.push(e.message));
  await page.goto('http://offers.test/system/offers/show?mode='+mode+'&edit='+edit);await page.waitForTimeout(250);return page;
 };
 const shot=async(page,name)=>{if(shots)await page.locator('#validation').screenshot({path:path.join(shots,name+'.png')});};
 // Keine abgeschnittenen Texte, keine umbrechenden Buttons, keine horizontale Überbreite.
 const geometry=page=>page.evaluate(()=>{
  const panel=document.querySelector('#validation');const out={overflow:panel.scrollWidth>panel.clientWidth+1||document.documentElement.scrollWidth>window.innerWidth,clipped:[],wrappedButtons:[],smallTargets:[]};
  panel.querySelectorAll('.w-validation-panel__item-title,.w-validation-panel__message,.w-validation-panel__summary').forEach(el=>{const s=getComputedStyle(el);if(el.scrollWidth>el.clientWidth+1||s.textOverflow==='ellipsis'||s.webkitLineClamp!=='none')out.clipped.push(el.textContent);});
  panel.querySelectorAll('.w-validation-panel__action .uk-button,.w-validation-panel__more>summary').forEach(el=>{const r=el.getBoundingClientRect();const lh=parseFloat(getComputedStyle(el).lineHeight)||16;if(el.matches('.uk-button')&&el.scrollWidth>el.clientWidth+1)out.wrappedButtons.push(el.textContent.trim());if(r.height<43.5)out.smallTargets.push(el.textContent.trim()+':'+r.height);
   const text=[...el.childNodes].filter(n=>n.nodeType===3&&n.textContent.trim());if(text.length){const range=document.createRange();range.selectNodeContents(text[text.length-1]);if(range.getClientRects().length>1)out.wrappedButtons.push(el.textContent.trim());}});
  return out;});

 for(const width of [1280,390]){
  const suffix=width>500?'desktop':'mobil';
  // Ausgangsfall aus dem Screenshot: ein blockierender Punkt.
  let page=await open('red-one',width);
  assert.equal(await page.locator('.w-validation-panel--red').count(),1);
  assert.equal((await page.locator('.w-validation-panel__status').innerText()).trim(),'Rot · Versand blockieren');
  assert.deepEqual(await page.locator('.w-validation-panel__count').evaluateAll(n=>n.map(e=>e.textContent.replace(/\s+/g,' ').trim())),['1 blockierend','0 Hinweise']);
  assert.equal(await page.locator('.w-validation-panel__group--red .w-validation-panel__item').count(),1);
  assert.equal(await page.locator('.w-validation-panel__group--yellow').count(),0);
  assert.equal(await page.locator('.w-validation-panel__action a').getAttribute('href'),'/system/offers/edit?id=7');
  assert.equal((await page.locator('.w-validation-panel__action a').innerText()).trim(),'Ansprechpartner wählen');
  let g=await geometry(page);assert.equal(g.overflow,false,'overflow '+suffix);assert.deepEqual(g.clipped,[]);assert.deepEqual(g.wrappedButtons,[]);assert.deepEqual(g.smallTargets,[]);
  await shot(page,'pruefung-ein-punkt-'+suffix);await page.context().close();

  // Mandant erlaubt Angebote ohne Ansprechpartner: nur Hinweis, gelber Status.
  page=await open('hint-only',width);
  assert.equal(await page.locator('.w-validation-panel--yellow').count(),1);
  assert.deepEqual(await page.locator('.w-validation-panel__count').evaluateAll(n=>n.map(e=>e.textContent.replace(/\s+/g,' ').trim())),['0 blockierend','1 Hinweise']);
  assert.equal(await page.locator('.w-validation-panel__group--red').count(),0);
  assert.equal((await page.locator('.w-validation-panel__group--yellow .w-validation-panel__item-title').innerText()).trim(),'Kunden-Ansprechpartner fehlt');
  await shot(page,'pruefung-hinweis-ohne-ansprechpartner-'+suffix);await page.context().close();

  // Grün: nur Kopf mit Status, keine Zähler, keine Liste.
  page=await open('green',width);
  assert.equal(await page.locator('.w-validation-panel__count').count(),0);assert.equal(await page.locator('.w-validation-panel__body').count(),0);
  assert.equal((await page.locator('.w-validation-panel__status').innerText()).trim(),'Grün · OK');
  await shot(page,'pruefung-gruen-'+suffix);await page.context().close();

  // Viele Punkte: blockierende vollständig zuerst, Hinweise ab dem vierten eingeklappt.
  page=await open('many',width);
  assert.deepEqual(await page.locator('.w-validation-panel__count').evaluateAll(n=>n.map(e=>e.textContent.replace(/\s+/g,' ').trim())),['3 blockierend','6 Hinweise']);
  const groups=await page.locator('.w-validation-panel__group').evaluateAll(n=>n.map(e=>e.className.match(/--(red|yellow)/)[1]));assert.deepEqual(groups,['red','yellow']);
  assert.deepEqual(await page.locator('.w-validation-panel__group--red .w-validation-panel__item-title').allInnerTexts(),['Kunden-Ansprechpartner fehlt','Pflichtbaustein fehlt: Frachtkosten','Pflichtbaustein fehlt: Zoll']);
  assert.equal(await page.locator('.w-validation-panel__group--yellow > .w-validation-panel__list > li').count(),3);
  const more=page.locator('.w-validation-panel__more');assert.equal((await more.locator('summary').innerText()).trim(),'3 weitere Hinweise anzeigen');
  assert.equal(await more.locator('li').first().isVisible(),false);
  // Aktionen: Einzelkandidat, Auswahl, gesperrte Mandantenfreigabe bleiben erhalten.
  assert.equal(await page.locator('form.w-validation-add-form input[name=block_id][value="11"]').count(),1);
  assert.equal(await page.locator('form.w-validation-add-form select[name=block_id] option').count(),2);
  assert.equal(await page.locator('form.w-validation-add-form input[name=_csrf]').count(),2);
  await shot(page,'pruefung-viele-punkte-'+suffix);
  await more.locator('summary').focus();await page.keyboard.press('Enter');await page.waitForTimeout(100);
  assert.equal(await more.locator('li').first().isVisible(),true,'Keyboard expand');
  assert.equal(await page.locator('button[disabled][title="Im aktuellen Mandanten noch nicht freigegeben"]').count(),2);
  g=await geometry(page);assert.equal(g.overflow,false,'overflow many '+suffix);assert.deepEqual(g.clipped,[]);assert.deepEqual(g.wrappedButtons,[]);assert.deepEqual(g.smallTargets,[]);
  if(width<500){
   // Mobil: Aktion unter dem Text in voller Breite.
   const pos=await page.locator('.w-validation-panel__group--red .w-validation-panel__item').first().evaluate(li=>{const t=li.querySelector('.w-validation-panel__text').getBoundingClientRect(),a=li.querySelector('.w-validation-panel__action .uk-button').getBoundingClientRect(),r=li.getBoundingClientRect();return {below:a.top>=t.bottom-1,full:a.width>=r.width-2*12-4};});
   assert.deepEqual(pos,{below:true,full:true});
  }else{
   const pos=await page.locator('.w-validation-panel__group--red .w-validation-panel__item').first().evaluate(li=>{const t=li.querySelector('.w-validation-panel__text').getBoundingClientRect(),a=li.querySelector('.w-validation-panel__action .uk-button').getBoundingClientRect();return a.left>=t.right;});
   assert.equal(pos,true,'Desktop action right of text');
  }
  await shot(page,'pruefung-viele-punkte-offen-'+suffix);await page.context().close();

  // Nutzerauftrag 12.11.2026: Bausteinnummer vor dem Titel, nur bei Prüfpunkten mit Bausteinbezug und Nummer.
  page=await open('block-numbers',width);
  assert.deepEqual(await page.locator('.w-validation-panel__group--red .w-validation-panel__item-title').allInnerTexts(),['2.1 · Reguläre Frachtkosten falsch eingeordnet','4 · Reguläre Frachtkosten falsch eingeordnet','Kunden-Ansprechpartner fehlt']);
  assert.deepEqual(await page.locator('.w-validation-panel__group--yellow .w-validation-panel__item-title').allInnerTexts(),['Pflichtbaustein nicht abgeschlossen: Deckblatt']);
  g=await geometry(page);assert.equal(g.overflow,false,'overflow block numbers '+suffix);assert.deepEqual(g.clipped,[]);assert.deepEqual(g.wrappedButtons,[]);assert.deepEqual(g.smallTargets,[]);
  await shot(page,'pruefung-bausteinnummer-'+suffix);await page.context().close();

  // Ohne Bearbeitungsrecht keine Aktionen.
  page=await open('many',width,'view');assert.equal(await page.locator('.w-validation-panel__action').count(),0);await page.context().close();

  // Leistungsgruppenmodus (Nutzerauftrag 10.11.2026): Schreibweg der Bausteinauswahl, Zielgruppe direkt bzw. zur Auswahl.
  page=await open('groups',width);
  const forms=page.locator('.w-validation-panel__action form');assert.equal(await forms.count(),3);
  for(let i=0;i<3;i++){assert.equal(await forms.nth(i).getAttribute('action'),'/system/offers/service-groups');assert.equal(await forms.nth(i).locator('input[name=action]').inputValue(),'load_block');assert.equal(await forms.nth(i).locator('input[name=revision]').inputValue(),'b'.repeat(64));}
  assert.equal(await forms.nth(0).locator('input[type=hidden][name=group_id]').inputValue(),'101');assert.equal(await forms.nth(0).locator('select').count(),0);
  assert.deepEqual(await forms.nth(1).locator('select[name=group_id] option').evaluateAll(o=>o.map(x=>x.value)),['','101','102']);
  assert.equal(await forms.nth(2).locator('[name=group_id]').count(),0);
  g=await geometry(page);assert.equal(g.overflow,false,'overflow groups '+suffix);assert.deepEqual(g.clipped,[]);assert.deepEqual(g.wrappedButtons,[]);assert.deepEqual(g.smallTargets,[]);
  // Pflichtauswahl: ohne Gruppe kein Absenden (Browservalidierung), Fehlermarkierung bleibt am Feld.
  const groupSelect=forms.nth(1).locator('select[name=group_id]');
  let posted=0;page.on('request',r=>{if(r.method()==='POST')posted++;});
  await forms.nth(1).locator('button[type=submit]').click();await page.waitForTimeout(100);
  assert.equal(posted,0,'Absenden ohne Leistungsgruppe');
  assert.equal(await groupSelect.getAttribute('aria-invalid'),'true');
  assert.equal(await groupSelect.evaluate(s=>document.activeElement===s),true);
  const err=page.locator('#'+(await groupSelect.getAttribute('aria-describedby')));
  assert.equal((await err.innerText()).trim(),'Bitte eine Leistungsgruppe auswählen.');
  await page.waitForTimeout(500);
  assert.equal(await groupSelect.evaluate(s=>getComputedStyle(s).borderTopColor),await page.evaluate(()=>{const p=document.createElement('select');p.className='uk-select';p.setAttribute('aria-invalid','true');document.body.append(p);const c=getComputedStyle(p).borderTopColor;p.remove();return c;}));
  await shot(page,'pruefung-leistungsgruppen-fehler-'+suffix);
  await groupSelect.selectOption('102');
  assert.equal(await groupSelect.getAttribute('aria-invalid'),null);assert.equal(await err.isHidden(),true);
  await shot(page,'pruefung-leistungsgruppen-'+suffix);await page.context().close();
 }
 assert.deepEqual(errors,[]);
 console.log('offer validation panel browser test passed');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exit(1);});
