(function () {
    'use strict';
    var activeDialog = null;
    function itemsFor(textarea) {
        var source = textarea.closest('[data-editor-variables]');
        try { return source ? JSON.parse(source.getAttribute('data-editor-variables')) : []; }
        catch (ignore) { return []; }
    }
    function mount(root, toolbar, provider, synchronize, allowed) {
        if (!root || !toolbar || toolbar.querySelector('[data-editor-variable-button]')) return;
        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'w-editor-variable-button';
        button.dataset.editorVariableButton = '1';
        button.textContent = '{ } Variablen';
        button.title = 'Variable an der Cursorposition einfügen';
        button.setAttribute('aria-haspopup', 'dialog');
        button.setAttribute('aria-expanded', 'false');
        toolbar.appendChild(button);
        var savedRange = null;
        var ownDialog = null;
        function remember() {
            var selection = window.getSelection();
            if (selection && selection.rangeCount && root.contains(selection.anchorNode) && root.contains(selection.focusNode)) {
                savedRange = selection.getRangeAt(0).cloneRange();
            }
        }
        // One listener per editor, removed when its editor is destroyed.
        document.addEventListener('selectionchange', remember);
        button.addEventListener('mousedown', function (event) { remember(); event.preventDefault(); });
        function restore() {
            root.focus();
            var selection = window.getSelection();
            var range = savedRange;
            if (!range || !root.contains(range.startContainer) || !root.contains(range.endContainer)) {
                var editable = root.matches('[contenteditable="true"]') ? root : root.querySelector('[contenteditable="true"]');
                if (!editable) return false;
                editable.focus();
                range = document.createRange();
                range.selectNodeContents(editable);
                range.collapse(false);
            }
            selection.removeAllRanges(); selection.addRange(range);
            return true;
        }
        button.addEventListener('click', function () {
            if (allowed && !allowed()) return;
            if (activeDialog) activeDialog.close();
            var dialog = document.createElement('dialog');
            ownDialog = dialog;
            dialog.className = 'w-editor-variable-dialog';
            dialog.setAttribute('aria-label', 'Variable einfügen');
            var header = document.createElement('div'); header.className = 'w-editor-variable-header';
            var heading = document.createElement('strong'); heading.textContent = 'Variable einfügen';
            var cancel = document.createElement('button'); cancel.type = 'button'; cancel.textContent = 'Schließen';
            var search = document.createElement('input'); search.type = 'search'; search.placeholder = 'Variable suchen …'; search.setAttribute('aria-label', 'Variable suchen');
            var results = document.createElement('div'); results.className = 'w-editor-variable-results';
            var status = document.createElement('div'); status.className = 'w-editor-variable-status'; status.setAttribute('role', 'status');
            header.append(heading, cancel); dialog.append(header, search, status, results);
            var seen = new Set();
            var items = (provider() || []).filter(function (item) {
                if (!item || !/^\{[a-zA-Z0-9_.:-]+\}$/.test(item.token) || seen.has(item.token)) return false;
                seen.add(item.token); return true;
            });
            function render() {
                results.replaceChildren();
                var query = search.value.trim().toLocaleLowerCase('de');
                var matches = items.filter(function (item) { return [item.label, item.token, item.group, item.description].join(' ').toLocaleLowerCase('de').includes(query); });
                status.textContent = matches.length ? matches.length + ' Variablen' : 'Keine passenden Variablen gefunden.';
                var groups = new Map();
                matches.forEach(function (item) {
                    var group = item.group || 'Allgemein';
                    if (!groups.has(group)) {
                        var section = document.createElement('section');
                        var title = document.createElement('h3'); title.textContent = group; section.appendChild(title);
                        groups.set(group, section); results.appendChild(section);
                    }
                    var choice = document.createElement('button'); choice.type = 'button'; choice.className = 'w-editor-variable-choice';
                    choice.title = item.description || item.label || item.token;
                    var label = document.createElement('span'); label.textContent = item.label || item.token;
                    var code = document.createElement('code'); code.textContent = item.token;
                    choice.append(label, code);
                    choice.addEventListener('click', function () {
                        dialog.close();
                        window.setTimeout(function () { if (root.isConnected && (!allowed || allowed()) && restore()) {
                            // insertText preserves the editor's native undo stack and replaces a selection.
                            document.execCommand('insertText', false, item.token);
                            synchronize(); remember();
                        } }, 0);
                    });
                    groups.get(group).appendChild(choice);
                });
            }
            dialog.addEventListener('close', function () {
                button.setAttribute('aria-expanded', 'false');
                if (activeDialog === dialog) activeDialog = null;
                ownDialog = null;
                dialog.remove();
            });
            cancel.addEventListener('click', function () { dialog.close(); button.focus(); });
            dialog.addEventListener('cancel', function () { button.focus(); });
            dialog.addEventListener('click', function (event) { if (event.target === dialog) { var box = dialog.getBoundingClientRect(); if (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom) dialog.close(); } });
            dialog.addEventListener('keydown', function (event) { event.stopPropagation(); });
            dialog.addEventListener('keyup', function (event) { event.stopPropagation(); });
            search.addEventListener('input', render);
            search.addEventListener('keydown', function (event) { if (event.key === 'ArrowDown') { event.preventDefault(); results.querySelector('button')?.focus(); } if (event.key === 'Enter') { event.preventDefault(); results.querySelector('button')?.click(); } });
            results.addEventListener('keydown', function (event) {
                if (!['ArrowDown', 'ArrowUp'].includes(event.key)) return;
                var choices = Array.from(results.querySelectorAll('button'));
                var index = choices.indexOf(document.activeElement);
                event.preventDefault(); choices[(index + (event.key === 'ArrowDown' ? 1 : choices.length - 1)) % choices.length]?.focus();
            });
            render(); document.body.appendChild(dialog); activeDialog = dialog; button.setAttribute('aria-expanded', 'true'); dialog.showModal(); search.focus();
        });
        return function () { document.removeEventListener('selectionchange', remember); if (ownDialog) ownDialog.close(); button.remove(); };
    }
    function variableLinkTarget(value) {
        var decoded; try { decoded = decodeURIComponent(value); } catch (ignore) { return value; }
        var match = decoded.match(/^(?:https?:\/\/)?(\{\{?[a-zA-Z_][a-zA-Z0-9_.]*\}\}?)$/);
        return match ? match[1] : value;
    }
    function safeLinkTarget(value) {
        value = String(value || '').trim();
        if (/[\x00-\x1f\x7f<>"']/.test(value)) return '';
        if (/^https?:\/\//i.test(value)) { try { var url = new URL(value); return url.hostname ? value : ''; } catch (ignore) { return ''; } }
        if (/^mailto:[^\s@?]+@[^\s@?]+(?:\?[^\s]*)?$/i.test(value)) return value;
        if (/^tel:\+?[0-9][0-9 ().-]*(?:;ext=[0-9]+)?$/i.test(value)) return value.replace(/[ ().-]/g, '');
        return '';
    }
    function preserveVariableLinks(root) {
        function normalize() {
            root.querySelectorAll('a[href]').forEach(function (anchor) {
                var current = anchor.getAttribute('href'), target = variableLinkTarget(current);
                if (target !== current) anchor.setAttribute('href', target);
            });
        }
        normalize();
        var observer = new MutationObserver(normalize);
        observer.observe(root, {subtree:true, childList:true, attributes:true, attributeFilter:['href']});
        return function () { observer.disconnect(); };
    }
    window.WenzelEditorVariables = {
        variableLinkTarget: variableLinkTarget,
        safeLinkTarget: safeLinkTarget,
        items: itemsFor,
        jodit: function (editor, textarea, extra) {
            if (!editor || textarea.disabled || textarea.readOnly || (!itemsFor(textarea).length && !extra)) return;
            var toolbar = editor.container.querySelector('.jodit-toolbar__box');
            if (!toolbar) return;
            var cleanup = mount(editor.editor, toolbar, function () { return (extra ? extra() : []).concat(itemsFor(textarea)); }, function () { editor.value = editor.getEditorValue(); editor.synchronizeValues(); }, function () { return !editor.o.readonly && editor.getMode() === 1; });
            if (cleanup) {
                editor.e.on('beforeDestruct', cleanup);
                var updateMode = function () {
                    var button = toolbar.querySelector('[data-editor-variable-button]');
                    if (button) {
                        button.disabled = editor.getMode() !== 1 || editor.o.readonly;
                        button.title = button.disabled ? 'Zum Einfügen in die Textansicht wechseln' : 'Variable an der Cursorposition einfügen';
                    }
                };
                editor.e.on('afterSetMode', updateMode);
                updateMode();
            }
        },
        editorjs: function (editor, textarea, holder) {
            if (!itemsFor(textarea).length || textarea.disabled || textarea.readOnly) return;
            preserveVariableLinks(holder);
            // Shared editor bar (also used by the source view toggle and block defaults).
            var toolbar = holder.querySelector(':scope > .w-editor-variable-toolbar');
            if (!toolbar) { toolbar = document.createElement('div'); toolbar.className = 'w-editor-variable-toolbar'; holder.prepend(toolbar); }
            mount(holder.querySelector('.codex-editor__redactor'), toolbar, function () { return itemsFor(textarea); }, function () {
                editor.save().then(function (data) { textarea.value = JSON.stringify(data); textarea.dispatchEvent(new Event('change', {bubbles: true})); });
            });
        }
    };
}());
