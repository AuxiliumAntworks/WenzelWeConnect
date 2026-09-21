'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const {chromium} = require('playwright');
(async () => {
 const browser = await chromium.launch({headless:true});
 try {
  const page = await browser.newPage();
  await page.route('**/*', route => route.fulfill({contentType:'text/html',body:`
   <nav><div data-tenant-workspace="1" data-workspace-user="7" data-workspace-revision="first"><details><summary>Mandant</summary>
   <form method="post" data-tenant-switch-form><button>Wechseln</button></form></details></div></nav>
   <form method="post" data-design-dirty><input name="title"><button>Speichern</button></form>
   <script>${fs.readFileSync('public/assets/admin/tenant-workspace.js','utf8')}</script>
   <script>${fs.readFileSync('public/assets/admin/tenant-design.js','utf8')}</script>
   <script>window.submitted=0;document.addEventListener('submit',e=>{e.preventDefault();window.submitted++});</script>`}));
  await page.goto('http://workspace.test/');
  await page.locator('summary').click();
  await page.locator('[name="title"]').fill('dirty');
  let dialogs=0;
  page.once('dialog',async d=>{dialogs++;await d.dismiss()});
  await page.getByText('Wechseln',{exact:true}).click();
  assert.equal(await page.evaluate(()=>window.submitted),0);
  page.once('dialog',async d=>{dialogs++;await d.accept()});
  await page.getByText('Wechseln',{exact:true}).click();
  assert.equal(await page.evaluate(()=>window.submitted),1);
  assert.equal(dialogs,2,'Duplicate design/workspace confirmation');
  await page.evaluate(()=>window.dispatchEvent(new StorageEvent('storage',{key:'weconnect-workspace-revision-7',newValue:'second'})));
  assert.equal(await page.locator('[role="alert"]').count(),1);
  page.once('dialog',async d=>{assert.match(d.message(),/anderen Tab/);await d.accept()});
  await page.getByText('Speichern',{exact:true}).click();
  assert.equal(await page.evaluate(()=>window.submitted),1,'Stale page submitted');
  console.log('Workspace browser: cancel/confirm, single design confirmation and stale-tab write blocking passed.');
 } finally {await browser.close()}
})().catch(e=>{console.error(e);process.exit(1)});
