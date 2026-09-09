'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const code = fs.readFileSync(__dirname + '/../public/assets/admin/wemail-assignment.js', 'utf8');
function fixture(customerTarget = false, contactPicker = false) {
  const elements = {}, requests = [], timers = new Map(); let timerId = 0;
  class Element {
    constructor(id = '', text = '', value = '') { this.id=id;this.textContent=text;this.value=value;this.children=[];this.listeners={};this.hidden=false;this.attributes={}; }
    addEventListener(type, fn) { (this.listeners[type] ||= []).push(fn); }
    emit(type, extra = {}) { const event={target:this,preventDefault(){this.prevented=true;},...extra};for(const fn of this.listeners[type]||[])fn(event);return event; }
    replaceChildren(...children) { this.children=children;this.value=''; }
    appendChild(child) { this.children.push(child); }
    add(child) { this.children.push(child); }
    get options() { return this.children; }
    get selectedIndex() { return this.children.findIndex(child=>child.value===this.value); }
    get firstElementChild() { return this.children[0]; }
    getAttribute(key) { return this.attributes[key] || null; }
    setAttribute(key,value) { this.attributes[key]=value; }
    setCustomValidity(text) { this.validity=text; }
    reportValidity() { this.reported=true; }
    focus() { document.activeElement=this; }
    closest() { return form; }
    contains(target) { return Object.values(elements).includes(target); }
  }
  const form=new Element('form');
  const document={activeElement:null,getElementById:id=>elements[id]||null,createElement:()=>new Element(),addEventListener(){}};
  for(const id of ['weMailAssignmentPicker','assignCompanySearch','assignCompanyId','assignCompanyResults','assignCompanyStatus','assignCompanyClear',...(customerTarget?['assignCustomerTarget']:['assignLeadId','assignLeadSearch','assignLeadStatus','assignLeadMore'])])elements[id]=new Element(id);
  if(contactPicker&&!customerTarget){elements.assignContactId=new Element('assignContactId');elements.assignContactStatus=new Element('assignContactStatus');elements.assignContactId.add(new Element('', 'Bisherigen Ansprechpartner beibehalten',''));}
  elements.weMailAssignmentPicker.setAttribute('data-contact-addresses', JSON.stringify(['joerg@example.test']));
  elements.assignCompanyId.value='1';elements.assignCompanySearch.value='Müller';
  if(!customerTarget){elements.assignLeadId.add(new Element('', '#31 · Vorbelegt','31'));elements.assignLeadId.value='31';}
  function Option(text,value) { return new Element('',text,value); }
  vm.runInNewContext(code,{document,Option,URLSearchParams,fetch(url){return new Promise((resolve,reject)=>requests.push({url,resolve,reject}));},window:{setTimeout(fn){timers.set(++timerId,fn);return timerId;},clearTimeout(id){timers.delete(id);}}});
  return {elements,requests,document,form,flush(){const callbacks=[...timers.values()];timers.clear();callbacks.forEach(fn=>fn());}};
}
const settle=async()=>{for(let i=0;i<8;i++)await Promise.resolve();};
const reply=async(request,items,more=false)=>{request.resolve({ok:true,json:async()=>({ok:true,items,more})});await settle();};
(async()=>{
  const f=fixture(), e=f.elements;
  await reply(f.requests[0],[{id:40,name:'#40 · Neu'}]);
  assert.equal(e.assignLeadId.value,'31','Explicit preselection outside page retained');
  e.assignCompanySearch.value='Al';e.assignCompanySearch.emit('input');
  assert.equal(e.assignCompanyId.value,'');assert.equal(e.assignLeadId.value,'');
  f.flush();const old=f.requests.at(-1);
  e.assignCompanySearch.value='Öz';e.assignCompanySearch.emit('input');f.flush();const current=f.requests.at(-1);
  await reply(current,[{id:2,name:'Özlem <script>',subline:'Wien'}]);
  assert.equal(e.assignCompanyResults.children[0].textContent,'Özlem <script> · Wien','Names rendered as text');
  await reply(old,[{id:99,name:'Stale'}]);
  assert.equal(e.assignCompanyResults.children[0].textContent,'Özlem <script> · Wien','Stale company response ignored');
  e.assignCompanySearch.emit('keydown',{key:'ArrowDown'});
  assert.equal(f.document.activeElement,e.assignCompanyResults.children[0],'Keyboard reaches results');
  e.assignCompanyResults.children[0].emit('click');
  assert.equal(e.assignCompanyId.value,'2');assert.ok(f.requests.at(-1).url.includes('customer_id=2'));
  const oldLeads=f.requests.at(-1);
  e.assignCompanySearch.value='And';e.assignCompanySearch.emit('input');
  await reply(oldLeads,[{id:60,name:'Wrong previous company'}]);
  assert.equal(e.assignLeadId.options.length,1,'Company change invalidates pending lead response');
  f.flush();f.requests.at(-1).reject(new Error('offline'));await settle();
  assert.match(e.assignCompanyStatus.textContent,/nicht verfügbar/);
  assert.equal(f.form.emit('submit').prevented,true,'Cannot submit free text without selected company');
  e.assignCompanySearch.value='Firma';e.assignCompanySearch.emit('input');f.flush();
  await reply(f.requests.at(-1),[{id:3,name:'Firma'}]);e.assignCompanyResults.children[0].emit('click');
  await reply(f.requests.at(-1),[{id:70,name:'#70 · Lead'}],true);
  assert.equal(e.assignLeadId.value,'','Lead requires explicit selection');
  e.assignLeadId.value='70';e.assignLeadMore.emit('click');
  assert.ok(f.requests.at(-1).url.includes('page=2'));
  await reply(f.requests.at(-1),[{id:71,name:'#71 · Weiter'}]);
  assert.equal(e.assignLeadId.value,'70','Loading another page preserves chosen lead');
  const c=fixture(true);c.elements.assignCompanyClear.emit('click');
  assert.equal(c.elements.assignCustomerTarget.value,'','Clearing company clears document target');
  const fContact=fixture(false,true), ec=fContact.elements;
  await reply(fContact.requests[0],[]);
  async function chooseContactCompany(id) {
    ec.assignCompanySearch.value='Firma';ec.assignCompanySearch.emit('input');fContact.flush();
    await reply(fContact.requests.at(-1),[{id,name:'Firma '+id}]);
    ec.assignCompanyResults.children[0].emit('click');
    return fContact.requests.at(-1);
  }
  const oldContacts=await chooseContactCompany(2);
  assert.ok(oldContacts.url.includes('kind=contact'));
  const contacts=await chooseContactCompany(3);
  await reply(contacts,[{id:41,name:'Jörg Müller',email:'joerg@example.test'},{id:42,name:'Andere Person',email:'other@example.test'}]);
  assert.equal(ec.assignContactId.value,'41','Unique mail contact preselected');
  await reply(oldContacts,[{id:99,name:'Fremder Kontakt',email:'joerg@example.test'}]);
  assert.equal(ec.assignContactId.value,'41','Old company contact response ignored');
  ec.assignContactId.value='42';ec.assignLeadSearch.value='Lead';ec.assignLeadSearch.emit('input');
  assert.equal(ec.assignContactId.value,'42','Lead search preserves manual contact');
  const ambiguous=await chooseContactCompany(4);
  await reply(ambiguous,[{id:51,name:'Doppelt 1',email:'joerg@example.test'},{id:52,name:'Doppelt 2',email:'joerg@example.test'}]);
  assert.equal(ec.assignContactId.value,'','Ambiguous contact requires manual selection');
  const failed=await chooseContactCompany(5);failed.reject(new Error('offline'));await settle();
  assert.match(ec.assignContactStatus.textContent,/nicht geladen/);
  ec.assignCompanyClear.emit('click');assert.equal(ec.assignContactId.value,'','Company clearing also clears contact');
  console.log('wemail assignment browser tests passed');
})().catch(error=>{console.error(error);process.exitCode=1;});
