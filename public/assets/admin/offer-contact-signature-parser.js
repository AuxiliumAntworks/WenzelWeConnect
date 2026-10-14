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
    var roleWords=/(sales|manager|leitung|leiter|head|geschäftsführung|prokurist|einkauf|vertrieb|disposition|dispo|logistik|customer service|assistenz|innendienst|außendienst|aussendienst|kundenbetreuer|key account|account|operations|export|import|warehouse|lager)/i;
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
  var contactFields=['salutation','title','first_name','last_name','position','department','email','phone','mobile'];
  document.addEventListener('click',async function(ev){
    var btn=ev.target.closest('[data-signature-ai]'); if(!btn || btn.disabled){return;}
    var block=btn.closest('.js-contact-signature-parser'), form=btn.closest('form'); if(!block || !form){return;}
    var source=block.querySelector('[data-signature-source]'), status=block.querySelector('[data-signature-status]');
    var abort=new AbortController(), timeout;
    function message(text,warn){if(status){status.textContent=text;status.className='w-small '+(warn?'w-signature-parser-warn':'w-muted');}}
    btn.disabled=true; block.setAttribute('aria-busy','true');
    try{
      var text=await readSignatureText(source);
      if(!text.trim() || Array.from(text).length>12000){throw new Error('Bitte eine Signatur oder einen Text mit höchstens 12.000 Zeichen einfügen.');}
      var csrf=form.querySelector('[name="_csrf"]');
      if(!csrf){throw new Error('Bitte die Seite neu laden und erneut versuchen.');}
      var initial={}; contactFields.forEach(function(name){var field=form.querySelector('[name="'+name+'"]');if(field){initial[name]=field.value;}});
      message('Kontaktdaten werden mit OpenAI erkannt …',false);
      timeout=setTimeout(function(){abort.abort();},30000);
      var response=await fetch(btn.getAttribute('data-signature-endpoint'),{
        method:'POST',credentials:'same-origin',signal:abort.signal,
        headers:{'Accept':'application/json','Content-Type':'application/x-www-form-urlencoded;charset=UTF-8'},
        body:new URLSearchParams({_csrf:csrf.value,text:text}).toString()
      });
      var result;
      try{result=await response.json();}catch(error){throw new Error('Die Erkennung ist nicht verfügbar. Bitte die Seite neu laden oder lokal auslesen.');}
      if(!response.ok || !result.ok){throw new Error(result.error || 'Die Erkennung ist derzeit nicht verfügbar.');}
      if(await readSignatureText(source)!==text){throw new Error('Der eingefügte Text wurde inzwischen geändert. Bitte die Erkennung erneut starten.');}
      var count=0;
      contactFields.forEach(function(name){
        var field=form.querySelector('[name="'+name+'"]'), value=result.fields && result.fields[name];
        if(field && initial[name]==='' && field.value==='' && typeof value==='string' && setField(form,name,value)){count++;}
      });
      message(count ? count+' leere Feld(er) ergänzt. Bitte prüfen und anschließend speichern.' : 'Keine leeren Felder konnten eindeutig ergänzt werden. Bitte den Text und die Kontaktfelder prüfen.',!count);
      var salutation=form.querySelector('[name="salutation"]');
      if(salutation && !salutation.value && status){status.textContent+=' Bitte die Anrede manuell auswählen.';}
    }catch(error){message(error.name==='AbortError'?'OpenAI antwortet nicht rechtzeitig. Bitte später erneut versuchen oder lokal auslesen.':error.message,true);}
    finally{clearTimeout(timeout);btn.disabled=false;block.removeAttribute('aria-busy');}
  });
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
