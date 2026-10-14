'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs'), os = require('node:os'), path = require('node:path');
const {spawn, execFileSync} = require('node:child_process');
const net = require('node:net');
const {chromium} = require('playwright');
(async () => {
  const source = path.resolve(__dirname, '..');
  const isolated = fs.mkdtempSync(path.join(os.tmpdir(),'wc-request-photo-test-'));
  for (const folder of ['app','vendor','public']) fs.cpSync(path.join(source,folder),path.join(isolated,folder),{recursive:true});
  fs.mkdirSync(path.join(isolated,'tests/support'),{recursive:true});
  for (const file of ['public_request_photos_http.php','public_request_photos_page.php','internal_transport_request_bootstrap.php']) fs.copyFileSync(path.join(__dirname,'support',file),path.join(isolated,'tests/support',file));
  fs.writeFileSync(path.join(isolated,'.photo-test-isolated'),'synthetic fixture');
  if (process.env.WC_PHOTO_TEST_LOGO) {
    fs.mkdirSync(path.join(isolated,'public/asset'),{recursive:true});
    fs.copyFileSync(process.env.WC_PHOTO_TEST_LOGO,path.join(isolated,'public/asset/portal-logo'));
  }
  if (process.env.WC_PHOTO_TEST_FONTS) {
    fs.cpSync(process.env.WC_PHOTO_TEST_FONTS,path.join(isolated,'public/storage/fonts'),{recursive:true});
  }
  const reservation = net.createServer();
  await new Promise(resolve=>reservation.listen(0,'127.0.0.1',resolve));
  const port=reservation.address().port; await new Promise(resolve=>reservation.close(resolve));
  const origin=`http://127.0.0.1:${port}`;
  const server=spawn('php',['-d','upload_max_filesize=16M','-d','post_max_size=72M','-S',`127.0.0.1:${port}`,path.join(isolated,'tests/support/public_request_photos_http.php')],{cwd:isolated,env:{...process.env,WC_PHOTO_TEST_ISOLATED_ROOT:fs.realpathSync(isolated)},stdio:['ignore','ignore','pipe']});
  let logs='',browser;server.stderr.on('data',d=>logs+=d);
  try {
    for(let i=0;i<80;i++){try{if((await fetch(origin)).ok)break;}catch{}await new Promise(r=>setTimeout(r,50));}
    browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});
    const page=await browser.newPage({viewport:{width:1440,height:1000},locale:'de-DE'}),errors=[];
    page.on('pageerror',e=>errors.push(String(e)));
    await page.route('**/*',route=>route.request().url().startsWith(origin)?route.continue():route.abort());
    const baselineWidths = {};
    const screenshotDir=process.env.WC_PHOTO_SCREENSHOTS || isolated;
    fs.mkdirSync(screenshotDir,{recursive:true});
    if (process.env.WC_PHOTO_BASELINE_VIEW_ROOT) {
      await page.goto(origin+'/?baseline=1');
      await page.locator('[data-step-target="1"]').click();
      for(const step of [1,3]) {
        await page.locator('[data-step-target="'+step+'"]').click();
        for(const width of [1440,390]) {
          await page.setViewportSize({width,height:1000});
          baselineWidths[width] = await page.evaluate(()=>document.documentElement.scrollWidth);
          await page.screenshot({path:path.join(screenshotDir,`before-step${step+1}-${width}.png`),fullPage:true,animations:'disabled'});
        }
      }
    }
    await page.goto(origin);
    const field=name=>page.locator('[name="'+name+'"]');
    await page.locator('[data-step-target="1"]').click();
    assert.equal(await field('goods_return').isVisible(),true);
    assert.equal(await field('goods_return').isChecked(),false);
    await field('goods_return').check();
    for(const width of [1440,390]){
      await page.setViewportSize({width,height:1000});
      if(width===1440){
        const left=await field('pickup_company').boundingBox(),right=await field('pickup_street').boundingBox();
        assert.equal(left.y,right.y,'Pickup input edges remain aligned');assert.equal(left.height,right.height);
      }
      await page.screenshot({path:path.join(screenshotDir,`step2-${width}.png`),fullPage:true,animations:'disabled'});
      assert.equal(await page.evaluate(()=>[...document.querySelectorAll('#publicRequestWizard *')].every(el=>el.getBoundingClientRect().right<=innerWidth+1)),true,'Form stays inside viewport');
      if(baselineWidths[width]) assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth),baselineWidths[width],'Existing background overflow unchanged');
    }
    await page.locator('[data-step-target="3"]').click();
    assert.equal(await field('driver_photos[]').isVisible(),true);
    assert.equal(await field('driver_photos[]').getAttribute('required'),null);
    // Empty optional selection can advance, then return without losing the checkbox.
    await page.locator('#requestWizardNext').click();
    assert.equal(await page.locator('[data-step="4"]').isVisible(),true);
    assert.match(await page.locator('#publicRequestSummaryGrid').innerText(),/Warenrückholung\s+Ja/i);
    await page.locator('#requestWizardPrev').click();
    const png=execFileSync('php',['-r','$i=imagecreatetruecolor(40,30);$c=imagecolorallocate($i,80,160,30);imagefill($i,0,0,$c);imagepng($i);']);
    const payload=Buffer.concat([png,Buffer.from('PAYLOAD')]);
    const photo=(name='Anfahrt.png',buffer=payload)=>({name,mimeType:'image/png',buffer});
    await field('driver_photos[]').setInputFiles(Array.from({length:6},(_,i)=>photo(`Foto-${i}.png`)));
    await page.locator('#requestWizardNext').click();
    assert.equal(await page.locator('[data-step="3"]').isVisible(),true);
    assert.match(await page.locator('#req_driver_photos_selection').innerText(),/Maximal 5/);
    await page.screenshot({path:path.join(screenshotDir,'photo-limit-error.png'),fullPage:true,animations:'disabled'});
    if(await page.locator('#requestWizardErrorClose').isVisible()) await page.locator('#requestWizardErrorClose').click();
    await page.getByRole('button',{name:'Foto-5.png entfernen',exact:true}).click();
    assert.equal(await field('driver_photos[]').evaluate(el=>el.files.length),5);
    await field('driver_photos[]').setInputFiles([photo('Ein-sehr-langer-Dateiname-fuer-die-Anfahrt-zur-Rampe-und-die-Fahrerinstruktionen.png'),photo('Tor.png')]);
    for(const width of [1440,390]){
      await page.setViewportSize({width,height:1000});
      assert.equal(await page.evaluate(()=>[...document.querySelectorAll('#publicRequestWizard *')].every(el=>el.getBoundingClientRect().right<=innerWidth+1)),true,'Form stays inside viewport');
      await page.screenshot({path:path.join(screenshotDir,`step4-${width}.png`),fullPage:true,animations:'disabled'});
    }
    await page.locator('#requestWizardNext').click();
    assert.match(await page.locator('#publicRequestSummaryGrid').innerText(),/Fotos für Fahrerinstruktionen/i);
    assert.match(await page.locator('#publicRequestSummaryGrid').innerText(),/Tor.png/);
    await page.locator('#requestWizardPrev').click();
    assert.equal(await field('driver_photos[]').evaluate(el=>el.files.length),2);
    const post=async(files,options={})=>{
      const body=new FormData();body.set('goods_return',options.returnValue??'1');
      for(const f of files)body.append('driver_photos[]',new Blob([f.buffer],{type:f.mimeType}),f.name);
      return (await fetch(origin+'/upload'+(options.fail?'?fail=1':''),{method:'POST',body})).json();
    };
    let result=await post([]);assert.equal(result.ok,true,JSON.stringify(result));assert.equal(result.goods_return,1);assert.equal(result.documents.length,0);
    result=await post([photo()]);assert.equal(result.ok,true,JSON.stringify(result));assert.equal(result.documents.length,1);assert.equal(result.documents[0].safe,true);assert.equal(result.documents[0].width,40);assert.match(result.description,/Warenrückholung: Ja/);
    const jpeg=execFileSync('php',['-r','$i=imagecreatetruecolor(40,30);imagejpeg($i);']);
    result=await post([photo('test.jpg',jpeg)]);assert.equal(result.ok,true,JSON.stringify(result));assert.equal(result.documents[0].mime,'image/jpeg');
    const webp=execFileSync('php',['-r','$i=imagecreatetruecolor(40,30);imagewebp($i);']);
    result=await post([photo('test.webp',webp)]);assert.equal(result.ok,true,JSON.stringify(result));assert.equal(result.documents[0].mime,'image/png');
    result=await post(Array.from({length:5},(_,i)=>photo(`Bild-${i}.png`)),{returnValue:'0'});assert.equal(result.ok,true,JSON.stringify(result));assert.equal(result.goods_return,0);assert.equal(result.documents.length,5);
    result=await post(Array.from({length:6},()=>photo()));assert.equal(result.ok,false);assert.equal(result.requests,0);assert.equal(result.remaining_files,0);
    result=await post([photo('falsch.png',Buffer.from('<svg onload="alert(1)"></svg>'))]);assert.equal(result.ok,false);assert.equal(result.requests,0);
    result=await post([photo('gross.png',Buffer.alloc(12*1024*1024+1))]);assert.equal(result.ok,false);assert.match(result.error,/12 MB/);
    result=await post([photo('gut.png'),photo('fail.png')],{fail:true});assert.equal(result.ok,false);assert.equal(result.requests,0);assert.equal(result.documents,0);assert.equal(result.remaining_files,0,'Rollback removes already stored photos');
    assert.deepEqual(errors,[]);
    console.log('PASS: checkbox, optional 0/1/5 photos, six rejected, removal, wizard retention, mobile/desktop, summary, real multipart storage/reload, forged MIME, oversize, payload stripping, transaction rollback; no mail sent.');
  }catch(error){console.error(logs);throw error;}
  finally{if(browser)await browser.close();server.kill();fs.rmSync(isolated,{recursive:true,force:true});}
})().catch(error=>{console.error(error);process.exitCode=1;});
