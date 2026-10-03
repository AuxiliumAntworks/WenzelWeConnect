(function () {
  // Inline markup stays in the existing paragraph/header/list data format.
  class SmallText {
    static get isInline() { return true; }
    static get title() { return 'Kleine Schrift'; }
    static get sanitize() { return { small: {} }; }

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
          small: SmallText,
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
