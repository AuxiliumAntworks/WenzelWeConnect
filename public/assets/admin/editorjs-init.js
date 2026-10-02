(function () {
  function plainToData(value) {
    value = String(value || '').trim();
    if (!value) return { time: Date.now(), blocks: [] };
    try {
      var parsed = JSON.parse(value);
      if (parsed && Array.isArray(parsed.blocks)) return parsed;
    } catch (e) {}
    return {
      time: Date.now(),
      blocks: value.split(/\n{2,}/).map(function (part) {
        return { type: 'paragraph', data: { text: part.replace(/\n/g, '<br>') } };
      })
    };
  }

  document.addEventListener('DOMContentLoaded', function () {
    if (!window.EditorJS) { console.warn('Editor.js wurde nicht geladen.'); return; }
    var editorsByForm = new Map();
    var textareas = document.querySelectorAll('textarea[data-editorjs="on"], textarea.uk-textarea:not([data-editorjs="off"])');

    textareas.forEach(function (textarea, index) {
      if (textarea.hasAttribute('data-signature-source')) return;
      if (textarea.dataset.editorjsInitialized === '1') return;
      textarea.dataset.editorjsInitialized = '1';
      var holder = document.createElement('div');
      holder.className = 'w-editorjs-holder';
      holder.id = 'editorjs_' + Date.now() + '_' + index;
      textarea.style.display = 'none';
      textarea.parentNode.insertBefore(holder, textarea.nextSibling);

      var editor = new EditorJS({
        holder: holder.id,
        data: plainToData(textarea.value),
        minHeight: 120,
        readOnly: textarea.hasAttribute('data-mail-template-inherited'),
        placeholder: textarea.getAttribute('placeholder') || 'Text eingeben ...',
        tools: {
          header: window.Header ? { class: window.Header, inlineToolbar: true, config: { levels: [2, 3, 4], defaultLevel: 3 } } : undefined,
          list: (window.EditorjsList || window.List) ? { class: (window.EditorjsList || window.List), inlineToolbar: true, config: { defaultStyle: 'unordered' } } : undefined
        }
      });

      editor.isReady.then(function () {
        window.WenzelEditorVariables?.editorjs(editor, textarea, holder);
      });
      textarea._wenzelEditorJS = editor;
      var form = textarea.closest('form');
      if (form) {
        if (!editorsByForm.has(form)) editorsByForm.set(form, []);
        editorsByForm.get(form).push({ editor: editor, textarea: textarea });
      }
    });

    editorsByForm.forEach(function (items, form) {
      form.addEventListener('submit', function (ev) {
        if (form.dataset.editorjsSubmitting === '1') return;
        if (ev.defaultPrevented) return;
        ev.preventDefault();
        // Native submit() does not include the clicked button or its form overrides.
        // Capture them before waiting for the editors (other handlers may disable it).
        var submitter = ev.submitter;
        var buttonName = submitter ? submitter.name : '';
        var buttonValue = submitter ? submitter.value : '';
        var overrides = {};
        ['action', 'method', 'enctype', 'target'].forEach(function (attribute) {
          if (submitter && submitter.hasAttribute('form' + attribute)) {
            overrides[attribute] = submitter.getAttribute('form' + attribute);
          }
        });
        Promise.all(items.map(function (item) {
          if (item.textarea.disabled && item.textarea.hasAttribute('data-mail-template-field')) return Promise.resolve();
          return item.editor.isReady.then(function () { return item.editor.save(); }).then(function (data) {
            item.textarea.value = JSON.stringify(data);
          }).catch(function () {
            item.textarea.style.display = '';
          });
        })).then(function () {
          form.dataset.editorjsSubmitting = '1';
          var buttonField = null;
          var originalAttributes = {};
          if (buttonName) {
            buttonField = document.createElement('input');
            buttonField.type = 'hidden';
            buttonField.name = buttonName;
            buttonField.value = buttonValue;
            form.appendChild(buttonField);
          }
          Object.keys(overrides).forEach(function (attribute) {
            originalAttributes[attribute] = form.getAttribute(attribute);
            form.setAttribute(attribute, overrides[attribute]);
          });
          try {
            HTMLFormElement.prototype.submit.call(form);
          } finally {
            if (buttonField) buttonField.remove();
            Object.keys(originalAttributes).forEach(function (attribute) {
              if (originalAttributes[attribute] === null) form.removeAttribute(attribute);
              else form.setAttribute(attribute, originalAttributes[attribute]);
            });
            delete form.dataset.editorjsSubmitting;
          }
        });
      });
    });
  });
})();
