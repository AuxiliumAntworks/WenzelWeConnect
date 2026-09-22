'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
(async () => {
  const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    const page = await browser.newPage();
    const contacts = execFileSync('php', ['-r', '$contacts=[["id"=>2,"customer_id"=>1,"customer_name"=>"Testfirma","first_name"=>"Anna","last_name"=>"Muster","status"=>"active"]];require "tests/support/customer_contact_list_page.php";'], {cwd:path.join(__dirname,'..'),encoding:'utf8'});
    const table = contacts.match(/<table\b[\s\S]*?<\/table>/)[0];
    const shell = execFileSync('php',[path.join(__dirname,'support/workspace_page.php')],{encoding:'utf8'}).replace(/<table\b[\s\S]*?<\/table>/,table);
    await page.route('http://workspace.test/**', route => {
      const url = new URL(route.request().url());
      if (url.pathname.startsWith('/system/workspace/')) return route.fulfill({json:{ok:true,items:[],revision:'0',unavailable:[],date:'22.09.2026'}});
      if (url.pathname === '/test') return route.fulfill({contentType:'text/html',body:shell});
      const file = path.join(__dirname,'../public',url.pathname);
      return fs.existsSync(file) && fs.statSync(file).isFile() ? route.fulfill({path:file}) : route.abort();
    });
    await page.goto('http://workspace.test/test');
    await page.locator('#customerContactsBody .wc-pin-action').waitFor();
    for (const width of [1440,1280,1024,768,390,320]) {
      await page.setViewportSize({width,height:900});
      for (const live of [false,true]) {
        if (live) await page.locator('#customerContactsBody').evaluate(body => {
          const row=body.firstElementChild.cloneNode(true);
          row.removeAttribute('data-workspace-decorated');
          row.querySelector('.wc-pin-action').remove();
          body.replaceChildren(row);
        });
        const pin = page.locator('#customerContactsBody .wc-pin-action');
        await pin.waitFor();
        const p = await pin.boundingBox();
        const edit = await page.locator('#customerContactsBody .w-contact-actions a').boundingBox();
        assert.ok(edit.x+edit.width <= p.x, `Separate edit and pin targets at ${width}px (live=${live})`);
        assert.ok(p.width>=44 && p.height>=44, 'Pin touch target retained');
        await pin.focus();
        assert.equal(await pin.evaluate(el=>el===document.activeElement),true);
        assert.equal(await pin.getAttribute('title'),'Anheften');
      }
    }
    console.log('Contact edit and pin targets stay separate on desktop/mobile and live-rendered rows.');
  } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
