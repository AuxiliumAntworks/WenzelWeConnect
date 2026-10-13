const assert = require('node:assert/strict');
const {spawnSync} = require('node:child_process');
const path = require('node:path');
const vm = require('node:vm');
const root = path.resolve(__dirname, '..');
function render(size) {
  const php = `$contacts=[]; ob_start(); require 'tests/support/customer_contact_list_page.php'; ob_end_clean(); $pagination=['per_page'=>${size},'total'=>150,'page'=>1,'pages'=>6,'offset'=>0]; require 'app/Views/customer-contacts/index.php';`;
  const result = spawnSync('php', ['-r', php], {cwd: root, encoding:'utf8'});
  assert.equal(result.status, 0, result.stderr);
  assert.equal(result.stderr, '');
  const match = result.stdout.match(/<script id="w-customer-contacts-page-v1345">([\s\S]*?)<\/script>/);
  assert.ok(match, 'Actual PHP output must contain the page script');
  return match[1];
}
function harness(script) {
  const nodes = new Map();
  function node(id) {
    const handlers = {};
    return {value:'', innerHTML:`original ${id}`, textContent:`original ${id}`, hidden:true, handlers,
      addEventListener:(name,fn)=>{handlers[name]=fn;},
      classList:{add(){},remove(){}}, getAttribute:()=>id};
  }
  for(const id of ['customerContactLiveSearch','customerContactsTable','customerContactsBody','customerContactCount','customerContactEmpty','customerContactPaginationTop','customerContactPaginationBottom']) nodes.set(id,node(id));
  const buttons = ['all','active','inactive','archived'].map(node);
  const requests=[]; let timer; let reply={ok:true,items:[{id:7,customer_id:9,last_name:'Muster',first_name:'Anna',customer_name:'Testfirma'}],pagination:{total:1,page:1,pages:1,per_page:25,from:1,to:1}};
  const context = vm.createContext({
    document:{getElementById:id=>nodes.get(id),querySelectorAll:()=>buttons}, AbortController,
    window:{clearTimeout(){timer=null;},setTimeout(fn){timer=fn;return 1;}},
    fetch:(url,options)=>{requests.push({url,options});return Promise.resolve({ok:reply.ok,json:()=>Promise.resolve(reply)});}
  });
  vm.runInContext(script,context);
  async function flush(){if(timer){const fn=timer;timer=null;fn();}await new Promise(resolve=>setImmediate(resolve));}
  return {nodes,buttons,requests,flush,setReply(value){reply=value;}};
}
(async()=>{
  for(const size of [25,50,100,7]) {
    const h=harness(render(size));
    const input=h.nodes.get('customerContactLiveSearch');
    input.value='Müller & Partner';input.handlers.input();await h.flush();
    assert.equal(h.requests.length,1);
    const url=new URL(h.requests[0].url,'https://example.invalid');
    assert.equal(url.searchParams.get('q'),'Müller & Partner');
    assert.equal(url.searchParams.get('per_page'),String(size===7?25:size));
    assert.equal(url.searchParams.get('page'),'1');
    assert.equal(h.requests[0].options.headers.Accept,'application/json');
    assert.match(h.nodes.get('customerContactsBody').innerHTML,/Muster, Anna/);
    const firstSignal=h.requests[0].options.signal;
    h.buttons[3].handlers.click();await h.flush();
    assert.equal(new URL(h.requests.at(-1).url,'https://example.invalid').searchParams.get('status'),'archived');
    assert.equal(firstSignal.aborted,true);
    h.nodes.get('customerContactPaginationTop').handlers.click({target:{closest:()=>({disabled:false,getAttribute:()=> '2'})}});await h.flush();
    assert.match(h.requests.at(-1).url,/page=2&/);
    h.setReply({ok:true,items:[],pagination:{total:0,page:1,pages:1,per_page:25,from:0,to:0}});
    input.value='kein Treffer';input.handlers.input();await h.flush();
    assert.equal(h.nodes.get('customerContactEmpty').hidden,false);
    assert.equal(h.nodes.get('customerContactsBody').innerHTML,'');
    h.setReply({ok:false,reference:'SYNTHETIC-ERROR'});
    input.value='Serverfehler';input.handlers.input();await h.flush();
    assert.match(h.nodes.get('customerContactEmpty').textContent,/SYNTHETIC-ERROR/);
    input.value='';h.buttons[0].handlers.click();await h.flush();
    assert.equal(h.nodes.get('customerContactsBody').innerHTML,'original customerContactsBody');
    assert.equal(h.nodes.get('customerContactPaginationTop').innerHTML,'original customerContactPaginationTop');
    assert.equal(h.nodes.get('customerContactEmpty').hidden,true);
  }
  console.log('customer contact full rendered script: initialization, sizes, query, filters, pagination, abort, empty/error/reset passed');
})().catch(error=>{console.error(error);process.exitCode=1;});
