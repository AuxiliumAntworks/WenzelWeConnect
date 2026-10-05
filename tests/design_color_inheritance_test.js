'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const listeners = {};
const label = {textContent:'#53B89B'};
const input = {value:'#445566',parentElement:{querySelector:()=>label},addEventListener:(name,fn)=>listeners[name]=fn,getAttribute:()=>null,closest:()=>null};
const source = fs.readFileSync(__dirname+'/../public/assets/admin/design-settings.js','utf8');
// Execute the production colour binding without a browser or unrelated file-picker APIs.
const binding = source.slice(source.indexOf("    document.querySelectorAll('.wc-color-input')"),source.indexOf('    function openHashSection'));
vm.runInNewContext(binding,{document:{querySelectorAll:()=>[input]}});
listeners.change();assert.equal(label.textContent,'#445566','Inherited colour label remained stale');
input.value='#53b89b';listeners.change();assert.equal(label.textContent,'#53B89B','Restored own colour label remained stale');
input.value='#112233';listeners.input();assert.equal(label.textContent,'#112233','Manual colour input no longer updates');
console.log('Colour labels follow input, inheritance and restored own values.');
