'use strict';
// Exercise the real shared script with minimal DOM boundaries; no browser or network.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const eu = 'AT BE BG HR CY CZ DK EE FI FR DE GR HU IE IT LV LT LU MT NL PL PT RO SK SI ES SE'.split(' ');
function field(value, checked = false, disabled = false) {
  return {value, checked, disabled, events:[], matches(s) { assert.equal(s, ':disabled'); return this.disabled; },
    dispatchEvent(e) { this.events.push([e.type, e.bubbles]); }};
}
function wrapper(fields, withButton = true) {
  const handlers = {};
  const input = {value:'', addEventListener(t, f) { handlers[t] = f; }, insertAdjacentElement() {}};
  const labels = fields.map(f => ({textContent:f.value, style:{}}));
  const button = {addEventListener(t,f) { handlers.click=f; }};
  const grid = {querySelectorAll(s) { return s === 'label' ? labels : fields; }};
  return {dataset:{}, fields, handlers, input, labels, querySelector(s) {
    return s === '.w-country-filter-input' ? input : s === '.w-country-checkbox-grid' ? grid : withButton ? button : null;
  }};
}
const main = wrapper([...eu.map(code=>field(code,code==='AT')),field('CH',true),field('GB'),field('NO')]);
const limited = wrapper([field('de'),field('FR',false,true),field('GB')]);
const other = wrapper([field('DE')],false);
const doc = {body:{},createElement() {return {};},querySelectorAll(s) {return s==='select'?[]:[main,limited,other];},
  addEventListener(t,f) {if(t==='DOMContentLoaded') this.ready=f;}};
vm.runInNewContext(fs.readFileSync(path.join(__dirname,'../public/assets/admin/country-select.js'),'utf8'),{
  document:doc,MutationObserver:class {observe(){}},Event:class {constructor(type,options){Object.assign(this,{type},options);}}
});
doc.ready();
assert.deepEqual(main.fields.filter(f=>f.checked).map(f=>f.value),['AT','CH'],'initial state must stay untouched');
main.input.value='DE'; main.handlers.input();
assert(main.labels.some(l=>l.style.display==='none'),'filter hides nonmatching labels');
main.handlers.click();
assert.deepEqual(main.fields.filter(f=>f.checked).map(f=>f.value),[...eu,'CH']);
for(const f of main.fields) assert.deepEqual(f.events,eu.includes(f.value)&&f.value!=='AT' ? [['input',true],['change',true]] : []);
main.handlers.click();
assert.equal(main.fields.find(f=>f.value==='DE').events.length,2,'repeat click must not toggle or emit duplicate changes');
main.fields.find(f=>f.value==='DE').checked=false;
main.handlers.click();
assert.equal(main.fields.find(f=>f.value==='DE').checked,true,'manually removed EU country can be selected again');
limited.handlers.click();
assert.deepEqual(limited.fields.map(f=>f.checked),[true,false,false],'available enabled EU fields only, lowercase supported');
assert.equal(other.fields[0].checked,false,'other country selectors remain unchanged');
assert.equal(other.handlers.click,undefined,'opt-in only');
console.log('EU checkbox selection: 27 states, filter, preservation, disabled/subset, events, repeat and opt-in passed.');
