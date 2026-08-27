(function () {
    'use strict';

    var app = document.querySelector('[data-wemail-app]');
    if (!app) return;
    var toggle = app.querySelector('[data-wemail-folders-toggle]');
    var closeButtons = document.querySelectorAll('[data-wemail-folders-close]');
    var storageKey = 'wemail.folder-pane-collapsed';
    var folderWidthKey = 'wemail.folder-pane-width';
    var messageWidthKey = 'wemail.message-pane-width';

    function isCompact() {
        return window.matchMedia('(max-width: 900px)').matches;
    }

    function setOpen(open) {
        app.classList.toggle('is-folders-collapsed', !open && !isCompact());
        app.classList.toggle('is-folders-open', open && isCompact());
        if (toggle) toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (!isCompact()) localStorage.setItem(storageKey, open ? '0' : '1');
    }

    if (!isCompact() && localStorage.getItem(storageKey) === '1') setOpen(false);
    if (toggle) toggle.addEventListener('click', function () {
        setOpen(isCompact() ? !app.classList.contains('is-folders-open') : app.classList.contains('is-folders-collapsed'));
    });
    closeButtons.forEach(function (button) { button.addEventListener('click', function () { setOpen(false); }); });

    function numberInRange(value, minimum, maximum, fallback) {
        var parsed = parseInt(value, 10);
        return Number.isFinite(parsed) ? Math.max(minimum, Math.min(maximum, parsed)) : fallback;
    }

    function setPaneWidth(kind, width, persist) {
        if (kind === 'folders') {
            width = numberInRange(width, 210, 480, 286);
            app.style.setProperty('--wemail-folders-width', width + 'px');
            if (persist) localStorage.setItem(folderWidthKey, String(width));
        } else {
            var maximum = Math.max(320, Math.min(680, window.innerWidth - 570));
            width = numberInRange(width, 300, maximum, 390);
            app.style.setProperty('--wemail-messages-width', width + 'px');
            if (persist) localStorage.setItem(messageWidthKey, String(width));
        }
    }

    setPaneWidth('folders', localStorage.getItem(folderWidthKey), false);
    setPaneWidth('messages', localStorage.getItem(messageWidthKey), false);

    app.querySelectorAll('[data-wemail-resizer]').forEach(function (resizer) {
        var kind = resizer.getAttribute('data-wemail-resizer');
        resizer.addEventListener('pointerdown', function (event) {
            if (isCompact()) return;
            event.preventDefault();
            var startX = event.clientX;
            var current = kind === 'folders'
                ? parseFloat(getComputedStyle(app).getPropertyValue('--wemail-folders-width')) || 286
                : parseFloat(getComputedStyle(app).getPropertyValue('--wemail-messages-width')) || 390;
            document.body.classList.add('is-wemail-resizing');
            resizer.classList.add('is-dragging');
            resizer.setPointerCapture(event.pointerId);
            function move(moveEvent) { setPaneWidth(kind, current + moveEvent.clientX - startX, false); }
            function stop(stopEvent) {
                resizer.releasePointerCapture(stopEvent.pointerId);
                resizer.removeEventListener('pointermove', move);
                resizer.removeEventListener('pointerup', stop);
                resizer.removeEventListener('pointercancel', stop);
                document.body.classList.remove('is-wemail-resizing');
                resizer.classList.remove('is-dragging');
                var value = kind === 'folders'
                    ? parseFloat(getComputedStyle(app).getPropertyValue('--wemail-folders-width'))
                    : parseFloat(getComputedStyle(app).getPropertyValue('--wemail-messages-width'));
                setPaneWidth(kind, value, true);
            }
            resizer.addEventListener('pointermove', move);
            resizer.addEventListener('pointerup', stop);
            resizer.addEventListener('pointercancel', stop);
        });
        resizer.addEventListener('dblclick', function () {
            setPaneWidth(kind, kind === 'folders' ? 286 : 390, true);
        });
    });

    var contextMenu = app.querySelector('[data-wemail-context-menu]');
    var contextOpen = contextMenu && contextMenu.querySelector('[data-wemail-context-open]');
    var contextNew = contextMenu && contextMenu.querySelector('[data-wemail-context-new]');
    var contextReply = contextMenu && contextMenu.querySelector('[data-wemail-context-reply]');
    var contextReplyAll = contextMenu && contextMenu.querySelector('[data-wemail-context-reply-all]');
    var contextForward = contextMenu && contextMenu.querySelector('[data-wemail-context-forward]');
    var contextLead = contextMenu && contextMenu.querySelector('[data-wemail-context-lead]');
    var contextLeadLabel = contextMenu && contextMenu.querySelector('[data-wemail-context-lead-label]');
    var contextMove = contextMenu && contextMenu.querySelector('[data-wemail-context-move]');
    var contextFolders = contextMenu && contextMenu.querySelector('[data-wemail-context-folders]');
    var contextDelete = contextMenu && contextMenu.querySelector('[data-wemail-context-delete]');
    var contextAttachmentCustomer = contextMenu && contextMenu.querySelector('[data-wemail-context-attachment-customer]');
    var contextAttachmentLead = contextMenu && contextMenu.querySelector('[data-wemail-context-attachment-lead]');
    var moveForm = app.querySelector('[data-wemail-move-form]');
    var deleteForm = app.querySelector('[data-wemail-delete-form]');
    var selectedMessage = app.querySelector('[data-wemail-message].is-active');
    var activeMessageId = selectedMessage ? (selectedMessage.getAttribute('data-message-id') || '') : '';
    var doneFolderEnsured = false;

    function closeContextMenu() {
        if (!contextMenu) return;
        contextMenu.hidden = true;
        if (contextFolders) contextFolders.hidden = true;
        contextMenu.removeAttribute('style');
    }

    function openContextMenu(message, clientX, clientY) {
        if (!contextMenu) return;
        var messageUrl = message.getAttribute('data-message-url') || message.href;
        var leadUrl = message.getAttribute('data-lead-url') || '#';
        var composeUrl = message.getAttribute('data-compose-url') || '#';
        var hasAttachments = message.getAttribute('data-has-attachments') === '1';
        activeMessageId = message.getAttribute('data-message-id') || '';
        if (contextOpen) contextOpen.href = messageUrl;
        if (contextNew) contextNew.href = messageUrl;
        if (contextReply) contextReply.href = composeUrl + '&action=reply';
        if (contextReplyAll) contextReplyAll.href = composeUrl + '&action=reply_all';
        if (contextForward) contextForward.href = composeUrl + '&action=forward';
        if (contextLead) contextLead.href = leadUrl;
        if (contextLeadLabel) contextLeadLabel.textContent = message.getAttribute('data-lead-label') || 'Lead zuordnen';
        [contextAttachmentCustomer, contextAttachmentLead].forEach(function (link) {
            if (!link) return;
            var attribute = link === contextAttachmentCustomer ? 'data-attachment-customer-url' : 'data-attachment-lead-url';
            link.href = hasAttachments ? (message.getAttribute(attribute) || '#') : '#';
            link.setAttribute('aria-disabled', hasAttachments ? 'false' : 'true');
            link.title = hasAttachments ? '' : 'Diese Nachricht enthält keine Anhänge.';
        });
        if (contextFolders) contextFolders.hidden = true;
        contextMenu.hidden = false;
        contextMenu.style.left = '0px';
        contextMenu.style.top = '0px';
        var width = contextMenu.offsetWidth;
        var height = contextMenu.offsetHeight;
        contextMenu.style.left = Math.max(8, Math.min(clientX, window.innerWidth - width - 8)) + 'px';
        contextMenu.style.top = Math.max(8, Math.min(clientY, window.innerHeight - height - 8)) + 'px';
        var first = contextMenu.querySelector('[role="menuitem"]');
        if (first) first.focus({ preventScroll: true });
    }

    app.querySelectorAll('[data-wemail-message]').forEach(function (message) {
        message.addEventListener('contextmenu', function (event) {
            event.preventDefault();
            openContextMenu(message, event.clientX, event.clientY);
        });
        message.addEventListener('keydown', function (event) {
            if (event.key !== 'ContextMenu' && !(event.shiftKey && event.key === 'F10')) return;
            event.preventDefault();
            var rect = message.getBoundingClientRect();
            openContextMenu(message, rect.left + Math.min(rect.width, 180), rect.top + Math.min(rect.height, 42));
        });
    });
    function moveToFolder(destinationId) {
        if (!moveForm || !activeMessageId || !destinationId) return;
        moveForm.querySelector('[data-wemail-action-message]').value = activeMessageId;
        moveForm.querySelector('[data-wemail-move-destination]').value = destinationId;
        moveForm.submit();
    }

    function deleteMessage(messageId) {
        if (!deleteForm || !messageId || !window.confirm('Diese Nachricht wirklich löschen?')) return;
        deleteForm.querySelector('[data-wemail-action-message]').value = messageId;
        deleteForm.submit();
    }

    function isEditableTarget(target) {
        return !!target && target.nodeType === 1 && typeof target.closest === 'function'
            && !!target.closest('input, textarea, select, [contenteditable]:not([contenteditable="false"])');
    }

    function ensureDoneFolder() {
        if (!contextFolders || doneFolderEnsured) return Promise.resolve();
        var ensureUrl = contextFolders.getAttribute('data-ensure-url');
        if (!ensureUrl || !moveForm) return Promise.resolve();
        contextMove.disabled = true;
        var body = new FormData(moveForm);
        return fetch(ensureUrl, { method: 'POST', body: body, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (response) { return response.json().then(function (payload) { return { ok: response.ok, payload: payload }; }); })
            .then(function (result) {
                if (!result.ok || !result.payload.ok || !result.payload.folder) {
                    throw new Error(result.payload.message || 'Der Ordner konnte nicht bereitgestellt werden.');
                }
                var folder = result.payload.folder;
                var exists = Array.from(contextFolders.querySelectorAll('[data-wemail-move-to]')).some(function (button) {
                    return button.getAttribute('data-wemail-move-to') === String(folder.id);
                });
                if (!exists) {
                    var button = document.createElement('button');
                    button.type = 'button';
                    button.setAttribute('role', 'menuitem');
                    button.setAttribute('data-wemail-move-to', String(folder.id));
                    button.textContent = ' ' + String(folder.displayName || '» ERLEDIGT');
                    var icon = document.createElement('span');
                    icon.setAttribute('uk-icon', 'folder');
                    button.prepend(icon);
                    contextFolders.prepend(button);
                    if (window.UIkit && window.UIkit.icon) window.UIkit.icon(icon);
                }
                doneFolderEnsured = true;
            })
            .catch(function (error) {
                window.alert(error.message || 'Der Ordner „» ERLEDIGT“ konnte nicht bereitgestellt werden.');
            })
            .finally(function () { contextMove.disabled = false; });
    }

    if (contextMove) contextMove.addEventListener('click', function () {
        if (!contextFolders) return;
        contextFolders.hidden = !contextFolders.hidden;
        if (!contextFolders.hidden) ensureDoneFolder();
    });
    if (contextFolders) contextFolders.addEventListener('click', function (event) {
        var button = event.target.closest('[data-wemail-move-to]');
        if (button && contextFolders.contains(button)) moveToFolder(button.getAttribute('data-wemail-move-to') || '');
    });
    if (contextDelete) contextDelete.addEventListener('click', function () {
        deleteMessage(activeMessageId);
    });
    [contextAttachmentCustomer, contextAttachmentLead].forEach(function (link) {
        if (link) link.addEventListener('click', function (event) {
            if (link.getAttribute('aria-disabled') === 'true') event.preventDefault();
        });
    });
    document.addEventListener('pointerdown', function (event) {
        if (contextMenu && !contextMenu.hidden && !contextMenu.contains(event.target)) closeContextMenu();
    });
    function handleDeleteShortcut(event) {
        if (event.key === 'Escape') {
            closeContextMenu();
            return;
        }
        if (isEditableTarget(event.target)) return;
        var macDelete = event.metaKey && !event.ctrlKey && !event.altKey && (event.key === 'Backspace' || event.code === 'Backspace');
        var windowsDelete = !event.metaKey && !event.ctrlKey && !event.altKey && (event.key === 'Delete' || event.code === 'Delete');
        if (!macDelete && !windowsDelete) return;
        var focusedMessage = event.target && typeof event.target.closest === 'function' ? event.target.closest('[data-wemail-message]') : null;
        var messageId = focusedMessage ? (focusedMessage.getAttribute('data-message-id') || '') : activeMessageId;
        if (!messageId) return;
        event.preventDefault();
        closeContextMenu();
        deleteMessage(messageId);
    }

    document.addEventListener('keydown', handleDeleteShortcut);
    var readerFrame = app.querySelector('.wemail-reader__frame');
    if (readerFrame) {
        var bindReaderShortcut = function () {
            try {
                if (readerFrame.contentDocument) readerFrame.contentDocument.addEventListener('keydown', handleDeleteShortcut);
            } catch (ignored) {
                // Der äußere WeMail-Bereich behält die Tastatursteuerung als sicheren Fallback.
            }
        };
        readerFrame.addEventListener('load', bindReaderShortcut);
        bindReaderShortcut();
    }
    window.addEventListener('blur', closeContextMenu);
    window.addEventListener('scroll', closeContextMenu, true);

    window.addEventListener('resize', function () {
        if (!isCompact()) app.classList.remove('is-folders-open');
        setPaneWidth('messages', parseFloat(getComputedStyle(app).getPropertyValue('--wemail-messages-width')), false);
    });
})();
