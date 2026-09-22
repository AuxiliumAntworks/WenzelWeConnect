const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const net = require('node:net');
const {spawn,execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
(async () => {
    const reservation=net.createServer();
    await new Promise(resolve=>reservation.listen(0,'127.0.0.1',resolve));
    const port=reservation.address().port;
    await new Promise(resolve=>reservation.close(resolve));
    const server=spawn('php',['-S','127.0.0.1:'+port,'-t',path.join(__dirname,'../public'),path.join(__dirname,'support/offer_type_export_http.php')]);
    let browser;
    const dir=fs.mkdtempSync(path.join(os.tmpdir(),'offer-export-browser-'));
    try {
        await new Promise((resolve,reject)=>{
            const timeout=setTimeout(()=>reject(new Error('PHP server startup timeout')),10000);
            server.once('error',error=>{clearTimeout(timeout);reject(error);});
            server.once('exit',code=>{clearTimeout(timeout);reject(new Error('PHP exited '+code));});
            server.stderr.on('data',data=>{if(data.toString().includes('Development Server')){clearTimeout(timeout);resolve();}});
        });
        browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});
        const page=await browser.newPage({acceptDownloads:true,viewport:{width:1440,height:1000}});
        const base='http://127.0.0.1:'+port;
        const query='period=quarters&from=2026-01-01&quarters%5B0%5D=1&quarters%5B1%5D=3&created_by%5B0%5D=1&created_by%5B1%5D=2';
        await page.goto(base+'/system/offers/statistik?'+query);
        const downloadFile=async (locator,name)=>{
            const [download]=await Promise.all([page.waitForEvent('download'),locator.click()]);
            assert(download.suggestedFilename().endsWith('.xlsx'));
            assert.equal(await download.failure(),null);
            const file=path.join(dir,name);await download.saveAs(file);
            assert.equal(fs.readFileSync(file).subarray(0,4).toString('hex'),'504b0304');
            return execFileSync('unzip',['-p',file,'xl/worksheets/sheet1.xml'],{encoding:'utf8'});
        };
        let sheet=await downloadFile(page.locator('[data-offer-type-customers]').getByRole('link',{name:'Excel exportieren',exact:true}),'customers.xlsx');
        assert(sheet.includes('Q1 + Q3 / 2026'));
        assert(sheet.includes('<v>65</v>'),'Customer total includes all selected offers');
        await page.goto(base+'/system/offers/statistik/angebote?'+query+'&category=general&metric=total&page=2');
        assert.equal(await page.locator('[data-offer-detail-total]').innerText(),'58');
        sheet=await downloadFile(page.getByRole('link',{name:'Excel exportieren (alle Treffer)',exact:true}),'offers.xlsx');
        assert.equal((sheet.match(/<row r=/g)||[]).length,63,'5 headings/metadata + all 58 records, not page 2 only');
        assert(sheet.includes('TEST-400')&&sheet.includes('TEST-454'));
        const response=await page.request.get(base+'/system/offers/statistik/angebote.xlsx?'+query+'&category=general&metric=total');
        assert.equal(response.status(),200);
        assert.equal(response.headers()['content-type'],'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        assert(response.headers()['content-disposition'].startsWith('attachment; filename="angebote-general-total-'));
        assert.equal(response.headers()['cache-control'],'private, no-store');
        const bytes=await response.body();assert.equal(Number(response.headers()['content-length']),bytes.length);
        for(const suffix of ['kunden.xlsx','angebote.xlsx']) {
            const denied=await page.request.get(base+'/system/offers/statistik/'+suffix+'?_deny=1');
            assert.equal(denied.status(),403);
            const bad=await page.request.get(base+'/system/offers/statistik/'+suffix+'?created_by%5B0%5D=999');
            assert.equal(bad.status(),422);
            assert(!bad.headers()['content-disposition']);
        }
        await page.setViewportSize({width:390,height:1000});
        assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Export button fits mobile detail page');
        console.log('offer type excel download browser tests passed');
    } finally {
        if(browser) await browser.close();
        server.kill();fs.rmSync(dir,{recursive:true,force:true});
    }
})().catch(error=>{console.error(error);process.exit(1);});
