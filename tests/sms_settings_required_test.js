'use strict';
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const source = fs.readFileSync(path.join(__dirname, '../public/assets/admin/sms-settings.js'), 'utf8');
for (const initial of ['alphanumeric', 'international']) {
    let change;
    const sender = {value: 'Keep this value', required: false};
    const type = {value: initial, addEventListener(event, handler) {assert.equal(event, 'change'); change = handler;}};
    vm.runInNewContext(source, {document: {getElementById: id => id === 'sms-sender' ? sender : type}});
    assert.equal(sender.required, initial === 'international');
    for (const selected of ['international', 'alphanumeric', 'international']) {
        type.value = selected; change();
        assert.equal(sender.required, selected === 'international');
        assert.equal(sender.value, 'Keep this value');
    }
}
vm.runInNewContext(source, {document: {getElementById: () => null}});
console.log('SMS sender requirement: initial state and selection changes passed; no value loss.');
