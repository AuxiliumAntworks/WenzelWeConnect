'use strict';
// Synthetic real-HTTP alias comparison. Common page frame remains the test fixture;
// unchanged local styles/assets are added only to compare the contact content.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const net = require('node:net');
const crypto = require('node:crypto');
const {execFileSync, spawn} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.resolve(__dirname, '..');
const publicRoot = process.env.WECONNECT_TEST_PUBLIC_ROOT || path.join(root, 'public');
const output = process.env.WECONNECT_TEST_SCREENSHOTS || fs.mkdtempSync('/private/tmp/weconnect-contact-images-');
const temp = fs.mkdtempSync('/private/tmp/weconnect-offer-contacts-');
const env = {...process.env, APP_ENV:'local', TENANT_OFFER_READS:'1',
    WECONNECT_OFFER_CONTACTS_TEST_DB:'weconnect_offer_contacts_test_'+crypto.randomBytes(6).toString('hex'),
    WECONNECT_OFFER_CONTACTS_TEST_SESSIONS:temp};
const fixture = path.join(__dirname, 'support/tenant_offer_contacts_fixture.php');
const db = (action, sql) => JSON.parse(execFileSync('php',[fixture,action],{env,input:JSON.stringify({sql}),encoding:'utf8'}) || 'null');
(async () => {
    let browser, server, created = false;
    try {
        const ids=db('create');created=true;
        db('sql', "UPDATE wenzel_contacts SET first_name='Alexandra mit langem Vornamen',last_name='Musterkontakt mit ausführlichem Familiennamen' WHERE id="+ids.globalmind);
        const before=db('snapshot');
        const listener=net.createServer();await new Promise(resolve=>listener.listen(0,'127.0.0.1',resolve));
        const port=listener.address().port;await new Promise(resolve=>listener.close(resolve));
        const base='http://127.0.0.1:'+port;
        server=spawn('php',['-S','127.0.0.1:'+port,'-t',path.join(root,'public'),path.join(__dirname,'support/tenant_offer_contacts_router.php')],{cwd:root,env,stdio:'ignore'});
        for(let attempt=0;attempt<100;attempt++) {
            try {await fetch(base+'/fixture/session');break;} catch {await new Promise(resolve=>setTimeout(resolve,50));}
        }
        browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});
        for(const width of [1400,390]) {
            const context=await browser.newContext({viewport:{width,height:1000},deviceScaleFactor:1});
            await context.request.get(base+'/fixture/session?actor=1');
            await context.route('**/*', async route=> {
                const url=new URL(route.request().url());
                if(url.origin!==base) return route.abort();
                if(url.pathname.startsWith('/assets/')||url.pathname.startsWith('/vendor/')) {
                    const file=path.resolve(publicRoot,'.'+url.pathname);
                    return file.startsWith(path.resolve(publicRoot)+path.sep)&&fs.existsSync(file)&&fs.statSync(file).isFile()
                        ? route.fulfill({path:file}) : route.abort();
                }
                return route.continue();
            });
            const page=await context.newPage();
            const states=[['list','?tenant=2'],['new','?tenant=2&new=contact'],['edit','?tenant=2&edit=contact&id='+ids.globalmind],['signature','?tenant=2&edit=contact&id='+ids.globalmind]];
            for(const [state,query] of states) {
                const buffers=[];
                for(const [name,url] of [['reference','/system/settings/contacts'],['alias','/system/offers/contacts']]) {
                    const response=await page.goto(base+url+query);assert.equal(response.status(),200);
                    await page.addStyleTag({url:base+'/vendor/uikit/uikit.min.css'});
                    await page.addStyleTag({url:base+'/assets/admin/admin-pro.css'});
                    await page.addStyleTag({url:base+'/assets/design-system/wc-design-system.css'});
                    await page.evaluate(()=>{
                        const meta=document.createElement('meta');meta.name='viewport';meta.content='width=device-width,initial-scale=1';document.head.append(meta);
                        document.body.classList.add('wc-design-system');
                        Object.assign(document.querySelector('main').style,{maxWidth:'1200px',margin:'auto',padding:'20px'});
                    });
                    await page.addScriptTag({url:base+'/vendor/uikit/uikit.min.js'});
                    await page.addScriptTag({url:base+'/vendor/uikit/uikit-icons.min.js'});
                    await page.locator('#contact-editor > summary .wc-accordion__icon svg').waitFor();
                    if(state==='signature') await page.locator('#contact-pdf-settings').evaluate(e=>e.open=true);
                    assert.equal(await page.locator('.wc-contact-editor-form').getAttribute('action'),'/system/settings/contacts?tenant=2');
                    assert.equal(await page.locator('body').innerText().then(t=>t.includes('wenzel@example.test')),false);
                    // Compare after styles, icons and expanded details have settled.
                    await page.evaluate(async()=>{await document.fonts.ready;await new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)));});
                    const shot={fullPage:true,animations:'disabled',caret:'hide'};
                    let previous=await page.screenshot(shot),stable;
                    for(let attempt=0;attempt<5;attempt++) {
                        const next=await page.screenshot(shot);
                        if(previous.equals(next)){stable=next;break;}
                        previous=next;
                    }
                    assert.ok(stable,`Unstable render ${width} ${state} ${name}`);
                    fs.writeFileSync(path.join(output,`${width}-${state}-${name}.png`),stable);
                    buffers.push(stable);
                }
                assert.ok(buffers[0].equals(buffers[1]),`Rendered difference ${width} ${state}`);
                console.log(`PASS: ${width}px ${state}: existing contact content pixel-identical across canonical and offer route.`);
            }
            await context.close();
        }
        assert.deepEqual(db('snapshot'),before,'Browser comparison changed contact data');
    } finally {
        if(browser)await browser.close();
        if(server)server.kill('SIGTERM');
        if(created)db('drop');
        fs.rmSync(temp,{recursive:true,force:true});
    }
})().catch(error=>{console.error(error);process.exitCode=1;});
