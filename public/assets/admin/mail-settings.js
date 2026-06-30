(function(){
  'use strict';

  function escapeHtml(value){
    return String(value || '').replace(/[&<>"']/g, function(ch){
      return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[ch];
    });
  }

  function normalizeHtml(html){
    html = String(html || '');
    html = html.replace(/<div><br><\/div>/gi, '<p><br></p>');
    html = html.replace(/<div>/gi, '<p>').replace(/<\/div>/gi, '</p>');
    html = html.replace(/<b>/gi, '<strong>').replace(/<\/b>/gi, '</strong>');
    html = html.replace(/<i>/gi, '<em>').replace(/<\/i>/gi, '</em>');
    html = html.replace(/<span[^>]*>/gi, '').replace(/<\/span>/gi, '');
    html = html.replace(/\sstyle="[^"]*"/gi, '').replace(/\sclass="[^"]*"/gi, '');
    return html;
  }

  function plainToHtml(value){
    value = String(value || '').replace(/\r\n/g, '\n');
    if (!value.trim()) return '<p><br></p>';
    return value.split(/\n{2,}/).map(function(part){
      part = part.trim();
      return part ? '<p>' + escapeHtml(part).replace(/\n/g, '<br>') + '</p>' : '';
    }).join('') || '<p><br></p>';
  }

  function editorDataToHtml(value){
    value = String(value || '').trim();
    if (!value) return '<p><br></p>';
    try {
      var data = JSON.parse(value);
      if (data && Array.isArray(data.blocks)) {
        var html = data.blocks.map(function(block){
          block = block || {};
          var type = block.type || 'paragraph';
          var d = block.data || {};
          if (type === 'list' && Array.isArray(d.items)) {
            var tag = d.style === 'ordered' ? 'ol' : 'ul';
            return '<' + tag + '>' + d.items.map(function(item){
              var content = (item && typeof item === 'object') ? item.content : item;
              return '<li>' + normalizeHtml(String(content || '')) + '</li>';
            }).join('') + '</' + tag + '>';
          }
          return '<p>' + normalizeHtml(String(d.text || '')) + '</p>';
        }).join('');
        return html || '<p><br></p>';
      }
    } catch(e) {}
    return plainToHtml(value);
  }

  function htmlToEditorData(container){
    var blocks = [];
    Array.prototype.forEach.call(container.childNodes, function(node){
      if (node.nodeType === 3) {
        var txt = node.textContent.replace(/\u00a0/g, ' ').trim();
        if (txt) blocks.push({type:'paragraph', data:{text:escapeHtml(txt)}});
        return;
      }
      if (node.nodeType !== 1) return;
      var tag = node.tagName.toLowerCase();
      if (tag === 'ul' || tag === 'ol') {
        var items = Array.prototype.map.call(node.querySelectorAll('li'), function(li){
          return normalizeHtml(li.innerHTML).trim();
        }).filter(Boolean);
        if (items.length) blocks.push({type:'list', data:{style: tag === 'ol' ? 'ordered' : 'unordered', items:items}});
        return;
      }
      var html = normalizeHtml(node.innerHTML).trim();
      if (html && html !== '<br>') blocks.push({type:'paragraph', data:{text:html}});
    });
    return {time:Date.now(), blocks:blocks, version:'wenzel-mail-editor-v347-legacy'};
  }

  function syncTextarea(textarea){
    if (!textarea || !textarea._wenzelMailEditorBody) return;
    textarea.value = JSON.stringify(htmlToEditorData(textarea._wenzelMailEditorBody));
  }

  function exec(cmd, value){
    document.execCommand(cmd, false, value || null);
  }

  function makeButton(label, cmd, value, textarea){
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'w-mail-rich-btn';
    btn.textContent = label;
    btn.addEventListener('mousedown', function(ev){ ev.preventDefault(); });
    btn.addEventListener('click', function(){
      var body = textarea._wenzelMailEditorBody;
      if (!body) return;
      body.focus();
      exec(cmd, value);
      syncTextarea(textarea);
    });
    return btn;
  }

  function enhance(textarea){
    if (!textarea || textarea.dataset.mailEditorInitialized === '1') return;
    textarea.dataset.mailEditorInitialized = '1';

    var wrap = document.createElement('div');
    wrap.className = 'w-mail-rich-editor';

    var toolbar = document.createElement('div');
    toolbar.className = 'w-mail-rich-toolbar';
    toolbar.appendChild(makeButton('Fett', 'bold', null, textarea));
    toolbar.appendChild(makeButton('Kursiv', 'italic', null, textarea));
    toolbar.appendChild(makeButton('Liste', 'insertUnorderedList', null, textarea));
    toolbar.appendChild(makeButton('Nummerierung', 'insertOrderedList', null, textarea));
    toolbar.appendChild(makeButton('Absatz', 'formatBlock', 'P', textarea));

    var body = document.createElement('div');
    body.className = 'w-mail-rich-body';
    body.contentEditable = 'true';
    body.setAttribute('role', 'textbox');
    body.setAttribute('aria-multiline', 'true');
    body.innerHTML = editorDataToHtml(textarea.value);

    wrap.appendChild(toolbar);
    wrap.appendChild(body);
    textarea.parentNode.insertBefore(wrap, textarea.nextSibling);
    textarea._wenzelMailEditorBody = body;
    textarea.classList.add('w-mail-editor-source');
    textarea.setAttribute('aria-hidden', 'true');

    body.addEventListener('input', function(){ syncTextarea(textarea); });
    body.addEventListener('blur', function(){ syncTextarea(textarea); });
    body.addEventListener('paste', function(){ setTimeout(function(){ syncTextarea(textarea); }, 0); });
    syncTextarea(textarea);
  }

  function bindForm(form){
    if (!form || form.dataset.mailEditorSubmitBound === '1') return;
    form.dataset.mailEditorSubmitBound = '1';
    form.addEventListener('submit', function(){
      Array.prototype.forEach.call(form.querySelectorAll('textarea[data-mail-editor="1"]'), syncTextarea);
    }, true);
    if (window.FormData) {
      form.addEventListener('formdata', function(ev){
        Array.prototype.forEach.call(form.querySelectorAll('textarea[data-mail-editor="1"]'), function(t){
          syncTextarea(t);
          if (t.name) ev.formData.set(t.name, t.value);
        });
      });
    }
  }

  function init(){
    var fields = document.querySelectorAll('textarea[data-mail-editor="legacy"]');
    Array.prototype.forEach.call(fields, function(textarea){
      enhance(textarea);
      bindForm(textarea.closest('form'));
    });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();

  // Robust gegen Cache/late DOM: kurz nachinitialisieren, ohne doppelte Editoren zu erzeugen.
  var runs = 0;
  var timer = window.setInterval(function(){
    runs += 1;
    init();
    if (runs >= 10) window.clearInterval(timer);
  }, 300);
})();
