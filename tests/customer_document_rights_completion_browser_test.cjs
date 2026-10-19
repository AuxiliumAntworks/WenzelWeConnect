const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{chromium}=require('playwright');
(async()=>{
 const root=path.resolve(__dirname,'..'),input=path.join(root,'evidence/http'),out=path.join(root,'evidence/browser');
 const browser=await chromium.launch({headless:true,executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'}),checks=[],errors=[];
 try {
  const page=await browser.newPage();page.on('pageerror',error=>errors.push(error.message));
  await page.route('**/*',async route=>{
   const url=new URL(route.request().url());
   if(url.pathname==='/fixture')return route.fulfill({contentType:'text/html',body:fs.readFileSync(path.join(input,url.searchParams.get('case')+'.html'),'utf8')});
   const file=path.join(root,'public',url.pathname);
   return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  for(const width of [1440,390]) {
   await page.setViewportSize({width,height:950});
   for(const name of ['rights-role','rights-user','rights-own-user','rights-own-role','rights-conflict']) {
    await page.goto('http://documents.test/fixture?case='+name);await page.waitForLoadState('networkidle');
    const area=page.locator('#document-rights'),own=name.includes('own-');
    assert.equal(await area.locator('tbody tr').count(),11);
    assert.match(await area.locator('h2').innerText(),/^11 Kundendokumentfunktionen$/);
    assert.equal(await area.getByText('Dokumentversand klären',{exact:true}).count(),1);
    assert.equal(await area.locator('select').count(),own?0:11);
    assert.equal(await area.getByRole('button',{name:'Dokumentrechte speichern'}).count(),own?0:1);
    assert.equal(await page.locator('h1').count(),1);
    assert.equal(await page.locator('header .wc-page-header__back').count(),1);
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1));
    if(name==='rights-user')assert.equal(await area.locator('tbody tr td:nth-child(3)').count(),11);
    if(name==='rights-conflict')assert.match(await area.innerText(),/Dokumentrechte nicht gespeichert/);
    await area.screenshot({path:path.join(out,`${name}-${width}.png`)});
    checks.push(`eleven rights, inherited layout, header and ${own?'readonly':'editable'} controls ${name}/${width}`);
   }
   await page.goto('http://documents.test/fixture?case=rights-user');await page.waitForLoadState('networkidle');
   const history=page.locator('#document-rights-history details').first();
   await history.locator('summary').focus();await page.keyboard.press('Enter');assert.ok(await history.getAttribute('open')!==null);
   assert.ok(await history.locator('.wc-accordion__body').isVisible());
   await history.screenshot({path:path.join(out,`rights-history-${width}.png`)});checks.push(`history keyboard accordion ${width}`);
  }
  assert.deepEqual(errors,[]);const result={count:checks.length,passed:checks,errors,production_tested:false};
  fs.writeFileSync(path.join(out,'rights-results.json'),JSON.stringify(result,null,2));console.log(JSON.stringify(result));
 } finally {await browser.close();}
})().catch(error=>{console.error(error.stack);process.exit(1);});
