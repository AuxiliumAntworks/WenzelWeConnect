'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
function fixture() {
    const handlers = {}, rows = [], values = {}, status = {textContent: ''};
    let hit = null, submits = 0, navigation = '';
    function row(id, kind, group, allowed = [], category = '', terms = '0') {
        const classes = new Set();
        const r = {dataset: {serviceRow: String(id), serviceKind: kind, serviceGroup: String(group), serviceAllowed: JSON.stringify(allowed), serviceCategory: category, serviceTerms: terms, serviceTitle: 'Block '+id}, classList: {add: (...names)=>names.forEach(n=>classes.add(n)), remove: (...names)=>names.forEach(n=>classes.delete(n))}, classes};
        r.closest = ()=>r;
        r.handle = {dataset: {assignUrl:'/assign/'+id}, closest: selector=>selector==='[data-service-handle]'?r.handle:r, setPointerCapture:()=>{}, addEventListener:(event,fn)=>{r.key=fn;}};
        rows.push(r); return r;
    }
    const source = row(1,'block',0,['warehouse']);
    const legacy = row(2,'legacy-group',2);
    const managed = row(3,'group',3,[],'warehouse');
    const incompatible = row(4,'group',4,[],'piece_goods');
    const sibling = row(5,'block',2,[], '', '0');
    const terms = row(6,'block',2,[], '', '1');
    const form = {elements:{namedItem:k=>(values[k]??={value:''})}, requestSubmit:()=>submits++};
    const document = {querySelector:s=>s==='[data-service-group-form]'?form:s==='[data-service-group-status]'?status:null, querySelectorAll:s=>s==='[data-service-row]'?rows:rows.filter(r=>r.dataset.serviceKind!=='legacy-group').map(r=>r.handle), addEventListener:(name,fn)=>{handlers[name]=fn;}, elementFromPoint:()=>hit};
    vm.runInNewContext(fs.readFileSync(path.join(__dirname,'../public/assets/admin/offer-service-groups.js'),'utf8'),{document,location:{assign:url=>navigation=url},window:{innerHeight:900,scrollBy:()=>{}}});
    const event={pointerId:1,button:0,clientX:100,clientY:400,preventDefault:()=>{}};
    return {source,legacy,managed,incompatible,sibling,terms,status,values,get submits(){return submits;},get navigation(){return navigation;},down:r=>handlers.pointerdown({...event,target:r.handle}),move:r=>{hit=r;handlers.pointermove(event);},up:r=>{hit=r;handlers.pointerup(event);},escape:()=>handlers.keydown({key:'Escape'}),cancel:()=>handlers.pointercancel(),key:r=>r.key({key:'Enter',preventDefault:()=>{}})};
}
let f=fixture();f.down(f.source);f.move(f.legacy);assert(f.legacy.classes.has('is-drop-target'));f.up(f.legacy);assert.equal(f.submits,1);assert.equal(f.values.group_id.value,'2');assert.equal(f.values.before_id.value,'0');
f=fixture();f.down(f.source);f.move(f.incompatible);f.up(f.incompatible);assert.equal(f.submits,0);
f=fixture();f.down(f.source);f.move(f.sibling);f.up(f.sibling);assert.equal(f.values.before_id.value,'5');
f=fixture();f.down(f.source);f.move(f.terms);f.up(f.terms);assert.equal(f.submits,0);
f=fixture();f.down(f.source);f.move(f.legacy);f.escape();f.up(f.legacy);assert.equal(f.submits,0);assert(!f.legacy.classes.has('is-drop-target'));
f=fixture();f.down(f.source);f.move(f.legacy);f.cancel();f.up(f.legacy);assert.equal(f.submits,0);
f=fixture();f.down(f.source);f.move(f.legacy);f.up(null);assert.equal(f.submits,0,'Release outside must not use a stale target');
f=fixture();f.down(f.managed);f.move(f.legacy);f.up(f.legacy);assert.equal(f.submits,0,'Managed groups cannot be nested in legacy groups');
f=fixture();f.key(f.source);assert.equal(f.navigation,'/assign/1');
console.log('PASS: legacy drop, allowed categories, before-position, terms separation, Escape, pointercancel, release outside, no nested groups, keyboard alternative.');
