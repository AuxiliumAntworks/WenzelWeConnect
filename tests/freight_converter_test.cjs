const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const {performance}=require('node:perf_hooks');
const scriptPath=process.argv[2]||path.join(__dirname,'../app/Resources/freight-converter/converter.js');
const original=scriptPath.includes('original');
const storage=new Map(), elements=new Map();
function element(id='') {
 if(!elements.has(id)) elements.set(id, {value:({delim:';',datefmt:'de',decsep:',',bom:'1',csvformat:'import'})[id]||'',checked:true,dataset:{storageScope:'weconnect.freight-converter.v1.3.7.',serverContext:'{}',owner:'7',tenant:'3'},textContent:'',innerHTML:'',classList:{add(){},remove(){},toggle(){}},setAttribute(){},addEventListener(){},querySelectorAll(){return []},querySelector(selector){return element(selector.slice(1))},insertAdjacentHTML(){},appendChild(){},remove(){},click(){}});
 return elements.get(id);
}
const context=vm.createContext({console,performance,TextDecoder,TextEncoder,Uint8Array,Blob,URL,setTimeout,clearTimeout,
 document:{getElementById:element,querySelector(){return element('root')},addEventListener(){},createElement:element,body:element('body')},
 window:{XLSX:{},localStorage:{getItem:k=>storage.get(k)||null,setItem:(k,v)=>storage.set(k,v),removeItem:k=>storage.delete(k)},addEventListener(){},alert(){},confirm(){return true}},
 pdfjsLib:{GlobalWorkerOptions:{}},atob:s=>Buffer.from(s,'base64').toString('binary')});
