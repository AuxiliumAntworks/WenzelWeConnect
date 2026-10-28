const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const {performance}=require('node:perf_hooks');
const scriptPath=process.argv[2]||path.join(__dirname,'../app/Resources/freight-converter/converter.js');
const original=scriptPath.includes('original');
let reads=0;const storage=new Map(), elements=new Map();
function element(id='') {
 if(!elements.has(id)) elements.set(id, {value:({delim:';',datefmt:'de',decsep:',',bom:'1',csvformat:'import'})[id]||'',checked:true,dataset:{storageScope:'weconnect.freight-converter.v1.3.7.',serverContext:'{}',owner:'7',tenant:'3'},textContent:'',innerHTML:'',classList:{add(){},remove(){},toggle(){}},setAttribute(){},addEventListener(){},querySelectorAll(){return []},querySelector(selector){return element(selector.slice(1))},insertAdjacentHTML(){},appendChild(){},remove(){},click(){}});
 return elements.get(id);
}
const context=vm.createContext({console,performance,TextDecoder,TextEncoder,Uint8Array,Blob,URL,setTimeout,clearTimeout,
 document:{getElementById:element,querySelector(){return element('root')},addEventListener(){},createElement:element,body:element('body')},
 window:{XLSX:{},localStorage:{getItem:k=>{reads++;return storage.get(k)||null},setItem:(k,v)=>storage.set(k,v),removeItem:k=>storage.delete(k)},addEventListener(){},alert(){},confirm(){return true}},
 pdfjsLib:{GlobalWorkerOptions:{}},atob:s=>Buffer.from(s,'base64').toString('binary')});
let code=fs.readFileSync(scriptPath,'utf8').replace(/^import .*;$/m,'');
if(!original)code=code.replace('initializeDatabase();\n','');
if(!original)code='const DEFAULT_TEMPLATES = '+fs.readFileSync(path.join(__dirname,'../app/Resources/freight-converter/templates.json'),'utf8')+';\n'+code;
vm.runInContext(code,context);
if(!original)vm.runInContext('databaseReady=true;saveOriginal=async function(){};scheduleSave=function(){};',context);
const run=s=>vm.runInContext(s,context);

run('for(var b=0;b<200;b++) gpMerken("QA Firma "+b, String(800000+b));');
const times=[];let totalReads=0;
for(let repeat=0;repeat<5;repeat++) { reads=0;const start=performance.now();run('for(var b=0;b<5000;b++) { if(gpNummer("QA Firma "+(b%200)).nr!==String(800000+b%200)) throw new Error("Mapping changed"); }');times.push(performance.now()-start);totalReads+=reads; }
times.sort((a,b)=>a-b);
console.log(JSON.stringify({source:original?'original':'integrated',lookupsPerRun:5000,storedMappings:200,repeats:5,medianMs:Math.round(times[2]*100)/100,storageReadsPerRun:totalReads/5}));
