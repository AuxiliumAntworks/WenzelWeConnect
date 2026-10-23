(function () {
    'use strict';

    function editable(editor) {
        return !editor.isDestructed && !editor.o.readonly && editor.getMode() === 1;
    }

    function currentTable(editor) {
        var node = editor.s.current();
        var element = node && (node.nodeType === 1 ? node : node.parentElement);
        var table = element && element.closest('table');
        return table && editor.editor.contains(table) ? table : null;
    }

    function protectEmptyCells(editor) {
        var legacyCells = editor.editor.querySelectorAll('td[valign],th[valign]');
        legacyCells.forEach(function (cell) {
            var value = cell.style.verticalAlign.toLowerCase();
            var legacy = (cell.getAttribute('valign') || '').toLowerCase();
            if (!['top', 'middle', 'bottom'].includes(value) && ['top', 'middle', 'bottom'].includes(legacy)) {
                cell.style.verticalAlign = legacy;
            }
            cell.removeAttribute('valign');
        });
        if (legacyCells.length) editor.synchronizeValues();
        function hasContent(range) {
            if (range.toString().replace(/[\s\u00a0\u200b-\u200d\ufeff]/gu, '') !== '') return true;
            return !!range.cloneContents().querySelector('table,img,svg,hr,iframe,object,embed');
        }
        function protect(event, backward) {
            if (!editable(editor)) return;
            var selection = editor.s.sel;
            if (!selection || !selection.isCollapsed || !selection.rangeCount || !selection.anchorNode) return;
            var node = selection.anchorNode;
            var element = node.nodeType === 1 ? node : node.parentElement;
            var cell = element && element.closest('td,th');
            if (!cell || !editor.editor.contains(cell)) return;
            var caret = selection.getRangeAt(0);
            if (!cell.contains(caret.startContainer)) return;
            var boundary = editor.ed.createRange();
            if (backward) {
                boundary.setStart(cell, 0);
                boundary.setEnd(caret.startContainer, caret.startOffset);
            } else {
                boundary.setStart(caret.startContainer, caret.startOffset);
                boundary.setEnd(cell, cell.childNodes.length);
            }
            // Never let deletion cross the first/last content position of a table cell.
            if (hasContent(boundary)) return;
            event.preventDefault();
            event.stopImmediatePropagation();
        }
        editor.editor.addEventListener('keydown', function (event) {
            if (event.key === 'Backspace' || event.key === 'Delete') protect(event, event.key === 'Backspace');
        }, true);
        editor.editor.addEventListener('beforeinput', function (event) {
            if (event.inputType === 'deleteContentBackward' || event.inputType === 'deleteContentForward') {
                protect(event, event.inputType === 'deleteContentBackward');
            }
        }, true);
    }

    // Rebuild an inert clipboard fragment: never insert the source HTML into the editor.
    // Only structure, text and valid merged-cell spans survive.
    function cleanClipboard(html, text, doc) {
        var result = doc.createElement('div');
        if (html) {
            var template = doc.createElement('template');
            template.innerHTML = html;
            var allowed = new Set(['p', 'br', 'ul', 'ol', 'li', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th']);
            var discard = new Set(['script', 'style', 'head', 'title', 'meta', 'link', 'base', 'iframe', 'object', 'embed', 'svg', 'math', 'img', 'picture', 'video', 'audio', 'source', 'input', 'button', 'select', 'textarea', 'template']);
            function copy(source, target) {
                Array.from(source.childNodes).forEach(function (node) {
                    if (node.nodeType === 3) {
                        target.appendChild(doc.createTextNode(node.nodeValue));
                        return;
                    }
                    if (node.nodeType !== 1) return;
                    var tag = node.localName.toLowerCase();
                    if (discard.has(tag)) return;
                    if (tag === 'div' || /^h[1-6]$/.test(tag) || tag === 'blockquote') tag = 'p';
                    if (!allowed.has(tag)) {
                        copy(node, target);
                        return;
                    }
                    var element = doc.createElement(tag);
                    if (tag === 'td' || tag === 'th') {
                        ['colspan', 'rowspan'].forEach(function (name) {
                            var value = node.getAttribute(name);
                            if (value && /^\d{1,4}$/.test(value) && Number(value) <= 1000 && (Number(value) > 0 || name === 'rowspan')) {
                                element.setAttribute(name, String(Number(value)));
                            }
                        });
                    }
                    copy(node, element);
                    target.appendChild(element);
                });
            }
            copy(template.content, result);
        } else if (text) {
            var lines = text.replace(/\r\n?/g, '\n').split('\n');
            if (text.includes('\t')) {
                if (lines[lines.length - 1] === '') lines.pop();
                var table = doc.createElement('table');
                var body = doc.createElement('tbody');
                lines.forEach(function (line) {
                    var row = doc.createElement('tr');
                    line.split('\t').forEach(function (value) {
                        var cell = doc.createElement('td');
                        cell.textContent = value;
                        row.appendChild(cell);
                    });
                    body.appendChild(row);
                });
                table.appendChild(body);
                result.appendChild(table);
            } else {
                lines.forEach(function (line, index) {
                    if (index) result.appendChild(doc.createElement('br'));
                    result.appendChild(doc.createTextNode(line));
                });
            }
        }
        return result.innerHTML;
    }

    function pasteWithoutFormatting(editor) {
        if (!editable(editor) || editor.__documentPastePending) return;
        editor.__documentPastePending = true;
        editor.s.focus();
        var selection = editor.s.sel;
        var range = selection && selection.rangeCount ? selection.getRangeAt(0).cloneRange() : null;
        function insert(cleaned) {
            if (!editable(editor)) return;
            if (!cleaned) return;
            editor.s.focus();
            if (range && editor.editor.contains(range.startContainer) && editor.editor.contains(range.endContainer)) {
                editor.s.selectRange(range);
            }
            editor.s.insertHTML(cleaned);
            editor.synchronizeValues();
            editor.e.fire('afterPaste');
        }
        function fallback() {
            if (!editable(editor)) {
                editor.__documentPastePending = false;
                return;
            }
            var dialog = editor.dlg({closeOnClickOverlay: true});
            dialog.destroyAfterClose = true;
            var content = editor.ed.createElement('div');
            var field = editor.ed.createElement('div');
            field.className = 'wc-input';
            field.contentEditable = 'true';
            field.setAttribute('role', 'textbox');
            field.setAttribute('aria-label', 'Zwischenablage einfügen (Strg+V oder ⌘V)');
            field.setAttribute('aria-multiline', 'true');
            var label = editor.ed.createElement('p');
            label.textContent = 'Zwischenablage einfügen (Strg+V oder ⌘V)';
            var status = editor.ed.createElement('p');
            status.setAttribute('role', 'status');
            content.append(label, field, status);
            field.addEventListener('paste', function (event) {
                event.preventDefault();
                event.stopPropagation();
                var data = event.clipboardData;
                var html = data ? data.getData('text/html') : '';
                var text = data ? data.getData('text/plain') : '';
                var cleaned = cleanClipboard(html, text, editor.ed);
                if (!cleaned) {
                    status.textContent = 'Die Zwischenablage enthält keinen Text und keine Tabelle.';
                    return;
                }
                dialog.close();
                insert(cleaned);
            });
            dialog.e.on(dialog, 'afterClose', function () {
                editor.__documentPastePending = false;
                if (editable(editor)) editor.s.focus();
            });
            dialog.open(content, 'Einfügen ohne Formatierungen');
            dialog.container.querySelector('[data-ref="close"] button')?.setAttribute('aria-label', 'Schließen');
            field.focus();
        }
        async function readClipboard() {
            try {
                if (!navigator.clipboard || !navigator.clipboard.read) return fallback();
                var items = await navigator.clipboard.read();
                for (var item of items) {
                    if (item.types.includes('text/html')) {
                        var html = cleanClipboard(await (await item.getType('text/html')).text(), '', editor.ed);
                        if (html) {
                            insert(html);
                            editor.__documentPastePending = false;
                            return;
                        }
                    }
                    if (item.types.includes('text/plain')) {
                        var text = cleanClipboard('', await (await item.getType('text/plain')).text(), editor.ed);
                        if (text) {
                            insert(text);
                            editor.__documentPastePending = false;
                            return;
                        }
                    }
                }
                fallback();
            } catch (ignore) {
                fallback();
            }
        }
        readClipboard();
    }

    window.WenzelDocumentTableTools = {
        cleanClipboard: cleanClipboard,
        protectEmptyCells: protectEmptyCells,
        alignment: {
            name: 'documentTableAlignment',
            icon: 'valign',
            tooltip: 'Gesamte Tabelle ausrichten',
            list: {top: 'Oben', middle: 'Mitte', bottom: 'Unten'},
            childTemplate: function (editor, key, value) { return value; },
            isDisabled: function (editor) { return !editable(editor) || !currentTable(editor); },
            childExec: function (editor, element, options) {
                if (!editable(editor)) return;
                var value = options.control.args && options.control.args[0];
                var table = currentTable(editor);
                if (!table || !['top', 'middle', 'bottom'].includes(value)) return;
                Array.from(table.rows).forEach(function (row) {
                    Array.from(row.cells).forEach(function (cell) {
                        cell.removeAttribute('valign');
                        cell.style.verticalAlign = value;
                    });
                });
                editor.synchronizeValues();
            }
        },
        paste: {
            name: 'documentCleanPaste',
            icon: 'paste',
            tooltip: 'Einfügen ohne Formatierungen',
            isDisabled: function (editor) { return !editable(editor) || !!editor.__documentPastePending; },
            exec: pasteWithoutFormatting
        }
    };
})();
