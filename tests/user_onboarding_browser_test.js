'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
const root=path.resolve(__dirname,'..');
(async()=>{
  const cases=['new','edit','disabled','long','missing-migration','error','invite','invite-invalid','profile','profile-disabled','list','list-disabled','networks'];
  const pages=Object.fromEntries(cases.map(s=>[s,execFileSync('php',['tests/support/user_onboarding_page.php',s],{cwd:root,encoding:'utf8'})]));
  const browser=await chromium.launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL||'chrome'});
  try {
    const page=await browser.newPage();
    const errors=[];
    page.on('pageerror',e=>errors.push(e.message));
    await page.route('**/*',route=>{
      const url=new URL(route.request().url());
      if(pages[url.pathname.slice(1)]) return route.fulfill({contentType:'text/html',body:pages[url.pathname.slice(1)]});
      const file=path.join(root,'public',url.pathname);
      return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
    });
    for(const width of [1440,390,320]) {
      await page.setViewportSize({width,height:1000});
      for(const scenario of cases) {
        await page.goto('http://onboarding.test/'+scenario);
        await page.evaluate(()=>document.fonts.ready);
        await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
        assert.equal(await page.locator('input[type=password],input[name=password],input[name=password2]').count(),0);
        // The legacy overview/profile/network tables retain their existing mobile overflow.
        if(!['list','profile','networks'].includes(scenario)) {
          assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),true,`Overflow ${scenario}/${width}`);
        }
        if(scenario==='invite-invalid') {
          assert.equal(await page.locator('form').count(),0);
          assert.ok(await page.locator('.uk-alert-danger').isVisible());
        } else if(scenario==='invite') {
          assert.ok((await page.locator('body').innerText()).includes('Microsoft-365-Konto'));
          const button=page.getByRole('button',{name:'Weiter zu Microsoft 365'});
          await button.focus();
          assert.equal(await button.evaluate(el=>el===document.activeElement),true);
          assert.equal(await page.locator('form').getAttribute('method'),'post');
          assert.equal(await page.locator('[name=token]').inputValue(),'synthetic-token');
          assert.equal(await page.locator('form').evaluate(el=>el.checkValidity()),true,'No password prevents activation');
          assert.equal(await button.evaluate(el=>el.scrollWidth<=el.clientWidth+1),true,'Button label fits');
        } else if(['profile','profile-disabled','list','list-disabled','networks'].includes(scenario)) {
          assert.equal(await page.locator('h1').count(),1);
          assert.ok((await page.locator('body').innerText()).includes(scenario==='list'?'Geräteprüfung extern':scenario==='list-disabled'?'Geräteprüfung deaktiviert':'TOTP-2FA'));
        } else {
          assert.equal(await page.locator('h1').count(),1);
          assert.equal(await page.locator('[name=two_factor_enabled],[name=reset_totp],[name=device_pairing_required]').count(),0);
          assert.ok((await page.locator('body').innerText()).includes('Geräte-Authentifizierung pro Benutzer'));
          assert.ok((await page.locator('body').innerText()).includes('Anmeldung über Microsoft 365'));
          const policy=page.locator('[name=device_authentication_required]');
          if(scenario==='missing-migration') {
            assert.equal(await policy.count(),0);
          } else {
            assert.equal(await policy.inputValue(),scenario==='disabled'?'0':'1');
            if(scenario==='disabled')assert.equal((await page.locator('body').innerText()).includes('Für diesen Benutzer ist noch kein Gerät registriert.'),false);
            const status=await page.locator('[name=status]').boundingBox();
            const device=await policy.boundingBox();
            if(width>=960) {
              assert.ok(Math.abs(status.y-device.y)<=1,'Status and device field align');
              assert.ok(Math.abs(status.height-device.height)<=1,'Status and device field heights align');
            } else assert.ok(device.y>=status.y+status.height,'Mobile policy follows status');
            await policy.selectOption('0');
            assert.equal(await page.locator('form.w-form-panel').evaluate(el=>new FormData(el).get('device_authentication_required')),'0');
            await policy.selectOption('1');
            assert.equal(await page.locator('form.w-form-panel').evaluate(el=>new FormData(el).get('device_authentication_required')),'1');
            await policy.selectOption(scenario==='disabled'?'0':'1');
          }
          for(const name of ['email','username','first_name','last_name','status','roles[]']) assert.equal(await page.locator(`[name="${name}"]`).count(),1,`Retain ${name}`);
          assert.equal(await page.locator('form.w-form-panel').evaluate(el=>el.checkValidity()),true,'New account can submit without password');
        }
        if(scenario==='edit') {
          const field=await page.locator('[name=device_label]').boundingBox();
          const button=await page.getByRole('button',{name:'Einladungslink erzeugen',exact:true}).boundingBox();
          if(width<960) assert.ok(button.y>=field.y+field.height,'Mobile device action follows full-width input');
        }
        if(width!==320) await page.screenshot({path:`/private/tmp/user-device-policy-${scenario}-${width}.png`,fullPage:true});
      }
    }
    assert.deepEqual(errors,[]);
    console.log('user onboarding browser tests passed');
  } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exit(1);});