let code=fs.readFileSync(scriptPath,'utf8').replace(/^import .*;$/m,'');
if(!original)code=code.replace('initializeDatabase();\n','');
if(!original)code='const DEFAULT_TEMPLATES = '+fs.readFileSync(path.join(__dirname,'../app/Resources/freight-converter/templates.json'),'utf8')+';\n'+code;
vm.runInContext(code,context);
if(!original)vm.runInContext('databaseReady=true;saveOriginal=async function(){};scheduleSave=function(){};',context);
const run=s=>vm.runInContext(s,context);
(async()=>{
 if(!original){
  run('var gpTestTemplate=tplById("umicore-bleidispo"), gpTestRecord={__tpl:"umicore-bleidispo",__key:"f1#0",__sourceHash:"qa",auftraggeber:"Umicore NV"};');
  assert.equal(run('gpFuer(gpTestRecord).nr'),'400056');assert.equal(run('gpFuer(gpTestRecord).quelle'),'vorlage');
  const reviewed=run('reviewKey(gpTestRecord)');run('gpTestTemplate.auftraggeberGp="004567"');assert.equal(run('AUSGABE[spalte("Auftraggeber (Frachtzahler)")].f(gpTestRecord)'),'004567');assert.notEqual(run('reviewKey(gpTestRecord)'),reviewed);
  run('gpTestTemplate.auftraggeberGp=""');assert.equal(run('gpFuer(gpTestRecord)'),null,'Cleared template must not fall back to hard-coded Umicore mapping');
  run('gpMerken("Umicore NV","999888")');assert.equal(run('gpFuer(gpTestRecord).nr'),'999888','Personal correction preserved');
  run('delete gpCache[norm("Umicore NV")];gpTestTemplate.auftraggeberGp="400056";gpTestTemplate._legacyGpLookup=true');assert.equal(run('gpFuer(gpTestRecord).nr'),'400056');
  run('delete gpTestTemplate._legacyGpLookup');
  assert.equal(run('TEMPLATES.filter(t=>!t.test && Object.prototype.hasOwnProperty.call(t,"auftraggeberGp")).length'),23);
  run(`var savedTemplates=JSON.parse(JSON.stringify(TEMPLATES));`);
  for(const template of JSON.parse(run('JSON.stringify(TEMPLATES.filter(t=>!t.test))'))){
    const payer=template.fest?.auftraggeber||(template.regeln?.auftraggeber?.typ==='fest'?template.regeln.auftraggeber.wert:'Unbekannter Kunde');
    context.gpCase={__tpl:template.id,auftraggeber:payer,__key:'qa#0'};
    if(template.auftraggeberGp)assert.equal(run('gpFuer(gpCase).nr'),template.auftraggeberGp,template.id+' default');
    run('tplById(gpCase.__tpl).auftraggeberGp="001234"');
    assert.equal(run('AUSGABE[12].f(gpCase)'),'001234',template.id+' configurable export');
    run('tplById(gpCase.__tpl).auftraggeberGp=""');
    if(template.fest?.auftraggeber||template.regeln?.auftraggeber?.typ==='fest')assert.equal(run('gpFuer(gpCase)'),null,template.id+' explicit empty');
  }
  run('TEMPLATES=savedTemplates;var transRecord={__tpl:"transporeon",auftraggeber:"MM Service GmbH",__gp:gpRegel("MM Service GmbH","Mayr-Melnhof Holz")};');
  assert.equal(run('gpFuer(transRecord).nr'),'301975','Dynamic special rule preserved when field empty');
  run('tplById("transporeon").auftraggeberGp="005555"');assert.equal(run('gpFuer(transRecord).nr'),'005555','Configured dynamic template overrides special mapping');
  run('tplById("transporeon").auftraggeberGp=""');
  assert.equal(run('gpFuer({__tpl:"allgemein",auftraggeber:"Zellstoff Pöls AG"}).nr'),'300035','General name lookup preserved');
  assert.equal(run('AUSGABE[12].f({__tpl:"allgemein-excel",auftraggeber:"004444"})'),'004444','Explicit source number preserved');
  run(`var penggSavedFiles=FILES;FILES=[{kind:'excel',tplId:'pengg-excel',auto:true,grid:[['Auftr. Nr','Pos','Menge','Anlieferung'],['123456','1',1234,'28.10.2026']]}];
    var penggCtx={kind:'pdf',pg:{lines:[{text:'123456 1 1234',cells:[]}]},text:'',src:'synthetic.pdf'};
    var penggTestTemplate={id:'pengg-abholung',nachbearbeitung:'pengg',regeln:{auftraggeber:{typ:'fest',wert:'Pengg Austria GmbH'}}};
    tplById('pengg-excel').auftraggeberGp='007777';var penggRec=buildRecord(penggTestTemplate,penggCtx);penggRec.__tpl='pengg-abholung';`);
  assert.equal(run('penggRec.__gpTemplate'),'pengg-excel');assert.equal(run('gpFuer(penggRec).nr'),'007777','Matching supplement GP used');
  run(`penggCtx.pg.lines[0].text='999999 2 1234';var unmatched=buildRecord(penggTestTemplate,penggCtx);unmatched.__tpl='pengg-abholung';`);
  assert.equal(run('unmatched.__gpTemplate'),undefined);assert.equal(run('gpFuer(unmatched).nr'),'300094','Unmatched supplement cannot change payer');
  run('tplById("pengg-excel").auftraggeberGp="";FILES=penggSavedFiles;');

 }
 const invalid=run('parseDate("31.02.2026")');
 if(original){
   assert.equal(invalid.getMonth(),2); console.log('BEFORE reproduced: 31.02.2026 silently becomes '+run('fmtDate("31.02.2026","de")'));
   run('gpMerken("TRANSDANUBIA Speditionsgesellschaft m.b.H.","999999")');
   assert.notEqual(run('gpNummer("TRANSDANUBIA Speditionsgesellschaft m.b.H.").nr'),'999999');
   console.log('BEFORE reproduced: manual GP correction ignored by built-in mapping');
   let active=0,max=0;context.fakeAdd=async()=>{max=Math.max(max,++active);await new Promise(r=>setTimeout(r,10));active--};
   run('addOne=fakeAdd;renderAll=function(){};renderFiles=function(){};addFiles([{name:"a"}]);addFiles([{name:"b"}]);');
   await new Promise(r=>setTimeout(r,30));assert.equal(max,2);console.log('BEFORE reproduced: two import batches parse concurrently');return;
 }
 assert.equal(invalid,null);assert.equal(run('parseDate("2026-13-01")'),null);
 assert.equal(run('fmtDate("29.02.2024","de")'),'29.02.2024');
 assert.equal(run('fmtDate("31.02.2026","de")'),'31.02.2026','invalid source remains visible');
 assert.equal(run('fmtDate(46322,"iso")'),'2026-10-27');
 assert.equal(run('csvCell(\'Firma; "A"\\nB\',";")'),'"Firma; ""A""\nB"');
 run('gpMerken("TRANSDANUBIA Speditionsgesellschaft m.b.H.","999999")');
 assert.equal(run('gpNummer("TRANSDANUBIA Speditionsgesellschaft m.b.H.").nr'),'999999');
 assert.equal(storage.size,0,'converter never writes browser storage');
 assert.throws(()=>run('safeEntries(JSON.parse(\'{"__proto__":{"t":1}}\'),"history")'));
 assert.throws(()=>run('safeEntries({bad:{t:"yesterday"}},"history")'));
 assert.throws(()=>run('safeEntries({bad:{t:1,v:[]}},"history")'));
 const before=JSON.stringify([...storage]);
 context.badFile={text:async()=>'{"art":"wenzel-exportverlauf","eintraege":{"bad":{"t":1,"v":[]}}}'};
 await run('verlaufImportieren(badFile)');assert.equal(JSON.stringify([...storage]),before,'invalid history must not partially overwrite storage');
 let destroyed=0, cleaned=0;
 context.pdfjsLib.getDocument=options=>{assert.equal(options.isEvalSupported,false);return {promise:Promise.resolve({numPages:1,getPage:async()=>({getTextContent:async()=>({items:[]}),cleanup(){cleaned++}})}),destroy:async()=>destroyed++}};
 await run('readPdf(new ArrayBuffer(1))');assert.equal(destroyed,1);assert.equal(cleaned,1);
 context.pdfjsLib.getDocument=()=>({promise:Promise.reject(new Error('bad PDF')),destroy:async()=>destroyed++});
 await assert.rejects(()=>run('readPdf(new ArrayBuffer(1))'));assert.equal(destroyed,2);
 let active=0,maxActive=0,order=[];
 context.fakeAdd=async f=>{maxActive=Math.max(maxActive,++active);await new Promise(r=>setTimeout(r,5));order.push(f.name);active--};
 run('addOne=fakeAdd; renderAll=function(){};renderFiles=function(){}');
 await run('Promise.all([addFiles([{name:"first"}]),addFiles([{name:"second"}])])');
 assert.equal(maxActive,1);assert.deepEqual(order,['first','second']);
 console.log('Converter regressions: OK (dates, local timezone, CSV escaping, manual GP, database-backed memory, invalid history, PDF cleanup, queued imports)');
})().catch(e=>{console.error(e);process.exitCode=1});
