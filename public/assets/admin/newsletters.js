(function () {
  'use strict';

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
    if (!list || !content || !frame) return;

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
      } else {
        var direct = form.querySelector('[name="direct_recipients"]');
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
      updatePersonalizationFields();
    }

    function blockTemplate(type) {
      var article = document.createElement('article');
      article.className = 'wc-newsletter-block';
      article.setAttribute('data-newsletter-block', '');
      article.innerHTML = '<div class="wc-newsletter-block__toolbar"><label>Blocktyp <select class="wc-select wc-newsletter-block__type" data-block-type><option value="heading">Überschrift</option><option value="text">Text</option><option value="button">Button</option><option value="image">Bild</option><option value="divider">Trennlinie</option></select></label><div class="wc-actions"><button class="wc-button wc-button--ghost wc-button--icon" type="button" data-block-up aria-label="Nach oben" uk-icon="arrow-up"></button><button class="wc-button wc-button--ghost wc-button--icon" type="button" data-block-down aria-label="Nach unten" uk-icon="arrow-down"></button><button class="wc-button wc-button--danger wc-button--icon" type="button" data-block-remove aria-label="Entfernen" uk-icon="trash"></button></div></div><div class="wc-field" data-block-text-wrap><label class="wc-field__label">Text</label><textarea class="wc-textarea" rows="4" data-block-text data-editorjs="off"></textarea></div><div class="wc-field" data-block-url-wrap hidden><label class="wc-field__label">Zieladresse (https:// oder Variable)</label><input class="wc-input" type="text" inputmode="url" data-block-url placeholder="https://… oder {website}"></div><div data-block-image-wrap hidden><input type="hidden" data-block-image-id value="0"><div class="wc-newsletter-selected-image" data-block-image-preview hidden><img src="" alt=""><span data-block-image-name></span></div><button class="wc-button wc-button--secondary" type="button" data-open-image-library><span uk-icon="image"></span> Bild aus Verwaltung wählen</button><div class="wc-newsletter-image-fields"><div class="wc-field"><label class="wc-field__label">Alternativtext</label><input class="wc-input" data-block-image-alt maxlength="255"></div><div class="wc-field"><label class="wc-field__label">Optionale Verlinkung (https:// oder Variable)</label><input class="wc-input" type="text" inputmode="url" data-block-image-url placeholder="https://… oder {website}"></div></div></div>';
      article.querySelector('[data-block-type]').value = type;
      return article;
    }

    function syncBlock(block) {
      var type = block.querySelector('[data-block-type]').value;
      block.querySelector('[data-block-text-wrap]').hidden = type === 'divider' || type === 'image';
      block.querySelector('[data-block-url-wrap]').hidden = type !== 'button';
      block.querySelector('[data-block-image-wrap]').hidden = type !== 'image';
      var text = block.querySelector('[data-block-text]');
      text.rows = type === 'text' || type === 'signature' ? 8 : 2;
      var label = block.querySelector('[data-block-text-wrap] .wc-field__label');
      if (label) label.textContent = type === 'signature' ? 'Signaturinhalt' : (type === 'text' ? 'Text und Formatierung' : 'Text');
      if (type === 'button' && !text.value) text.value = 'Mehr erfahren';
      var rich = richEditors.get(text);
      if (rich && rich.container) rich.container.hidden = type !== 'text' && type !== 'signature';
      if ((type === 'text' || type === 'signature') && !rich && typeof window.Jodit !== 'undefined') {
        var readOnly = text.disabled;
        rich = window.Jodit.make(text, {
          height: 250,
          language: 'de',
          readonly: readOnly,
          toolbarAdaptive: false,
          askBeforePasteHTML: false,
          askBeforePasteFromWord: false,
          defaultActionOnPaste: 'insert_clear_html',
          enter: 'P',
          buttons: ['bold','italic','underline','strikethrough','|','ul','ol','|','paragraph','link','hr','|','eraser','undo','redo'],
          placeholder: 'Newsletter-Text eingeben …'
        });
        richEditors.set(text, rich);
        if (!readOnly) rich.e.on('change', renderPreview);
      }
    }

    function blocks() {
      return Array.from(list.querySelectorAll('[data-newsletter-block]')).map(function (block) {
        var textarea = block.querySelector('[data-block-text]');
        var rich = richEditors.get(textarea);
        return {
          type: block.querySelector('[data-block-type]').value,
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
        Array.from(node.attributes).forEach(function (attribute) {
          if (node.tagName !== 'A' || attribute.name !== 'href' || !/^https:\/\//i.test(attribute.value)) node.removeAttribute(attribute.name);
        });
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
      var output=String(value || '');
      var sample={};
      if(selectedValue('recipient_mode','list')==='list'){
        var listSelect=form.querySelector('[name="list_id"]'),option=listSelect&&listSelect.selectedOptions?listSelect.selectedOptions[0]:null;
        try{sample=JSON.parse(option?option.getAttribute('data-personalization-sample')||'{}':'{}');}catch(ignore){sample={};}
      }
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
        if (block.type === 'divider') return '<hr>';
        if (block.type === 'signature') return '<div class="preview-signature">' + signatureContent(/<[a-z][\s\S]*>/i.test(text) ? safeRichHtml(text) : esc(text).replace(/\n/g, '<br>')) + '</div>';
        return '<div class="preview-text">' + (/<[a-z][\s\S]*>/i.test(text) ? safeRichHtml(text) : esc(text).replace(/\n/g, '<br>')) + '</div>';
      }).join('');
      var infoMail = selectedValue('design_style', 'newsletter_classic') === 'info_mail';
      var footer = infoMail ? '' : '<div class="footer">Newsletter abbestellen</div>';
      frame.srcdoc = '<!doctype html><html><head><meta charset="utf-8"><style>body{margin:0;background:' + (infoMail ? '#fff' : '#f5f5f5') + ';font:16px/1.65 Arial,sans-serif;color:#252a35;padding:28px 12px}.mail{max-width:576px;margin:auto;background:#fff;border-radius:8px;padding:' + (infoMail ? '8px 0' : '32px') + '}h2{font-size:24px;line-height:1.25;color:#111429;margin:0 0 16px}.preview-text{margin:0 0 16px}.preview-text p:first-child{margin-top:0}.preview-signature{margin-top:28px}.preview-image{display:block;width:100%;max-width:100%;height:auto;margin:0 0 20px}.preview-image-empty{border:1px dashed #b9c1ce;padding:24px;text-align:center;color:#697080;margin-bottom:20px}.preview-button{display:inline-block;padding:12px 20px;background:#82bc21;color:#111429;text-decoration:none;font-weight:700;border-radius:4px}hr{border:0;border-top:1px solid #d9dde3;margin:24px 0}.footer{border-top:1px solid #d9dde3;margin-top:32px;padding-top:16px;color:#697080;font-size:12px}</style></head><body><div class="mail">' + body + footer + '</div></body></html>';
      content.value = JSON.stringify(blocks());
    }

    root.addEventListener('click', function (event) {
      var add = event.target.closest('[data-add-block]');
      if (add) { var added=blockTemplate(add.getAttribute('data-add-block')); var signature=list.querySelector('[data-signature-block]');list.insertBefore(added,signature); syncBlock(added); if(add.getAttribute('data-add-block')==='image'){imageTarget=added;if(window.UIkit)window.UIkit.modal('#newsletterImageLibrary').show();} renderPreview(); return; }
      var block = event.target.closest('[data-newsletter-block]');
      if (!block) return;
      if (event.target.closest('[data-open-image-library]')) { imageTarget=block;if(window.UIkit)window.UIkit.modal('#newsletterImageLibrary').show();return; }
      if (event.target.closest('[data-block-remove]')) { var blockText=block.querySelector('[data-block-text]');var blockEditor=richEditors.get(blockText);if(blockEditor)blockEditor.destruct();block.remove(); }
      else if (event.target.closest('[data-block-up]') && block.previousElementSibling) list.insertBefore(block, block.previousElementSibling);
      else if (event.target.closest('[data-block-down]') && block.nextElementSibling && !block.nextElementSibling.matches('[data-signature-block]')) list.insertBefore(block.nextElementSibling, block);
      renderPreview();
    });
    root.addEventListener('input', function (event) { if (event.target.matches('[name="direct_recipients"]')) updatePersonalizationFields(); if (event.target.matches('[data-block-type],[data-block-text],[data-block-url],[data-block-image-alt],[data-block-image-url],[name="sender_name"]')) { if (event.target.matches('[data-block-type]')) syncBlock(event.target.closest('[data-newsletter-block]')); renderPreview(); } });
    root.addEventListener('change', function (event) {
      if (event.target.matches('[data-block-type]')) syncBlock(event.target.closest('[data-newsletter-block]'));
      if (event.target.matches('[name="recipient_mode"],[name="design_style"],[name="sender_mode"]')) updateCampaignChoices();
      if (event.target.matches('[name="list_id"]')) updatePersonalizationFields();
      if (event.target.matches('[data-block-type],[name="design_style"],[name="sender_mode"],[name="sender_contact_id"]')) renderPreview();
    });
    form.addEventListener('submit', function () { content.value = JSON.stringify(blocks()); });
    list.querySelectorAll('[data-newsletter-block]').forEach(syncBlock);
    updateCampaignChoices();
    renderPreview();

    function chooseImage(button) {
      if (!imageTarget) return;
      var preview=imageTarget.querySelector('[data-block-image-preview]');
      imageTarget.querySelector('[data-block-image-id]').value=button.getAttribute('data-image-id') || '0';
      preview.querySelector('img').src=button.getAttribute('data-image-url') || '';
      preview.querySelector('[data-block-image-name]').textContent=button.getAttribute('data-image-name') || '';
      preview.hidden=false;
      var alt=imageTarget.querySelector('[data-block-image-alt]');
      if (!alt.value) alt.value=button.getAttribute('data-image-alt') || '';
      if(window.UIkit)window.UIkit.modal('#newsletterImageLibrary').hide();
      renderPreview();
    }

    var library=document.querySelector('[data-image-library]');
    if (library) library.addEventListener('click',function(event){
      var select=event.target.closest('[data-image-select]');if(select){chooseImage(select);return;}
      var archive=event.target.closest('[data-image-archive]');if(!archive)return;
      if(!window.confirm('Bild aus der Verwaltung ausblenden? Bestehende Kampagnen behalten es.'))return;
      var data=new URLSearchParams();data.set('_csrf',form.querySelector('[name="_csrf"]').value);data.set('id',archive.getAttribute('data-image-id'));
      fetch('/admin/newsletters/images/archive',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded','Accept':'application/json'},body:data.toString()}).then(function(response){return response.json().then(function(result){if(!response.ok||!result.ok)throw new Error(result.error||'Bild konnte nicht ausgeblendet werden.');return result;});}).then(function(){archive.closest('[data-image-card]').remove();var empty=document.querySelector('[data-image-empty]');if(empty&&!library.querySelector('[data-image-card]'))empty.hidden=false;}).catch(function(error){window.alert(error.message);});
    });

    var uploadButton=document.querySelector('[data-image-upload-button]');
    if(uploadButton)uploadButton.addEventListener('click',function(){
      var picker=document.querySelector('[data-image-upload]'),alt=document.querySelector('[data-image-upload-alt]'),status=document.querySelector('[data-image-status]');
      if(!picker||!picker.files||!picker.files[0]){if(status)status.textContent='Bitte zuerst eine Bilddatei auswählen.';return;}
      var data=new FormData();data.append('_csrf',form.querySelector('[name="_csrf"]').value);data.append('image',picker.files[0]);data.append('alt_text',alt?alt.value:'');uploadButton.disabled=true;if(status)status.textContent='Bild wird hochgeladen …';
      fetch('/admin/newsletters/images/upload',{method:'POST',credentials:'same-origin',headers:{'Accept':'application/json'},body:data}).then(function(response){return response.json().then(function(result){if(!response.ok||!result.ok)throw new Error(result.error||'Bild konnte nicht hochgeladen werden.');return result.image;});}).then(function(image){
        var card=document.createElement('article');card.className='wc-newsletter-image-card';card.setAttribute('data-image-card','');card.innerHTML='<button type="button" class="wc-newsletter-image-choice" data-image-select><img alt=""><strong></strong><small></small></button><button class="wc-button wc-button--ghost wc-button--small" type="button" data-image-archive>Ausblenden</button>';
        var choice=card.querySelector('[data-image-select]');choice.setAttribute('data-image-id',image.id);choice.setAttribute('data-image-url',image.url);choice.setAttribute('data-image-name',image.original_name);choice.setAttribute('data-image-alt',image.alt_text||'');choice.querySelector('img').src=image.url;choice.querySelector('strong').textContent=image.original_name;choice.querySelector('small').textContent=image.width_px+' × '+image.height_px+' px';card.querySelector('[data-image-archive]').setAttribute('data-image-id',image.id);library.prepend(card);var empty=document.querySelector('[data-image-empty]');if(empty)empty.hidden=true;picker.value='';if(alt)alt.value='';if(status)status.textContent='Bild wurde hochgeladen und eingefügt.';chooseImage(choice);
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
      fetch('/admin/newsletters/process', {method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded','X-Requested-With':'XMLHttpRequest'},body:body.toString(),credentials:'same-origin'})
        .then(function (response) { return response.json(); })
        .then(function (result) { if (!result.ok) throw new Error(result.error || 'Queue-Fehler'); window.location.reload(); })
        .catch(function (error) { button.disabled = false; window.alert(error.message); });
    });
  }

  document.addEventListener('DOMContentLoaded', function () { sourceForm(); editor(); queue(); });
})();
