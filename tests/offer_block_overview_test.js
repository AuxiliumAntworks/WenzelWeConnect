'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm');
const row=id=>({id,hidden:false,contains:e=>e.id===id,scrollIntoView(){this.scrolled=true;}});
const rows={one:row('one'),two:row('two'),other:row('other'),terms:row('terms')};
const toggle=(id,controls)=>({dataset:{logisticsTitle:id},hidden:true,attrs:{'aria-controls':controls,'aria-expanded':'true'},events:{},getAttribute(k){return this.attrs[k];},setAttribute(k,v){this.attrs[k]=v;},addEventListener(k,f){this.events[k]=f;}});
const a=toggle('A','one two missing'),b=toggle('B','other');const events={},win={};
const location={hash:'',href:'https://example.test/offer?id=1',origin:'https://example.test',pathname:'/offer',search:'?id=1'};
vm.runInNewContext(fs.readFileSync(__dirname+'/../public/assets/admin/offer-block-overview.js','utf8'),{document:{querySelectorAll:()=>[a,b],getElementById:id=>rows[id],addEventListener:(k,f)=>events[k]=f},window:{addEventListener:(k,f)=>win[k]=f},location,URL});
assert.equal(a.hidden,false);assert.equal(rows.one.hidden,false);
a.events.click();assert.equal(a.attrs['aria-expanded'],'false');assert.equal(rows.one.hidden,true);assert.equal(rows.two.hidden,true);assert.equal(rows.other.hidden,false);assert.equal(rows.terms.hidden,false);
b.events.click();a.events.click();assert.equal(rows.one.hidden,false);assert.equal(rows.other.hidden,true);
a.events.click();location.hash='#one';win.hashchange();assert.equal(rows.one.hidden,false);assert.equal(rows.one.scrolled,true);assert.equal(rows.other.hidden,true);
a.events.click();events.click({target:{closest:()=>({href:location.href+'#one'})}});assert.equal(rows.one.hidden,false,'Same hash must reopen hidden row');
a.events.click();events.click({target:{closest:()=>({href:'https://elsewhere.test/offer?id=1#one'})}});assert.equal(rows.one.hidden,true,'External anchor must not change the view');
location.hash='#%';assert.doesNotThrow(()=>win.hashchange());
console.log('PASS: independent groups, all children, terms preserved, reopen, hash target, repeated anchor, external anchor and malformed hash.');

// Recreate the page after the existing POST/303 redirect, retaining tab storage.
function load(storage,offer='10',extra=false,hash='#offer-blocks'){
 const r={one:row('one'),two:row('two'),other:row('other'),added:row('added'),'offer-blocks':{dataset:{offerId:offer}}};
 const first=toggle('A','one two'+(extra?' added':'')),second=toggle('B','other');
 first.dataset.logisticsToggle='100';second.dataset.logisticsToggle='200';
 const ev={},context={document:{querySelectorAll:()=>[first,second],getElementById:id=>r[id],addEventListener:(k,f)=>ev[k]=f},window:{addEventListener(){}},location:{...location,hash},sessionStorage:storage,URL};
 vm.runInNewContext(fs.readFileSync(__dirname+'/../public/assets/admin/offer-block-overview.js','utf8'),context);
 return {r,first,second};
}
const memory=new Map(),storage={getItem:k=>memory.get(k)||null,setItem:(k,v)=>memory.set(k,v)};
let page=load(storage);page.first.events.click();assert.equal(page.r.one.hidden,true);
page=load(storage,'10',true);assert.equal(page.first.attrs['aria-expanded'],'false');assert.equal(page.r.added.hidden,true,'Newly dropped child must stay hidden');assert.equal(page.r.other.hidden,false);
page=load(storage,'11',true);assert.equal(page.r.one.hidden,false,'Other offer must retain its own state');
page=load(storage,'10');page.first.events.click();assert.equal(load(storage).r.one.hidden,false,'Explicit reopening must persist');
page.first.events.click();page=load(storage,'10',false,'#one');assert.equal(page.r.one.hidden,false,'Explicit child target remains reachable');
const blocked={getItem(){throw Error('blocked');},setItem(){throw Error('blocked');}};page=load(blocked);assert.doesNotThrow(()=>page.first.events.click());assert.equal(page.r.one.hidden,true);
page=load({getItem:()=>'{bad',setItem(){}});assert.equal(page.r.one.hidden,false);
page=load({getItem:()=>'{"100":true}',setItem(){}});assert.equal(page.r.one.hidden,false);
console.log('PASS: POST/reload state, new dropped child, offer isolation, reopening, explicit target, blocked and malformed storage.');
