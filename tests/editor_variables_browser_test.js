'use strict';
const assert = require('node:assert/strict');
const path = require('node:path');
const {chromium} = require('playwright');
const base = path.join(__dirname, '../public');
(async () => {
 const browser = await chromium.launch({headless:true});
 try {
  const page = await browser.newPage();
  page.setDefaultTimeout(10000);
  const errors=[]; page.on('pageerror', e=>errors.push(e.message));
  await page.setContent('<form><textarea id="one"></textarea><textarea id="two"></textarea><textarea id="none"></textarea><textarea id="block" class="uk-textarea"></textarea><button type="submit">Speichern</button></form>');
  await page.addStyleTag({path:path.join(base,'vendor/uikit/uikit.min.css')});
  await page.addStyleTag({path:path.join(base,'assets/admin/admin-pro.css')});
  await page.addStyleTag({path:path.join(base,'assets/design-system/wc-design-system.css')});
  await page.evaluate(()=>document.body.classList.add('wc-design-system'));
  await page.addStyleTag({path:path.join(base,'vendor/jodit/jodit.min.css')});
  await page.addStyleTag({path:path.join(base,'assets/admin/editor-variables.css')});
  for (const file of ['vendor/jodit/jodit.min.js','vendor/editorjs/editorjs.umd.js','vendor/editorjs/header.umd.js','vendor/editorjs/list.umd.js','assets/admin/editor-variables.js']) await page.addScriptTag({path:path.join(base,file)});
  await page.evaluate(() => {
    const items = [{token:'{offer.number}',label:'Angebotsnummer',group:'Angebot',description:'Nummer des zugeordneten Angebots'},{token:'{customer.name}',label:'Firmenname',group:'Kunde'}];
    window.editors=[]; window.extraVariables=[];
    ['one','two','none'].forEach(id=>{
      const textarea=document.getElementById(id); textarea.dataset.editorjs='off';
      if(id!=='none')textarea.dataset.editorVariables=JSON.stringify(id==='one'?items:[items[1]]);
      const editor=Jodit.make(textarea,{height:180,toolbarAdaptive:false,buttons:['bold','link','undo','redo'],disablePlugins:['source']});
      editor.value='<p>Hallo Welt Ende</p>';
      WenzelEditorVariables.jodit(editor,textarea,id==='two'?()=>window.extraVariables:undefined); editors.push(editor);
    });
    document.getElementById('block').dataset.editorVariables=JSON.stringify(items);
    document.getElementById('block').value=JSON.stringify({blocks:[{type:'paragraph',data:{text:'Block Text'}}]});
  });
  await page.addScriptTag({path:path.join(base,'assets/admin/editorjs-init.js')});
  await page.evaluate(()=>document.dispatchEvent(new Event('DOMContentLoaded')));
  await page.waitForFunction(()=>!!document.querySelector('.w-editor-variable-toolbar button'), null, {timeout:10000}).catch(async e=>{console.error(await page.locator('.w-editorjs-holder').innerHTML(),errors);throw e;});
  assert.equal(await page.locator('[data-editor-variable-button]').count(),3);
  for (const width of [1280,390]) {
    await page.setViewportSize({width,height:850});
    const holder=page.locator('.w-editorjs-holder');
    const frame=await holder.boundingBox();
    const toolbar=await holder.locator('.w-editor-variable-toolbar').boundingBox();
    assert.ok(Math.abs(toolbar.x-frame.x-1)<2 && Math.abs(toolbar.width-frame.width+2)<2,'Toolbar sits flush inside editor border');
    assert.ok(Math.abs(toolbar.y-frame.y-1)<2,'No inset above toolbar');
    await holder.locator('.ce-paragraph').click();
    await holder.locator('.ce-paragraph').hover();
    const plus=holder.locator('.ce-toolbar__plus');
    await plus.waitFor({state:'visible'});
    const control=await plus.boundingBox();
    assert.ok(control.x>=frame.x && control.x+control.width<=frame.x+frame.width,`Block controls stay inside the editor: ${width} ${JSON.stringify({frame,control})}`);
    const text=await holder.locator('.ce-paragraph').boundingBox();
    const settings=await holder.locator('.ce-toolbar__settings-btn').boundingBox();
    assert.ok(text.x>=settings.x+settings.width,'Text stays clear of block controls');
    await plus.click();
    await holder.locator('.ce-popover--opened .ce-popover-item__title').first().waitFor({state:'visible'});
    await page.keyboard.press('Escape');
    await holder.screenshot({path:'/tmp/editor-toolbar-'+width+'.png'});
  }

  async function selectText(index,start,end){await page.evaluate(({index,start,end})=>{
    const root=editors[index].editor; root.focus(); const node=root.querySelector('p').firstChild;
    const range=document.createRange();range.setStart(node,start);range.setEnd(node,end);
    getSelection().removeAllRanges();getSelection().addRange(range);
  },{index,start,end});}
  await selectText(0,6,10);
  await page.locator('.jodit-container').nth(0).getByRole('button',{name:'{ } Variablen',exact:true}).click();
  await page.getByRole('searchbox',{name:'Variable suchen'}).fill('nummer');
  await page.getByRole('button',{name:'Angebotsnummer {offer.number}',exact:true}).click();
  await page.waitForFunction(()=>editors[0].editor.textContent.includes('{offer.number}'));
  assert.equal(await page.evaluate(()=>editors[0].editor.textContent),'Hallo {offer.number} Ende');
  assert.match(await page.locator('#one').inputValue(),/\{offer.number\}/);
  await page.evaluate(()=>editors[0].execCommand('undo'));
  await page.waitForFunction(()=>editors[0].editor.textContent.replace(/\uFEFF/g,'')==='Hallo Welt Ende');
  await page.evaluate(()=>editors[0].execCommand('redo'));
  await page.waitForFunction(()=>editors[0].editor.textContent.includes('{offer.number}'));
  await page.keyboard.type('!');
  assert.equal(await page.evaluate(()=>editors[0].editor.textContent),'Hallo {offer.number}! Ende');
  await selectText(1,6,6);
  await page.locator('.jodit-container').nth(1).getByRole('button',{name:'{ } Variablen',exact:true}).click();
  assert.equal(await page.getByRole('button',{name:'Angebotsnummer {offer.number}',exact:true}).count(),0);
  await page.getByRole('searchbox').fill('firmen');
  await page.getByRole('searchbox').press('Enter');
  await page.waitForFunction(()=>editors[1].editor.textContent.includes('{customer.name}'));
  assert.equal(await page.evaluate(()=>editors[1].editor.textContent),'Hallo {customer.name}Welt Ende');
  // Cancellation does not change the value; text selection is retained for the next opening.
  await page.locator('.jodit-container').nth(1).getByRole('button',{name:'{ } Variablen',exact:true}).click();
  await page.keyboard.press('Escape');
  await page.locator('dialog').waitFor({state:'detached'});
  assert.equal(await page.locator('dialog').count(),0);
  await page.evaluate(()=>{
    const root=document.querySelector('.ce-paragraph');root.focus();
    const range=document.createRange();range.setStart(root.firstChild,6);range.setEnd(root.firstChild,10);
    getSelection().removeAllRanges();getSelection().addRange(range);
  });
  await page.locator('.w-editor-variable-toolbar button').click();
  await page.getByRole('searchbox').fill('nummer');
  await page.getByRole('searchbox').press('ArrowDown');
  await page.keyboard.press('Enter');
  await page.waitForFunction(()=>document.querySelector('.ce-paragraph').textContent.includes('{offer.number}'));
  const data=await page.evaluate(()=>document.getElementById('block')._wenzelEditorJS.save());
  assert.equal(data.blocks[0].data.text,'Block {offer.number}');
  // The toolbar is outside the persisted content; inserted text participates in native undo.
  await page.keyboard.press('Meta+z');
  const undone=await page.evaluate(()=>document.getElementById('block')._wenzelEditorJS.save());
  assert.equal(undone.blocks[0].data.text,'Block Text');
  for(const width of [1280,390]){
    await page.setViewportSize({width,height:850});
    await page.locator('.jodit-container').nth(0).getByRole('button',{name:'{ } Variablen',exact:true}).click();
    const box=await page.locator('dialog').boundingBox();assert.ok(box.x>=0&&box.x+box.width<=width);
    await page.screenshot({path:'/tmp/editor-variables-'+width+'.png'});
    await page.keyboard.press('Escape');
  }
  // Dynamic contexts (newsletter recipient lists / signature blocks) are read on every opening.
  await page.evaluate(()=>{window.extraVariables=[{token:'{custom_field}',label:'Eigenes Feld',group:'Empfänger'}];});
  await page.locator('.jodit-container').nth(1).getByRole('button',{name:'{ } Variablen',exact:true}).click();
  assert.equal(await page.getByRole('button',{name:'Eigenes Feld {custom_field}',exact:true}).count(),1);
  await page.keyboard.press('Escape');
  await page.locator('dialog').waitFor({state:'detached'});
  await page.evaluate(()=>{window.extraVariables=[];});
  await page.locator('.jodit-container').nth(1).getByRole('button',{name:'{ } Variablen',exact:true}).click();
  assert.equal(await page.getByRole('button',{name:'Eigenes Feld {custom_field}',exact:true}).count(),0);
  await page.keyboard.press('Escape');
  await page.locator('dialog').waitFor({state:'detached'});
  await page.evaluate(()=>{
    const textarea=document.createElement('textarea');textarea.readOnly=true;
    textarea.dataset.editorVariables=JSON.stringify([{token:'{name}',label:'Name'}]);document.body.appendChild(textarea);
    const editor=Jodit.make(textarea,{readonly:true,disablePlugins:['source']});WenzelEditorVariables.jodit(editor,textarea);
  });
  assert.equal(await page.locator('.jodit-container').last().locator('[data-editor-variable-button]').count(),0);
  assert.deepEqual(errors,[]);
  console.log('editor_variables_browser_test: ok');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
