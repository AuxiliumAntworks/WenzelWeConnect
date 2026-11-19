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
      // The HTML source view inserts clipboard text verbatim.
      if (target.closest('.w-editor-source')) return;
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

  // Nutzerauftrag 12.11.2026: Jeder Editor.js-Editor lässt sich auf eine bearbeitbare
  // HTML-Quelltextansicht umschalten. Gespeichert wird weiterhin das Editor.js-JSON;
  // beim Zurückschalten wird der Quelltext in Absatz-, Überschriften- und Listenblöcke
  // übernommen. Inline erlaubt sind nur die Formate der Editor-Werkzeuge.
  var SOURCE_INLINE = { b: 'b', strong: 'b', i: 'i', em: 'i', small: 'small', a: 'a', br: 'br' };
  var SOURCE_DROP = { script: 1, style: 1, template: 1, iframe: 1, object: 1, embed: 1, noscript: 1, head: 1, title: 1, meta: 1, link: 1 };
  var SOURCE_BLOCK = /^(p|div|h[1-6]|ul|ol|li|table|thead|tbody|tfoot|tr|td|th|blockquote|pre|section|article|header|footer|main|aside|nav|figure|figcaption|address|hr|dl|dt|dd|form|fieldset|details|summary)$/;

  function sourceEscape(text) {
    return String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/ /g, '&nbsp;');
  }

  function sourceBlockText(text) {
    // Real line breaks inside block text are printed as <br> on the server (nl2br).
    return String(text || '').replace(/\r\n?|\n/g, '<br>');
  }

  function sourceListHtml(data, depth) {
    var pad = new Array(depth + 1).join('  ');
    var style = data && data.style;
    var meta = (data && data.meta) || {};
    var tag = style === 'ordered' ? 'ol' : 'ul';
    var attrs = '';
    if (style === 'checklist') attrs += ' data-checklist="1"';
    if (style === 'ordered' && Number(meta.start) > 1) attrs += ' start="' + Number(meta.start) + '"';
    if (style === 'ordered' && meta.counterType && meta.counterType !== 'numeric') attrs += ' data-counter-type="' + sourceEscape(meta.counterType).replace(/"/g, '&quot;') + '"';
    var items = Array.isArray(data && data.items) ? data.items : [];
    return pad + '<' + tag + attrs + '>\n' + items.map(function (item) {
      var content = item && typeof item === 'object' ? item.content : item;
      var children = item && typeof item === 'object' && Array.isArray(item.items) ? item.items : [];
      var checked = style === 'checklist' && item && item.meta && item.meta.checked ? ' data-checked="true"' : '';
      var html = pad + '  <li' + checked + '>' + sourceBlockText(content);
      if (children.length) {
        html += '\n' + sourceListHtml({ style: style, meta: {}, items: children }, depth + 2) + '\n' + pad + '  ';
      }
      return html + '</li>';
    }).join('\n') + '\n' + pad + '</' + tag + '>';
  }

  // Returns null when the content holds blocks that cannot be shown as HTML.
  function blocksToSourceHtml(blocks) {
    var parts = [];
    for (var i = 0; i < blocks.length; i++) {
      var block = blocks[i] || {};
      var data = block.data || {};
      if (block.type === 'paragraph') parts.push('<p>' + sourceBlockText(data.text) + '</p>');
      else if (block.type === 'header') {
        var level = Math.min(6, Math.max(1, Number(data.level) || 3));
        parts.push('<h' + level + '>' + sourceBlockText(data.text) + '</h' + level + '>');
      } else if (block.type === 'list') parts.push(sourceListHtml(data, 0));
      else return null;
    }
    return parts.join('\n');
  }

  function safeSourceHref(href) {
    href = String(href || '').trim();
    if (!href) return '';
    // Keep http(s), mailto, tel, relative links and variable placeholders; drop script URLs.
    if (/^(?:javascript|data|vbscript|file):/i.test(href.replace(/[\s\u0000-\u001f]/g, ''))) return '';
    return href;
  }

  function sourceInline(nodes, removed) {
    var html = '';
    Array.prototype.forEach.call(nodes, function (node) {
      if (node.nodeType === Node.TEXT_NODE) {
        html += sourceEscape(node.nodeValue.replace(/[ \t]*[\r\n]+[ \t]*/g, ' ').replace(/\t/g, ' '));
        return;
      }
      if (node.nodeType !== Node.ELEMENT_NODE) return;
      var tag = node.tagName.toLowerCase();
      if (SOURCE_DROP[tag]) { removed.add(tag); return; }
      var target = SOURCE_INLINE[tag];
      if (target === 'br') { html += '<br>'; return; }
      var inner = sourceInline(node.childNodes, removed);
      if (target === 'a') {
        var href = safeSourceHref(node.getAttribute('href'));
        if (!href) { removed.add('a ohne gültiges Linkziel'); html += inner; return; }
        html += '<a href="' + sourceEscape(href).replace(/"/g, '&quot;') + '">' + inner + '</a>';
        return;
      }
      if (target) { html += '<' + target + '>' + inner + '</' + target + '>'; return; }
      removed.add(tag);
      if (SOURCE_BLOCK.test(tag) && inner && !/<br>$/.test(inner)) inner += ' ';
      html += inner;
    });
    return html;
  }

  function trimSourceText(html) {
    return html.replace(/^ +| +$/g, '');
  }

  function sourceListBlock(list, removed) {
    var tag = list.tagName.toLowerCase();
    var style = tag === 'ol' ? 'ordered' : (list.hasAttribute('data-checklist') ? 'checklist' : 'unordered');
    function items(listElement) {
      var result = [];
      Array.prototype.forEach.call(listElement.childNodes, function (child) {
        if (child.nodeType === Node.ELEMENT_NODE && child.tagName.toLowerCase() === 'li') {
          var nested = [];
          var own = [];
          Array.prototype.forEach.call(child.childNodes, function (part) {
            if (part.nodeType === Node.ELEMENT_NODE && /^(ul|ol)$/i.test(part.tagName)) nested = nested.concat(items(part));
            else own.push(part);
          });
          result.push({
            content: trimSourceText(sourceInline(own, removed)),
            meta: style === 'checklist' ? { checked: child.getAttribute('data-checked') === 'true' } : {},
            items: nested
          });
        } else if (child.nodeType === Node.ELEMENT_NODE || (child.nodeType === Node.TEXT_NODE && child.nodeValue.trim())) {
          var text = trimSourceText(sourceInline([child], removed));
          removed.add(child.nodeType === Node.ELEMENT_NODE ? child.tagName.toLowerCase() : 'Text außerhalb von li');
          if (text) result.push({ content: text, meta: style === 'checklist' ? { checked: false } : {}, items: [] });
        }
      });
      return result;
    }
    var meta = {};
    if (style === 'ordered') {
      var start = parseInt(list.getAttribute('start') || '1', 10);
      meta = { start: start > 0 ? start : 1, counterType: list.getAttribute('data-counter-type') || 'numeric' };
    }
    return { type: 'list', data: { style: style, meta: meta, items: items(list) } };
  }

  function sourceHtmlToBlocks(html) {
    var template = document.createElement('template');
    template.innerHTML = html;
    var removed = new Set();
    var blocks = [];
    var run = [];
    function flush() {
      if (!run.length) return;
      var text = trimSourceText(sourceInline(run, removed));
      run = [];
      if (text && text !== '<br>') blocks.push({ type: 'paragraph', data: { text: text } });
    }
    function walk(nodes) {
      Array.prototype.forEach.call(nodes, function (node) {
        if (node.nodeType === Node.COMMENT_NODE) return;
        if (node.nodeType !== Node.ELEMENT_NODE) { run.push(node); return; }
        var tag = node.tagName.toLowerCase();
        if (SOURCE_DROP[tag]) { removed.add(tag); return; }
        if (!SOURCE_BLOCK.test(tag)) { run.push(node); return; }
        flush();
        if (tag === 'ul' || tag === 'ol') { blocks.push(sourceListBlock(node, removed)); return; }
        if (/^h[1-6]$/.test(tag)) {
          var level = Number(tag.charAt(1));
          // The header tool offers H2–H4; other levels are mapped to the nearest one.
          if (level < 2 || level > 4) removed.add(tag + ' als h' + Math.min(4, Math.max(2, level)));
          blocks.push({ type: 'header', data: { text: trimSourceText(sourceInline(node.childNodes, removed)), level: Math.min(4, Math.max(2, level)) } });
          return;
        }
        if (tag === 'hr') { removed.add(tag); return; }
        var hasBlockChild = Array.prototype.some.call(node.children, function (child) { return SOURCE_BLOCK.test(child.tagName.toLowerCase()); });
        if (tag !== 'p') removed.add(tag);
        if (hasBlockChild) { walk(node.childNodes); flush(); return; }
        var text = trimSourceText(sourceInline(node.childNodes, removed));
        blocks.push({ type: 'paragraph', data: { text: text } });
      });
    }
    walk(template.content.childNodes);
    flush();
    return { blocks: blocks, removed: Array.from(removed) };
  }

  function installSourceView(editor, textarea, holder) {
    if (!editor || holder.dataset.editorSourceView === '1') return;
    holder.dataset.editorSourceView = '1';
    var state = { active: false, applied: '', area: null, note: null, editorView: null };
    var button = null;
    var status = null;
    var originalSave = editor.save;
    var originalRender = editor.render;
    var originalToggle = editor.readOnly && editor.readOnly.toggle;
    var originalClear = editor.blocks && editor.blocks.clear;

    function readOnly() {
      return !!(editor.readOnly && editor.readOnly.isEnabled);
    }

    function setStatus(text) {
      if (status) status.textContent = text || '';
    }

    function variableButtons(disabled) {
      holder.querySelectorAll('[data-editor-variable-button]').forEach(function (variableButton) {
        if (disabled) {
          if (variableButton.disabled) return;
          variableButton.disabled = true;
          variableButton.dataset.editorSourceDisabled = '1';
          variableButton.dataset.editorSourceTitle = variableButton.title;
          variableButton.title = 'Zum Einfügen in die Editoransicht wechseln';
        } else if (variableButton.dataset.editorSourceDisabled === '1') {
          variableButton.disabled = false;
          variableButton.title = variableButton.dataset.editorSourceTitle || variableButton.title;
          delete variableButton.dataset.editorSourceDisabled;
          delete variableButton.dataset.editorSourceTitle;
        }
      });
    }

    function sourceText() {
      return state.area ? state.area.innerText.replace(/ /g, ' ') : '';
    }

    function close() {
      if (!state.active) return;
      state.active = false;
      state.area.remove();
      state.note.remove();
      state.area = null;
      state.note = null;
      if (state.editorView) state.editorView.style.display = '';
      variableButtons(false);
      button.setAttribute('aria-pressed', 'false');
      button.title = 'Quelltext (HTML) anzeigen';
      button.setAttribute('aria-label', 'Quelltext (HTML) anzeigen');
    }

    // Applies changed source to the editor; unchanged source leaves the data untouched.
    function apply() {
      if (!state.active) return Promise.resolve([]);
      var text = sourceText();
      if (text === state.applied) return Promise.resolve([]);
      var parsed = sourceHtmlToBlocks(text);
      state.applied = text;
      return Promise.resolve(originalRender.call(editor, { time: Date.now(), blocks: parsed.blocks })).then(function () {
        return parsed.removed;
      });
    }

    function open() {
      if (readOnly()) return Promise.resolve();
      setStatus('');
      return originalSave.call(editor).then(function (data) {
        var html = blocksToSourceHtml((data && data.blocks) || []);
        if (html === null) {
          setStatus('Dieser Text enthält Elemente, die nicht als Quelltext angezeigt werden können.');
          return;
        }
        state.editorView = holder.querySelector(':scope > .codex-editor');
        var height = state.editorView ? state.editorView.offsetHeight : 0;
        var area = document.createElement('div');
        area.className = 'w-editor-source';
        try { area.contentEditable = 'plaintext-only'; } catch (e) { area.contentEditable = 'true'; }
        if (area.contentEditable !== 'plaintext-only') area.contentEditable = 'true';
        area.spellcheck = false;
        area.setAttribute('role', 'textbox');
        area.setAttribute('aria-multiline', 'true');
        var label = textarea.labels && textarea.labels[0] ? textarea.labels[0].textContent.trim() : '';
        area.setAttribute('aria-label', 'Quelltext (HTML)' + (label ? ': ' + label : ''));
        area.style.minHeight = Math.max(160, height) + 'px';
        area.textContent = html;
        area.addEventListener('paste', function (event) {
          if (!event.clipboardData) return;
          event.preventDefault();
          document.execCommand('insertText', false, event.clipboardData.getData('text/plain'));
        });
        area.addEventListener('keydown', function (event) {
          if (event.key === 'Enter' && !event.isComposing) {
            event.preventDefault();
            document.execCommand('insertText', false, '\n');
          }
        });
        var note = document.createElement('p');
        note.className = 'w-editor-source-note';
        note.textContent = 'Übernommen werden Absätze, Überschriften (H2–H4), Listen sowie fett, kursiv, kleine Schrift und Links. Andere Auszeichnungen werden beim Zurückschalten entfernt.';
        if (state.editorView) state.editorView.style.display = 'none';
        holder.appendChild(area);
        holder.appendChild(note);
        state.area = area;
        state.note = note;
        state.active = true;
        state.applied = sourceText();
        variableButtons(true);
        button.setAttribute('aria-pressed', 'true');
        button.title = 'Editoransicht anzeigen';
        button.setAttribute('aria-label', 'Editoransicht anzeigen');
        area.focus();
      });
    }

    function toggle() {
      if (button.disabled) return;
      button.disabled = true;
      var step;
      if (state.active) {
        step = apply().then(function (removed) {
          close();
          setStatus(removed.length ? 'Nicht übernommen bzw. angepasst: ' + removed.map(function (tag) { return /^[a-z0-9]+$/.test(tag) ? '<' + tag + '>' : tag; }).join(', ') : '');
          // Same change notification as the variable picker after editing.
          return originalSave.call(editor).then(function (data) {
            textarea.value = JSON.stringify(data);
            textarea.dispatchEvent(new Event('change', { bubbles: true }));
          });
        });
      } else {
        step = open();
      }
      step.catch(function () {
        setStatus('Die Ansicht konnte nicht umgeschaltet werden.');
      }).then(function () { button.disabled = false; });
    }

    function mount() {
      if (button || readOnly()) return;
      var toolbar = holder.querySelector(':scope > .w-editor-variable-toolbar');
      if (!toolbar) {
        toolbar = document.createElement('div');
        toolbar.className = 'w-editor-variable-toolbar';
        holder.prepend(toolbar);
      }
      status = document.createElement('span');
      status.className = 'w-editor-source-status';
      status.setAttribute('role', 'status');
      button = document.createElement('button');
      button.type = 'button';
      button.className = 'w-editor-source-toggle';
      button.dataset.editorSourceToggle = '1';
      button.textContent = '</>';
      button.title = 'Quelltext (HTML) anzeigen';
      button.setAttribute('aria-label', 'Quelltext (HTML) anzeigen');
      button.setAttribute('aria-pressed', 'false');
      button.addEventListener('click', toggle);
      toolbar.appendChild(status);
      toolbar.appendChild(button);
    }

    function syncReadOnly() {
      if (readOnly()) {
        close();
        if (button) button.hidden = true;
        return;
      }
      mount();
      if (button) button.hidden = false;
    }

    // Other scripts read and replace editor content directly. Pending source edits
    // are taken over before reading; replacing the content closes the source view.
    editor.save = function () {
      var args = arguments;
      return apply().then(function () { return originalSave.apply(editor, args); });
    };
    editor.render = function () {
      close();
      return originalRender.apply(editor, arguments);
    };
    if (originalToggle) {
      editor.readOnly.toggle = function () {
        close();
        return Promise.resolve(originalToggle.apply(editor.readOnly, arguments)).then(function (result) {
          syncReadOnly();
          return result;
        });
      };
    }
    if (originalClear) {
      editor.blocks.clear = function () {
        close();
        return originalClear.apply(editor.blocks, arguments);
      };
    }
    syncReadOnly();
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
        installSourceView(editor, textarea, holder);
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
