'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const {execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});
 try{
  const page=await browser.newPage({viewport:{width:1440,height:1100}});
  let state='normal',pinWrites=0;
  const sample=(id,title,type,due,overdue=false)=>({id,title,type,label:{lead:'Lead',offer:'Angebot',tender:'Ausschreibung',tender_request:'Preisabfrage',tender_approval:'Ausschreibungsfreigabe'}[type],meta:'MUS · Muster Logistik GmbH · Graz',due_at:due,overdue,url:'/system/'+type+'/show?id='+id});
  const items=[sample(1,'Transportangebot nachfassen','lead','2026-09-21 10:00:00',true),sample(2,'Jahresausschreibung 2027 · Region Süd','tender','2026-09-21 16:00:00',true),sample(3,'Rückruf: Zustellung und Zeitfenster abstimmen','lead','2026-09-22 09:30:00'),sample(4,'Ausschreibung Lagerlogistik – Unterlagen einreichen','tender','2026-09-22 14:00:00'),sample(5,'A-2026-1042 · Transport Graz–Hamburg','offer',null),sample(6,'Neue interne Preisabfrage <b>Test</b>','tender_request','2026-12-04 10:00:00'),{...sample(7,'Erhaltene Antwort prüfen','tender_request','2026-12-05 11:00:00'),attention:'review'},sample(8,'Ausschreibung <b>freigeben</b>','tender_approval','2026-12-15 12:00:00'),sample(9,'Freigabe ohne Frist','tender_approval',null),sample(10,'Überfällige Freigabe','tender_approval','2026-09-20 12:00:00',true)];
  await page.route('**/*',route=>{
   const url=new URL(route.request().url());
   if(url.pathname.startsWith('/system/workspace/')){
    let data={ok:true,items:[],revision:'r'};
    if(url.pathname.endsWith('/pins')&&route.request().method()==='POST')pinWrites++;
    if(url.pathname.endsWith('/today')){
     if(state==='error')return route.fulfill({status:503,contentType:'application/json',body:JSON.stringify({ok:false,error:'Tagesübersicht derzeit nicht verfügbar.'})});
     data={ok:true,items:state==='empty'||state==='partial'?[]:state==='many'?Array.from({length:12},(_,i)=>sample(i+10,'Lange Rückfrage zur internationalen Transportabwicklung mit zusätzlichen Ladebedingungen und mehreren beteiligten Ansprechpartnern','lead','2026-09-22 14:00:00')):items,date:'22.09.2026',unavailable:state==='partial'?['Angebot']:[],more:false};
    }
    return route.fulfill({contentType:'application/json',body:JSON.stringify(data)});
   }
   if(url.pathname==='/system/test-workspace')return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',[path.join(__dirname,'support/workspace_page.php')])});
   const file=path.join(__dirname,'../public',url.pathname);return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  await page.goto('http://workspace.test/system/test-workspace');
  await page.waitForSelector('.wc-agenda__row');
  // The standalone fixture omits the live layout's fixed-navbar spacing.
  await page.addStyleTag({content:'.w-top { position: static !important; }'});
  await page.evaluate(()=>document.querySelector('table').remove());
  assert.deepEqual(await page.locator('.wc-agenda__group-title .wc-badge').allTextContents(),['Überfällig','Heute','Freigaben','Preisabfragen · Antwort ausstehend','Preisabfragen · Ergebnisübernahme ausstehend','Ausschreibungen · Freigabe ausstehend']);
  assert.equal(await page.locator('.wc-agenda__row').count(),10);
  assert.equal(await page.locator('.wc-agenda__row .wc-pin-action [uk-icon*="plus"]').count(),5);
  const requestRow=page.locator('.wc-agenda__row').filter({hasText:'Neue interne Preisabfrage'});assert.match(await requestRow.innerText(),/04.12.2026/);assert.equal(await requestRow.locator('b').count(),0);assert.equal(await requestRow.locator('.wc-pin-action').count(),0);assert.notEqual(await requestRow.getAttribute('draggable'),'true');
  const approvalRow=page.locator('.wc-agenda__row').filter({hasText:'Ausschreibung <b>freigeben</b>'});assert.match(await approvalRow.innerText(),/15.12.2026/);assert.equal(await approvalRow.locator('b').count(),0);assert.equal(await approvalRow.locator('.wc-pin-action').count(),0);assert.notEqual(await approvalRow.getAttribute('draggable'),'true');
  assert.equal(await approvalRow.getByRole('link').getAttribute('href'),items[7].url);
  assert.equal(await page.locator('.wc-agenda__row .wc-button').count(),0,'No separate open/check buttons');
  assert.equal(await page.locator('.wc-agenda__row a').count(),items.length,'One native link per entry');
  // Capture native link activations without leaving the fixture.
  await page.evaluate(()=>{window.agendaLinks=[];document.addEventListener('click',event=>{const link=event.target.closest('.wc-agenda__title');if(link){event.preventDefault();window.agendaLinks.push(link.getAttribute('href'));}});});
  for(const width of [1920,1440,1000,768,640,390,320]){
   await page.setViewportSize({width,height:1100});
   await page.waitForTimeout(80);
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'No page overflow at '+width);
   const bounds=await page.locator('.wc-agenda').boundingBox();
   for(const box of await page.locator('.wc-agenda__row .wc-pin-action').evaluateAll(nodes=>nodes.map(node=>{const r=node.getBoundingClientRect();const row=node.closest('.wc-agenda__row');const title=row.querySelector('.wc-agenda__title').getBoundingClientRect();const edge=row.getBoundingClientRect().right-parseFloat(getComputedStyle(row).paddingRight);return {x:r.x,right:r.right,height:r.height,y:r.y,titleY:title.y,edge};}))){
    assert.ok(box.height>=44,'44px actions at '+width);assert.ok(box.x>=bounds.x&&box.right<=bounds.x+bounds.width,'Actions inside section');
    assert.ok(Math.abs(box.y-box.titleY)<1,'Plus aligned with title at '+width);
    assert.ok(Math.abs(box.right-box.edge)<1,'Plus at right edge at '+width);
   }
   const row=page.locator('.wc-agenda__row').first();const box=await row.boundingBox();
   await page.mouse.click(box.x+2,box.y+box.height-3);
   assert.equal(await page.evaluate(()=>window.agendaLinks.at(-1)),items[0].url,'Entry background opens target');
   await page.locator('.wc-agenda').screenshot({path:'/tmp/weconnect-today-'+width+'.png'});
  }
  const firstLink=page.locator('.wc-agenda__title').first();await firstLink.focus();await page.keyboard.press('Enter');
  assert.equal(await page.evaluate(()=>window.agendaLinks.at(-1)),items[0].url,'Keyboard opens target');
  await page.keyboard.press('Tab');assert.equal(await page.locator('.wc-agenda__row .wc-pin-action').first().evaluate(node=>node===document.activeElement),true,'Plus follows link in tab order');
  const linksBeforePin=await page.evaluate(()=>window.agendaLinks.length);
  await Promise.all([page.waitForResponse(response=>response.url().includes('/workspace/pins')&&response.request().method()==='POST'),page.keyboard.press('Enter')]);
  assert.equal(pinWrites,1);assert.equal(await page.evaluate(()=>window.agendaLinks.length),linksBeforePin,'Pin does not activate entry link');
  await page.keyboard.press('Escape');
  state='many';await page.locator('[data-today-reload]').click();await page.waitForFunction(()=>document.querySelectorAll('.wc-agenda__row').length===5);
  await page.getByRole('button',{name:'Weitere 7 anzeigen'}).click();assert.equal(await page.locator('.wc-agenda__row').count(),12);
  assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Long content wraps');
  assert.ok(await page.locator('.wc-agenda__title').first().evaluate(node=>node.getBoundingClientRect().height>parseFloat(getComputedStyle(node).lineHeight)*2),'Long title spans multiple lines');
  await page.locator('.wc-agenda').screenshot({path:'/tmp/weconnect-today-long.png'});
  state='empty';await page.locator('[data-today-reload]').click();await page.waitForSelector('.wc-agenda .wc-empty');
  assert.equal(await page.locator('.wc-agenda__group').count(),0);assert.ok((await page.locator('.wc-empty').textContent()).includes('Heute nichts fällig'));
  await page.locator('.wc-agenda').screenshot({path:'/tmp/weconnect-today-empty.png'});
  state='partial';await page.locator('[data-today-reload]').click();await page.waitForSelector('.wc-agenda .wc-alert');assert.equal(await page.locator('.wc-agenda .wc-empty').count(),0);
  state='error';await page.locator('[data-today-reload]').click();await page.waitForFunction(()=>document.querySelector('[data-today-status]').textContent.includes('derzeit nicht verfügbar'));
  assert.equal(await page.locator('[data-today-items]').textContent(),'');assert.equal(await page.locator('[data-today-reload]').isEnabled(),true);
  console.log('workspace today design tests passed');
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
