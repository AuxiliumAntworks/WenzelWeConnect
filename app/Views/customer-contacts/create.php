<?php
\page_start('Ansprechpartner anlegen', 'Neuen Kunden-Ansprechpartner einem Unternehmen zuordnen');
echo '<div class="w-actionbar"><a class="uk-button uk-button-default" href="/system/customer-contacts">Zurück zu den Ansprechpartnern</a></div>';
if (($error ?? '') === 'customer') { echo '<div class="uk-alert-danger" uk-alert>Bitte ein gültiges Unternehmen auswählen.</div>'; }
if (($error ?? '') === 'save') { echo '<div class="uk-alert-danger" uk-alert><strong>Ansprechpartner konnte nicht gespeichert werden.</strong><br>Fehlerreferenz: <code>'.e((string)($_GET['ref'] ?? '')).'</code></div>'; }
if (($error ?? '') === 'email_required') {
    echo '<div class="uk-alert-danger" uk-alert><strong>E-Mail ist Pflicht.</strong><br>Bitte eine gültige E-Mail-Adresse eintragen.</div>';
}
if (($error ?? '') === 'required_fields') {
    echo '<div class="uk-alert-danger" uk-alert><strong>Pflichtfelder fehlen.</strong><br>Anrede, Vorname, Nachname und E-Mail müssen gepflegt sein.</div>';
}
if (($error ?? '') === 'birthday') {
    echo '<div class="uk-alert-danger" uk-alert><strong>Geburtstag ungültig.</strong><br>Bitte ein gültiges Datum eintragen.</div>';
}
if (!empty($tablesUnavailable)) {
    echo '<div class="uk-alert-warning" uk-alert>Die Kundentabellen sind noch nicht vollständig eingerichtet.</div>';
    \page_end();
    return;
}
echo '<div class="uk-grid-large" uk-grid>';
echo '<div class="uk-width-1-1"><form id="customer-contact-create-form" tabindex="-1" method="post" action="/system/customer-contact/create" class="uk-card uk-card-default uk-card-body w-card w-customer-contact-create-form">'.csrf_field();
echo '<h2 class="uk-margin-remove">Ansprechpartner anlegen</h2><div class="w-small w-muted uk-margin-small-bottom">Direkt einem Unternehmen zuordnen.</div>';
echo '<div class="uk-alert-primary" uk-alert>Bitte den Kontakt so vollständig wie möglich befüllen. Anrede, Vorname, Nachname und E-Mail sind Pflicht.</div>';
echo '<div class="uk-width-1-1"><div class="w-signature-parser-box js-contact-signature-parser"><label>Signatur des Kunden einfügen</label><textarea class="uk-textarea" rows="6" data-signature-source data-editorjs="off" data-plain-text="1" placeholder="Kundensignatur hier einfügen, z. B. aus einer E-Mail …"></textarea><div class="w-signature-parser-actions"><button class="uk-button uk-button-default uk-button-small" type="button" data-signature-parse><span uk-icon="bolt"></span> Kontaktdaten aus Signatur auslesen</button><span class="w-small w-muted" data-signature-status>Die Felder darunter können danach manuell korrigiert werden.</span></div></div></div>';

