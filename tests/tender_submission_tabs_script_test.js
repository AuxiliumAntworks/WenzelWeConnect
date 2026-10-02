'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(require('node:path').join(__dirname, '../public/assets/admin/tender-submission-tabs.js'), 'utf8');
function fixture(hash = '', withDocumentation = true) {
    const events = {};
    const documentation = withDocumentation ? { parent: null, channel: { value: 'other' }, querySelector() { return this.channel; }, values: { note: 'Unveränderte Eingabe', signature: 'signed' } } : null;
    const nav = { setAttribute() {}, addEventListener(name, callback) { events[name] = callback; } };
    const panels = ['download', 'portal', 'mail'].map(key => ({
        dataset: { submissionPanel: key }, hidden: false, setAttribute() {},
        append(node) { node.parent = this; }, closest() { return this; }
    }));
    const tabs = panels.map(panel => ({
        dataset: { submissionTab: panel.dataset.submissionPanel }, attributes: {}, classList: { toggle() {} },
        setAttribute(name, value) { this.attributes[name] = value; },
        getAttribute() { return '#tender-submission-' + this.dataset.submissionTab; },
        addEventListener(name, callback) { this[name] = () => callback({ preventDefault() {} }); }, focus() {}
    }));
    if (documentation) documentation.parent = panels[0];
    const root = {
        querySelectorAll(selector) { return selector === '[data-submission-tab]' ? tabs : panels; },
        querySelector(selector) { return selector === 'nav' ? nav : selector === '[data-submission-documentation]' ? documentation : null; },
        contains(panel) { return panels.includes(panel); }, closest() { return { open: true }; },
        addEventListener(name, callback) { events[name] = callback; }
    };
    const window = { location: { hash, search: '' }, addEventListener(name, callback) { events[name] = callback; } };
    vm.runInNewContext(source, { document: { querySelectorAll() { return [root]; }, getElementById(id) { return panels.find(panel => id === 'tender-submission-' + panel.dataset.submissionPanel); } }, window, URLSearchParams, history: { state: null, replaceState(_, __, value) { window.location.hash = value; } } });
    return { tabs, panels, documentation, events };
}
for (const hash of ['', '#tender-submission-download', '#tender-submission-portal']) {
    const f = fixture(hash);
    const original = f.documentation;
    assert.equal(original.parent.dataset.submissionPanel, hash.endsWith('portal') ? 'portal' : 'download');
    for (const key of ['portal', 'mail', 'download', 'portal', 'download']) {
        f.tabs.find(tab => tab.dataset.submissionTab === key).click();
        assert.equal(f.panels.find(panel => !panel.hidden).dataset.submissionPanel, key);
        if (key !== 'mail') {
            assert.equal(original.parent.dataset.submissionPanel, key);
            assert.equal(original.channel.value, key === 'portal' ? 'portal' : 'other');
        }
        assert.equal(f.documentation, original);
        assert.equal(original.values.note, 'Unveränderte Eingabe');
        assert.equal(original.values.signature, 'signed');
    }
    f.tabs[1].click();
    f.events.invalid({ target: { closest() { return original.parent; } } });
    assert.equal(f.panels[1].hidden, false);
}
const restricted = fixture('', false);
restricted.tabs[1].click();
assert.equal(restricted.panels[1].hidden, false);
assert.equal(restricted.documentation, null);
console.log('Submission tabs: shared form, initial/deep links, input identity, mail isolation, validation and absent form passed.');
