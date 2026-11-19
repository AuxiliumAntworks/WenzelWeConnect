(function () {
  'use strict';
  document.querySelectorAll('form[data-news-editor]').forEach(function (form) {
    var area = form.querySelector('[data-news-body]');
    var picker = form.querySelector('[data-news-file]');
    var status = form.querySelector('[data-news-upload-status]');
    if (!area || area.dataset.newsInitialized) return;
    if (!window.Jodit) { status.textContent = 'Der Editor konnte nicht geladen werden. Bitte neu laden.'; return; }
    area.dataset.newsInitialized = '1';
    // Nutzerauftrag 18.11.2026: auch für das Hilfedokument Budgetplanung; ohne Datenattribute gelten die News-Werte.
    var cfg = form.dataset;
    var uploadUrl = cfg.editorUploadUrl || '/system/news/image-upload';
    var uploadFields = (cfg.editorUploadFields || '_csrf,context,signature').split(',');
    var imageUrl = cfg.editorImageUrl || '/system/news/image?id=';
    var imageAttribute = cfg.editorImageAttribute || 'data-news-image-id';
    var pending = 0, failed = false;
    var editor = window.Jodit.make(area, {
      height: 360, language: 'de', toolbarAdaptive: true,
      askBeforePasteHTML: false, askBeforePasteFromWord: false,
      defaultActionOnPaste: 'insert_clear_html', enter: 'P',
      buttons: ['bold','italic','underline','ul','ol','paragraph','link','hr','undo','redo','fullsize'],
      buttonsMD: ['bold','italic','ul','ol','link','undo','redo'],
      buttonsSM: ['bold','italic','ul','link','undo','redo'],
      buttonsXS: ['bold','italic','link','undo','redo'],
      extraButtons: [{name:'newsImage',icon:'image',tooltip:'Bild oder Screenshot einfügen',exec:function(){picker.click();}}],
      placeholder: cfg.editorPlaceholder || 'News-Text eingeben …'
    });
    editor.editor.setAttribute('aria-label', cfg.editorLabel || 'News-Text');
    window.WenzelEditorVariables.jodit(editor, area);
    function message(text, error) { status.textContent = text; status.classList.toggle('uk-text-danger', !!error); }
    function placeholder() {
      var span = document.createElement('span');
      span.dataset.newsUploadPending = '1'; span.textContent = '[Bild wird eingefügt …]';
      editor.s.insertNode(span); return span;
    }
    async function upload(file, marker) {
      if (!marker) marker = placeholder();
      pending++;
      try {
        if (!['image/png','image/jpeg','image/webp'].includes(file.type) || file.size > 8*1024*1024) throw new Error('Bitte PNG, JPG oder WebP bis 8 MB einfügen.');
        message('Bild wird hochgeladen …');
        var data = new FormData();
        uploadFields.forEach(function(name){data.append(name,form.elements[name].value);});
        data.append('image',file,file.name || 'screenshot.png');
        var response = await fetch(uploadUrl,{method:'POST',credentials:'same-origin',headers:{Accept:'application/json'},body:data});
        var result = await response.json();
        if (!response.ok || !result.ok || !Number.isSafeInteger(result.id) || result.id < 1) throw new Error(result.error || 'Bild konnte nicht gespeichert werden.');
        var img = document.createElement('img');img.src = imageUrl+result.id;
        img.setAttribute(imageAttribute, String(result.id));img.alt = '';
        // The marker preserves insertion position even if the user keeps typing during upload.
        if (editor.editor.contains(marker)) marker.replaceWith(img);
        editor.synchronizeValues();
      } catch(error) {
        failed = true; marker.textContent='[Bild konnte nicht eingefügt werden]';
        message(error.message || 'Bild-Upload fehlgeschlagen. Bitte erneut einfügen.',true);
      } finally { pending--; if(!pending&&!failed)message('Bilder eingefügt.'); }
    }
    function filesFromClipboard(data) {
      var files = Array.from(data.items || []).filter(function(i){return i.kind==='file'&&i.type.startsWith('image/');}).map(function(i){return i.getAsFile();}).filter(Boolean);
      return files.length ? files : Array.from(data.files || []).filter(function(f){return f.type.startsWith('image/');});
    }
    // Preserve safe text formatting and inline image order when pasting mixed HTML.
    function pasteHtml(html, files) {
      var doc = new DOMParser().parseFromString(html,'text/html'), jobs=[];
      doc.querySelectorAll('script,style,iframe,object,embed,svg,math,form,template').forEach(function(e){e.remove();});
      doc.body.querySelectorAll('*').forEach(function(el){
        var src=el.tagName==='IMG'?el.getAttribute('src'):null;
        Array.from(el.attributes).forEach(function(a){if(!['href','alt'].includes(a.name))el.removeAttribute(a.name);});
        if(el.tagName==='A'&&!/^(https?:\/\/|mailto:|tel:|\/(?!\/))/i.test(el.getAttribute('href')||''))el.removeAttribute('href');
        if(el.tagName==='IMG'){
          var marker=document.createElement('span');marker.dataset.newsUploadPending='1';marker.textContent='[Bild wird eingefügt …]';
          var key='news-paste-'+Date.now()+'-'+jobs.length;marker.id=key;el.replaceWith(marker);
          jobs.push({src:src,key:key,file:files.shift()});
        }
      });
      editor.s.insertHTML(doc.body.innerHTML);
      jobs.forEach(function(job){
        var marker=editor.editor.querySelector('#'+job.key);if(!marker)return;marker.removeAttribute('id');
        if(job.file){upload(job.file,marker);return;}
        if(!/^data:image\/(png|jpeg|webp);base64,/i.test(job.src||'') || job.src.length>12*1024*1024){marker.textContent='[Bild bitte einzeln kopieren und einfügen]';failed=true;message('Ein eingebettetes Bild ist nicht lesbar. Bitte das Bild einzeln kopieren und einfügen.',true);return;}
        // No remote URL fetching; only embedded clipboard bytes are accepted.
        var parts=job.src.split(','),raw;
        try { raw=atob(parts[1]); } catch(error) { marker.textContent='[Bild bitte erneut kopieren und einfügen]';failed=true;message('Die kopierten Bilddaten sind ungültig.',true);return; }
        var bytes=new Uint8Array(raw.length);
        for(var i=0;i<raw.length;i++)bytes[i]=raw.charCodeAt(i);
        upload(new File([bytes],'clipboard.png',{type:parts[0].slice(5).split(';')[0]}),marker);
      });
      files.forEach(function(file){upload(file);});
    }
    editor.editor.addEventListener('paste',function(event){
      var data=event.clipboardData;if(!data)return;
      var files=filesFromClipboard(data),html=data.getData('text/html');
      if(!files.length&&!/<img\b/i.test(html))return;
      event.preventDefault();event.stopImmediatePropagation();failed=false;
      if(/<img\b/i.test(html)){pasteHtml(html,files);return;}
      var text=data.getData('text/plain');if(text){var p=document.createElement('p');p.textContent=text;editor.s.insertNode(p);}
      files.forEach(function(file){upload(file);});
    },true);
    picker.addEventListener('change',function(){failed=false;Array.from(picker.files||[]).forEach(function(file){upload(file);});picker.value='';});
    editor.editor.addEventListener('dragover',function(event){if(Array.from(event.dataTransfer.types||[]).includes('Files'))event.preventDefault();});
    editor.editor.addEventListener('drop',function(event){var files=Array.from(event.dataTransfer.files||[]).filter(function(f){return f.type.startsWith('image/');});if(!files.length)return;event.preventDefault();event.stopImmediatePropagation();failed=false;files.forEach(function(f){upload(f);});},true);
    form.addEventListener('submit',function(event){
      if(pending){event.preventDefault();message('Bitte warten, bis alle Bilder eingefügt sind.',true);return;}
      if(editor.editor.querySelector('[data-news-upload-pending]')){event.preventDefault();message('Ein Bild ist noch nicht eingefügt. Bitte erneut einfügen oder den Bild-Platzhalter entfernen.',true);return;}
      editor.synchronizeValues();
    });
  });
}());
