'use strict';
const assert = require('node:assert/strict');
const path = require('node:path');
const {chromium} = require('playwright');
const {execFileSync} = require('node:child_process');
const root = path.join(__dirname,'..');
(async()=>{
 const browser=await chromium.launch({headless:true,...(process.env.PLAYWRIGHT_CHANNEL ? {channel:process.env.PLAYWRIGHT_CHANNEL} : {})});
 try {
  for (const width of [1280,390]) {
   const page=await browser.newPage({viewport:{width,height:850}});
   const errors=[];page.on('pageerror',e=>errors.push(e.message));
   await page.setContent('<html lang="de"><body class="wc-design-system"><main class="uk-container"><form><label for="body">Fußzeile</label><textarea id="body" class="uk-textarea" data-editorjs="on"></textarea><button type="submit">Speichern</button></form></main></body></html>');
   for(const file of ['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css','assets/admin/editor-variables.css'])await page.addStyleTag({path:path.join(root,'public',file)});
   await page.evaluate(()=>{
    document.querySelector('textarea').value=JSON.stringify({blocks:[{type:'paragraph',data:{text:'Mailprüfziffer: {mail.pruefziffer}'}},{type:'paragraph',data:{text:'Eine besonders lange Unternehmensbezeichnung GmbH · Beispielstraße 123 · 1010 Wien · Österreich'}},{type:'header',data:{text:'Überschrift',level:3}},{type:'list',data:{style:'unordered',meta:{},items:[{content:'Listeninhalt',meta:{},items:[]}]}}]});
    document.querySelector('textarea').dataset.editorVariables=JSON.stringify([{token:'{company.name}',label:'Unternehmen',group:'Unternehmen'}]);
   });
   for(const file of ['vendor/editorjs/editorjs.umd.js','vendor/editorjs/header.umd.js','vendor/editorjs/list.umd.js','assets/admin/editor-variables.js','assets/admin/editorjs-init.js']) await page.addScriptTag({path:path.join(root,'public',file)});
   await page.evaluate(()=>document.dispatchEvent(new Event('DOMContentLoaded')));
   await page.evaluate(()=>document.querySelector('textarea')._wenzelEditorJS.isReady);
   await page.screenshot({animations:'disabled',path:`/tmp/small-text-before-${width}.png`});
   async function select(selector,start,end){
    await page.locator(selector).first().evaluate((el,{start,end})=>{
     el.focus();const r=document.createRange(); const walker=document.createTreeWalker(el,NodeFilter.SHOW_TEXT);const nodes=[];while(walker.nextNode())nodes.push(walker.currentNode);
     let pos=0,a=false;for(const n of nodes){const next=pos+n.length;if(!a&&start>=pos&&start<next){r.setStart(n,start-pos);a=true;}if(a&&end<=next){r.setEnd(n,end-pos);break;}pos=next;}
     getSelection().removeAllRanges();getSelection().addRange(r);el.dispatchEvent(new MouseEvent('mouseup',{bubbles:true}));
    },{start,end});
    await page.mouse.up();
    await page.getByRole('button',{name:'Kleine Schrift',exact:true}).waitFor({state:'visible'});
   }
   await select('.ce-paragraph',0,15);
   await page.getByRole('button',{name:'Kleine Schrift',exact:true}).click();
   let data=await page.evaluate(()=>document.querySelector('textarea')._wenzelEditorJS.save());
   assert.equal(data.blocks[0].data.text,'<small>Mailprüfziffer:</small> {mail.pruefziffer}');
   const sizes=await page.locator('.ce-paragraph').first().evaluate(el=>[parseFloat(getComputedStyle(el).fontSize),parseFloat(getComputedStyle(el.querySelector('small')).fontSize)]);
   assert.ok(sizes[1]<sizes[0],JSON.stringify(sizes));
   await select('.ce-paragraph',0,15);
   await page.screenshot({animations:'disabled',path:`/tmp/small-text-after-${width}.png`});
   await page.getByRole('button',{name:'Kleine Schrift',exact:true}).click();
   data=await page.evaluate(()=>document.querySelector('textarea')._wenzelEditorJS.save());
   assert.equal(data.blocks[0].data.text,'Mailprüfziffer: {mail.pruefziffer}');
   await select('.ce-paragraph',0,34);
   await page.getByRole('button',{name:'Kleine Schrift',exact:true}).click();
   await select('.ce-paragraph',4,8);
   await page.getByRole('button',{name:'Kleine Schrift',exact:true}).click();
   data=await page.evaluate(()=>document.querySelector('textarea')._wenzelEditorJS.save());
   assert.equal(data.blocks[0].data.text.replaceAll('</small><small>',''),'<small>Mail</small>prüf<small>ziffer: {mail.pruefziffer}</small>');
   // Overlapping selections must not shrink text twice; a second click removes
   // small formatting across all selected runs while preserving bold/italic.
   await page.evaluate(async()=>{await document.querySelector('textarea')._wenzelEditorJS.render({blocks:[{type:'paragraph',data:{text:'<small><b>Fett</b></small> und <i>kursiv</i>'}}]});});
   await select('.ce-paragraph',2,15);
   await page.getByRole('button',{name:'Kleine Schrift',exact:true}).click();
   assert.equal(await page.locator('small small').count(),0);
   await select('.ce-paragraph',2,15);
   await page.getByRole('button',{name:'Kleine Schrift',exact:true}).click();
   assert.equal(await page.locator('.ce-paragraph b').allTextContents().then(x=>x.join('')),'Fett');
   assert.equal(await page.locator('.ce-paragraph i').allTextContents().then(x=>x.join('')),'kursiv');
   assert.equal(await page.locator('.ce-paragraph small').allTextContents().then(x=>x.join('')),'Fe');
   await page.evaluate(async data=>{await document.querySelector('textarea')._wenzelEditorJS.render(data);},data);
   // Header/list tools share the inline sanitizer and retain the new markup.
   await select('.ce-header',0,11);
   await page.getByRole('button',{name:'Kleine Schrift',exact:true}).click();
   await select('.cdx-list__item-content',0,12);
   await page.getByRole('button',{name:'Kleine Schrift',exact:true}).click();
   data=await page.evaluate(()=>document.querySelector('textarea')._wenzelEditorJS.save());
   assert.equal(data.blocks[2].data.text,'<small>Überschrift</small>');
   assert.equal(data.blocks[3].data.items[0].content,'<small>Listeninhalt</small>');
   await page.evaluate(async data=>{await document.querySelector('textarea')._wenzelEditorJS.render(data);},data);
   const reloaded=await page.evaluate(()=>document.querySelector('textarea')._wenzelEditorJS.save());
   assert.deepEqual(reloaded.blocks,data.blocks);
   // Existing form submission must serialize small text into the original field.
   await page.evaluate(()=>{HTMLFormElement.prototype.submit=function(){window.submitted=new FormData(this).get('body');};document.querySelector('textarea').name='body';});
   await page.getByRole('button',{name:'Speichern',exact:true}).click();
   await page.waitForFunction(()=>!!window.submitted);
   const submitted=await page.evaluate(()=>JSON.parse(window.submitted));
   assert.deepEqual(submitted.blocks,data.blocks);
   const html=execFileSync('php',['-r',`require 'app/Helpers/helpers.php'; echo editorjs_html(stream_get_contents(STDIN));`],{cwd:root,input:JSON.stringify(submitted),encoding:'utf8'});
   assert.ok(html.includes('<small>Listeninhalt</small>')&&html.includes('<small>Überschrift</small>'),html);
   assert.deepEqual(errors,[]);
   await page.close();
  }
  console.log('editorjs_small_text_browser_test: ok');
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
