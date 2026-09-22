'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});try{
 const page=await browser.newPage({viewport:{width:1400,height:1000}});let saved;const errors=[];
 page.on('pageerror',e=>errors.push(e.message));
 const fixture=path.join(__dirname,'support/contact_responsibility_matrix_page.php');
 await page.route('**/*',route=>{
  const url=new URL(route.request().url());
  if(url.pathname.startsWith('/vendor/uikit/') && url.pathname.endsWith('.js')) return route.abort(); // Icons must work without UIkit initialization.
  if(route.request().method()==='POST'){saved=JSON.parse(execFileSync('php',[fixture,'save'],{input:route.request().postData()}));return route.fulfill({contentType:'text/html',body:'Gespeichert'});}
  if(url.pathname==='/matrix'||url.pathname==='/system/settings/contacts')return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',[fixture,url.search.slice(1)])});
  const file=path.join(__dirname,'../public',url.pathname);return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
 });
 await page.goto('http://matrix.test/matrix');
 assert.deepEqual(await page.locator('thead th').allTextContents(),['Bereich','Abteilung','Bereichsleitung','Disponenten','Aktion']);
 assert.equal(await page.locator('[data-department-row]').count(),3,'One row per department');
 for(const row of await page.locator('[data-department-row]').all()) {
  const action=row.locator('td').last();
  assert.equal(await action.getAttribute('data-label'),'Aktion','Action is last column');
  assert.equal(await action.locator('a svg.wc-hierarchy-edit-icon').count(),1,'Edit contains server-rendered pencil icon');
  assert.equal((await action.locator('a').innerText()).trim(),'','Only the pencil is visible');
  assert.equal(await action.locator('a').getAttribute('title'),'Bearbeiten','Tooltip retained');
  assert.equal(await row.locator('td[data-label="Abteilung"] a').count(),0,'Department cell has no edit button');
 }

 assert.equal(await page.locator('[name="area_dispatchers[]"]').count(),0,'No repeated dispatcher selection');
 assert.equal(await page.locator('[name="department_area_leads[10][]"]').count(),0,'No repeated leadership checkbox list');
 await page.locator('[data-department-search]').fill('Seefracht');assert.equal(await page.locator('[data-department-row]:visible').count(),1);
 await page.locator('[data-department-search]').fill('not a department');assert.equal(await page.locator('[data-department-empty]').isVisible(),true);
 await page.locator('[data-department-search]').fill('');
 await page.getByRole('link',{name:'Intermodal bearbeiten',exact:true}).click();
 const form=page.locator('.wc-department-assignment');
 assert.equal(await form.locator('[name="department_id"]').inputValue(),'11');
 assert.equal(await form.locator('[name="area_id"]').inputValue(),'2');
 assert.equal(await form.locator('[name="lead_contact_ids[]"]').inputValue(),'30');
 for(const width of [1400,390]){
  await page.setViewportSize({width,height:1000});assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'No overflow '+width);
  if(width===1400){const fields=await Promise.all([form.locator('[name="area_id"]'),form.locator('#assignedDepartment'),form.locator('[name="lead_contact_ids[]"]')].map(e=>e.boundingBox()));assert.ok(fields.every(b=>Math.abs(b.y-fields[0].y)<2),'Hierarchy fields aligned');}
  else {const cells=await page.locator('[data-department-row]').first().locator('td').all();const boxes=await Promise.all(cells.map(c=>c.boundingBox()));assert.ok(boxes.every((b,i)=>!i||b.y>boxes[i-1].y),'Hierarchy preserved on mobile');}
 }
 await page.locator('.wc-hierarchy-actions svg.wc-hierarchy-edit-icon').first().waitFor({state:'visible',timeout:5000});
 await page.setViewportSize({width:1400,height:1000});await page.screenshot({path:'/private/tmp/contact-department-hierarchy.png',fullPage:true});
 const person=page.getByRole('link',{name:'Müller, Jörg',exact:true}).first();assert.equal(await person.getAttribute('target'),'_blank');
 await form.locator('[name="area_id"]').selectOption('1');
 await form.locator('[name="lead_contact_ids[]"]').selectOption('4');
 await Promise.all([page.waitForNavigation(),form.getByRole('button',{name:'Zuordnung speichern'}).click()]);
 assert.deepEqual(saved.intermodal_area,[1],'Department move affects dispatcher area');assert.deepEqual(saved.leads,[4],'Same leader can lead two departments');
 await page.goto('http://matrix.test/system/settings/contacts?edit=department_assignment&id=11#department-assignment-editor');
 await form.getByRole('button',{name:'Weitere Bereichsleitung'}).click();
 assert.equal(await form.locator('[name="lead_contact_ids[]"]').count(),2);
 await form.locator('[name="lead_contact_ids[]"]').nth(1).selectOption('4');
 await Promise.all([page.waitForNavigation(),form.getByRole('button',{name:'Zuordnung speichern'}).click()]);
 assert.deepEqual(saved.saved_leads,[4,30],'Existing multi-person leadership is preserved');
 await page.goto('http://matrix.test/system/settings/contacts?edit=department_assignment&id=11#department-assignment-editor');
 await form.locator('[name="lead_contact_ids[]"]').selectOption('');
 await Promise.all([page.waitForNavigation(),form.getByRole('button',{name:'Zuordnung speichern'}).click()]);
 assert.deepEqual(saved.saved_leads,[],'Explicit no leadership saves');assert.deepEqual(saved.leads,[4],'Other department unchanged');
 assert.deepEqual(errors,[]);
 console.log('Compact department hierarchy, search, ordered fields, one-department saving, shared/optional leadership and mobile layout passed');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1;});
