'use strict';
const assert = require('node:assert/strict');
const {spawn, execFileSync} = require('node:child_process');
const net = require('node:net');
const path = require('node:path');
const {chromium} = require('playwright');
(async () => {
    const reservation = net.createServer();
    await new Promise(resolve => reservation.listen(0, '127.0.0.1', resolve));
    const port = reservation.address().port;
    await new Promise(resolve => reservation.close(resolve));
    const origin = `http://127.0.0.1:${port}`;
    const server = spawn('php', ['-d','upload_max_filesize=6M','-d','post_max_size=16M','-S',`127.0.0.1:${port}`,path.join(__dirname,'support/improvement_reply_page.php')], {stdio:['ignore','ignore','pipe']});
    let logs = ''; server.stderr.on('data', data => { logs += data; });
    let browser;
    try {
        for (let i=0;i<60;i++) { try { if ((await fetch(origin)).ok) break; } catch {} await new Promise(resolve => setTimeout(resolve,50)); }
        browser = await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
        const page = await browser.newPage({viewport:{width:1200,height:850}});
        const errors = []; page.on('pageerror', error => errors.push(String(error)));
        await page.route('**/*', route => route.request().url().startsWith(origin) ? route.continue() : route.abort());
        const png = execFileSync('php',['-r','$image=imagecreatetruecolor(16,16); imagepng($image);']);
        const paste = async () => page.locator('#replyMessage').evaluate((element, base64) => {
            const data = new DataTransfer();
            data.items.add(new File([Uint8Array.from(atob(base64),c=>c.charCodeAt(0))],'zwischenablage.png',{type:'image/png'}));
            const event = new ClipboardEvent('paste',{clipboardData:data,bubbles:true,cancelable:true});
            element.dispatchEvent(event); return event.defaultPrevented;
        },png.toString('base64'));
        await page.goto(origin);
        assert.equal(await paste(),true,'Image paste handled');
        assert.equal(await page.locator('[data-image-previews] img').count(),1);
        await page.getByLabel('Bilder hinzufügen',{exact:true}).setInputFiles({name:'auswahl.png',mimeType:'image/png',buffer:png});
        assert.equal(await page.locator('[data-image-previews] img').count(),2,'File picker appends to clipboard image');
        await page.getByRole('button',{name:'zwischenablage.png entfernen',exact:true}).click();
        assert.equal(await page.locator('#replyImages').evaluate(el=>el.files.length),1,'Removing image updates multipart file list');
        await paste();
        assert.equal(await page.locator('#replyMessage').evaluate(element=>{const data=new DataTransfer();data.setData('text/plain','Normaler Text');const event=new ClipboardEvent('paste',{clipboardData:data,bubbles:true,cancelable:true});element.dispatchEvent(event);return event.defaultPrevented;}),false,'Ordinary text paste stays native');
        for (let i=0;i<4;i++) await paste();
        assert.equal(await page.locator('#replyImages').evaluate(el=>el.files.length),5,'Excess image rejected without losing earlier images');
        assert.match(await page.locator('[data-image-error]').innerText(),/fünf/);
        for (const width of [1200,390]) {
            await page.setViewportSize({width,height:850});
            assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'No horizontal overflow');
        }
        await Promise.all([page.waitForNavigation(),page.getByRole('button',{name:'Antwort senden',exact:true}).click()]);
        const saved = JSON.parse(await page.locator('body').innerText());
        assert.equal(saved.result.sent,true); assert.equal(saved.attachments.length,5);
        assert.deepEqual(saved.served,saved.attachments.map(image=>image.sha256),'History images exactly match mailed content');
        assert.equal(saved.rows[0].status,'sent');
        // Real multipart requests also exercise validation independently of JavaScript.
        const send = async (suffix, file) => (await page.request.post(origin+suffix,{multipart:{reply_subject:'Antwort',reply_message:'Grüße', 'reply_images[]':file}})).json();
        const file = {name:'screenshot.png',mimeType:'image/png',buffer:png};
        const failed = await send('/?fail=1',file);
        assert.equal(failed.result.sent,false); assert.equal(failed.rows[0].status,'failed');
        assert.equal(failed.served.length,1,'Failed delivery retains image history');
        const legacy = await send('/?legacy=1',file);
        assert.equal(legacy.calls,0); assert.equal(legacy.rows.length,0); assert.match(legacy.result.error,/322/);
        const invalid = await send('/',{name:'image.png',mimeType:'image/png',buffer:Buffer.from('<svg onload="alert(1)"></svg>')});
        assert.equal(invalid.calls,0); assert.equal(invalid.rows.length,0); assert.match(invalid.result.error,/PNG/);
        assert.deepEqual(errors,[]);
        console.log('Reply images: clipboard, picker, removal, limits, responsive UI, real multipart mail/history and failure tests passed');
    } catch (error) { console.error(logs); throw error; }
    finally { if (browser) await browser.close(); server.kill(); }
})().catch(error => { console.error(error); process.exitCode=1; });
