(function () {
  'use strict';
  const form = document.getElementById('transportOrderForm');
  if (!form) return;
  const root = document.getElementById('transportOrder'), list = document.getElementById('transportParts');
  const initial = JSON.parse(document.getElementById('transportInitial').textContent);
  const csrf = form.querySelector('[name="_csrf"]').value;
  const parts = []; let next = 0, busy = false;
  const status = document.getElementById('transportStatus');
  const variables = [{token:'{customer.name}',label:'Kundenname'}, {token:'{transport.part_count}',label:'Anzahl Teilaufträge'}];
  function element(tag, cls, text) { const el=document.createElement(tag); if(cls) el.className=cls; if(text!==undefined) el.textContent=text; return el; }
  function message(text, error=false) {status.textContent=text; status.className=error?'transport-error uk-margin-bottom':'uk-margin-bottom';}
  function errorAt(target, text) {
    const visible = target.matches('select') ? target.parentElement.querySelector('input[role="combobox"]') || target : target;
    visible.setAttribute('aria-invalid','true');
    const field=visible.closest('.wc-field');
    const container=(visible.type==='file') ? field.querySelector('.wc-field__help') : (visible.matches('.transport-editor')?visible:(field || visible.parentElement));
    let hint=container.querySelector(':scope > .transport-error');
    if(!hint) {hint=element('div','transport-error'); hint.id='transport-error-'+(++next); if(visible.type==='file')container.prepend(hint);else container.append(hint);}
    hint.textContent=text; visible.setAttribute('aria-describedby',hint.id);
    return visible;
  }
  function clearError(target) {
    const field=target.matches('.transport-editor')?target:(target.closest('.wc-field') || target.parentElement);
    field.querySelectorAll('[aria-invalid]').forEach(el=>{el.removeAttribute('aria-invalid');el.removeAttribute('aria-describedby');});
    field.querySelectorAll('.transport-error').forEach(el=>el.remove());
  }
  function focusError(target) {
    const details=target.closest('details'); if(details) details.open=true;
    target.scrollIntoView({block:'center',behavior:'smooth'}); target.focus({preventScroll:true});
  }
  async function api(action, data) {
    data.set('_csrf',csrf);data.set('draft',root.dataset.draft);
    const response=await fetch('/transportauftrag/'+action,{method:'POST',body:data,credentials:'same-origin',headers:{Accept:'application/json'}});
    let result;try {result=await response.json();}catch (_) {throw new Error('Die Antwort konnte nicht verarbeitet werden. Bitte den Zugang und die Verbindung prüfen.');}
    if(!result.ok && result.message) throw new Error(result.message);
    return result;
  }
  function editor(parent, scope) {
    const wrap=element('div','transport-editor');wrap.tabIndex=-1;wrap.dataset.editorVariables=JSON.stringify(scope);
    const textarea=element('textarea');textarea.hidden=true;textarea.setAttribute('aria-label','Zusatzinformationen');wrap.append(textarea);
    const holder=element('div');wrap.append(holder);parent.append(wrap);
    if(!window.EditorJS) {message('Der Texteditor konnte nicht geladen werden. Bitte die Seite erneut öffnen.',true);throw new Error('Editor unavailable');}
    const instance=new window.EditorJS({holder,minHeight:100,placeholder:'Zusatzinformationen eingeben …',tools:{header:{class:window.Header,inlineToolbar:true,config:{levels:[2,3,4],defaultLevel:3}},list:{class:window.EditorjsList || window.List,inlineToolbar:true,config:{defaultStyle:'unordered'}}}});
    instance.isReady.then(()=>window.WenzelEditorVariables?.editorjs(instance,textarea,holder));
    return {instance,wrap,textarea,save:async()=>{await instance.isReady;return JSON.stringify(await instance.save());}};
  }
  const notes=editor(document.getElementById('transportNotes'),variables);
  function field(part,key,label) {
    const wrap=element('div','wc-field'), id='transport-'+part.ui+'-'+key;
    const caption=element('label','',label);caption.htmlFor=id;
    let input;
    if(key.endsWith('_country')) {
      input=element('select','uk-select');input.dataset.countrySelect='1';
      input.append(new Option('Bitte wählen',''));
      Object.entries(initial.countries).forEach(([value,text])=>{if(value) input.append(new Option(text,value));});
    } else {input=element('input','uk-input');input.type=key==='delivery_date'?'date':'text';input.maxLength=initial.limits[key] || 255;}
    input.id=id;if(key.startsWith('pickup_') || key.startsWith('delivery_') && key!=='delivery_date'){input.setAttribute('aria-required','true');caption.append(' *');}input.dataset.field=key;input.value='';input.addEventListener('input',()=>{if(input.value.trim() && input.validity.valid)clearError(input);part.review.checked=false;});input.addEventListener('change',()=>{if(input.value.trim() && input.validity.valid)clearError(input);part.review.checked=false;});
    wrap.append(caption,input);if(key==='reference')input.addEventListener('input',renumber);part.fields[key]=input;return wrap;
  }
  function renumber() {parts.forEach((p,i)=>{p.title.textContent='Teilauftrag '+(i+1)+(p.fields.reference.value?' · '+p.fields.reference.value:'');});document.getElementById('addTransportPart').disabled=parts.length>=20;}
  function addPart(stored=null) {
    const part={ui:++next,id:stored?.id || '',fields:{}};
    const details=element('details','wc-accordion');details.open=true;part.el=details;
    const summary=element('summary','wc-accordion__summary');const icon=element('span','wc-accordion__icon');icon.setAttribute('uk-icon','file-text');part.title=element('span','wc-accordion__title');const chevron=element('span','wc-accordion__chevron');chevron.setAttribute('uk-icon','chevron-down');summary.append(icon,part.title,chevron);
    const body=element('div','wc-accordion__body');details.append(summary,body);
    const docs=element('div','wc-form-grid transport-documents');part.documents={};
    ['order','delivery'].forEach(kind=>{
      const wrap=element('div','wc-field'), label=element('label','',kind==='order'?'CMR / Transportauftrag *':'Lieferschein *');
      const input=element('input','uk-input');input.type='file';input.setAttribute('aria-required','true');input.accept='application/pdf,.pdf';input.id='transport-'+part.ui+'-'+kind;label.htmlFor=input.id;
      const name=element('div','transport-document-name');const link=element('a','uk-button uk-button-text','Hochgeladenes PDF öffnen');link.target='_blank';link.rel='noopener';link.hidden=true;
      input.addEventListener('change',()=>{clearError(input);part.review.checked=false;});
      const info=element('div','wc-field__help');info.append(name,link);wrap.append(label,input,info);docs.append(wrap);part.documents[kind]={input,name,link};
    });body.append(docs);
    const actions=element('div','transport-part-actions');const upload=element('button','uk-button uk-button-default','Dokumente hochladen und auslesen');upload.type='button';const remove=element('button','uk-button uk-button-text','Teilauftrag entfernen');remove.type='button';actions.append(upload,remove);body.append(actions);
    const warnings=element('div','transport-warning');warnings.hidden=true;body.append(warnings);part.warnings=warnings;
    const addresses=element('div','wc-form-grid transport-addresses');
    for(const prefix of ['pickup','delivery']) {
      const group=element('section','transport-address');
      group.append(element('h3','',prefix==='pickup'?'Lieferantenadresse / Abholung':'Lieferadresse / Zustellung'));
      for(const suffix of ['company','street','zip','city','country']) group.append(field(part,prefix+'_'+suffix,initial.labels[prefix+'_'+suffix]));
      addresses.append(group);
    }
    body.append(addresses);
    const meta=element('div','wc-form-grid');['reference','delivery_date','goods'].forEach(key=>meta.append(field(part,key,initial.labels[key])));body.append(meta);
    body.append(element('h3','','Zusatzinformationen zum Teilauftrag'));
    list.append(details);part.editor=editor(body,[...variables,{token:'{order.reference}',label:'Auftrags-/Belegnummer'}]);
    const reviewed=element('div','wc-field');const label=element('label','transport-review');part.review=element('input','uk-checkbox');part.review.type='checkbox';part.review.id='transport-'+part.ui+'-reviewed';part.review.addEventListener('change',()=>clearError(part.review));label.append(part.review,element('span','','Ich habe die Angaben sowie die Zuordnung von Auftragsdokument und Lieferschein geprüft.'));reviewed.append(label);body.append(reviewed);
    function received(data, preserveFields=false) {
      part.id=data.id;part.review.checked=false;
      Object.entries(data.extracted.fields).forEach(([key,value])=>{if(part.fields[key] && (!preserveFields || !part.fields[key].value.trim())) {part.fields[key].value=value;part.fields[key].dispatchEvent(new Event('change',{bubbles:true}));}});
      part.warnings.textContent=data.extracted.warnings.join(' ');part.warnings.hidden=false;
      ['order','delivery'].forEach(kind=>{const doc=part.documents[kind];clearError(doc.input);doc.name.textContent=data.documents[kind].name;doc.input.value='';doc.link.href='/transportauftrag/document?'+new URLSearchParams({draft:root.dataset.draft,part:part.id,kind});doc.link.hidden=false;});renumber();
    }
    upload.addEventListener('click',async()=>{
      if(busy)return;
      let first=null;const data=new FormData();
      const reread=!!part.id && !part.documents.order.input.files.length && !part.documents.delivery.input.files.length;
      for(const kind of ['order','delivery']) {const input=part.documents[kind].input;const file=input.files[0];if(reread){clearError(input);continue;}if(!file) {const el=errorAt(input,'Bitte dieses PDF auswählen.');first ||=el;} else if(file.size>12582912 || !/\.pdf$/i.test(file.name)) {const el=errorAt(input,'Bitte ein PDF bis 12 MiB auswählen.');first ||=el;} else data.set(kind,file);}
      if(first){focusError(first);return;}
      if(part.id)data.set('replace',part.id);
      busy=true;upload.disabled=true;message('Dokumente werden hochgeladen und lokal ausgelesen …');
      try {received((await api('upload',data)).part,reread);message('Dokumente gespeichert. Bitte Angaben prüfen und ergänzen.');}
      catch(e) {message(e.message,true);focusError(errorAt(part.documents.order.input,e.message));}
      finally {busy=false;upload.disabled=false;}
    });
    remove.addEventListener('click',async()=>{
      if(busy)return;if(!window.confirm('Diesen Teilauftrag einschließlich seiner Uploads entfernen?'))return;
      busy=true;try {if(part.id){const data=new FormData();data.set('part',part.id);await api('remove',data);}part.editor.instance.destroy();details.remove();parts.splice(parts.indexOf(part),1);renumber();}catch(e){message(e.message,true);}finally{busy=false;}
    });
    parts.push(part);if(stored)received(stored);renumber();return part;
  }
  Object.entries(initial.parts).forEach(([id,part])=>addPart({id,...part}));if(!parts.length)addPart();
  document.getElementById('addTransportPart').addEventListener('click',()=>{if(!busy&&parts.length<20){const p=addPart();p.documents.order.input.focus();}});
  form.addEventListener('submit',async(event)=>{
    event.preventDefault();if(busy)return;
    let first=null;
    if(!parts.length){message('Bitte mindestens einen Teilauftrag erfassen.',true);document.getElementById('addTransportPart').focus();return;}
    parts.forEach(p=>{
      for(const kind of ['order','delivery']) if(!p.id || p.documents[kind].input.files.length) {const el=errorAt(p.documents[kind].input,'Bitte beide ausgewählten Dokumente zuerst hochladen und auslesen.');first ||=el;}
      for(const [key,input] of Object.entries(p.fields)) if((key.startsWith('pickup_') || key.startsWith('delivery_') && key!=='delivery_date') && !input.value.trim()) {const el=errorAt(input,'Bitte '+initial.labels[key]+' ergänzen.');first ||=el;}
      if(!p.review.checked){const el=errorAt(p.review,'Bitte die Angaben und Dokumentzuordnung prüfen.');first ||=el;}
    });
    if(first){focusError(first);return;}
    busy=true;const submit=document.getElementById('submitTransportOrder');submit.disabled=true;message('Transportauftrag wird gespeichert …');
    try {
      const payload={notes:await notes.save(),parts:[]};
      for(const p of parts)payload.parts.push({id:p.id,...Object.fromEntries(Object.entries(p.fields).map(([k,v])=>[k,v.value])),notes:await p.editor.save(),reviewed:p.review.checked});
      const data=new FormData();data.set('payload',JSON.stringify(payload));const result=await api('submit',data);
      if(!result.ok) {
        let invalid=null;Object.entries(result.errors||{}).forEach(([key,text])=>{const match=key.match(/^parts\.(\d+)\.(.+)$/);const p=match?parts[Number(match[1])]:null;const target=p?(p.fields[match[2]] || (match[2]==='reviewed'?p.review:(match[2]==='notes'?p.editor.wrap:p.documents.order.input))):notes.wrap;const marked=errorAt(target,text);if(!invalid || marked.compareDocumentPosition(invalid)&Node.DOCUMENT_POSITION_FOLLOWING)invalid=marked;});if(invalid)focusError(invalid);message('Bitte die markierten Angaben prüfen.',true);
      } else {window.location.reload();}
    } catch(e){message(e.message,true);}finally{busy=false;submit.disabled=false;}
  });
})();
