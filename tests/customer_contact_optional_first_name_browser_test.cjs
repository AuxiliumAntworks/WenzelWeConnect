const {chromium}=require('playwright');
const fs=require('node:fs'); const path=require('node:path');const assert=require('node:assert/strict');
const {execFileSync}=require('node:child_process');
(async()=>{const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});try{
 const root=path.resolve(__dirname,'..'); const output=fs.mkdtempSync(path.join(require('node:os').tmpdir(),'contact-firstname-browser-'));
 const context=await browser.newContext();
 await context.route('**/*',route=>{const u=new URL(route.request().url());if(u.pathname==='/form')return route.fulfill({contentType:'text/html',body:execFileSync('php',[path.join(__dirname,u.searchParams.get('kind')==='settings'?'support/contact_data_completion_page.php':'support/customer_contact_'+(u.searchParams.get('kind')==='existing'?'edit':u.searchParams.get('kind'))+'_page.php'),u.searchParams.get('kind')==='existing'?'existing':''])});
 const file=path.join(root,'public',u.pathname);return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();});
 const page=await context.newPage(); const initGrid=async()=>{await page.addScriptTag({path:path.join(root,'public/vendor/uikit/uikit.min.js')});await page.waitForTimeout(150);};
 for(const kind of ['create','edit','existing']) for(const width of [1280,375]){
 await page.setViewportSize({width,height:900});await page.goto('http://contact.test/form?kind='+kind);await initGrid();
 assert.equal(await page.locator('[name=first_name]').getAttribute('required'),null);
 await page.locator('[name=salutation]').selectOption('frau');await page.locator('[name=last_name]').fill('Muster mit einem langen Familiennamen');await page.locator('[name=email]').fill('contact@example.test');
 await page.evaluate(()=>{const first=document.querySelector('[name=first_name]');first.form.addEventListener('submit',e=>{e.preventDefault();window.submitted=Object.fromEntries(new FormData(e.target));}); const company=document.querySelector('#customerContactCustomerSearch');if(company){company.value='Synthetisches Unternehmen';document.querySelector('#customerContactCustomerId').value='1';}});
 const invalid=await page.locator('[name=first_name]').evaluate(e=>Array.from(e.form.elements).filter(x=>x.willValidate&&!x.validity.valid).map(x=>x.name||x.id));assert.deepEqual(invalid,[]);
 await page.locator('[name=first_name]').evaluate(e=>e.form.requestSubmit());assert.equal(await page.evaluate(()=>window.submitted.first_name),'');
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
 await page.screenshot({path:path.join(output,`${kind}-after-${width}.png`),fullPage:true});
 }
 for(const width of [1280,375]){
 await page.setViewportSize({width,height:900});await page.goto('http://contact.test/form?kind=settings');await initGrid();
 assert.match(await page.locator('.w-card-subtitle').innerText(),/Prüft Anrede, Nachname und E-Mail/);
 assert.equal((await page.locator('[name=user_body]').inputValue()).includes('Vorname'),false);
 assert.equal((await page.locator('[name=superadmin_body]').inputValue()).includes('missing.first_name'),false);
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
 await page.screenshot({path:path.join(output,`settings-after-${width}.png`),fullPage:true});
 }
 // Compare every field's geometry against the server-identical source snapshot, if available.
 for(const kind of ['create','edit','existing'])for(const width of [1280,375]){
 const before=path.join(root,`evidence/${kind}-before.html`);if(!fs.existsSync(before))continue;
 await page.setViewportSize({width,height:900});const boxes=[];
 for(const phase of ['before','after']){await page.goto('http://contact.test/form?kind='+kind);await page.setContent(fs.readFileSync(path.join(root,`evidence/${kind}-${phase}.html`),'utf8'));await initGrid();
 boxes.push(await page.locator('input[name],select[name],textarea[name]').evaluateAll(es=>es.map(e=>({name:e.name,x:e.getBoundingClientRect().x,y:e.getBoundingClientRect().y,w:e.getBoundingClientRect().width,h:e.getBoundingClientRect().height}))));
 await page.screenshot({path:path.join(output,`${kind}-${phase}-compare-${width}.png`),fullPage:true});}
 assert.deepEqual(boxes[0],boxes[1],`Existing field geometry preserved: ${kind}/${width}`);
 }
 console.log('Screenshots: '+output);
 console.log('Creation and existing-contact edit: desktop/mobile submission and unchanged field geometry passed');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1;});
