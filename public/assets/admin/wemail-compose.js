(function () {
    'use strict';
    var form = document.querySelector('[data-wemail-compose]');
    var textarea = document.getElementById('wemailComposeBody');
    if (!form || !textarea || typeof window.Jodit === 'undefined') return;
    var editor = window.Jodit.make(textarea, {
        height: 440,
        language: 'de',
        toolbarAdaptive: false,
        askBeforePasteHTML: false,
        askBeforePasteFromWord: false,
        defaultActionOnPaste: 'insert_clear_html',
        enter: 'P',
        buttons: ['bold', 'italic', 'underline', 'strikethrough', '|', 'ul', 'ol', '|', 'paragraph', 'align', 'link', 'image', 'hr', '|', 'eraser', 'undo', 'redo'],
        uploader: { insertImageAsBase64URI: true },
        placeholder: 'Nachricht verfassen …'
    });
    form.addEventListener('submit', function () { editor.synchronizeValues(); });
}());
