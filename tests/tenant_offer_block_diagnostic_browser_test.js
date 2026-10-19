'use strict';
// Compare captured real-HTTP contact-free diagnostic output using unchanged local styles.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {chromium}=require('playwright');
const root=path.resolve(__dirname,'..');
const captures=process.env.WECONNECT_DIAGNOSTIC_CAPTURE;
const output=process.env.WECONNECT_DIAGNOSTIC_SCREENSHOTS;
const publicRoot=process.env.WECONNECT_TEST_PUBLIC_ROOT||path.join(root,'public');
if(!captures||!output)throw new Error('Local captured HTML and screenshot directories required');
fs.mkdirSync(output,{recursive:true});
(async()=>{
    const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});
    try{
        for(const width of [1400,390]){
            const page=await browser.newPage({viewport:{width,height:900},deviceScaleFactor:1});
            await page.route('**/*',route=>{
                const url=new URL(route.request().url());
                if(url.origin!=='http://diagnostic.test')return route.abort();
                if(url.pathname.startsWith('/capture/')){
                    const filename=url.pathname.substring('/capture/'.length);
                    assert.match(filename,/^(ready|missing-[0-3])-(alias|reference)\.html$/);
                    return route.fulfill({path:path.join(captures,filename),contentType:'text/html; charset=utf-8'});
                }
                const file=path.resolve(publicRoot,'.'+url.pathname);
                return file.startsWith(path.resolve(publicRoot)+path.sep)&&fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
            });
            for(const state of ['ready','missing-0','missing-1','missing-2','missing-3']){
                const screenshots=[],widths=[];
                for(const variant of ['reference','alias']){
                    await page.goto('http://diagnostic.test/capture/'+state+'-'+variant+'.html');
                    for(const asset of ['/vendor/uikit/uikit.min.css','/assets/admin/admin-pro.css','/assets/design-system/wc-design-system.css'])await page.addStyleTag({url:'http://diagnostic.test'+asset});
                    await page.evaluate(()=>{document.body.classList.add('wc-design-system');Object.assign(document.querySelector('main').style,{maxWidth:'1200px',margin:'auto',padding:'20px'});});
                    await page.evaluate(async()=>{await document.fonts.ready;await new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)));});
                    widths.push(await page.evaluate(()=>document.documentElement.scrollWidth));
                    const options={fullPage:true,animations:'disabled',caret:'hide'};
                    let previous=await page.screenshot(options),stable;
                    for(let i=0;i<5;i++){const next=await page.screenshot(options);if(next.equals(previous)){stable=next;break;}previous=next;}
                    assert.ok(stable,'Unstable screenshot');screenshots.push(stable);
                    fs.writeFileSync(path.join(output,width+'-'+state+'-'+variant+'.png'),stable);
                }
                assert.equal(widths[0],widths[1]);assert.ok(screenshots[0].equals(screenshots[1]),`${width} ${state} differs`);
                console.log(`PASS ${width}px ${state}: pixel-identical existing diagnostic output; document width ${widths[1]}px.`);
            }
            await page.close();
        }
    }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
