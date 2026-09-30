(function () {
  'use strict';

  if (typeof window.Jodit === 'undefined') return;

  document.querySelectorAll('form[data-tender-note-editor]').forEach(function (form) {
    var textarea = form.querySelector('[data-note-body]');
    var picker = form.querySelector('input[type="file"]');
    var status = form.querySelector('[data-note-image-status]');
    var ids = form.querySelector('[data-note-image-ids]');
    var csrf = form.querySelector('input[name="_csrf"]');
    var tenderId = form.querySelector('input[name="tender_id"]');
    var pendingUploads = 0;

    if (!textarea || !ids || !csrf || !tenderId) return;

    var editor = window.Jodit.make(textarea, {
      height: 360,
      language: 'de',
      toolbarAdaptive: false,
      askBeforePasteHTML: false,
      askBeforePasteFromWord: false,
      defaultActionOnPaste: 'insert_clear_html',
      enter: 'P',
      buttons: [
        'bold', 'italic', 'underline', 'strikethrough', '|',
        'ul', 'ol', '|', 'paragraph', 'link', 'hr', '|',
        'eraser', 'undo', 'redo', 'fullsize'
      ],
      extraButtons: [{
        name: 'tenderNoteImage',
        icon: 'image',
        tooltip: 'Bild oder Screenshot hochladen',
        exec: function () {
          if (picker) picker.click();
        }
      }],
      placeholder: 'Interne Notiz eingeben …'
    });

    function setStatus(message, isError) {
      if (!status) return;
      status.textContent = message || '';
      status.classList.toggle('uk-text-danger', Boolean(isError));
    }

    function imageFilesFromClipboard(event) {
      var clipboard = event.clipboardData;
      if (!clipboard) return [];
      var items = Array.prototype.slice.call(clipboard.items || []);
      var files = items
        .filter(function (item) {
          return item.kind === 'file' && String(item.type || '').indexOf('image/') === 0;
        })
        .map(function (item) { return item.getAsFile(); })
        .filter(Boolean);
      if (!files.length) {
        files = Array.prototype.slice.call(clipboard.files || []).filter(function (file) {
          return String(file.type || '').indexOf('image/') === 0;
        });
      }
      return files;
    }

    function imageSourcesFromClipboard(event) {
      var clipboard = event.clipboardData;
      var html = clipboard ? clipboard.getData('text/html') : '';
      if (!html) return [];
      var parsed = new DOMParser().parseFromString(html, 'text/html');
      return Array.prototype.slice.call(parsed.querySelectorAll('img[src]'))
        .map(function (image) { return String(image.getAttribute('src') || '').trim(); })
        .filter(Boolean);
    }

    function imageFilesFromRtf(event) {
      var clipboard = event.clipboardData;
      var rtf = clipboard ? String(clipboard.getData('text/rtf') || '') : '';
      if (!rtf) return [];
      var files = [];
      var searchFrom = 0;

      while (searchFrom < rtf.length) {
        var start = rtf.indexOf('{\\pict', searchFrom);
        if (start < 0) break;
        var depth = 0;
        var end = start;
        for (; end < rtf.length; end += 1) {
          if (rtf[end] === '{' && rtf[end - 1] !== '\\') depth += 1;
          if (rtf[end] === '}' && rtf[end - 1] !== '\\') {
            depth -= 1;
            if (depth === 0) { end += 1; break; }
          }
        }
        var group = rtf.slice(start, end);
        var type = group.indexOf('\\pngblip') >= 0
          ? { mime: 'image/png', extension: 'png' }
          : (group.indexOf('\\jpegblip') >= 0 ? { mime: 'image/jpeg', extension: 'jpg' } : null);
        if (type) {
          var blocks = group.match(/(?:[0-9a-f]{2}[\r\n\t ]*){64,}/gi) || [];
          var hex = blocks
            .map(function (block) { return block.replace(/\s/g, ''); })
            .sort(function (left, right) { return right.length - left.length; })[0] || '';
          if (hex && hex.length <= 16 * 1024 * 1024 && hex.length % 2 === 0) {
            var bytes = new Uint8Array(hex.length / 2);
            for (var index = 0; index < bytes.length; index += 1) {
              bytes[index] = parseInt(hex.substr(index * 2, 2), 16);
            }
            files.push(new File(
              [bytes],
              'clipboard-image-' + (files.length + 1) + '.' + type.extension,
              { type: type.mime }
            ));
          }
        }
        searchFrom = Math.max(end, start + 6);
      }
      return files;
    }

    function insertClipboardText(event) {
      var clipboard = event.clipboardData;
      var plainText = clipboard ? String(clipboard.getData('text/plain') || '').trim() : '';
      if (!plainText) return;
      var wrapper = document.createElement('div');
      wrapper.textContent = plainText;
      var paragraphs = wrapper.innerHTML
        .split(/\n{2,}/)
        .map(function (paragraph) { return '<p>' + paragraph.replace(/\n/g, '<br>') + '</p>'; })
        .join('');
      editor.s.insertHTML(paragraphs);
    }

    async function fileFromEmbeddedSource(source, index) {
      if (!/^(data:image\/|blob:)/i.test(source)) return null;
      try {
        var response = await fetch(source);
        var blob = await response.blob();
        if (String(blob.type || '').indexOf('image/') !== 0) return null;
        var extension = blob.type === 'image/jpeg' ? 'jpg' : (blob.type.split('/')[1] || 'png');
        return new File([blob], 'clipboard-image-' + (index + 1) + '.' + extension, { type: blob.type });
      } catch (error) {
        return null;
      }
    }

    async function uploadImage(file) {
      if (!file || String(file.type || '').indexOf('image/') !== 0) return;
      pendingUploads += 1;
      setStatus(pendingUploads + ' Bild(er) werden hochgeladen …', false);

      var data = new FormData();
      data.append('_csrf', csrf.value);
      data.append('tender_id', tenderId.value);
      ['context', 'signature'].forEach(function (name) {
        var field = form.querySelector('input[name="' + name + '"]');
        if (field) data.append(name, field.value);
      });
      data.append('image', file, file.name || 'screenshot.png');

      try {
        var response = await fetch('/system/tenders/note-image-upload', {
          method: 'POST',
          credentials: 'same-origin',
          body: data,
          headers: { Accept: 'application/json' }
        });
        var result = await response.json();
        if (!response.ok || !result.ok || !result.id) {
          throw new Error(result.error || 'Bild konnte nicht hochgeladen werden.');
        }
        var imageId = parseInt(result.id, 10);
        var hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = 'image_ids[]';
        hidden.value = String(imageId);
        ids.appendChild(hidden);
        editor.s.focus();
        editor.s.insertHTML(
          '<p><img src="/system/tenders/note-image?id=' + imageId +
          '" data-tender-note-image-id="' + imageId + '" alt=""></p>'
        );
      } catch (error) {
        setStatus(error && error.message ? error.message : 'Bild konnte nicht hochgeladen werden.', true);
      } finally {
        pendingUploads -= 1;
        if (pendingUploads === 0 && (!status || !status.classList.contains('uk-text-danger'))) {
          setStatus('Alle Bilder wurden in die Notiz eingefügt.', false);
        }
      }
    }

    if (picker) {
      picker.addEventListener('change', function () {
        Array.prototype.slice.call(picker.files || []).forEach(uploadImage);
        picker.value = '';
      });
    }

    var surface = editor.editor;
    if (surface) {
      document.querySelectorAll('[data-tender-note-compose-link]').forEach(function (link) {
        link.addEventListener('click', function (event) {
          event.preventDefault();
          form.closest('#tender-note-compose').scrollIntoView({ behavior: 'smooth', block: 'start' });
          window.setTimeout(function () { editor.s.focus(); }, 450);
        });
      });

      surface.addEventListener('paste', function (event) {
        var files = imageFilesFromClipboard(event);
        if (!files.length) files = imageFilesFromRtf(event);
        var embeddedSources = files.length ? [] : imageSourcesFromClipboard(event);
        if (!files.length && !embeddedSources.length) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        insertClipboardText(event);
        setStatus('Screenshot aus der Zwischenablage wird hochgeladen …', false);
        if (files.length) {
          files.forEach(uploadImage);
          return;
        }
        Promise.all(embeddedSources.map(fileFromEmbeddedSource)).then(function (embeddedFiles) {
          embeddedFiles = embeddedFiles.filter(Boolean);
          if (!embeddedFiles.length) {
            setStatus('Das eingebettete Outlook-Bild konnte nicht gelesen werden. Bitte das Bild einzeln kopieren und erneut einfügen.', true);
            return;
          }
          embeddedFiles.forEach(uploadImage);
        });
      }, true);

      surface.addEventListener('dragover', function (event) {
        var files = Array.prototype.slice.call(event.dataTransfer && event.dataTransfer.files || []);
        if (files.some(function (file) {
          return String(file.type || '').indexOf('image/') === 0;
        })) event.preventDefault();
      });

      surface.addEventListener('drop', function (event) {
        var files = Array.prototype.slice.call(event.dataTransfer && event.dataTransfer.files || [])
          .filter(function (file) {
            return String(file.type || '').indexOf('image/') === 0;
          });
        if (!files.length) return;
        event.preventDefault();
        files.forEach(uploadImage);
      });

      surface.addEventListener('keydown', function (event) {
        if (event.key === 'Enter' && (event.metaKey || event.ctrlKey)) {
          event.preventDefault();
          form.requestSubmit();
        }
      });
    }

    form.addEventListener('submit', function (event) {
      if (pendingUploads > 0) {
        event.preventDefault();
        setStatus('Bitte warten, bis alle Bilder hochgeladen wurden.', true);
        return;
      }
      editor.synchronizeValues();
    });
  });
})();
