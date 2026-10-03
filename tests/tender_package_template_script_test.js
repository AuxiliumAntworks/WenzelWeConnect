'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(__dirname + '/../public/assets/admin/tenant-tender-public-package.js', 'utf8');
async function run({legacy=false,valid=true,ok=true,resume=false}={}) {
  const selectors=['status','content','tenant','title','expires','hash','download',...(legacy?[]:['heading','body','notice'])];
  const nodes=Object.fromEntries(selectors.map(k=>[k,{hidden:k==='content',textContent:'',innerHTML:''}]));
  const root={dataset:{linkId:'7',csrf:'synthetic'},querySelector(s){return nodes[s.match(/data-public-package-(.+)\]/)[1]]??null;},setAttribute(k,v){this[k]=v;}};
  const data={ok,title:'Test',tenant_name:'Example',expires_label:'Tomorrow',package_sha256:'hash',download_url:'/tender/package-download?link=7',template:{heading:'Eigene Überschrift',button:'Herunterladen',body_html:'<p><b>Text</b></p>',notice_html:'<p>Hinweis</p>'}};
  let calls=0, cleaned=false;
  const document={title:'Default',querySelector(){return root;}};
  vm.runInNewContext(source,{document,URLSearchParams,location:{hash:resume?'':(valid?'#token='+'a'.repeat(64):'#token=invalid'),pathname:'/tender/package',search:'?link=7'},history:{replaceState(){cleaned=true;}},fetch:async()=>{calls++;return {ok,json:async()=>data};}});
  await new Promise(resolve=>setImmediate(resolve));
  return {root,nodes,calls,cleaned,document};
}
(async()=>{
  let r=await run();assert.equal(r.nodes.content.hidden,false);assert.equal(r.nodes.heading.textContent,'Eigene Überschrift');assert.equal(r.nodes.body.innerHTML,'<p><b>Text</b></p>');assert.equal(r.nodes.download.href,'/tender/package-download?link=7');assert.equal(r.document.title,'Eigene Überschrift · Kundenportal');assert.ok(r.cleaned);
  r=await run({legacy:true});assert.equal(r.nodes.content.hidden,false,'An open old page must remain usable during deployment');
  r=await run({valid:false});assert.equal(r.calls,0);assert.equal(r.nodes.content.hidden,true);
  r=await run({resume:true});assert.equal(r.calls,1);assert.equal(r.nodes.content.hidden,false,'Reload must ask server for existing session proof');
  r=await run({ok:false});assert.equal(r.nodes.content.hidden,true);assert.equal(r.root['data-public-package-error'],'1');
  console.log('Public template script: new and existing pages, token removal, missing/invalid authorization passed.');
})();
