'use strict';
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const source = fs.readFileSync(__dirname + '/../public/assets/admin/device-registration-request.js', 'utf8');
async function test() {
  let listener, received, pairing;
  const button = {disabled:false};
  const error = {hidden:true,textContent:''};
  const form = {action:'/system/device-requests/new',elements:{label:{value:'Bürogerät'}},
    querySelector(selector) { if (selector==='input[name="_csrf"]') return {value:'csrf-token'}; if (selector==='button[type="submit"]') return button; throw Error('Unexpected selector: '+selector); },
    addEventListener(name,fn) {assert.equal(name,'submit');listener=fn;}};
  const context = {document:{getElementById(id){return id==='device-request-form'?form:error;}},
    fetch:async (url,options)=>{received={url,options};return {ok:true,headers:{get:()=> 'application/json'},json:async()=>({ok:true,options:{challenge:'challenge'}})};},
    window:{wenzelDevicePairingStart:async (...args)=>{pairing=args;assert.equal(button.disabled,true);}}};
  vm.runInNewContext(source,context);
  await listener({preventDefault(){}});
  assert.equal(received.options.headers['X-CSRF-Token'],'csrf-token');
  assert.equal(JSON.parse(received.options.body).label,'Bürogerät');
  assert.equal(pairing[1],form.action);assert.equal(pairing[2],'csrf-token');assert.equal(button.disabled,false);
  context.fetch=async()=>({ok:false,headers:{get:()=> 'application/json'},json:async()=>({ok:false,error:'Zugriff verweigert'})});
  await listener({preventDefault(){}});assert.equal(error.textContent,'Zugriff verweigert');assert.equal(error.hidden,false);assert.equal(button.disabled,false);
  context.fetch=async()=>({ok:true,headers:{get:()=> 'text/html'}});
  await listener({preventDefault(){}});assert.match(error.textContent,/Sitzung ist abgelaufen/);assert.equal(button.disabled,false);
  console.log('device registration request JavaScript tests passed');
}
test().catch(e=>{console.error(e);process.exit(1);});
