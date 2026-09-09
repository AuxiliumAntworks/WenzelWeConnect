'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(__dirname + '/../app/Views/customers/form.php', 'utf8');
const script = source.match(/<script id="w-customer-edit-layout-js-v1454">([\s\S]*?)<\/script>/)[1];
let invalidHandler;
const outer = {open:false, parentElement:null};
const inner = {open:false, parentElement:{closest:()=>outer}};
const calls = [];
const sales = {
  closest:()=>inner,
  focus(options) { assert.equal(inner.open,true); assert.equal(outer.open,true); calls.push('focus'); assert.equal(options.preventScroll,true); },
  scrollIntoView(options) { calls.push('scroll'); assert.equal(options.block,'center'); }
};
let firstInvalid = sales;
const form = {
  addEventListener(type, handler, capture) {
    if (type === 'invalid') { assert.equal(capture,true,'invalid must be captured before submit'); invalidHandler=handler; }
  },
  querySelector:()=>firstInvalid
};
const document = {
  getElementById:id=>id==='customerEditForm'?form:{children:[],replaceWith(){}},
  createElement:()=>({querySelectorAll:()=>[]})
};
vm.runInNewContext(script,{document,window:{location:{hash:''},addEventListener(){}}});
assert.equal(typeof invalidHandler,'function');
invalidHandler({target:sales,preventDefault(){throw Error('Native validation message must remain enabled');}});
assert.deepEqual(calls,['focus','scroll'],'Hidden invalid sales field must be revealed and focused');
calls.length=0;
inner.open=false;
firstInvalid={};
invalidHandler({target:sales});
assert.equal(inner.open,true,'Every invalid section must open');
assert.deepEqual(calls,[],'Later invalid fields must not steal focus from the first');
firstInvalid=sales;
invalidHandler({target:sales});
assert.deepEqual(calls,['focus','scroll'],'Repeated save attempts must still reveal the field');
console.log('customer form invalid reveal test passed');
