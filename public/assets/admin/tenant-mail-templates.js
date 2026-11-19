(function () {
    function editorData(value) {
        try { var json = JSON.parse(value); if (Array.isArray(json.blocks)) return json; } catch (_) {}
        return {blocks: String(value).split(/\n{2,}/).filter(Boolean).map(function (text) {
            return {type: 'paragraph', data: {text: text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/\n/g, '<br>')}};
        })};
    }
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-mail-template-source]').forEach(function (select) {
            var input = document.getElementById(select.dataset.mailTemplateSource);
            if (!input) return;
            var own = input.type === 'checkbox' ? (input.checked ? '1' : '0') : input.value;
            select.addEventListener('change', async function () {
                var inherited = select.value === 'base';
                select.disabled = true;
                try {
                    var editor = input._wenzelEditorJS;
                    if (editor) {
                        await editor.isReady;
                        if (inherited) own = JSON.stringify(await editor.save());
                        await editor.readOnly.toggle(false);
                        await editor.render(editorData(inherited ? select.dataset.mailTemplateBase : own));
                        await editor.readOnly.toggle(inherited);
                        var holder = input.nextElementSibling;
                        var toolbar = holder && holder.querySelector('.w-editor-variable-toolbar');
                        input.disabled = inherited;
                        if (!inherited && holder && !holder.querySelector('[data-editor-variable-button]')) {
                            window.WenzelEditorVariables?.editorjs(editor, input, holder);
                            toolbar = holder.querySelector('.w-editor-variable-toolbar');
                        }
                        if (toolbar) toolbar.hidden = inherited;
                    } else {
                        if (inherited) own = input.type === 'checkbox' ? (input.checked ? '1' : '0') : input.value;
                        var value = inherited ? select.dataset.mailTemplateBase : own;
                        if (input.type === 'checkbox') input.checked = value === '1'; else input.value = value;
                        input.disabled = inherited;
                    }
                } finally { select.disabled = false; }
            });
        });
    });
}());