echo '<div class="uk-margin-small"><label class="uk-form-label" for="customerContactCustomerSearch">Unternehmen</label>';
echo '<div class="w-linked-select w-customer-contact-customer-select">';
echo '<input class="uk-input" id="customerContactCustomerSearch" type="search" autocomplete="off" placeholder="Unternehmen oder Kundennummer suchen …" required>';
echo '<input type="hidden" name="customer_id" id="customerContactCustomerId" value="">';
echo '<div class="w-lead-live-results" id="customerContactCustomerResults"></div>';
echo '<div class="w-lead-selected-value" id="customerContactCustomerSelected">Kein Unternehmen ausgewählt</div>';
echo '<div class="w-small w-muted uk-margin-small-top">Die Suche lädt maximal 20 passende Unternehmen direkt aus der Kundendatenbank.</div></div></div>';
echo '<div class="uk-grid-small uk-margin-small-top" uk-grid>';
echo '<div class="uk-width-1-2"><label class="uk-form-label" for="customerContactSalutation">Anrede *</label><select class="uk-select" id="customerContactSalutation" name="salutation" required><option value=""></option><option value="frau">Frau</option><option value="herr">Herr</option><option value="divers">Divers</option></select></div>';
echo '<div class="uk-width-1-2"><label class="uk-form-label" for="customerContactTitle">Titel</label><input class="uk-input" id="customerContactTitle" name="title"></div>';
foreach (["first_name"=>"Vorname","last_name"=>"Nachname","position"=>"Position","department"=>"Abteilung","email"=>"E-Mail","phone"=>"Telefon","mobile"=>"Mobil"] as $n=>$l) {
    $fieldId = 'customerContact'.str_replace(' ', '', ucwords(str_replace('_', ' ', $n)));
    $required = in_array($n, ['first_name', 'last_name', 'email'], true) ? ' required' : '';
    echo '<div class="uk-width-1-1"><label class="uk-form-label" for="'.e($fieldId).'">'.e($l).'</label><input class="uk-input" id="'.e($fieldId).'" name="'.e($n).'"'.($n==='email'?' type="email"':'').$required.'></div>';
}
echo '<div class="uk-width-1-1"><h3 class="uk-margin-small-bottom">Details</h3></div>';
echo '<div class="uk-width-1-2@m"><label class="uk-form-label" for="customerContactBirthday">Geburtstag</label><input class="uk-input" id="customerContactBirthday" type="date" name="birthday"></div>';
echo '<div class="uk-width-1-1"><div class="w-form-check-grid" role="group" aria-label="Kontaktrollen">';
echo '<label class="w-form-check"><input class="uk-checkbox" type="checkbox" name="is_primary"> <span>Hauptkontakt</span></label>';
echo '<label class="w-form-check"><input class="uk-checkbox" type="checkbox" name="is_offer_contact"> <span>Angebot</span></label>';
echo '<label class="w-form-check"><input class="uk-checkbox" type="checkbox" name="is_invoice_contact"> <span>Rechnung</span></label>';
echo '<label class="w-form-check"><input class="uk-checkbox" type="checkbox" name="is_operations_contact"> <span>Dispo/Operativ</span></label>';
echo '</div></div>';
echo '<div class="uk-width-1-1"><label class="uk-form-label" for="customerContactStatus">Status</label><select class="uk-select" id="customerContactStatus" name="status"><option value="active">Aktiv</option><option value="inactive">Inaktiv</option><option value="archived">Archiviert</option></select></div>';
echo '<div class="uk-width-1-1"><label class="uk-form-label" for="customerContactNote">Notiz</label><textarea class="uk-textarea" id="customerContactNote" name="note" rows="3"></textarea></div>';
echo '<div class="uk-width-1-1"><label class="uk-form-label" for="customerContactCasNotes">Notizen CAS</label><textarea class="uk-textarea" id="customerContactCasNotes" name="cas_notes" rows="3"></textarea></div>';
echo '</div><div class="uk-margin"><a class="uk-button uk-button-default" href="/system/customer-contacts">Abbrechen</a> <button class="uk-button w-primary">Ansprechpartner speichern</button></div></form></div></div>';

