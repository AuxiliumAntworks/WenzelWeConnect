(function () {
  'use strict';

  function newsletterFetch(url, options) {
    options = options || {};
    var context = document.querySelector('[data-newsletter-context]');
    var tenant = context && context.querySelector('[name="_lead_tenant"]');
    if (tenant && tenant.value) {
      var target = new URL(url, window.location.href);
      target.searchParams.set('tenant', tenant.value);
      url = target.pathname + target.search + target.hash;
      if ((options.method || 'GET').toUpperCase() === 'POST') {
        var data = typeof options.body === 'string' ? new URLSearchParams(options.body) : options.body;
        if (data && typeof data.set === 'function') {
          ['_lead_tenant', '_lead_context', '_lead_signature'].forEach(function (name) {
            var field = context.querySelector('[name="' + name + '"]');
            if (field) data.set(name, field.value);
          });
          options.body = typeof options.body === 'string' ? data.toString() : data;
        }
      }
    }
    if ((options.method || 'GET').toUpperCase() === 'POST' && options.body) {
      var body = typeof options.body === 'string' ? new URLSearchParams(options.body) : options.body;
      if (typeof body.set === 'function') { tenantContext(body); options.body = typeof options.body === 'string' ? body.toString() : body; }
    }
    return window.fetch(url, options);
  }
  function tenantContext(data) {
    ['newsletter_context','newsletter_signature'].forEach(function(name){
      var field=document.querySelector('[name="'+name+'"]');
      if(field)data.set(name,field.value);
    });
    return data;
  }

  function esc(value) {
    return String(value || '').replace(/[&<>"']/g, function (character) {
      return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[character];
    });
  }

  function sourceForm() {
    var form = document.querySelector('[data-newsletter-source-form]');
    if (!form) return;
    var radios = form.querySelectorAll('[name="source_type"]');
    function update() {
      var selected = form.querySelector('[name="source_type"]:checked');
      var value = selected ? selected.value : 'customers';
      form.querySelectorAll('[data-source-panel]').forEach(function (panel) {
        var active = panel.getAttribute('data-source-panel') === value;
        panel.hidden = !active;
        panel.querySelectorAll('input,select,textarea').forEach(function (field) { field.disabled = !active; });
      });
    }
    radios.forEach(function (radio) { radio.addEventListener('change', update); });
    update();
  }

  function editor() {
    var root = document.querySelector('[data-newsletter-editor]');
    var form = document.querySelector('[data-newsletter-campaign-form]');
    if (!root || !form) return;
    var list = root.querySelector('[data-newsletter-blocks]');
    var content = form.querySelector('[data-newsletter-content]');
    var frame = root.querySelector('[data-newsletter-preview-frame]');
    var richEditors = new WeakMap();
    var imageTarget = null;
    var previewResizeObserver = null;
    var mailWidth=Math.max(480,Math.min(800,Number(root.getAttribute('data-mail-width')||640)));
    var columnGap=Math.max(0,Math.min(60,Number(root.getAttribute('data-column-gap')||20)));
    var twoColumnBackgroundColor=/^#[0-9a-f]{6}$/i.test(root.getAttribute('data-two-column-background-color')||'')?root.getAttribute('data-two-column-background-color'):'#F2F4F6';
    var twoColumnTextPaddingTop=Math.max(0,Math.min(80,Number(root.getAttribute('data-two-column-text-padding-top')||20)));
    var twoColumnTextPaddingBottom=Math.max(0,Math.min(80,Number(root.getAttribute('data-two-column-text-padding-bottom')||20)));
    var twoColumnTextPaddingOuter=Math.max(0,Math.min(80,Number(root.getAttribute('data-two-column-text-padding-outer')||20)));
    var twoColumnRatios=[];try{twoColumnRatios=JSON.parse(root.getAttribute('data-two-column-ratios')||'[]');}catch(ignore){twoColumnRatios=[];}
    twoColumnRatios=Array.isArray(twoColumnRatios)?twoColumnRatios.filter(function(ratio){return ratio&&/^\d{1,2}_\d{1,2}$/.test(String(ratio.key||''))&&Number(ratio.left)+Number(ratio.right)===100;}):[];
    if(!twoColumnRatios.length)twoColumnRatios=[{key:'30_70',label:'30 / 70',left:30,right:70},{key:'40_60',label:'40 / 60',left:40,right:60},{key:'50_50',label:'50 / 50',left:50,right:50},{key:'60_40',label:'60 / 40',left:60,right:40},{key:'70_30',label:'70 / 30',left:70,right:30}];
    if (!list || !content || !frame) return;

    var systemPanel=form.querySelector('[data-system-recipient-panel]');
    var systemSearch=systemPanel&&systemPanel.querySelector('[data-system-contact-search]');
    var systemResults=systemPanel&&systemPanel.querySelector('[data-system-contact-results]');
    var systemSummary=systemPanel&&systemPanel.querySelector('[data-system-recipient-summary]');
    var systemCustomerId=form.querySelector('[name="system_customer_id"]');
    var systemContactId=form.querySelector('[name="system_customer_contact_id"]');
    var systemLeadId=form.querySelector('[name="system_lead_id"]');
    var systemContext=form.querySelector('[data-direct-recipient-context]');
    var systemSearchTimer=null;

    function resizePreviewFrame() {
      window.requestAnimationFrame(function () {
        var body = frame.contentDocument && frame.contentDocument.body;
        if (!body) return;
        var height = Math.max(body.scrollHeight, body.offsetHeight, Math.ceil(body.getBoundingClientRect().height));
        frame.style.height = Math.max(240, Math.ceil(height)) + 'px';
      });
    }

    frame.addEventListener('load', function () {
      if (previewResizeObserver) previewResizeObserver.disconnect();
      resizePreviewFrame();
      var body = frame.contentDocument && frame.contentDocument.body;
      if (body && typeof window.ResizeObserver !== 'undefined') {
        previewResizeObserver = new window.ResizeObserver(resizePreviewFrame);
        previewResizeObserver.observe(body);
      }
      if (body) body.querySelectorAll('img').forEach(function (image) { if (!image.complete) image.addEventListener('load', resizePreviewFrame, {once:true}); });
    });

    function selectedValue(name, fallback) {
      var selected = form.querySelector('[name="' + name + '"]:checked');
      return selected ? selected.value : fallback;
    }

    function directRecipientSample() {
      var input=form.querySelector('[data-direct-recipient-context]');
      try {
        var contexts=JSON.parse(input?input.value||'[]':'[]');
        if(!Array.isArray(contexts)) return {};
        var direct=form.querySelector('[name="direct_recipients"]'),recipientText=String(direct?direct.value:'').toLowerCase();
        return contexts.find(function(context){return context&&typeof context==='object'&&context.email&&recipientText.includes(String(context.email).toLowerCase());})||{};
      } catch(ignore) { return {}; }
    }

    function updatePersonalizationFields() {
      var region = root.querySelector('[data-newsletter-personalization]');
      var target = region && region.querySelector('[data-personalization-fields]');
      if (!target) return;
      var fields = ['email'];
      var customFields = [];
      if (selectedValue('recipient_mode', 'list') === 'list') {
        var listSelect = form.querySelector('[name="list_id"]');
        var option = listSelect && listSelect.selectedOptions ? listSelect.selectedOptions[0] : null;
        try { fields = JSON.parse(option ? option.getAttribute('data-personalization-fields') || '[]' : '[]'); } catch (ignore) { fields = []; }
        try { customFields = JSON.parse(option ? option.getAttribute('data-personalization-custom-fields') || '[]' : '[]'); } catch (ignore) { customFields = []; }
      } else if(selectedValue('recipient_mode','list')==='system') {
        var systemSample=directRecipientSample();
        if(Object.keys(systemSample).length){
          fields=['email','first_name','last_name','company_name','country_code','language_code','department'];
          var directCustom=systemSample.custom_fields&&typeof systemSample.custom_fields==='object'?systemSample.custom_fields:{};
          var directLabels={briefanrede:'Briefanrede',anrede:'Briefanrede (Alias)',titel:'Titel',position:'Position',telefon:'Telefon',mobil:'Mobil',kundennummer:'Kundennummer',kundenort:'Kundenort'};
          customFields=Object.keys(directCustom).map(function(key){return {key:key,label:directLabels[key]||key};});
        }
      }else{
        var direct = form.querySelector('[data-recipient-panel="direct"] [name="direct_recipients"]');
        var names = String(direct ? direct.value : '').match(/([^<\r\n,;]+)\s*<[^>]+>/g) || [];
        if (names.some(function (entry) { return entry.replace(/<[^>]+>/g, '').trim() !== ''; })) fields.push('first_name');
        if (names.some(function (entry) { return /\s/.test(entry.replace(/<[^>]+>/g, '').trim()); })) fields.push('last_name');
      }
      var tokens = {email:'{email}',first_name:'{vorname}',last_name:'{nachname}',company_name:'{firma}',country_code:'{land}',language_code:'{sprache}',department:'{abteilung}'};
      target.replaceChildren();
      var entries = [];
      Array.from(new Set(fields)).forEach(function (field) { if (tokens[field]) entries.push({token:tokens[field],label:field}); });
      customFields.forEach(function (field) {
        if (!field || !/^[a-z][a-z0-9_]{0,79}$/.test(String(field.key||''))) return;
        entries.push({token:'{'+field.key+'}',label:String(field.label||field.key)});
      });
      var unique = new Map();
      entries.forEach(function(entry){ unique.set(entry.token,entry); });
      unique.forEach(function (entry) {
        var code = document.createElement('code');
        code.textContent = entry.token;
        code.title = entry.label;
        target.appendChild(code);
      });
    }

    function updateCampaignChoices() {
      var recipientMode = selectedValue('recipient_mode', 'list');
      var titleField = form.querySelector('[name="title"]');
      var editable = !titleField || !titleField.disabled;
      form.querySelectorAll('[data-recipient-panel]').forEach(function (panel) {
        var active = panel.getAttribute('data-recipient-panel') === recipientMode;
        panel.hidden = !active;
        panel.querySelectorAll('input,select,textarea').forEach(function (field) { field.disabled = !active || !editable; if (field.name === 'list_id') field.required = active && editable; });
      });
      var senderMode=selectedValue('sender_mode','user');
      var senderPanel=form.querySelector('[data-sender-contact-panel]');
      if(senderPanel){senderPanel.hidden=senderMode!=='contact';var senderSelect=senderPanel.querySelector('select');if(senderSelect){senderSelect.disabled=senderMode!=='contact'||!editable;senderSelect.required=senderMode==='contact'&&editable;}}
      var mailboxPanel=form.querySelector('[data-sender-mailbox-panel]');
      if(mailboxPanel){mailboxPanel.hidden=senderMode!=='user';var mailboxSelect=mailboxPanel.querySelector('select');if(mailboxSelect)mailboxSelect.disabled=senderMode!=='user'||!editable;}
      var mailboxSingle=form.querySelector('[data-sender-mailbox-single]');
      if(mailboxSingle)mailboxSingle.disabled=senderMode!=='user';
      updatePersonalizationFields();
    }

    function systemResultState(message) {
      if (!systemResults) return;
      systemResults.innerHTML='<div class="w-live-result-empty">'+esc(message)+'</div>';
      systemResults.classList.add('is-open');
    }

    function selectSystemRecipient(item) {
      if (!item || !item.id) return;
      systemResultState('Systemkontakt wird geprüft …');
      newsletterFetch('/system/newsletters/system-recipient-preset?contact_id='+encodeURIComponent(String(item.id)),{credentials:'same-origin',headers:{Accept:'application/json'}})
        .then(function(response){return response.json().then(function(data){if(!response.ok||!data.ok)throw new Error(data.error||'Systemkontakt konnte nicht geladen werden.');return data;});})
        .then(function(data){
          if(systemCustomerId)systemCustomerId.value=String(data.customer_id||0);
          if(systemContactId)systemContactId.value=String(data.contact_id||0);
          if(systemLeadId)systemLeadId.value='0';
          var direct=systemPanel&&systemPanel.querySelector('[name="direct_recipients"]');
          if(direct)direct.value=String(data.recipient_line||'');
          if(systemContext)systemContext.value=JSON.stringify([data.recipient_context||{}]);
          if(systemSearch)systemSearch.value=String(item.name||item.email||'');
          if(systemSummary){
            systemSummary.hidden=false;
            var name=systemSummary.querySelector('[data-system-recipient-name]'),email=systemSummary.querySelector('[data-system-recipient-email]'),company=systemSummary.querySelector('[data-system-recipient-company]');
            if(name)name.textContent=String(item.name||item.email||'Systemkontakt');
            if(email)email.textContent=String(item.email||data.recipient_context.email||'');
            if(company){company.textContent=String(item.customer_name||data.recipient_context.company_name||'');company.hidden=!company.textContent;}
          }
          if(systemResults){systemResults.innerHTML='';systemResults.classList.remove('is-open');}
          updatePersonalizationFields();renderPreview();
        })
        .catch(function(error){systemResultState(error&&error.message?error.message:'Systemkontakt konnte nicht geladen werden.');});
    }

    function searchSystemRecipients() {
      if (!systemSearch || !systemResults) return;
      var query=systemSearch.value.trim();
      if(query.length<2){systemResultState('Mindestens zwei Zeichen eingeben.');return;}
      systemResultState('Systemkontakte werden gesucht …');
      newsletterFetch('/system/leads/contact-search?q='+encodeURIComponent(query),{credentials:'same-origin',headers:{Accept:'application/json'}})
        .then(function(response){return response.json();})
        .then(function(data){
          var items=(data&&Array.isArray(data.items)?data.items:[]).filter(function(item){return item&&item.id&&item.email;});
          systemResults.innerHTML='';systemResults.classList.add('is-open');
          if(!items.length){systemResultState('Kein Systemkontakt mit gültiger E-Mail-Adresse gefunden.');return;}
          items.forEach(function(item){var button=document.createElement('button');button.type='button';button.className='w-lead-live-result';button.innerHTML='<strong>'+esc(item.name||item.email)+'</strong><br><span class="w-small w-muted">'+esc([item.customer_name,item.email].filter(Boolean).join(' · '))+'</span>';button.addEventListener('click',function(){selectSystemRecipient(item);});systemResults.appendChild(button);});
        })
        .catch(function(){systemResultState('Systemkontaktsuche derzeit nicht verfügbar.');});
    }

    if(systemSearch){systemSearch.addEventListener('input',function(){clearTimeout(systemSearchTimer);systemSearchTimer=setTimeout(searchSystemRecipients,(Number(document.documentElement.dataset.liveSearchDelay)||300));});systemSearch.addEventListener('focus',function(){if(systemSearch.value.trim().length>=2)searchSystemRecipients();});}

    function blockTemplate(type) {
      var article = document.createElement('article');
      article.className = 'wc-newsletter-block';
      article.setAttribute('data-newsletter-block', '');
      article.innerHTML = '<div class="wc-newsletter-block__toolbar"><label>Blocktyp <select class="wc-select wc-newsletter-block__type" data-block-type><option value="heading">Überschrift</option><option value="text">Text</option><option value="button">Button</option><option value="image">Bild</option><option value="two_column">2 Spalten</option><option value="divider">Trennlinie</option></select></label><div class="wc-actions"><button class="wc-button wc-button--ghost wc-button--icon" type="button" data-block-up aria-label="Nach oben" uk-icon="arrow-up"></button><button class="wc-button wc-button--ghost wc-button--icon" type="button" data-block-down aria-label="Nach unten" uk-icon="arrow-down"></button><button class="wc-button wc-button--danger wc-button--icon" type="button" data-block-remove aria-label="Entfernen" uk-icon="trash"></button></div></div><div class="wc-field" data-block-text-wrap><label class="wc-field__label">Text</label><textarea class="wc-textarea" rows="4" data-block-text data-editorjs="off"></textarea></div><div class="wc-field" data-block-url-wrap hidden><label class="wc-field__label">Zieladresse (https:// oder Variable)</label><input class="wc-input" type="text" inputmode="url" data-block-url placeholder="https://… oder {website}"></div><div data-block-image-wrap hidden><input type="hidden" data-block-image-id value="0"><div class="wc-newsletter-selected-image" data-block-image-preview hidden><img src="" alt=""><span data-block-image-name></span></div><button class="wc-button wc-button--secondary" type="button" data-open-image-library><span uk-icon="image"></span> Bild aus Verwaltung wählen</button><div class="wc-newsletter-image-fields"><div class="wc-field"><label class="wc-field__label">Alternativtext</label><input class="wc-input" data-block-image-alt maxlength="255"></div><div class="wc-field"><label class="wc-field__label">Optionale Verlinkung (https:// oder Variable)</label><input class="wc-input" type="text" inputmode="url" data-block-image-url placeholder="https://… oder {website}"></div></div></div><div data-two-column-wrap data-columns-json="[]" hidden></div>';
      article.querySelector('[data-block-type]').value = type;
      return article;
    }

    function initializeRichText(text, height) {
      var rich=richEditors.get(text);
      if(rich||typeof window.Jodit==='undefined')return rich;
      var readOnly=text.disabled;
      rich=window.Jodit.make(text,{height:height||250,language:'de',readonly: readOnly,toolbarAdaptive:false,askBeforePasteHTML:false,askBeforePasteFromWord:false,defaultActionOnPaste:'insert_clear_html',enter:'P',buttons:['bold','italic','underline','strikethrough','|','ul','ol','|','paragraph','align','link','hr','|','eraser','undo','redo'],placeholder:'Newsletter-Text eingeben …'});
      window.WenzelEditorVariables?.jodit(rich,text,function () {
        var signatureItems = [];
        if (text.closest('[data-newsletter-block]')?.querySelector('[data-block-type]')?.value === 'signature') {
          try { signatureItems = JSON.parse(root.getAttribute('data-newsletter-signature-variables') || '[]'); } catch (ignore) {}
        }
        return signatureItems.concat(Array.from(root.querySelectorAll('[data-personalization-fields] code')).map(function (code) {
          return {token:code.textContent,label:code.title || code.textContent,group:'Empfänger',description:code.title};
        }));
      });
      richEditors.set(text,rich);if(!readOnly)rich.e.on('change',renderPreview);return rich;
    }

    function initializeTwoColumns(block) {
      var wrap=block.querySelector('[data-two-column-wrap]');
      if(!wrap||wrap.children.length)return;
      var readOnly=block.querySelector('[data-block-text]').disabled;
      var columns=[];try{columns=JSON.parse(wrap.getAttribute('data-columns-json')||'[]');}catch(ignore){columns=[];}
      var background=wrap.getAttribute('data-background')==='light_gray'?'light_gray':'none';
      var storedRatio=wrap.getAttribute('data-ratio')||'',configuredDefault=twoColumnRatios.some(function(option){return option.key==='50_50';})?'50_50':twoColumnRatios[0].key;var ratio=/^\d{1,2}_\d{1,2}$/.test(storedRatio)?storedRatio:configuredDefault;
      var controls=document.createElement('div');controls.className='wc-newsletter-two-column-options';controls.innerHTML='<div class="wc-field"><label class="wc-field__label">Hintergrund</label><select class="wc-select" data-two-column-background><option value="none">Kein Hintergrund</option><option value="light_gray">Hellgrauer Hintergrund</option></select><div class="wc-field__help">Die Farbe wird zentral in den Newsletter-Einstellungen festgelegt.</div></div><div class="wc-field"><label class="wc-field__label">Spaltenverteilung</label><select class="wc-select" data-two-column-ratio></select><div class="wc-field__help">Verhältnis von Spalte 1 zu Spalte 2.</div></div>';controls.querySelector('[data-two-column-background]').value=background;var ratioSelect=controls.querySelector('[data-two-column-ratio]');var ratioOptions=twoColumnRatios.slice();if(!ratioOptions.some(function(option){return option.key===ratio;})){var legacyParts=ratio.split('_');ratioOptions.push({key:ratio,label:legacyParts[0]+' / '+legacyParts[1],left:Number(legacyParts[0]),right:Number(legacyParts[1])});}ratioOptions.forEach(function(option){var ratioOption=document.createElement('option');ratioOption.value=option.key;ratioOption.textContent=option.label;ratioSelect.appendChild(ratioOption);});ratioSelect.value=ratio;if(readOnly)controls.querySelectorAll('select').forEach(function(select){select.disabled=true;});wrap.appendChild(controls);
      while(columns.length<2)columns.push({text:'',image_id:0,image_url:'',image_name:'',alt:''});
      columns.slice(0,2).forEach(function(column,index){
        var panel=document.createElement('section');panel.className='wc-newsletter-column-editor';panel.setAttribute('data-column-panel','');panel.innerHTML='<div class="wc-newsletter-column-editor__head"><strong>Spalte '+(index+1)+'</strong><small>Bild und/oder Text</small></div><input type="hidden" data-column-image-id><div class="wc-newsletter-selected-image" data-column-image-preview hidden><img src="" alt=""><span data-column-image-name></span></div><button class="wc-button wc-button--secondary" type="button" data-open-image-library><span uk-icon="image"></span> Bild wählen</button><div class="wc-field"><label class="wc-field__label">Alternativtext</label><input class="wc-input" data-column-alt maxlength="255"></div><div class="wc-field"><label class="wc-field__label">Text und Formatierung</label><textarea class="wc-textarea" rows="6" data-column-text data-editorjs="off"></textarea></div>';
        panel.querySelector('[data-column-image-id]').value=Number(column.image_id||0);panel.querySelector('[data-column-alt]').value=column.alt||'';panel.querySelector('[data-column-text]').value=column.text||'';
        if(readOnly)panel.querySelectorAll('button,input,textarea').forEach(function(field){field.disabled=true;});
        if(column.image_url){var preview=panel.querySelector('[data-column-image-preview]');preview.querySelector('img').src=column.image_url;preview.querySelector('[data-column-image-name]').textContent=column.image_name||'';preview.hidden=false;}
        wrap.appendChild(panel);initializeRichText(panel.querySelector('[data-column-text]'),190);
      });
    }

    function syncBlock(block) {
      var type = block.querySelector('[data-block-type]').value;
      block.querySelector('[data-block-text-wrap]').hidden = type === 'divider' || type === 'image' || type === 'two_column';
      block.querySelector('[data-block-url-wrap]').hidden = type !== 'button';
      block.querySelector('[data-block-image-wrap]').hidden = type !== 'image';
      var columnWrap=block.querySelector('[data-two-column-wrap]');if(columnWrap){columnWrap.hidden=type!=='two_column';if(type==='two_column')initializeTwoColumns(block);}
      var text = block.querySelector('[data-block-text]');
      text.rows = type === 'text' || type === 'signature' ? 8 : 2;
      var label = block.querySelector('[data-block-text-wrap] .wc-field__label');
      if (label) label.textContent = type === 'signature' ? 'Signaturinhalt' : (type === 'text' ? 'Text und Formatierung' : 'Text');
      if (type === 'button' && !text.value) text.value = 'Mehr erfahren';
      var rich = richEditors.get(text);
      if (rich && rich.container) rich.container.hidden = type !== 'text' && type !== 'signature';
      if ((type === 'text' || type === 'signature') && !rich) initializeRichText(text,250);
    }

    function blocks() {
      return Array.from(list.querySelectorAll('[data-newsletter-block]')).map(function (block) {
        var textarea = block.querySelector('[data-block-text]');
        var rich = richEditors.get(textarea);
        var type=block.querySelector('[data-block-type]').value;
        if(type==='two_column')return {type:type,background:block.querySelector('[data-two-column-background]').value,ratio:block.querySelector('[data-two-column-ratio]').value,columns:Array.from(block.querySelectorAll('[data-column-panel]')).map(function(column){var columnText=column.querySelector('[data-column-text]'),columnRich=richEditors.get(columnText);return {text:columnRich?columnRich.value:columnText.value,image_id:Number(column.querySelector('[data-column-image-id]').value||0),image_url:column.querySelector('[data-column-image-preview] img').getAttribute('src')||'',image_name:column.querySelector('[data-column-image-name]').textContent||'',alt:column.querySelector('[data-column-alt]').value};})};
        return {
          type: type,
          text: rich ? rich.value : textarea.value,
          url: block.querySelector('[data-block-type]').value === 'image' ? block.querySelector('[data-block-image-url]').value : block.querySelector('[data-block-url]').value,
          image_id: Number(block.querySelector('[data-block-image-id]').value || 0),
          image_url: block.querySelector('[data-block-image-preview] img').getAttribute('src') || '',
          alt: block.querySelector('[data-block-image-alt]').value
        };
      });
    }

    function safeRichHtml(value) {
      var template = document.createElement('template');
      template.innerHTML = String(value || '');
      var allowed = ['P','BR','STRONG','B','EM','I','U','S','UL','OL','LI','BLOCKQUOTE','A','H3','H4'];
      Array.from(template.content.querySelectorAll('*')).forEach(function (node) {
        if (allowed.indexOf(node.tagName) === -1) { node.replaceWith.apply(node, Array.from(node.childNodes)); return; }
        var alignment='';
        if(['P','UL','OL','LI','BLOCKQUOTE','H3','H4'].indexOf(node.tagName)!==-1){var alignmentMatch=String(node.getAttribute('style')||'').match(/(?:^|;)\s*text-align\s*:\s*(left|center|right|justify)\s*(?:;|$)/i);alignment=alignmentMatch?alignmentMatch[1].toLowerCase():'';}
        Array.from(node.attributes).forEach(function (attribute) {
          if (node.tagName !== 'A' || attribute.name !== 'href' || !window.WenzelEditorVariables.safeLinkTarget(attribute.value)) node.removeAttribute(attribute.name);
          else node.setAttribute('href',window.WenzelEditorVariables.safeLinkTarget(attribute.value));
        });
        if(alignment)node.setAttribute('style','text-align:'+alignment);
      });
      return template.innerHTML;
    }

    function senderPreview() {
      var mode=form.querySelector('[name="sender_mode"]:checked');
      var source=mode;
      if(mode&&mode.value==='contact'){var select=form.querySelector('[name="sender_contact_id"]');source=select&&select.selectedOptions?select.selectedOptions[0]:null;}
      var manualName=form.querySelector('[name="sender_name"]');
      var signatureValues={};
      try{signatureValues=JSON.parse(source?source.getAttribute('data-sender-signature-values')||'{}':'{}')||{};}catch(ignore){signatureValues={};}
      var name=manualName&&manualName.value.trim()?manualName.value.trim():(source?source.getAttribute('data-sender-name')||'Wenzel Logistics':'Wenzel Logistics');
      signatureValues.name=name;
      return {name:name,email:source?source.getAttribute('data-sender-email')||'':'',phone:source?source.getAttribute('data-sender-phone')||'':'',signature:source?source.getAttribute('data-sender-signature')||'':'',signatureHtml:String(signatureValues.signature_html||''),signatureValues:signatureValues};
    }

    function personalize(value, signatureContext) {
      var sender=senderPreview();
      var output=window.WenzelPhoneClearLine.prepare(String(value || ''),{'{user.phone}':sender.signatureValues.phone||'', '{user.mobile}':sender.signatureValues.mobile||''});
      ['phone','mobile'].forEach(function(key){var number=String(sender.signatureValues[key]||'');output=output.replaceAll('{{user.'+key+'}}',number).replaceAll('{user.'+key+'}',number);});
      ['website','url'].forEach(function(key){output=output.replaceAll('{{company.'+key+'}}',String(sender.signatureValues[key]||'')).replaceAll('{company.'+key+'}',String(sender.signatureValues[key]||''));});
      var sample={};
      if(selectedValue('recipient_mode','list')==='list'){
        var listSelect=form.querySelector('[name="list_id"]'),option=listSelect&&listSelect.selectedOptions?listSelect.selectedOptions[0]:null;
        try{sample=JSON.parse(option?option.getAttribute('data-personalization-sample')||'{}':'{}');}catch(ignore){sample={};}
      }else if(selectedValue('recipient_mode','list')==='system'){sample=directRecipientSample();}
      if(signatureContext){['name','position','email','phone','mobile','office','company','website','url','logo_url','extra','photo_url'].forEach(function(key){output=output.replaceAll('{'+key+'}',String(sender.signatureValues[key]||''));});}
      var custom=sample.custom_fields&&typeof sample.custom_fields==='object'?sample.custom_fields:{};
      Object.keys(custom).forEach(function(key){if(/^[a-z][a-z0-9_]{0,79}$/.test(key))output=output.replaceAll('{'+key+'}',String(custom[key]??''));});
      var canonical={vorname:sample.first_name??'Max',nachname:sample.last_name??'Mustermann',firma:sample.company_name??'Musterfirma',email:signatureContext?String(sender.signatureValues.email||''):(sample.email??'max@beispiel.at'),land:sample.country_code??'AT',sprache:sample.language_code??'de',abteilung:sample.department??'Einkauf'};
      Object.keys(canonical).forEach(function(key){output=output.replaceAll('{'+key+'}',String(canonical[key]));});
      return output.replaceAll('{jahr}', String(new Date().getFullYear())).replaceAll('{absender_email}', sender.email).replaceAll('{absender_telefon}', sender.phone).replaceAll('{absender_signatur}', sender.signature).replaceAll('{absender}', sender.name);
    }

    function signatureLogos(value) {
      var sender=senderPreview(),logo=String(sender.signatureValues.logo_url||'');
      try{if(logo)logo=new URL(logo,window.location.origin).href;}catch(ignore){logo='';}
      if(!/^https:\/\//i.test(logo))logo='';
      return String(value||'').replace(/\{logo:(\d{1,3})\}/gi,function(match,heightValue){if(!logo)return '';var height=Math.max(10,Math.min(300,Number(heightValue)||50));return '<img src="'+esc(logo)+'" alt="" height="'+height+'" style="display:block;height:'+height+'px;width:auto;max-width:100%;border:0">';});
    }

    function signatureContent(value) {
      return signatureLogos(value).replace(/\{signatur\}/gi,senderPreview().signatureHtml);
    }

    function renderPreview() {
      var body = blocks().map(function (block) {
        var text = personalize(block.text,block.type==='signature');
        if (block.type === 'heading') return '<h2>' + esc(text) + '</h2>';
        if (block.type === 'button') return block.url ? '<p><a class="preview-button" href="' + esc(personalize(block.url)) + '">' + esc(text || 'Mehr erfahren') + '</a></p>' : '';
        if (block.type === 'image') {
          if (!block.image_url) return '<div class="preview-image-empty">Bitte ein Bild auswählen</div>';
          var image = '<img class="preview-image" src="' + esc(block.image_url) + '" alt="' + esc(personalize(block.alt)) + '">';
          return block.url ? '<a href="' + esc(personalize(block.url)) + '">' + image + '</a>' : image;
        }
        if (block.type === 'two_column') {
          var columns=(block.columns||[]).map(function(column,index){var columnText=personalize(column.text);var textHtml=columnText?( /<[a-z][\s\S]*>/i.test(columnText)?safeRichHtml(columnText):esc(columnText).replace(/\n/g,'<br>')):'';var hasText=String(textHtml).replace(/<br\s*\/?\s*>/gi,'').replace(/<[^>]*>/g,'').replace(/&nbsp;|&#160;|&#x0*a0;/gi,'').trim()!=='';var image=column.image_url?'<img class="preview-image'+(hasText?'':' preview-image--flush')+'" src="'+esc(column.image_url)+'" alt="'+esc(personalize(column.alt))+'">':'';var padding=block.background==='light_gray'?(index===0?twoColumnTextPaddingTop+'px 0 '+twoColumnTextPaddingBottom+'px '+twoColumnTextPaddingOuter+'px':twoColumnTextPaddingTop+'px '+twoColumnTextPaddingOuter+'px '+twoColumnTextPaddingBottom+'px 0'):'20px';return '<div class="preview-column">'+image+(hasText?'<div class="preview-text" style="padding:'+padding+'">'+textHtml+'</div>':'')+'</div>';});
          var ratioParts=String(block.ratio||'50_50').split('_'),ratio=[Number(ratioParts[0]),Number(ratioParts[1])];if(ratio[0]<10||ratio[1]<10||ratio[0]+ratio[1]!==100)ratio=[50,50];
          return '<div class="preview-columns" style="grid-template-columns:minmax(0,'+ratio[0]+'fr) minmax(0,'+ratio[1]+'fr)'+(block.background==='light_gray'?';background:'+esc(twoColumnBackgroundColor):'')+'">'+columns.join('')+'</div>';
        }
        if (block.type === 'divider') return '<hr>';
        if (block.type === 'signature') return '<div class="preview-signature">' + signatureContent(/<[a-z][\s\S]*>/i.test(text) ? safeRichHtml(text) : esc(text).replace(/\n/g, '<br>')) + '</div>';
        return '<div class="preview-text">' + (/<[a-z][\s\S]*>/i.test(text) ? safeRichHtml(text) : esc(text).replace(/\n/g, '<br>')) + '</div>';
      }).join('');
      var infoMail = selectedValue('design_style', 'newsletter_classic') === 'info_mail';
      var footer = infoMail ? '' : '<div class="footer">Newsletter abbestellen</div>';
      frame.srcdoc = '<!doctype html><html><head><meta charset="utf-8"><style>body{margin:0;background:' + (infoMail ? '#fff' : '#f5f5f5') + ';font:16px/1.65 Arial,sans-serif;color:#252a35;padding:28px 12px}.mail{max-width:'+mailWidth+'px;margin:auto;background:#fff;border-radius:8px;padding:' + (infoMail ? '8px 0' : '32px') + '}h2{font-size:24px;line-height:1.25;color:#111429;margin:0 0 16px}.preview-text{margin:0 0 16px}.preview-text p:first-child{margin-top:0}.preview-text p:last-child{margin-bottom:0}.preview-signature{margin-top:28px}.preview-image{display:block;width:100%;max-width:100%;height:auto;margin:0 0 20px}.preview-image-empty{border:1px dashed #b9c1ce;padding:24px;text-align:center;color:#697080;margin-bottom:20px}.preview-columns{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:'+columnGap+'px;margin:0 0 8px}.preview-column .preview-image{margin:0}.preview-column .preview-text{margin:0;padding:20px}.preview-button{display:inline-block;padding:12px 20px;background:#82bc21;color:#111429;text-decoration:none;font-weight:700;border-radius:4px}hr{border:0;border-top:1px solid #d9dde3;margin:24px 0}.footer{border-top:1px solid #d9dde3;margin-top:32px;padding-top:16px;color:#697080;font-size:12px}@media(max-width:520px){.preview-columns{grid-template-columns:1fr!important;gap:0}.preview-column{padding-bottom:8px}.preview-column:last-child{padding-bottom:0}}</style></head><body><div class="mail">' + body + footer + '</div></body></html>';
      content.value = JSON.stringify(blocks());
    }

    root.addEventListener('click', function (event) {
      var add = event.target.closest('[data-add-block]');
      if (add) { var added=blockTemplate(add.getAttribute('data-add-block')); var signature=list.querySelector('[data-signature-block]');list.insertBefore(added,signature); syncBlock(added); if(add.getAttribute('data-add-block')==='image'){imageTarget=added;if(window.UIkit)window.UIkit.modal('#newsletterImageLibrary').show();} renderPreview(); return; }
      var block = event.target.closest('[data-newsletter-block]');
      if (!block) return;
      if (event.target.closest('[data-open-image-library]')) { imageTarget=event.target.closest('[data-column-panel]')||block;if(window.UIkit)window.UIkit.modal('#newsletterImageLibrary').show();return; }
      if (event.target.closest('[data-block-remove]')) { block.querySelectorAll('[data-block-text],[data-column-text]').forEach(function(blockText){var blockEditor=richEditors.get(blockText);if(blockEditor)blockEditor.destruct();});block.remove(); }
      else if (event.target.closest('[data-block-up]') && block.previousElementSibling) list.insertBefore(block, block.previousElementSibling);
      else if (event.target.closest('[data-block-down]') && block.nextElementSibling && !block.nextElementSibling.matches('[data-signature-block]')) list.insertBefore(block.nextElementSibling, block);
      renderPreview();
    });
    root.addEventListener('input', function (event) { if (event.target.matches('[name="direct_recipients"]')) updatePersonalizationFields(); if (event.target.matches('[data-block-type],[data-block-text],[data-block-url],[data-block-image-alt],[data-block-image-url],[data-column-text],[data-column-alt],[data-two-column-background],[data-two-column-ratio],[name="sender_name"]')) { if (event.target.matches('[data-block-type]')) syncBlock(event.target.closest('[data-newsletter-block]')); renderPreview(); } });
    root.addEventListener('change', function (event) {
      if (event.target.matches('[data-block-type]')) syncBlock(event.target.closest('[data-newsletter-block]'));
      if (event.target.matches('[name="recipient_mode"],[name="design_style"],[name="sender_mode"]')) updateCampaignChoices();
      if (event.target.matches('[name="list_id"]')) updatePersonalizationFields();
      if (event.target.matches('[data-block-type],[data-two-column-background],[data-two-column-ratio],[name="design_style"],[name="sender_mode"],[name="sender_contact_id"]')) renderPreview();
    });
    form.addEventListener('submit', function (event) {
      content.value = JSON.stringify(blocks());
      if(selectedValue('recipient_mode','list')==='system' && !(Number(systemContactId&&systemContactId.value||0)>0) && !(Number(systemLeadId&&systemLeadId.value||0)>0) && !directRecipientSample().email){
        event.preventDefault();
        if(systemSearch){systemSearch.setCustomValidity('Bitte einen Systemkontakt auswählen.');systemSearch.reportValidity();systemSearch.setCustomValidity('');systemSearch.focus();}
      }
    });
    var initialBlocks=[];var initialSource=document.querySelector('[data-newsletter-initial-blocks]');try{initialBlocks=JSON.parse(initialSource?initialSource.textContent||'[]':'[]');}catch(ignore){initialBlocks=[];}
    list.querySelectorAll('[data-newsletter-block]').forEach(function(block,index){
      var initial=initialBlocks[index]||{},typeControl=block.querySelector('[data-block-type]');
      if(typeControl&&typeControl.tagName==='SELECT'&&!typeControl.querySelector('option[value="two_column"]')){var option=document.createElement('option');option.value='two_column';option.textContent='2 Spalten';typeControl.insertBefore(option,typeControl.querySelector('option[value="divider"]'));}
      if(typeControl&&initial.type)typeControl.value=initial.type;
      if(!block.querySelector('[data-two-column-wrap]')){var wrap=document.createElement('div');wrap.setAttribute('data-two-column-wrap','');wrap.hidden=true;block.appendChild(wrap);}
      block.querySelector('[data-two-column-wrap]').setAttribute('data-columns-json',JSON.stringify(initial.columns||[]));block.querySelector('[data-two-column-wrap]').setAttribute('data-background',initial.background||'none');block.querySelector('[data-two-column-wrap]').setAttribute('data-ratio',initial.ratio||(initial.type==='two_column'?'50_50':''));syncBlock(block);
    });
    var addActions=root.querySelector('.wc-newsletter-add-actions');if(addActions&&!addActions.querySelector('[data-add-block="two_column"]')){var addColumns=document.createElement('button');addColumns.className='wc-button wc-button--secondary';addColumns.type='button';addColumns.setAttribute('data-add-block','two_column');addColumns.innerHTML='<span uk-icon="thumbnails"></span> 2 Spalten';var addButton=addActions.querySelector('[data-add-block="button"]');addActions.insertBefore(addColumns,addButton||null);}
    updateCampaignChoices();
    renderPreview();

    function chooseImage(button) {
      if (!imageTarget) return;
      var columnTarget=imageTarget.matches('[data-column-panel]');
      var preview=imageTarget.querySelector(columnTarget?'[data-column-image-preview]':'[data-block-image-preview]');
      imageTarget.querySelector(columnTarget?'[data-column-image-id]':'[data-block-image-id]').value=button.getAttribute('data-image-id') || '0';
      preview.querySelector('img').src=button.getAttribute('data-image-url') || '';
      preview.querySelector(columnTarget?'[data-column-image-name]':'[data-block-image-name]').textContent=button.getAttribute('data-image-name') || '';
      preview.hidden=false;
      var alt=imageTarget.querySelector(columnTarget?'[data-column-alt]':'[data-block-image-alt]');
      if (!alt.value) alt.value=button.getAttribute('data-image-alt') || '';
      if(window.UIkit)window.UIkit.modal('#newsletterImageLibrary').hide();
      renderPreview();
    }

    function addImageToLibrary(image) {
      var existing=document.querySelector('[data-image-select][data-image-id="'+String(image.id)+'"]');
      if(existing)return existing;
      var targetLibrary=document.querySelector('[data-image-library]');
      if(!targetLibrary)return null;
      var card=document.createElement('article');card.className='wc-newsletter-image-card';card.setAttribute('data-image-card','');card.innerHTML='<button type="button" class="wc-newsletter-image-choice" data-image-select><img alt=""><strong></strong><small></small></button><button class="wc-button wc-button--ghost wc-button--small" type="button" data-image-archive>Ausblenden</button>';
      var choice=card.querySelector('[data-image-select]');choice.setAttribute('data-image-id',image.id);choice.setAttribute('data-image-url',image.url);choice.setAttribute('data-image-name',image.original_name);choice.setAttribute('data-image-alt',image.alt_text||'');choice.querySelector('img').src=image.url;choice.querySelector('strong').textContent=image.original_name;choice.querySelector('small').textContent=image.width_px+' × '+image.height_px+' px';var archiveButton=card.querySelector('[data-image-archive]');if(targetLibrary.hasAttribute('data-image-archive-disabled'))archiveButton.remove();else archiveButton.setAttribute('data-image-id',image.id);targetLibrary.prepend(card);var empty=document.querySelector('[data-image-empty]');if(empty)empty.hidden=true;
      return choice;
    }

    var library=document.querySelector('[data-image-library]');
    if (library) library.addEventListener('click',function(event){
      var select=event.target.closest('[data-image-select]');if(select){chooseImage(select);return;}
      var archive=event.target.closest('[data-image-archive]');if(!archive)return;
      if(!window.confirm('Bild aus der Verwaltung ausblenden? Bestehende Kampagnen behalten es.'))return;
      var data=new URLSearchParams();data.set('_csrf',form.querySelector('[name="_csrf"]').value);data.set('id',archive.getAttribute('data-image-id'));
      newsletterFetch('/system/newsletters/images/archive',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded','Accept':'application/json'},body:data.toString()}).then(function(response){return response.json().then(function(result){if(!response.ok||!result.ok)throw new Error(result.error||'Bild konnte nicht ausgeblendet werden.');return result;});}).then(function(){archive.closest('[data-image-card]').remove();var empty=document.querySelector('[data-image-empty]');if(empty&&!library.querySelector('[data-image-card]'))empty.hidden=false;}).catch(function(error){window.alert(error.message);});
    });

    var globalAttachmentImages=document.querySelector('[data-global-attachment-image-library]');
    if(globalAttachmentImages)globalAttachmentImages.addEventListener('click',function(event){
      var button=event.target.closest('[data-import-global-attachment-image]');if(!button||button.disabled)return;
      var status=document.querySelector('[data-global-attachment-image-status]');
      var data=new URLSearchParams();data.set('_csrf',form.querySelector('[name="_csrf"]').value);data.set('attachment_id',button.getAttribute('data-attachment-id')||'0');button.disabled=true;if(status)status.textContent='Bild wird aus den globalen Anhängen übernommen …';
      newsletterFetch('/system/newsletters/images/import-attachment',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded','Accept':'application/json'},body:data.toString()}).then(function(response){return response.json().then(function(result){if(!response.ok||!result.ok)throw new Error(result.error||'Bild konnte nicht übernommen werden.');return result.image;});}).then(function(image){var choice=addImageToLibrary(image);if(!choice)throw new Error('Die Bildverwaltung ist nicht verfügbar.');if(status)status.textContent='Bild wurde aus den globalen Anhängen übernommen und eingefügt.';chooseImage(choice);}).catch(function(error){button.disabled=false;if(status)status.textContent=error.message;});
    });

    var uploadButton=document.querySelector('[data-image-upload-button]');
    if(uploadButton)uploadButton.addEventListener('click',function(){
      var picker=document.querySelector('[data-image-upload]'),alt=document.querySelector('[data-image-upload-alt]'),status=document.querySelector('[data-image-status]');
      if(!picker||!picker.files||!picker.files[0]){if(status)status.textContent='Bitte zuerst eine Bilddatei auswählen.';return;}
      var data=new FormData();data.append('_csrf',form.querySelector('[name="_csrf"]').value);data.append('image',picker.files[0]);data.append('alt_text',alt?alt.value:'');uploadButton.disabled=true;if(status)status.textContent='Bild wird hochgeladen …';
      newsletterFetch('/system/newsletters/images/upload',{method:'POST',credentials:'same-origin',headers:{'Accept':'application/json'},body:data}).then(function(response){return response.json().then(function(result){if(!response.ok||!result.ok)throw new Error(result.error||'Bild konnte nicht hochgeladen werden.');return result.image;});}).then(function(image){
        var choice=addImageToLibrary(image);if(!choice)throw new Error('Die Bildverwaltung ist nicht verfügbar.');picker.value='';if(alt)alt.value='';if(status)status.textContent='Bild wurde hochgeladen und eingefügt.';chooseImage(choice);
      }).catch(function(error){if(status)status.textContent=error.message;}).finally(function(){uploadButton.disabled=false;});
    });
  }

  function queue() {
    var button = document.querySelector('[data-newsletter-process]');
    if (!button) return;
    button.addEventListener('click', function () {
      var csrf = document.querySelector('input[name="_csrf"]');
      if (!csrf) return;
      button.disabled = true;
      var body = new URLSearchParams(); body.set('_csrf', csrf.value);
      newsletterFetch('/system/newsletters/process', {method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded','X-Requested-With':'XMLHttpRequest'},body:body.toString(),credentials:'same-origin'})
        .then(function (response) { return response.json(); })
        .then(function (result) { if (!result.ok) throw new Error(result.error || 'Queue-Fehler'); window.location.reload(); })
        .catch(function (error) { button.disabled = false; window.alert(error.message); });
    });
  }

  function campaignProgress() {
    var root=document.querySelector('[data-newsletter-campaign-progress]');
    if(!root)return;
    var campaignId=Number(root.getAttribute('data-campaign-id')||0);
    var active=root.getAttribute('data-active')==='1';
    var timer=null;
    var labels={draft:'Entwurf',queued:'In Queue',sending:'Wird versendet',sent:'Versendet',failed:'Fehlgeschlagen',cancelled:'Abgebrochen'};
    function set(name,value){var element=root.querySelector('[data-progress-'+name+']');if(element)element.textContent=String(value);}
    function schedule(){if(active&&document.visibilityState!=='hidden')timer=window.setTimeout(load,3000);}
    function load(){
      window.clearTimeout(timer);
      newsletterFetch('/system/newsletters/campaigns/progress?id='+encodeURIComponent(campaignId),{credentials:'same-origin',headers:{'Accept':'application/json'},cache:'no-store'})
        .then(function(response){return response.json().then(function(result){if(!response.ok||!result.ok)throw new Error(result.error||'Status konnte nicht geladen werden.');return result.progress;});})
        .then(function(progress){
          var total=Number(progress.total||0),pending=Number(progress.pending||0),done=Math.max(0,total-pending),percent=total>0?Math.round(done/total*100):0;
          ['pending','sent','failed','suppressed','cancelled'].forEach(function(name){set(name,Number(progress[name]||0));});
          set('total',total);set('total-stat',total);set('done',done);set('percent',percent);set('status',labels[progress.status]||progress.status);
          var bar=root.querySelector('[data-progress-bar]'),meter=root.querySelector('[role="progressbar"]');if(bar)bar.style.width=percent+'%';if(meter)meter.setAttribute('aria-valuenow',String(percent));
          var connection=root.querySelector('[data-progress-connection]');if(connection)connection.textContent='Zuletzt aktualisiert um '+new Date().toLocaleTimeString('de-AT',{hour:'2-digit',minute:'2-digit',second:'2-digit'})+' Uhr';
          active=progress.status==='queued'||progress.status==='sending';root.setAttribute('data-active',active?'1':'0');
          if(!active){var cancel=document.querySelector('[data-newsletter-cancel-panel]');if(cancel)cancel.hidden=true;}
        })
        .catch(function(error){var connection=root.querySelector('[data-progress-connection]');if(connection)connection.textContent='Aktualisierung fehlgeschlagen: '+error.message;})
        .finally(schedule);
    }
    document.addEventListener('visibilitychange',function(){if(document.visibilityState==='visible'&&active)load();else window.clearTimeout(timer);});
    if(active)load();
  }

  function settingsEditor() {
    var textarea=document.querySelector('[data-newsletter-template-editor]');
    if(!textarea||typeof window.Jodit==='undefined')return;
    var editor=window.Jodit.make(textarea,{height:360,language:'de',toolbarAdaptive:false,askBeforePasteHTML:false,askBeforePasteFromWord:false,defaultActionOnPaste:'insert_clear_html',enter:'P',buttons:['bold','italic','underline','strikethrough','|','ul','ol','|','paragraph','align','link','hr','|','eraser','undo','redo'],placeholder:'Vorlage für die Unternehmensvorstellung eingeben …'});
    window.WenzelEditorVariables?.jodit(editor,textarea);
  }

  // Keep the open editor and selected files when a tenant changed or validation fails.
  // No automatic retry: a network error can occur after an operation was committed.
  document.addEventListener('submit', async function(event) {
    var form=event.target;
    if(event.defaultPrevented||!(form instanceof HTMLFormElement)||form.method.toLowerCase()!=='post'||!form.querySelector('[name="newsletter_context"]'))return;
    var action=(event.submitter&&event.submitter.getAttribute('formaction'))||form.action;
    if(!new URL(action,location.href).pathname.startsWith('/system/newsletters')&&!new URL(action,location.href).pathname.startsWith('/system/settings/newsletters'))return;
    event.preventDefault();
    if(form.dataset.newsletterSubmitting==='1')return;
    var data=new FormData(form,event.submitter);form.dataset.newsletterSubmitting='1';
    try{
      var response=await fetch(action,{method:'POST',credentials:'same-origin',headers:{'X-Newsletter-Form':'1',Accept:'application/json'},body:data});
      var type=response.headers.get('content-type')||'';
      if(type.includes('application/json')){
        var result=await response.json();
        if(!response.ok||result.error)throw new Error(result.error||'Speichern fehlgeschlagen. Ihre Eingaben bleiben erhalten.');
        if(result.redirect){location.assign(result.redirect);return;}
      }else{
        var html=await response.text();var doc=new DOMParser().parseFromString(html,'text/html');
        var alert=doc.querySelector('[role="alert"],.wc-alert--danger,.uk-alert-danger');
        throw new Error(alert?alert.textContent.trim():'Der Vorgang konnte nicht bestätigt werden. Ihre Eingaben bleiben erhalten. Bitte zuerst den gespeicherten Stand in einem zweiten Tab prüfen.');
      }
    }catch(error){window.alert(error.message||'Verbindung unterbrochen. Ihre Eingaben bleiben erhalten. Bitte zuerst den gespeicherten Stand in einem zweiten Tab prüfen.');}
    finally{delete form.dataset.newsletterSubmitting;}
  });

  document.addEventListener('DOMContentLoaded', function () { sourceForm(); editor(); queue(); campaignProgress(); settingsEditor(); });
})();
