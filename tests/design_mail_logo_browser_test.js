'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs'), os = require('node:os'), path = require('node:path');
const {spawn} = require('node:child_process');
const {chromium} = require('playwright');
(async () => {
    const root = path.resolve(__dirname, '..'), dir = fs.mkdtempSync(path.join(os.tmpdir(), 'mail-logo-'));
    const net = require('node:net'), port = await new Promise(resolve => { const s=net.createServer();s.listen(0,'127.0.0.1',()=>{const p=s.address().port;s.close(()=>resolve(p));}); });
    const base = 'http://127.0.0.1:'+port;
    const server = spawn('php', ['-S','127.0.0.1:'+port,'-t',path.join(root,'public'),path.join(__dirname,'support/design_mail_logo_page.php')], {cwd:root,env:{...process.env,MAIL_LOGO_TEST_DIR:dir},stdio:'ignore'});
    const uploads = new Set(); let browser;
    try {
        for(let i=0;i<50;i++){try{await fetch(base);break;}catch{await new Promise(r=>setTimeout(r,100));}}
        browser = await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});
        const page = await browser.newPage(); const errors=[];page.on('pageerror',e=>errors.push(e.message));
        let response=await page.request.get(base+'/asset/mail-logo');
        assert.equal(response.status(),200);assert.equal(response.headers()['content-type'],'image/png');
        assert.deepEqual(await response.body(),fs.readFileSync(path.join(root,'public/assets/branding/wenzel-logo-mail-v2.png')));
        const image=fs.readFileSync(path.join(root,'public/assets/branding/wenzel-logo-mail-v2.png'));
        const upload=async(name,mimeType,buffer)=>{
            const r=await page.request.post(base+'/upload',{multipart:{main_logo_mail:{name,mimeType,buffer}}});
            const data=await r.json();for(const asset of data.assets)if(asset.asset_key==='main_logo_mail')uploads.add(asset.file_path);return data;
        };
        const saved=await upload('mail.png','image/png',image);
        assert.deepEqual(saved.errors,[]);
        assert.equal(saved.assets.find(a=>a.asset_key==='main_logo').file_path,'storage/branding/logos/wenzel-logo.svg');
        const stored=saved.assets.find(a=>a.asset_key==='main_logo_mail');assert.equal(stored.mime_type,'image/png');
        assert.equal((await upload('fake.png','image/png',Buffer.from('<svg onload="alert(1)"></svg>'))).errors.length,1);
        assert.equal((await upload('logo.svg','image/svg+xml',Buffer.from('<svg/>'))).errors.length,1);
        assert.equal((await upload('huge.png','image/png',Buffer.alloc(5*1024*1024+1))).errors.length,1);
        response=await page.request.get(base+'/asset/mail-logo');assert.equal(response.status(),200);assert.deepEqual(await response.body(),image);
        await page.goto(base+'/#medien');
        assert.equal(await page.locator('#medien').evaluate(e=>e.open),true);
        assert.equal(await page.locator('input[type=file]').count(),6);
        const picker=page.locator('[name=main_logo_mail]');assert.equal(await picker.getAttribute('accept'),'.png,.jpg,.jpeg');
        await assert.doesNotReject(()=>page.getByText('Aktuell: '+stored.file_path,{exact:true}).waitFor());
        assert.equal(await page.locator('[data-mail-logo-sample] img').count(),2);
        await picker.setInputFiles({name:'new.png',mimeType:'image/png',buffer:image});
        await page.waitForFunction(()=>[...document.querySelectorAll('[data-mail-logo-sample] img')].every(i=>i.src.startsWith('blob:')&&i.complete&&i.naturalWidth>0));
        for(const width of [1440,390]) {
            await page.setViewportSize({width,height:1100});
            assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'No horizontal overflow at '+width);
            assert.equal(await page.locator('#medien .wc-design-upload').evaluateAll(cards=>cards.every(card=>[...card.children].every(child=>child.getBoundingClientRect().right<=card.getBoundingClientRect().right+1))),true,'Upload controls stay inside each grid column at '+width);
            const colors=await page.locator('#branding-preview-main_logo_mail > div').evaluateAll(es=>es.map(e=>getComputedStyle(e).backgroundColor));
            assert.deepEqual(colors,['rgb(255, 255, 255)','rgb(17, 20, 41)']);
            if(process.env.MAIL_LOGO_SCREENSHOT_DIR)await page.screenshot({path:path.join(process.env.MAIL_LOGO_SCREENSHOT_DIR,'mail-logo-'+width+'.png'),fullPage:true});
        }
        assert.deepEqual(errors,[]);
        console.log('Mail logo upload, validation, persistence, public retrieval, fallback and responsive previews passed');
    } finally {
        if(browser)await browser.close();server.kill();
        for(const relative of uploads)if(/^storage\/branding\/logos\/main_logo_mail-[\w-]+\.png$/.test(relative))fs.rmSync(path.join(root,relative),{force:true});
        fs.rmSync(dir,{recursive:true,force:true});
    }
})().catch(e=>{console.error(e);process.exitCode=1;});
