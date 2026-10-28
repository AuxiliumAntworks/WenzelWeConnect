import * as pdfjs from '/vendor/freight-converter/pdf-4.10.38.min.mjs';
const root=document.querySelector('[data-document-template]');
const {readField,propose,pdfPage,normalize}=await import(root.dataset.mappingModule);
pdfjs.GlobalWorkerOptions.workerSrc='/vendor/freight-converter/pdf.worker-4.10.38.min.mjs';
const $=id=>document.getElementById('document-'+id),form=root.querySelector('form'),definition=JSON.parse(root.dataset.definition),signed=JSON.parse(root.dataset.signed),keys=Object.keys(definition.regeln);
let source=null,sourceId=0,busy=false,sourceFailed=false;
function mark(key,message){const field=$(key==='customerId'?'customer-search':key),error=$(key==='customerId'?'customer-search-error':key+'-error');if(field)field.setAttribute('aria-invalid',message?'true':'false');if(error){error.textContent=message;error.hidden=!message;}}
function focusError(){const field=form.querySelector('[aria-invalid="true"]');if(field){field.scrollIntoView({block:'center'});field.focus({preventScroll:true});}}
function error(message){$('error').textContent=message;$('error').hidden=!message;}
function populateRules(){for(const key of keys){const r=definition.regeln[key];$('rule-'+key+'-art').value=['spalte','label'].includes(r.art)?'source':r.art;$('rule-'+key).value=r.wert;$('rule-'+key+'-zeilen').value=String(r.zeilen);}}
$('modus').value=definition.modus;populateRules();
function collect(){const d=structuredClone(definition);for(const key of ['name','signatur','auftraggeberGp','customerId'])d[key]=$(key).value;d.modus=$('modus').value;d.headerrow=Number($('headerrow').value);d.sheetIndex=Number($('sheetIndex').value);for(const key of keys){const art=$('rule-'+key+'-art').value;d.regeln[key]={typ:'vorlagenfeld',art:art==='source'?(d.quelle==='excel'?'spalte':'label'):art,wert:$('rule-'+key).value,zeilen:Number($('rule-'+key+'-zeilen').value)};}return d;}
function context(d){if(!source)return null;if(source.kind==='pdf')return {kind:'pdf',pg:d.modus==='seite'?source.pages[0]:{lines:source.pages.flatMap(p=>p.lines)}};const grid=source.sheets[d.sheetIndex-1]?.grid||[];return {kind:'excel',headers:grid[d.headerrow-1]||[],row:grid[d.headerrow]||[]};}
function candidates(d){if(!source)return [];if(source.kind==='excel')return (source.sheets[d.sheetIndex-1]?.grid[d.headerrow-1]||[]).map(String).filter(Boolean);return [...new Set(source.pages.flatMap(p=>p.lines.flatMap(l=>l.cells.map(c=>c.t.split(':')[0].trim()))))].filter(s=>s.length>1&&s.length<=150).slice(0,500);}
function preview(){const d=collect(),ctx=context(d);for(const key of keys){const rule=d.regeln[key];$('preview-'+key).textContent=readField(rule,ctx||{})||'—';$('origin-'+key).textContent=rule.art==='leer'?'Nicht verwendet':rule.art==='fest'?'Fester Wert':'Aus Import';$('rule-'+key).disabled=rule.art==='leer';if(rule.art==='leer')$('rule-'+key).value='';$('rule-'+key+'-zeilen').disabled=definition.quelle!=='pdf'||rule.art!=='label'||root.dataset.editable!=='1';}$('candidates').replaceChildren(...candidates(d).map(text=>{const option=document.createElement('option');option.value=text;return option;}));}
function suggest(){
  if(!source)return;
  if(source.kind==='excel'){
    let best=-1;
    source.sheets.forEach((sheet,si)=>sheet.grid.slice(0,100).forEach((row,ri)=>{const rules=propose(keys,row.map(String),source.kind),score=Object.values(rules).filter(r=>r.art!=='leer').length;if(score>best){best=score;$('headerrow').value=String(ri+1);$('sheetIndex').value=String(si+1);}}));
  }
  definition.regeln=propose(keys,candidates(collect()),source.kind);populateRules();
  if(!$('signatur').value){const ctx=context(collect()),company=readField(definition.regeln.auftraggeber,ctx)||readField(definition.regeln.ladestelle,ctx);if(/[a-zA-ZäöüÄÖÜß]{3}/.test(company))$('signatur').value=company.slice(0,500);}
  const count=Object.values(definition.regeln).filter(r=>r.art!=='leer').length;
  $('status').textContent=count+' von '+keys.length+' Feldzuordnungen vorgeschlagen. Frachtzahlernummer und Kundenverknüpfung bleiben separat prüfbar.';preview();
}
async function request(path,options){const res=await fetch('/system/tools/freight-converter/templates/document'+path,{credentials:'same-origin',cache:'no-store',redirect:'error',...options,headers:{'X-CSRF-Token':root.dataset.csrf,...options.headers}});const result=await res.json();if(!res.ok){const e=new Error(result.error||'Anfrage fehlgeschlagen.');e.fields=result.errors||{};throw e;}return result;}
async function read(file){
  if(!file.size||file.size>25*1024*1024)throw new Error('Je Datei sind maximal 25 MB erlaubt.');
  const ext=file.name.split('.').pop().toLowerCase();if(!['pdf','xlsx','xls','xlsm','csv','tsv'].includes(ext))throw new Error('Bitte ein PDF oder eine Excel-/CSV-Tabelle wählen.');
  const buffer=await file.arrayBuffer();
  if(ext==='pdf'){
    const task=pdfjs.getDocument({data:new Uint8Array(buffer),isEvalSupported:false,enableScripting:false,disableAutoFetch:true});
    try {const pdf=await task.promise;if(pdf.numPages>500)throw new Error('PDF überschreitet 500 Seiten.');const pages=[];let chars=0;
      for(let i=1;i<=pdf.numPages;i++){const p=await pdf.getPage(i);try{const page=pdfPage(await p.getTextContent());chars+=page.lines.reduce((sum,l)=>sum+l.text.length,0);if(chars>2*1024*1024)throw new Error('Das Dokument enthält zu viel Text. Bitte ein kleineres Beispiel wählen.');pages.push(page);}finally{p.cleanup();}}
      if(!chars)throw new Error('Das PDF enthält keinen auslesbaren Text. Bitte ein Dokument mit Textschicht verwenden.');return {kind:'pdf',pages};
    }finally{await task.destroy();}
  }
  const workbook=window.XLSX.read(buffer,{type:'array',cellDates:false,sheetRows:101,cellHTML:false,cellFormula:false});
  if(workbook.SheetNames.length>50)throw new Error('Bitte ein Beispiel mit höchstens 50 Tabellenblättern wählen.');
  const sheets=workbook.SheetNames.map(name=>{const sheet=workbook.Sheets[name];if(sheet['!ref']&&window.XLSX.utils.decode_range(sheet['!ref']).e.c>=200)throw new Error('Bitte ein Beispiel mit höchstens 200 Spalten wählen.');return {name,grid:window.XLSX.utils.sheet_to_json(sheet,{header:1,defval:'',raw:false}).slice(0,101)};});
  if(!sheets.some(s=>s.grid.length))throw new Error('Die Tabelle enthält keine Daten.');return {kind:'excel',sheets};
}
const customer=$('customer-search'),customerId=$('customerId');
if(window.WenzelCompanyPicker){const picker=window.WenzelCompanyPicker.mount({input:customer,value:customerId,label:'Kunde aus WeConnect',initial:JSON.parse(customerId.dataset.customerInitial),canClear:!customer.readOnly,search:async(q,signal)=>{const res=await fetch('/system/tools/freight-converter/templates/customers?q='+encodeURIComponent(q),{credentials:'same-origin',cache:'no-store',signal});if(!res.ok)throw new Error('Kundensuche fehlgeschlagen.');return (await res.json()).items;},onSelect:()=>mark('customerId',''),onClear:()=>mark('customerId','')});const help=document.createElement('div'),hint=picker.root.querySelector('.wc-company-picker__hint'),fieldError=$('customer-search-error');help.append(picker.selected,hint,fieldError);picker.root.append(help);customer.setAttribute('aria-describedby',hint.id+' '+fieldError.id);}
if(root.dataset.editable==='1'){
  $('file').addEventListener('change',async()=>{
    const file=$('file').files[0];if(!file||busy)return;busy=true;sourceFailed=true;$('save').disabled=true;$('file').disabled=true;$('propose').disabled=true;error('');mark('file','');$('status').textContent='Dokument wird gelesen …';
    try {
      const parsed=await read(file);const uploaded=await request('/upload',{method:'POST',headers:{'X-Converter-Context':JSON.stringify(signed),'X-File-Name':encodeURIComponent(file.name)},body:file});
      source=parsed;sourceId=uploaded.id;sourceFailed=false;const changedKind=definition.quelle!==source.kind;definition.quelle=source.kind;$('quelle').value=source.kind==='pdf'?'PDF':'Excel / Tabelle';
      if(!$('name').value)$('name').value=file.name.replace(/\.[^.]+$/,'').slice(0,500);
      $('source').hidden=false;$('source-text').textContent=source.kind==='pdf'?source.pages.flatMap(p=>p.lines.map(l=>l.text)).slice(0,100).join('\n'):source.sheets.map((s,i)=>(i+1)+'. '+s.name+'\n'+s.grid.slice(0,12).map(r=>r.join(' | ')).join('\n')).join('\n\n');
      if(root.dataset.revision==='0'||changedKind)suggest();else {$('status').textContent='Dokument gespeichert. Vorschau mit den bestehenden Zuordnungen.';preview();}
      $('propose').disabled=false;
    }catch(e){mark('file',e.message);error(e.message);$('status').textContent='';focusError();}finally{busy=false;$('save').disabled=false;$('file').disabled=false;if(source)$('propose').disabled=false;}
  });
  $('propose').addEventListener('click',suggest);
  form.addEventListener('input',event=>{if(event.target.id)mark(event.target.id.replace(/^document-/,''),'');preview();});
  form.addEventListener('change',preview);
  form.addEventListener('submit',async event=>{
    event.preventDefault();if(busy)return;error('');const d=collect();let invalid=false;
    for(const field of form.querySelectorAll('[aria-invalid="true"]'))field.setAttribute('aria-invalid','false');for(const hint of form.querySelectorAll('.wc-field__error'))hint.hidden=true;
    const fail=(key,message)=>{invalid=true;mark(key,message);};
    if(sourceFailed||(!sourceId&&root.dataset.revision==='0'))fail('file','Bitte ein Beispieldokument hochladen.');
    for(const key of ['name','signatur'])if(!d[key].trim())fail(key,'Bitte dieses Feld ausfüllen.');
    if(d.auftraggeberGp&&!/^\d{3,12}$/.test(d.auftraggeberGp))fail('auftraggeberGp','Bitte 3 bis 12 Ziffern eingeben oder das Feld leer lassen.');
    if(customer.value.trim()&&!d.customerId)fail('customerId','Bitte einen Kunden aus der Trefferliste auswählen oder das Suchfeld leeren.');
    for(const [key,max] of [['headerrow',100],['sheetIndex',50]])if(!Number.isInteger(d[key])||d[key]<1||d[key]>max)fail(key,'Bitte eine gültige Position zwischen 1 und '+max+' wählen.');
    for(const key of keys)if(d.regeln[key].art!=='leer'&&!d.regeln[key].wert.trim())fail('rule-'+key,'Bitte die Quelle oder den festen Wert eintragen.');
    if(invalid){focusError();return;}
    busy=true;$('save').disabled=true;
    try{const result=await request('',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({signed,definition:d,sourceId,customerSearch:customer.value})});location.assign(result.url);}
    catch(e){error(e.message);for(const [key,message] of Object.entries(e.fields||{}))mark(key,message);focusError();busy=false;$('save').disabled=false;}
  });
}

preview();
