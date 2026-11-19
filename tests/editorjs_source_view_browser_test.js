'use strict';
// Nutzerauftrag 12.11.2026: Jeder Editor.js-Editor lässt sich auf eine bearbeitbare
// HTML-Quelltextansicht umschalten; gespeichert wird weiterhin Editor.js-JSON.
const assert = require('node:assert/strict');
const path = require('node:path');
const {chromium} = require('playwright');
const {execFileSync} = require('node:child_process');
const root = path.join(__dirname, '..');
const shots = process.env.EDITOR_SOURCE_SHOTS || '/tmp';

const initial = {blocks: [
  {type: 'paragraph', data: {text: 'Hallo <b>fett</b> und <i>kursiv</i> <small>klein</small> <a href="https://example.com/a?b=1&amp;c=2">Link</a><br>Zeile 2 &amp; mehr'}},
  {type: 'header', data: {text: 'Überschrift', level: 3}},
  {type: 'list', data: {style: 'unordered', meta: {}, items: [
    {content: 'Eins', meta: {}, items: [{content: 'Eins.a', meta: {}, items: []}]},
    {content: 'Zwei {company.name}', meta: {}, items: []}
  ]}}
]};

(async () => {
  const browser = await chromium.launch({headless: true, ...(process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE ? {executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE} : {})});
  try {
    for (const width of [1280, 390]) {
      const page = await browser.newPage({viewport: {width, height: 900}});
      const errors = [];
      page.on('pageerror', e => errors.push(e.message));
      await page.setContent(`<html lang="de"><body class="wc-design-system"><main class="uk-container"><form>
        <div data-editor-variables='[{"token":"{company.name}","label":"Unternehmen","group":"Unternehmen"}]'>
          <label for="body">Einleitung</label><textarea id="body" name="body" class="uk-textarea"></textarea>
        </div>
        <label for="plain">Ohne Variablen</label><textarea id="plain" name="plain" class="uk-textarea"></textarea>
        <label for="locked">Geerbt</label><textarea id="locked" name="locked" class="uk-textarea" data-mail-template-inherited></textarea>
        <button type="submit">Speichern</button></form></main></body></html>`);
      for (const file of ['vendor/uikit/uikit.min.css', 'assets/admin/admin-pro.css', 'assets/design-system/wc-design-system.css', 'assets/admin/editor-variables.css']) {
        await page.addStyleTag({path: path.join(root, 'public', file)});
      }
      await page.evaluate(data => {
        document.getElementById('body').value = JSON.stringify(data);
        document.getElementById('plain').value = 'Nur Text';
        document.getElementById('locked').value = 'Gesperrt';
      }, initial);
      for (const file of ['vendor/editorjs/editorjs.umd.js', 'vendor/editorjs/header.umd.js', 'vendor/editorjs/list.umd.js', 'assets/admin/editor-variables.js', 'assets/admin/editorjs-init.js']) {
        await page.addScriptTag({path: path.join(root, 'public', file)});
      }
      await page.evaluate(() => document.dispatchEvent(new Event('DOMContentLoaded')));
      await page.evaluate(() => Promise.all(['body', 'plain', 'locked'].map(id => document.getElementById(id)._wenzelEditorJS.isReady)));
      const save = id => page.evaluate(id => document.getElementById(id)._wenzelEditorJS.save(), id);
      const holder = id => page.locator(`#${id} + .w-editorjs-holder`);
      const before = await save('body');

      // Toggle sits at the right end of the shared editor bar, also without variables.
      for (const id of ['body', 'plain']) {
        const toggle = holder(id).getByRole('button', {name: 'Quelltext (HTML) anzeigen'});
        assert.equal(await toggle.count(), 1, id);
        const [bar, btn] = await Promise.all([holder(id).locator('.w-editor-variable-toolbar').boundingBox(), toggle.boundingBox()]);
        assert.ok(Math.abs((bar.x + bar.width) - (btn.x + btn.width)) <= 14, `${id} toggle right: ${JSON.stringify([bar, btn])}`);
        assert.ok(btn.y >= bar.y && btn.y + btn.height <= bar.y + bar.height, `${id} toggle inside bar`);
      }
      assert.equal(await holder('body').locator('.w-editor-variable-toolbar').count(), 1, 'one shared bar');
      // Read-only editors have no toggle until they become editable.
      assert.equal(await holder('locked').locator('[data-editor-source-toggle]').count(), 0);
      await page.screenshot({path: `${shots}/editor-source-editor-${width}.png`, fullPage: true});

      // Open source view.
      await holder('body').getByRole('button', {name: 'Quelltext (HTML) anzeigen'}).click();
      const area = holder('body').locator('.w-editor-source');
      await area.waitFor();
      const source = await area.innerText();
      assert.equal(source, [
        '<p>Hallo <b>fett</b> und <i>kursiv</i> <small>klein</small> <a href="https://example.com/a?b=1&amp;c=2">Link</a><br>Zeile 2 &amp; mehr</p>',
        '<h3>Überschrift</h3>',
        '<ul>',
        '  <li>Eins',
        '    <ul>',
        '      <li>Eins.a</li>',
        '    </ul>',
        '  </li>',
        '  <li>Zwei {company.name}</li>',
        '</ul>'
      ].join('\n'));
      assert.equal(await holder('body').locator('.codex-editor').isVisible(), false);
      assert.equal(await holder('body').getByRole('button', {name: 'Editoransicht anzeigen'}).getAttribute('aria-pressed'), 'true');
      assert.equal(await holder('body').locator('[data-editor-variable-button]').isDisabled(), true, 'variables disabled in source view');
      assert.equal(await page.evaluate(() => document.activeElement.classList.contains('w-editor-source')), true);
      await page.screenshot({path: `${shots}/editor-source-html-${width}.png`, fullPage: true});

      // Back without changes keeps the stored data identical.
      await holder('body').getByRole('button', {name: 'Editoransicht anzeigen'}).click();
      await area.waitFor({state: 'detached'});
      assert.deepEqual((await save('body')).blocks, before.blocks);
      assert.equal(await holder('body').locator('[data-editor-variable-button]').isDisabled(), false, 'variables enabled again');
      assert.equal(await holder('body').locator('.w-editor-source-status').innerText(), '');

      // Edit the source: supported markup becomes blocks, the rest is reported.
      await holder('body').getByRole('button', {name: 'Quelltext (HTML) anzeigen'}).click();
      await area.waitFor();
      await area.evaluate(el => {
        el.focus();
        const sel = getSelection(); sel.selectAllChildren(el); sel.collapseToEnd();
      });
      await page.keyboard.press('Enter');
      await page.keyboard.type('<p><strong>Neu</strong> <u>unter</u> <em>strich</em><script>alert(1)</script> <a href="javascript:alert(1)">böse</a></p>');
      await page.keyboard.press('Enter');
      await page.keyboard.type('<h1>Titel</h1><ol start="3"><li>Drei</li></ol><div>Freier Text</div>');
      await holder('body').getByRole('button', {name: 'Editoransicht anzeigen'}).click();
      await area.waitFor({state: 'detached'});
      const edited = await save('body');
      assert.deepEqual(edited.blocks.slice(0, 3).map(b => b.data), before.blocks.map(b => b.data));
      assert.deepEqual(edited.blocks.slice(3).map(b => [b.type, b.data]), [
        ['paragraph', {text: '<b>Neu</b> unter <i>strich</i> böse'}],
        ['header', {text: 'Titel', level: 2}],
        ['list', {style: 'ordered', meta: {start: 3, counterType: 'numeric'}, items: [{content: 'Drei', meta: {}, items: []}]}],
        ['paragraph', {text: 'Freier Text'}]
      ]);
      const status = await holder('body').locator('.w-editor-source-status').innerText();
      for (const part of ['<u>', '<script>', 'a ohne gültiges Linkziel', 'h1 als h2', '<div>']) assert.ok(status.includes(part), status);
      assert.equal(await page.evaluate(() => document.getElementById('body').value === JSON.stringify(JSON.parse(document.getElementById('body').value))), true);
      await page.screenshot({path: `${shots}/editor-source-status-${width}.png`, fullPage: true});

      // Plain-text paste is inserted verbatim (no clipboard cleaning of HTML source).
      await holder('plain').getByRole('button', {name: 'Quelltext (HTML) anzeigen'}).click();
      const plainArea = holder('plain').locator('.w-editor-source');
      await plainArea.waitFor();
      assert.equal(await plainArea.innerText(), '<p>Nur Text</p>');
      await plainArea.evaluate(el => {
        el.focus(); getSelection().selectAllChildren(el);
        const data = new DataTransfer(); data.setData('text/plain', '<p>Eingefügt</p>\n<p>Zweiter\tAbsatz</p>');
        el.dispatchEvent(new ClipboardEvent('paste', {clipboardData: data, bubbles: true, cancelable: true}));
      });
      assert.equal(await plainArea.innerText(), '<p>Eingefügt</p>\n<p>Zweiter\tAbsatz</p>');

      // Submitting while the source view is open stores the source edits.
      await page.evaluate(() => { HTMLFormElement.prototype.submit = function () { window.submitted = Object.fromEntries(new FormData(this)); }; });
      await page.getByRole('button', {name: 'Speichern', exact: true}).click();
      await page.waitForFunction(() => !!window.submitted);
      const submitted = await page.evaluate(() => window.submitted);
      assert.deepEqual(Object.keys(submitted).sort(), ['body', 'locked', 'plain'], 'source view adds no form field');
      assert.deepEqual(JSON.parse(submitted.plain).blocks.map(b => b.data.text), ['Eingefügt', 'Zweiter Absatz']);
      assert.deepEqual(JSON.parse(submitted.body).blocks.map(b => b.data), edited.blocks.map(b => b.data));
      const html = execFileSync('php', ['-r', `require 'app/Helpers/helpers.php'; echo editorjs_html(stream_get_contents(STDIN));`], {cwd: root, input: submitted.body, encoding: 'utf8'});
      assert.ok(html.includes('<b>Neu</b>') && html.includes('Freier Text') && !html.includes('script'), html);

      // Replacing content from other scripts closes an open source view without applying it.
      await holder('plain').getByRole('button', {name: 'Editoransicht anzeigen'}).click();
      await holder('plain').getByRole('button', {name: 'Quelltext (HTML) anzeigen'}).click();
      await plainArea.waitFor();
      await page.evaluate(() => document.getElementById('plain')._wenzelEditorJS.render({blocks: [{type: 'paragraph', data: {text: 'Von außen'}}]}));
      assert.equal(await plainArea.count(), 0);
      assert.equal(await holder('plain').locator('.codex-editor').isVisible(), true);
      assert.deepEqual((await save('plain')).blocks.map(b => b.data.text), ['Von außen']);

      // Read-only toggling: the source view closes and the toggle follows the state.
      await holder('plain').getByRole('button', {name: 'Quelltext (HTML) anzeigen'}).click();
      await plainArea.waitFor();
      await page.evaluate(() => document.getElementById('plain')._wenzelEditorJS.readOnly.toggle(true));
      assert.equal(await plainArea.count(), 0);
      assert.equal(await holder('plain').locator('[data-editor-source-toggle]').isHidden(), true);
      await page.evaluate(() => document.getElementById('plain')._wenzelEditorJS.readOnly.toggle(false));
      assert.equal(await holder('plain').locator('[data-editor-source-toggle]').isVisible(), true);
      await page.evaluate(() => document.getElementById('locked')._wenzelEditorJS.readOnly.toggle(false));
      assert.equal(await holder('locked').getByRole('button', {name: 'Quelltext (HTML) anzeigen'}).count(), 1);

      // Content without a source representation is not switched.
      await page.evaluate(() => document.getElementById('locked')._wenzelEditorJS.render({blocks: [{type: 'unknownTool', data: {x: 1}}]}));
      await holder('locked').getByRole('button', {name: 'Quelltext (HTML) anzeigen'}).click();
      await page.waitForFunction(() => document.querySelector('#locked + .w-editorjs-holder .w-editor-source-status').textContent !== '');
      assert.equal(await holder('locked').locator('.w-editor-source').count(), 0);

      // No horizontal overflow on narrow screens.
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true);
      assert.deepEqual(errors, []);
      await page.close();
    }
    console.log('editorjs_source_view_browser_test: OK');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exit(1); });
