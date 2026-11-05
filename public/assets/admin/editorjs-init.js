(function () {
  // Only clipboard input is normalized. Loading/saving existing documents and
  // Enter/Shift+Enter keep their original meaning and stored representation.
  function cleanClipboardCharacters(text) {
    return text.replace(/[\u0000-\u0008\u000e-\u001f\u007f-\u0084\u0086-\u009f\u00ad\u200b\u202a-\u202e\u2060\u2066-\u2069\ufeff]/g, '');
  }

  function cleanClipboardHtml(html) {
    // An inert template decodes entities without executing clipboard markup.
    // Normalize text nodes only; the editor's existing sanitizer still owns
    // allowed tags/attributes. BR, paragraphs, lists and inline formats survive.
    var template = document.createElement('template');
    template.innerHTML = html;
    var walker = document.createTreeWalker(template.content, NodeFilter.SHOW_TEXT);
    while (walker.nextNode()) {
      walker.currentNode.nodeValue = cleanClipboardCharacters(walker.currentNode.nodeValue)
        .replace(/[\t\n\r\v\f\u0085\u2028\u2029]+/g, ' ');
    }
    return template.innerHTML;
  }

  function cleanClipboardPlain(text, preserveLines) {
    text = cleanClipboardCharacters(text).replace(/\r\n?/g, '\n')
      .replace(/[\v\f\u0085\u2028]/g, '\n').replace(/\u2029/g, '\n\n')
      .replace(/\t/g, ' ');
    if (preserveLines) return text;
    return text.split(/\n[ ]*\n+/).map(function (paragraph) {
      // Line-based plain-text lists have visible markers. Keep their structure.
      if (/^\s*(?:[-*•‣▪]|\d+[.)])\s+/m.test(paragraph)) return paragraph;
      return paragraph.replace(/ *\n */g, ' ');
    }).join('\n\n');
  }

  function cleanClipboardBlocks(blocks) {
    function cleanItems(items) {
      return items.map(function (item) {
        if (typeof item === 'string') return cleanClipboardHtml(item);
        if (!item || typeof item !== 'object') return item;
        ['content', 'text'].forEach(function (key) {
          if (typeof item[key] === 'string') item[key] = cleanClipboardHtml(item[key]);
        });
        if (Array.isArray(item.items)) item.items = cleanItems(item.items);
        return item;
      });
    }
    blocks.forEach(function (block) {
      if (!block || !block.data) return;
      var type = block.tool || block.type;
      if (['paragraph', 'header'].includes(type) && typeof block.data.text === 'string') {
        block.data.text = cleanClipboardHtml(block.data.text);
      }
      if (['list', 'checklist'].includes(type) && Array.isArray(block.data.items)) {
        block.data.items = cleanItems(block.data.items);
      }
    });
    return blocks;
  }

  function installClipboardCleaning(holder, preserveLines) {
    var forwarded = new WeakSet();
    holder.addEventListener('paste', function (event) {
      if (forwarded.has(event) || event.defaultPrevented || !event.clipboardData) return;
      var target = event.target;
      if (!(target instanceof Element) || !target.isContentEditable) return;
      // Keep native URL/input fields and file/image paste handlers unchanged.
      if (target.closest('input, textarea') || event.clipboardData.files.length) return;
      var cleaned = new DataTransfer();
      var changed = false;
      Array.from(event.clipboardData.types).forEach(function (type) {
        var original = event.clipboardData.getData(type);
        var value = original;
        if (type === 'text/html') value = cleanClipboardHtml(original);
        if (type === 'text/plain') value = cleanClipboardPlain(original, preserveLines);
        if (type === 'application/x-editor-js') {
          try {
            var blocks = JSON.parse(original);
            if (Array.isArray(blocks)) value = JSON.stringify(cleanClipboardBlocks(blocks));
          } catch (error) { /* The editor retains its normal fallback for invalid data. */ }
        }
        cleaned.setData(type, value);
        changed = changed || value !== original;
      });
      if (!changed) return;
      var replacement = new ClipboardEvent('paste', { clipboardData: cleaned, bubbles: true, cancelable: true });
      forwarded.add(replacement);
      // Reuse Editor.js paste handling for caret placement, selected text,
      // structured blocks and sanitization instead of inserting HTML ourselves.
      target.dispatchEvent(replacement);
      if (replacement.defaultPrevented) {
        event.preventDefault();
        event.stopImmediatePropagation();
      }
    }, true);
  }

  // Inline markup stays in the existing paragraph/header/list data format.
  class SmallText {
    static get isInline() { return true; }
    static get title() { return 'Kleine Schrift'; }
    // Editor.js also uses inline-tool rules while pasting into paragraphs.
    // Keep explicit BRs; only raw clipboard control characters are flattened.
    static get sanitize() { return { small: {}, br: {} }; }

    constructor({ api }) { this.api = api; }

    render() {
      this.button = document.createElement('button');
      this.button.type = 'button';
      this.button.classList.add(this.api.styles.inlineToolButton);
      this.button.textContent = 'A−';
      this.button.title = SmallText.title;
      this.button.setAttribute('aria-label', SmallText.title);
      this.button.setAttribute('aria-pressed', 'false');
      return this.button;
    }

    selectedParts(range) {
      let root = range.commonAncestorContainer;
      if (root.nodeType !== Node.ELEMENT_NODE) root = root.parentElement;
      const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
      const parts = [];
      while (walker.nextNode()) {
        const node = walker.currentNode;
        if (!range.intersectsNode(node)) continue;
        const from = node === range.startContainer ? range.startOffset : 0;
        const to = node === range.endContainer ? range.endOffset : node.length;
        if (to > from) parts.push({ node, from, to });
      }
      return parts;
    }

    removeSmall(range, small) {
      const before = range.cloneRange();
      before.selectNodeContents(small);
      before.setEnd(range.startContainer, range.startOffset);
      const after = range.cloneRange();
      after.selectNodeContents(small);
      after.setStart(range.endContainer, range.endOffset);
      const replacement = document.createDocumentFragment();
      const left = small.cloneNode(false);
      left.appendChild(before.cloneContents());
      if (left.textContent || left.querySelector('br')) replacement.appendChild(left);
      let selected = range.cloneContents();
      let ancestor = range.commonAncestorContainer;
      if (ancestor.nodeType !== Node.ELEMENT_NODE) ancestor = ancestor.parentElement;
      while (ancestor && ancestor !== small) {
        const shell = ancestor.cloneNode(false);
        shell.appendChild(selected);
        selected = shell;
        ancestor = ancestor.parentElement;
      }
      this.unwrapSmall(selected);
      const first = selected.nodeType === Node.DOCUMENT_FRAGMENT_NODE ? selected.firstChild : selected;
      const last = selected.nodeType === Node.DOCUMENT_FRAGMENT_NODE ? selected.lastChild : selected;
      replacement.appendChild(selected);
      const right = small.cloneNode(false);
      right.appendChild(after.cloneContents());
      if (right.textContent || right.querySelector('br')) replacement.appendChild(right);
      small.replaceWith(replacement);
      return { first, last };
    }

    surround(range) {
      if (!range || range.collapsed) return;
      const parts = this.selectedParts(range);
      if (!parts.length) return;
      if (parts.every(part => this.smallParent(part.node))) {
        // Split each selected run, retaining unselected text and other formats.
        const groups = new Map();
        parts.forEach(part => {
          const small = this.smallParent(part.node);
          if (!groups.has(small)) groups.set(small, []);
          groups.get(small).push(part);
        });
        const selected = [];
        groups.forEach((items, small) => {
          const partRange = document.createRange();
          partRange.setStart(items[0].node, items[0].from);
          const last = items[items.length - 1];
          partRange.setEnd(last.node, last.to);
          selected.push(this.removeSmall(partRange, small));
        });
        range.setStartBefore(selected[0].first);
        range.setEndAfter(selected[selected.length - 1].last);
      } else {
        // Preserve existing inline formatting and never nest small tags.
        const selected = parts.map(({ node, from, to }) => {
          if (to < node.length) node.splitText(to);
          if (from > 0) node = node.splitText(from);
          if (!this.smallParent(node)) {
            const small = document.createElement('small');
            node.replaceWith(small);
            small.appendChild(node);
          }
          return node;
        });
        range.setStart(selected[0], 0);
        range.setEnd(selected[selected.length - 1], selected[selected.length - 1].length);
      }
      const selection = window.getSelection();
      selection.removeAllRanges();
      selection.addRange(range);
      this.checkState();
    }

    smallParent(node) {
      const element = node.nodeType === Node.ELEMENT_NODE ? node : node.parentElement;
      return element ? element.closest('small') : null;
    }

    unwrapSmall(root) {
      root.querySelectorAll('small').forEach(function (small) {
        small.replaceWith(...small.childNodes);
      });
    }

    checkState() {
      const selection = window.getSelection();
      const parts = selection && selection.rangeCount ? this.selectedParts(selection.getRangeAt(0)) : [];
      const active = parts.length > 0 && parts.every(part => this.smallParent(part.node));
      this.button.classList.toggle(this.api.styles.inlineToolButtonActive, active);
      this.button.setAttribute('aria-pressed', String(active));
      return active;
    }
  }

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
    var boundForms = new Set();
    var editorSelector = 'textarea[data-editorjs="on"], textarea.uk-textarea:not([data-editorjs="off"])';
    var textareas = document.querySelectorAll(editorSelector);
    var editorIndex = 0;

    function initTextarea(textarea) {
      var index = editorIndex++;
      if (textarea.hasAttribute('data-signature-source')) return;
      if (textarea.dataset.editorjsInitialized === '1') return;
      textarea.dataset.editorjsInitialized = '1';
      var holder = document.createElement('div');
      holder.className = 'w-editorjs-holder';
      holder.id = 'editorjs_' + Date.now() + '_' + index;
      textarea.style.display = 'none';
      textarea.parentNode.insertBefore(holder, textarea.nextSibling);
      installClipboardCleaning(holder, textarea.hasAttribute('data-editor-preserve-lines'));

      var editor = new EditorJS({
        holder: holder.id,
        data: plainToData(textarea.value),
        minHeight: 120,
        readOnly: textarea.hasAttribute('data-mail-template-inherited'),
        placeholder: textarea.getAttribute('placeholder') || 'Text eingeben ...',
        tools: {
          small: SmallText,
          header: window.Header ? { class: window.Header, inlineToolbar: true, config: { levels: [2, 3, 4], defaultLevel: 3 } } : undefined,
          list: (window.EditorjsList || window.List) ? { class: (window.EditorjsList || window.List), inlineToolbar: true, config: { defaultStyle: 'unordered' } } : undefined
        }
      });

      editor.isReady.then(function () {
        window.WenzelEditorVariables?.editorjs(editor, textarea, holder);
      });
      textarea._wenzelEditorJS = editor;
      var form = textarea.form || textarea.closest('form');
      if (form) {
        if (!editorsByForm.has(form)) editorsByForm.set(form, []);
        editorsByForm.get(form).push({ editor: editor, textarea: textarea });
      }
    }

    textareas.forEach(initTextarea);
    editorsByForm.forEach(bindForm);

    // Nachträglich eingefügte Formularteile (z. B. neue Intermodal-Relationen) erhalten
    // denselben Editor samt Variablenauswahl; bereits gebundene Formulare bleiben unverändert.
    window.WenzelEditorJs = {
      init: function (root) {
        (root || document).querySelectorAll(editorSelector).forEach(function (textarea) {
          if (textarea.closest('template')) return;
          initTextarea(textarea);
        });
        editorsByForm.forEach(bindForm);
      }
    };

    function bindForm(items, form) {
      if (boundForms.has(form)) return;
      boundForms.add(form);
      if (form.hasAttribute('data-pdf-template-form')) return;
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
          if (!item.textarea.isConnected) return Promise.resolve();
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
    }
  });
})();