echo <<<'HTML'
<script>
(function(){
  var customerInput=document.getElementById('customerContactCustomerSearch');
  var customerId=document.getElementById('customerContactCustomerId');
  var customerResults=document.getElementById('customerContactCustomerResults');
  var customerSelected=document.getElementById('customerContactCustomerSelected');
  if(customerInput&&customerId){
    customerResults.hidden=true;customerSelected.hidden=true;
    WenzelCompanyPicker.mount({input:customerInput,value:customerId,label:'Unternehmen *',
      search:async(q,signal)=>{const response=await fetch('/system/customers/search?q='+encodeURIComponent(q),{signal,headers:{Accept:'application/json'}});if(!response.ok)throw Error();return (await response.json()).items||[];}
    });
  }
})();
</script>
HTML;
echo <<<'HTML'
<script id="w-contact-signature-parser-v1264">
(function(){
  if(window.wenzelContactSignatureParserLoaded){return;}
  window.wenzelContactSignatureParserLoaded=true;
  function normLine(v){return String(v||'').replace(/\u00a0/g,' ').replace(/^[\s\-–—•|]+/,'').replace(/[\s|]+$/,'').trim();}
  function setField(form,name,value){
value=String(value||'').trim(); if(!value){return false;}
var field=form.querySelector('[name="'+name+'"]'); if(!field){return false;}
field.value=value; field.dispatchEvent(new Event('input',{bubbles:true})); field.dispatchEvent(new Event('change',{bubbles:true})); return true;
  }
  function cleanPhone(v){
v=String(v||'').replace(/\s*(E-?Mail|Mail|Telefon|Tel\.?|Phone|Mobil|Mobile|Handy|GSM|Fax)\s*:?\s*/ig,' ');
var m=v.match(/(?:\+|00)?\d[\d\s()\/\-.]{5,}\d/g); if(!m){return '';}
return m.sort(function(a,b){return b.length-a.length;})[0].replace(/\s+/g,' ').trim();
  }
  function looksLikeCompanyOrAddress(line){
return /(gmbh|gesmbh|kg\b|ag\b|e\.u\.|llc|ltd|inc\b|logistics|spedition|transport|straße|strasse|str\.|gasse|weg\b|platz\b|office|headquarters|www\.|http|uid|fn\b|firmenbuch|gericht|bank|iban|bic|disclaimer|confidential|vertraulich|austria|österreich|deutschland|tel\.|telefon|mobile|mobil|handy|fax|@)/i.test(line) || /\b\d{4,5}\b/.test(line);
  }
  function extractEmail(text){var m=String(text||'').match(/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i); return m ? m[0].trim().toLowerCase() : '';}
  function extractPhones(lines){
var candidates=[]; lines.forEach(function(line){var p=cleanPhone(line); if(p){candidates.push({line:line,phone:p});}});
var mobile='', phone='';
candidates.forEach(function(c){
  if(!mobile && /(mobil|mobile|handy|cell|gsm|\bm\s*[:.])/i.test(c.line)){mobile=c.phone;}
  if(!phone && /(tel|telefon|phone|direct|durchwahl|\bt\s*[:.])/i.test(c.line) && !/(mobil|mobile|handy|cell|gsm)/i.test(c.line)){phone=c.phone;}
});
if(!mobile){var mob=candidates.find(function(c){return /(\+\s*43|0043|0)\s*[\/\-. ]?6\d{2}/.test(c.phone);}); if(mob){mobile=mob.phone;}}
if(!phone){var tel=candidates.find(function(c){return c.phone && c.phone!==mobile;}); if(tel){phone=tel.phone;}}
return {phone:phone,mobile:mobile};
  }
  function extractName(lines){
var skip=/^(mit freundlichen grüßen|freundliche grüße|best regards|kind regards|beste grüße|viele grüße|lg|mfg)$/i;
var titleTokens=['Dr.','Dr','Mag.','Mag','Ing.','Ing','DI','Dipl.-Ing.','Dipl.-Ing','Prof.','Prof','MBA','MSc','BSc','BA','MA','LL.M.','LLM'];
for(var i=0;i<lines.length;i++){
  var line=lines[i]; if(!line || skip.test(line) || looksLikeCompanyOrAddress(line)){continue;}
  if(/\d|@|www\.|http/i.test(line)){continue;}
  var compact=line.replace(/[,;|]+/g,' ').replace(/\s+/g,' ').trim();
  var tokens=compact.split(' ').filter(Boolean);
  if(tokens.length<2 || tokens.length>7){continue;}
  var letters=tokens.filter(function(t){return /[A-Za-zÄÖÜäöüß]/.test(t);});
  if(letters.length<2){continue;}
  var tks=tokens.slice(); var titles=[];
  while(tks.length && titleTokens.indexOf(tks[0].replace(/,$/,''))!==-1){titles.push(tks.shift().replace(/,$/,''));}
  if(tks.length<2){continue;}
  return {line:line,index:i,title:titles.join(' '),first:tks.shift(),last:tks.join(' ')};
}
return {line:'',index:-1,title:'',first:'',last:''};
  }
  function extractRole(lines,nameIndex){
var roleWords=/(sales|manager|leitung|leiter|head|geschäftsführung|prokurist|einkauf|vertrieb|disposition|dispo|logistik|customer service|assistenz|innendienst|außendienst|aussendienst|key account|account|operations|export|import|warehouse|lager)/i;
var position='', department='';
lines.forEach(function(line,idx){
  if(idx===nameIndex || looksLikeCompanyOrAddress(line)){return;}
  if(!position && roleWords.test(line) && line.length<90){position=line;}
  if(!department && /(abteilung|department|team|bereich|vertrieb|einkauf|logistik|disposition|dispo|sales|operations|export|import|lager|warehouse)/i.test(line) && line.length<90){department=line.replace(/^(abteilung|department|team|bereich)\s*:?\s*/i,'').trim();}
});
if(!position && nameIndex>=0){
  for(var i=nameIndex+1;i<Math.min(lines.length,nameIndex+4);i++){
    var l=lines[i]; if(l && !looksLikeCompanyOrAddress(l) && !/\d|@|www\.|http/i.test(l) && l.length<90){position=l; break;}
  }
}
if(department && position && department.toLowerCase()===position.toLowerCase()){department='';}
return {position:position,department:department};
  }
  function parseSignature(text){
var raw=String(text||'');
var lines=raw.replace(/\r/g,'\n').split('\n').map(normLine).filter(Boolean);
var email=extractEmail(raw), phones=extractPhones(lines), name=extractName(lines), role=extractRole(lines,name.index);
var salutation='';
if(name.line){
  var before=raw.slice(0, raw.indexOf(name.line)+name.line.length);
  if(new RegExp('\\bFrau\\s+'+name.first.replace(/[.*+?^${}()|[\]\\]/g,'\\$&'),'i').test(before)){salutation='frau';}
  if(new RegExp('\\bHerr\\s+'+name.first.replace(/[.*+?^${}()|[\]\\]/g,'\\$&'),'i').test(before)){salutation='herr';}
}
return {salutation:salutation,title:name.title,first_name:name.first,last_name:name.last,position:role.position,department:role.department,email:email,phone:phones.phone,mobile:phones.mobile};
  }
  function stripHtml(html){
var box=document.createElement('div'); box.innerHTML=String(html||'').replace(/<br\s*\/?>(?=.)/gi,'\n');
return String(box.textContent||box.innerText||'').replace(/\u00a0/g,' ').trim();
  }
  function editorDataToText(data){
if(!data || !Array.isArray(data.blocks)){return '';}
return data.blocks.map(function(block){
  var d=block && block.data ? block.data : {};
  if(block.type==='list' && Array.isArray(d.items)){
    return d.items.map(function(item){return stripHtml(typeof item==='string'?item:(item&&item.content?item.content:''));}).filter(Boolean).join('\n');
  }
  return stripHtml(d.text || d.content || d.caption || '');
}).filter(Boolean).join('\n');
  }
  function readSignatureText(source){
if(!source){return Promise.resolve('');}
var direct=String(source.value||'').trim();
if(direct){return Promise.resolve(direct);}
if(source._wenzelEditorJS && typeof source._wenzelEditorJS.save==='function'){
  return source._wenzelEditorJS.save().then(function(data){
    var text=editorDataToText(data);
    if(text){source.value=text;}
    return text;
  }).catch(function(){return direct;});
}
var holder=source.nextElementSibling;
if(holder && holder.classList && holder.classList.contains('w-editorjs-holder')){
  var text=String(holder.innerText||'').trim();
  if(text){source.value=text; return Promise.resolve(text);}
}
return Promise.resolve(direct);
  }
  document.addEventListener('click',function(ev){
var btn=ev.target.closest('[data-signature-parse]'); if(!btn){return;}
var block=btn.closest('.js-contact-signature-parser'); var form=btn.closest('form'); if(!block||!form){return;}
var source=block.querySelector('[data-signature-source]'); var status=block.querySelector('[data-signature-status]');
if(status){status.textContent='Signatur wird ausgelesen …';status.className='w-small w-muted';}
readSignatureText(source).then(function(text){
  if(!String(text||'').trim()){if(status){status.textContent='Bitte zuerst eine Signatur einfügen.';status.className='w-small w-signature-parser-warn';} return;}
  var data=parseSignature(text); var count=0;
  Object.keys(data).forEach(function(k){if(setField(form,k,data[k])){count++;}});
  if(status){status.textContent=count>0 ? (count+' Feld(er) automatisch befüllt. Bitte kurz prüfen.') : 'Es konnten keine eindeutigen Kontaktdaten erkannt werden.'; status.className='w-small '+(count>0?'w-signature-parser-hit':'w-signature-parser-warn');}
      var salutation=form.querySelector('[name="salutation"]');
      if(salutation && !salutation.value && status){
        status.textContent+=' Bitte die Anrede manuell auswählen; sie ist eine Pflichtangabe.';
        status.className='w-small w-signature-parser-warn';
      }
});
  });
})();
</script>
HTML;

echo (new \App\Views\ViewRenderer())->render('shared/detail-pane', ['paneEntity'=>'customer-contacts', 'paneTitle'=>'Ansprechpartner bearbeiten']);
\page_end();
