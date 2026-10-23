'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const modules = process.env.WECONNECT_DOM_MODULE_ROOT;
const moduleFile = part => modules ? path.join(modules, part) : part;
const {JSDOM} = require(moduleFile('jsdom'));
// jsdom lacks DataTransfer; use its real branded FileList so native FormData is tested.
const FileList = require(moduleFile('jsdom/lib/jsdom/living/generated/FileList.js'));
const utils = require(moduleFile('jsdom/lib/jsdom/living/generated/utils.js'));
const root = path.resolve(__dirname, '..');
function render(fixture, query = {}) {
    return execFileSync('php', ['-r', `$_GET=json_decode(${JSON.stringify(JSON.stringify(query))},true);require ${JSON.stringify(path.join(root, 'tests/support', fixture))};`], {encoding: 'utf8'});
}
function page(html, asset) {
    const dom = new JSDOM(html, {url: 'https://synthetic.invalid/import', runScripts: 'outside-only'}), w = dom.window;
    let sequence = 0; const revoked = [];
    w.URL.createObjectURL = () => `blob:synthetic-${++sequence}`;
    w.URL.revokeObjectURL = url => revoked.push(url);
    w.HTMLElement.prototype.scrollIntoView = function () {};
    w.DataTransfer = class {
        constructor() {
            this.files = FileList.create(w);
            this.items = {add: file => utils.implForWrapper(this.files).push(utils.implForWrapper(file))};
        }
    };
    w.eval(fs.readFileSync(path.join(root, 'public/assets/admin', asset), 'utf8'));
    return {dom, w, revoked};
}
function submit(w, form, button) {
    const event = new w.SubmitEvent('submit', {bubbles: true, cancelable: true, submitter: button});
    form.dispatchEvent(event); return event;
}
function pasteEvent(w, target, files = [], text = '') {
    const event = new w.Event('paste', {bubbles: true, cancelable: true});
    Object.defineProperty(event, 'clipboardData', {value: {
        getData: type => type === 'text/plain' ? text : '',
        items: [...(text ? [{kind: 'string', type: 'text/plain'}] : []), ...files.map(file => ({kind: 'file', type: file.type, getAsFile: () => file}))]
    }});
    target.dispatchEvent(event); return event;
}
const next = () => new Promise(resolve => setImmediate(resolve));
(async () => {
    const html = render('freight_matrix_ai_import_page.php');
    assert.match(html, /freight-matrix-ai-import\.js\?v=[a-f0-9]{16}/);
    const {dom, w, revoked} = page(html, 'freight-matrix-ai-import.js');
    const form = w.document.querySelector('[data-freight-ai-import]');
    const source = form.querySelector('[name="excel_matrix_data"]'), picker = form.querySelector('[name="freight_ai_file"]');
    const button = form.querySelector('[name="freight_ai_action"]'), direct = form.querySelector('[data-freight-ai-direct]');
    const paste = form.querySelector('[data-freight-ai-paste]'), remove = form.querySelector('[data-freight-ai-remove]');
    const status = form.querySelector('[data-freight-ai-message]'), progress = form.querySelector('[data-freight-ai-progress]');
    assert.equal(paste.hidden, false);
    source.value = 'PRIVATE-PASTED-EXCEL';
    assert.equal(pasteEvent(w, source, [], 'Plain text').defaultPrevented, false, 'Native text paste intercepted');
    const png = new w.File(['synthetic-image'], 'copy.png', {type: 'image/png'});
    const excel = 'AT\tZone 1\tZone 2\r\n1\t45,50\t60,00\r\n';
    for (const text of [excel, 'Single cell', ' \t\r\n']) {
        assert.equal(pasteEvent(w, source, [png], text).defaultPrevented, false, 'Excel text plus image intercepted as screenshot');
        assert.equal(picker.files.length, 0, 'Excel image selected instead of text');
        assert.equal(source.disabled, false, 'Excel target disabled');
        assert.equal(direct.disabled, false, 'Classic import disabled');
    }
    source.value = excel; // Native insertion is a browser action; jsdom does not implement it.
    const classicBody = new w.FormData(form, direct);
    assert.equal(classicBody.get('action'), 'import_offer_excel_matrix');
    assert.equal(classicBody.get('excel_matrix_data'), excel.replace(/\r\n/g, '\n'), 'Classic POST lost table/decimal text');
    assert.equal(classicBody.has('freight_ai_action'), false, 'Classic paste switched to AI');
    assert.equal(submit(w, form, direct).defaultPrevented, false);
    assert.equal(progress.hidden, true);
    source.value = 'PRIVATE-PASTED-EXCEL';
    assert.equal(pasteEvent(w, source, [png]).defaultPrevented, true);
    assert.equal(picker.files[0].name, 'Screenshot.png');
    assert.equal(source.value, 'PRIVATE-PASTED-EXCEL');
    assert.equal(source.disabled, true); assert.equal(direct.disabled, true);
    const image = form.querySelector('[data-freight-ai-preview]');
    image.dispatchEvent(new w.Event('load')); assert.equal(image.hidden, false);
    const body = new w.FormData(form, button);
    assert.equal(body.get('freight_ai_action'), 'recognize');
    assert.equal(body.has('excel_matrix_data'), false, 'Text forwarded with screenshot');
    assert.equal(body.get('freight_ai_file').name, 'Screenshot.png');
    assert.equal(body.get('freight_ai_file').size, png.size);
    const selected = picker.files[0];
    pasteEvent(w, paste, [png, png]); assert.equal(picker.files[0], selected, 'Multiple images partially staged');
    pasteEvent(w, paste, [new w.File([new Uint8Array(8 * 1024 * 1024 + 1)], 'big.png', {type: 'image/png'})]);
    assert.match(status.textContent, /8 MB/); assert.equal(picker.files[0], selected);
    pasteEvent(w, paste, [new w.File(['x'], 'evil.svg', {type: 'image/svg+xml'})]);
    assert.equal(picker.files[0], selected);
    remove.click(); assert.equal(picker.files.length, 0); assert.equal(source.disabled, false);
    assert.equal(source.value, 'PRIVATE-PASTED-EXCEL'); assert.equal(direct.disabled, false); assert.ok(revoked.length);
    assert.equal(pasteEvent(w, paste, [png], excel).defaultPrevented, true, 'Explicit screenshot target lost image behavior');
    assert.equal(picker.files[0].name, 'Screenshot.png');
    remove.click();
    let reads = 0;
    Object.defineProperty(w.navigator, 'clipboard', {configurable: true, value: {read: async () => {reads++;return [{types: ['text/html', 'image/png'], getType: async type => {assert.equal(type, 'image/png');return png;}}];}}});
    assert.equal(reads, 0, 'Background clipboard read');
    paste.click(); assert.equal(button.disabled, true); assert.equal(picker.disabled, true);
    await next(); assert.equal(reads, 1); assert.equal(picker.files[0].name, 'Screenshot.png');
    assert.equal(button.disabled, false); assert.equal(picker.disabled, false);
    Object.defineProperty(w.navigator, 'clipboard', {configurable: true, value: {read: async () => {throw new Error('permission denied');}}});
    paste.click(); await next(); assert.match(status.textContent, /⌘V.*Strg\+V/);
    assert.equal(picker.files.length, 1, 'Permission failure discarded selected image');
    const event = submit(w, form, button); assert.equal(event.defaultPrevented, false);
    assert.equal(progress.hidden, false); assert.equal(form.getAttribute('aria-busy'), 'true');
    assert.match(button.textContent, /KI-Erkennung läuft/);
    assert.equal(button.disabled, false, 'Action submitter disabled and lost from POST');
    assert.equal(new w.FormData(form, button).get('freight_ai_action'), 'recognize');
    assert.equal(submit(w, form, button).defaultPrevented, true, 'Duplicate submit not prevented');
    assert.equal(submit(w, form, direct).defaultPrevented, true, 'Direct import allowed during recognition');
    w.dispatchEvent(new w.Event('pageshow'));
    assert.equal(progress.hidden, true); assert.equal(form.hasAttribute('aria-busy'), false);
    assert.equal(button.hasAttribute('aria-disabled'), false); assert.equal(button.disabled, false);
    assert.equal(picker.files.length, 1); assert.equal(source.value, 'PRIVATE-PASTED-EXCEL');
    remove.click(); source.value = '';
    assert.equal(submit(w, form, button).defaultPrevented, true); assert.match(status.textContent, /Tabelle oder.*Screenshot/);
    assert.equal(progress.hidden, true);
    source.value = 'PLZ\t1\n1\t73,01';
    assert.equal(submit(w, form, direct).defaultPrevented, false); assert.equal(progress.hidden, true, 'Normal import captured');
    assert.equal(submit(w, form, button).defaultPrevented, false);
    assert.equal(new w.FormData(form, button).get('excel_matrix_data'), source.value);
    dom.window.close();

    const pv = page(render('freight_matrix_ai_page.php'), 'freight-matrix-ai-preview.js'), d = pv.w.document;
    const panel = d.querySelector('[data-freight-ai-prices]'), radios = panel.querySelectorAll('input[type="radio"]');
    assert.equal(radios[0].checked, true, 'VP preview does not open with shipment prices');
    const cell = panel.querySelectorAll('[data-freight-ai-price]')[2];
    assert.match(cell.textContent, /78,10/);
    radios[1].checked = true; radios[1].dispatchEvent(new pv.w.Event('change', {bubbles: true}));
    assert.match(cell.textContent, /39,05/);
    radios[0].checked = true; radios[0].dispatchEvent(new pv.w.Event('change', {bubbles: true}));
    assert.match(cell.textContent, /78,10/);
    const confirmation = d.querySelector('form');
    assert.equal(confirmation.querySelector('[name="freight_ai_price_display"]'), null, 'Display toggle changes confirmation');
    const confirmData = new pv.w.FormData(confirmation, confirmation.querySelector('button'));
    assert.equal(confirmData.get('freight_ai_action'), 'confirm');
    assert.equal(confirmData.has('excel_matrix_data'), false); assert.equal(confirmData.has('matrix_import_price_basis'), false);
    assert.equal(d.querySelector('[data-freight-ai-price-switch]').hidden, false);
    pv.dom.window.close();
    console.log('AI UI DOM: native clipboard/file POST, preserved text, local preview, size/types, permission fallback, pending/double-submit/back, default shipment display and view-only price switching passed');
})().catch(error => {console.error(error);process.exit(1);});
