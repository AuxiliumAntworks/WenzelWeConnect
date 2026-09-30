'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
const root=path.resolve(__dirname,'..');
(async()=>{
  const html=execFileSync('php',['tests/support/price_request_conversation_page.php'],{cwd:root,encoding:'utf8'});
  const closedHtml=execFileSync('php',['tests/support/price_request_conversation_page.php','closed'],{cwd:root,encoding:'utf8'});
  const browser=await chromium.launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL||'chrome'});
  try {
    const page=await browser.newPage(), errors=[], posts=[], statusPosts=[];
    page.on('pageerror',error=>errors.push(error.message));
    await page.route('**/*',route=>{
      const url=new URL(route.request().url());
      if(url.pathname==='/') return route.fulfill({contentType:'text/html',body:html});
      if(url.pathname==='/system/offers/price-requests/conversation-status') {
        const post=Object.fromEntries(new URLSearchParams(route.request().postData()));
        statusPosts.push(post);
        return route.fulfill({contentType:'text/html',body:post.action==='complete'?closedHtml:html});
      }
      if(url.pathname==='/system/offers/price-requests/messages') {
        posts.push(Object.fromEntries(new URLSearchParams(route.request().postData())));
        return route.fulfill({contentType:'text/html',body:'<p role="status">Nachricht gespeichert.</p>'});
      }
      const file=path.join(root,'public',url.pathname);
      return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
    });
    for(const width of [1440,390,320]) {
      await page.setViewportSize({width,height:1000});
      await page.goto('http://conversation.test/');
      const section=page.locator('#rueckfragen'), input=page.getByLabel('Rückfrage oder Antwort');
      const mainColumn=page.locator('[class~="uk-width-2-3@m"]');
      assert.equal(await mainColumn.locator('#rueckfragen').count(),1,'Conversation belongs in the transport column');
      assert.deepEqual(await mainColumn.locator(':scope > .w-pr-panel').evaluateAll(els=>els.map(el=>el.querySelector('h3').textContent.trim())),['Transportdaten','Rückfragen an den Innendienst'],'Conversation immediately follows transport data');
      assert.equal(await section.getByLabel('Rückfragestatus',{exact:true}).innerText(),'Offen');
      assert.equal(await section.locator('li .w-pr-conversation__status').count(),0,'Messages do not infer individual question states');
      await page.locator('#editor-control .ce-paragraph[contenteditable=true]').waitFor();
      assert.equal(await input.isVisible(),true,'Required message textarea must remain visible with global EditorJS active');
      assert.equal(await section.locator('.w-editorjs-holder').count(),0,'Conversation must submit plain text');
      assert.equal(await section.locator('li').count(),3);
      assert.equal(await section.locator('.is-own').count(),2);
      assert.equal(await input.evaluate(el=>el.checkValidity()),false);
      await section.getByRole('button',{name:'Nachricht senden'}).click();
      assert.equal(posts.length,0,'Empty message must not submit');
      await section.getByRole('button',{name:'Rückfrage abschließen',exact:true}).click();
      await page.getByLabel('Rückfragestatus',{exact:true}).filter({hasText:'Abgeschlossen'}).waitFor();
      assert.equal(statusPosts.at(-1).action,'complete');
      assert.equal(statusPosts.at(-1).id,'18');
      assert.equal(statusPosts.at(-1).last_message_id,'3');
      assert.ok(statusPosts.at(-1)._csrf);
      assert.equal(posts.length,0,'Completion works independently of the empty required message field');
      assert.equal(await section.locator('.w-pr-conversation__form').count(),0,'Completed conversation must hide the entire reply form');
      assert.equal(await input.count(),0,'Completed conversation must not render the reply field');
      assert.equal(await section.locator('li').count(),3,'Completion retains the conversation history');
      assert.equal(await section.getByText('Zum Schreiben einer Nachricht ist die Berechtigung „Angebote bearbeiten“ erforderlich.').count(),0,'Completion must not show a missing-permission hint to editors');
      await section.getByRole('button',{name:'Rückfrage erneut öffnen',exact:true}).click();
      await page.getByLabel('Rückfragestatus',{exact:true}).filter({hasText:'Offen'}).waitFor();
      assert.equal(statusPosts.at(-1).action,'reopen');
      assert.equal(await input.isVisible(),true,'Reopening must restore the reply field');
      assert.equal(await section.getByRole('button',{name:'Nachricht senden'}).isVisible(),true,'Reopening must restore the send button');
      await input.fill('Danke, ist bestätigt.\nDisposition informiert.');
      const form=await section.locator('.w-pr-conversation__form').evaluate(el=>({data:Object.fromEntries(new FormData(el)),action:el.getAttribute('action'),valid:el.checkValidity()}));
      assert.equal(form.data.id,'18'); assert.equal(form.data.message,'Danke, ist bestätigt.\nDisposition informiert.');
      assert.ok(form.data._csrf); assert.equal(form.valid,true);
      assert.equal(form.action,'/system/offers/price-requests/messages');
      assert.equal(await input.getAttribute('maxlength'),'5000');
      assert.equal(await section.getByRole('link',{name:'Aktualisieren'}).getAttribute('href'),'/system/offers/price-requests/show?id=18#rueckfragen');
      assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'No horizontal overflow');
      await page.screenshot({path:`/private/tmp/price-request-conversation-${width}.png`,fullPage:true});
      await Promise.all([
        page.waitForURL('**/system/offers/price-requests/messages'),
        section.getByRole('button',{name:'Nachricht senden'}).click(),
      ]);
      assert.equal(await page.getByRole('status').innerText(),'Nachricht gespeichert.');
      assert.equal(posts.length,1,'Click must submit exactly one message');
      assert.equal(posts[0].id,'18');
      assert.equal(posts[0].message.replace(/\r\n/g,'\n'),'Danke, ist bestätigt.\nDisposition informiert.','Send text, not EditorJS JSON');
      assert.ok(posts[0]._csrf);
      posts.length=0;
    }
    assert.deepEqual(errors,[]);
    console.log('Price request conversation browser checks passed at 1440/390/320px.');
  } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
