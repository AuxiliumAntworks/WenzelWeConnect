'use strict';
const assert=require('node:assert/strict');
const {chromium}=require('playwright');
const fs=require('node:fs');
(async()=>{
 const browser=await chromium.launch({headless:true,channel:'chrome'});
 try {
  const page=await browser.newPage();
  const base=process.env.WAREHOUSE_FIELDS_URL || 'http://127.0.0.1:8983';
  for(const width of [1440,390]){
   await page.setViewportSize({width,height:1000});
   await page.goto(base+'/');
   for(const [label,note,date] of [['filled','Hinweis <Kunde> & Österreich – Verfügbarkeit nach Abstimmung','2026-11-01'],['long','Langer allgemeiner Hinweis mit Umlauten und Sonderzeichen < > & " '.repeat(8),'2027-01-31'],['empty','','']]){
    await page.locator('[name="warehouse_notes"]').fill(note);
    await page.locator('[name="warehouse_available_from"]').fill(date);
    await page.getByRole('button',{name:'Baustein speichern',exact:true}).click();
    await page.waitForURL('**/?saved=1');
    assert.equal(await page.locator('[name="warehouse_notes"]').inputValue(),note.trim());
    assert.equal(await page.locator('[name="warehouse_available_from"]').inputValue(),date);
    await page.reload();
    assert.equal(await page.locator('[name="warehouse_notes"]').inputValue(),note.trim());
    assert.equal(await page.locator('[name="warehouse_available_from"]').inputValue(),date);
    assert.equal(await page.locator('header .wc-page-header__actions a').count(),1);
    assert.equal(await page.getByRole('link',{name:'Zurück zur Übersicht',exact:true}).count(),1);
    const boxes=await Promise.all(['warehouse_available_from','warehouse_notes'].map(name=>page.locator('[name="'+name+'"]').boundingBox()));
    if(width>800){assert.equal(boxes[0].y,boxes[1].y);assert.equal(boxes[0].height,boxes[1].height);}
    if(process.env.WAREHOUSE_FIELDS_EVIDENCE){fs.mkdirSync(process.env.WAREHOUSE_FIELDS_EVIDENCE,{recursive:true});await page.screenshot({path:process.env.WAREHOUSE_FIELDS_EVIDENCE+'/'+label+'-'+width+'.png',fullPage:true});}
   }
  }
  console.log('PASS desktop/mobile: POST, reload, long text, escaping, clearing, field alignment and header back action');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
