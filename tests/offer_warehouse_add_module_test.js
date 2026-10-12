'use strict';
// Exercise the actual add event without a browser or production services.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const handlers = {};
const existing = [{open:true}, {open:false}, {open:true}];
let inserted = '';
const box = {
  querySelectorAll: () => existing,
  insertAdjacentHTML: (position, html) => { assert.equal(position, 'beforeend'); inserted = html; }
};
const definitions = {custom: {label:'Benutzerdefinierte Leistung', units:{box:'je Kiste'}}};
const document = {
  currentScript: {getAttribute: name => JSON.stringify(name === 'data-warehouse-definitions' ? definitions : {})},
  readyState:'loading',
  addEventListener: (name, callback) => { (handlers[name] ||= []).push(callback); },
  getElementById: id => id === 'warehouseModules' ? box : null,
  querySelectorAll: () => []
};
vm.runInNewContext(fs.readFileSync(__dirname + '/../public/assets/admin/offer-warehouse.js', 'utf8'), {document, window:{}});
handlers.click[0]({target:{closest: selector => selector === '[data-add-warehouse-module]' ? {} : null},preventDefault(){},stopPropagation(){}});
assert.deepEqual(existing.map(item => item.open), [false,false,false], 'Adding must close every existing module');
assert.match(inserted, /<details\b[^>]*data-warehouse-module\s+open>/, 'New module must open');
const type = inserted.match(/<select\b[^>]*name="warehouse_module_type\[\]"[^>]*>([\s\S]*?)<\/select>/);
assert.ok(type, 'Module type selector missing');
assert.match(type[0], /\brequired\b/, 'Explicit selection must be required');
assert.match(type[1], /<option value="" disabled selected>Bitte wählen<\/option>/);
assert.match(type[1], /<option value="custom">Benutzerdefinierte Leistung<\/option>/, 'Catalog choice must remain available but unselected');
assert.match(inserted, /name="warehouse_module_title\[\]" value=""/, 'Title must not inherit the first catalog entry');
assert.match(inserted, /name="warehouse_module_unit\[\]"[^>]*><option value="" selected>/, 'Unit must not inherit the first catalog entry');
assert.match(inserted, /data-warehouse-summary-title>Neues Modul</);
console.log('Warehouse add: all previous modules closed; new open with required empty type/title/unit; custom catalog preserved.');
