(function () {
    'use strict';
    document.addEventListener('DOMContentLoaded', function () {
        var preview = document.getElementById('mail-signature-preview');
        var form = document.getElementById('mail-settings-form');
        var button = document.getElementById('mail-signature-refresh');
        if (!preview || !form || !button) return;
        var fields = ['offer_mail_signature_enabled', 'offer_mail_signature_text',
            'offer_mail_signature_logo_url', 'offer_mail_signature_logo_height', 'offer_mail_font_size_pt'];
        var revision = 0;
        var error = document.createElement('div');
        error.className = 'uk-alert-danger uk-margin-small-top';
        error.setAttribute('role', 'status');
        error.hidden = true;
        preview.after(error);

        async function update(current) {
            try {
                var body = new URLSearchParams();
                // Explicit allowlist: transport credentials and test recipients stay in the form.
                ['_csrf', 'context', 'signature'].forEach(function (name) {
                    var input = form.elements.namedItem(name);
                    if (input) body.set(name, input.value);
                });
                for (var name of fields) {
                    var input = form.elements.namedItem(name);
                    if (!input) return;
                    var source = form.elements.namedItem('sources[' + name + ']');
                    if (source && source.disabled) throw new Error('Source is still changing');
                    if (source) body.set(source.name, source.value);
                    var value = input.type === 'checkbox' ? (input.checked ? '1' : '0') : input.value;
                    if (name === 'offer_mail_signature_text' && input._wenzelEditorJS && (!source || source.value !== 'base')) {
                        await input._wenzelEditorJS.isReady;
                        var data = await input._wenzelEditorJS.save();
                        value = JSON.stringify({blocks: data.blocks});
                    }
                    body.set(name, value);
                }
                if (current !== revision) return;
                var response = await fetch(preview.dataset.previewUrl, {
                    method: 'POST', credentials: 'same-origin', body: body,
                    headers: {'Accept': 'application/json'}
                });
                if (!response.ok) throw new Error('Preview failed');
                var result = await response.json();
                if (typeof result.html !== 'string') throw new Error('Invalid preview');
                if (current !== revision) return;
                preview.innerHTML = result.html;
                error.hidden = true;
            } catch (failure) {
                if (current !== revision) return;
                error.textContent = 'Signaturvorschau konnte nicht aktualisiert werden. Angezeigt wird die letzte Vorschau.';
                error.hidden = false;
            } finally {
                if (current === revision) {
                    preview.setAttribute('aria-busy', 'false');
                    button.disabled = false;
                }
            }
        }

        button.addEventListener('click', function () {
            revision += 1;
            button.disabled = true;
            preview.setAttribute('aria-busy', 'true');
            update(revision);
        });
    });
}());
