(() => {
    'use strict';
    const form = document.querySelector('[data-freight-ai-import]');
    if (!form || form.dataset.freightAiReady) return;
    form.dataset.freightAiReady = '1';
    const source = form.querySelector('[name="excel_matrix_data"]');
    const picker = form.querySelector('[name="freight_ai_file"]');
    const recognise = form.querySelector('[name="freight_ai_action"]');
    const direct = form.querySelector('[data-freight-ai-direct]');
    const paste = form.querySelector('[data-freight-ai-paste]');
    const selected = form.querySelector('[data-freight-ai-selected]');
    const filename = form.querySelector('[data-freight-ai-filename]');
    const remove = form.querySelector('[data-freight-ai-remove]');
    const preview = form.querySelector('[data-freight-ai-preview]');
    const message = form.querySelector('[data-freight-ai-message]');
    const progress = form.querySelector('[data-freight-ai-progress]');
    const label = recognise?.querySelector('[data-freight-ai-label]');
    const searchIcon = recognise?.querySelector('[uk-icon]');
    const spinner = recognise?.querySelector('[data-freight-ai-spinner]');
    if (![source, picker, recognise, direct, paste, selected, filename, remove, preview, message, progress, label, spinner].every(Boolean)) return;
    let busy = false, reading = false, fileError = '', previewUrl = '';
    const initialDisabled = new Map(Array.from(form.querySelectorAll('button')).map(button => [button, button.disabled]));
    const initialSourceDisabled = source.disabled;
    const initialPickerDisabled = picker.disabled;
    const imageTypes = new Map([['image/png', 'png'], ['image/jpeg', 'jpg'], ['image/webp', 'webp']]);

    function say(text = '', error = false) {
        message.textContent = text;
        message.classList.toggle('uk-text-danger', error);
        message.hidden = !text;
    }
    function checkFile(file) {
        const image = /\.(png|jpe?g|webp)$/i.test(file.name);
        if (!image && !/\.(csv|tsv|txt)$/i.test(file.name)) return 'Bitte PNG, JPG, WebP oder eine CSV-/Textdatei auswählen.';
        if (!file.size) return 'Die ausgewählte Datei ist leer.';
        if (file.size > (image ? 8 : 1) * 1024 * 1024) return image ? 'Der Screenshot darf höchstens 8 MB groß sein.' : 'Die Textdatei darf höchstens 1 MB groß sein.';
        return '';
    }
    function releasePreview() {
        preview.onload = preview.onerror = null;
        preview.hidden = true;
        preview.removeAttribute('src');
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = '';
    }
    function syncFile() {
        releasePreview();
        const file = picker.files[0];
        fileError = file ? checkFile(file) : '';
        selected.hidden = !file;
        // Keep the user's pasted table intact, but submit only the explicitly selected file.
        source.disabled = initialSourceDisabled || !!file;
        direct.disabled = initialDisabled.get(direct) || !!file || busy || reading;
        if (!file) { say(); return; }
        filename.textContent = file.name;
        if (fileError) { say(fileError, true); return; }
        say(/\.(png|jpe?g|webp)$/i.test(file.name) ? 'Screenshot für die KI-Erkennung ausgewählt.' : 'Datei für die KI-Erkennung ausgewählt.');
        if (!/\.(png|jpe?g|webp)$/i.test(file.name)) return;
        const url = URL.createObjectURL(file);
        previewUrl = url;
        preview.onload = () => { if (previewUrl === url) preview.hidden = false; };
        preview.onerror = () => {
            if (previewUrl !== url) return;
            fileError = 'Der Screenshot konnte nicht als Bild gelesen werden. Bitte eine gültige PNG-, JPG- oder WebP-Datei auswählen.';
            preview.hidden = true;
            say(fileError, true);
        };
        preview.src = url;
    }
    function stageImages(files) {
        if (busy) return;
        if (files.length !== 1) { say('Bitte genau einen Screenshot einfügen.', true); return; }
        const original = files[0], extension = imageTypes.get(original.type);
        if (!extension) { say('Bitte einen Screenshot als PNG, JPG oder WebP einfügen.', true); return; }
        const file = new File([original], `Screenshot.${extension}`, {type: original.type});
        const error = checkFile(file);
        if (error) { say(error, true); return; }
        try {
            const transfer = new DataTransfer();
            transfer.items.add(file);
            picker.files = transfer.files;
            if (picker.files.length !== 1) throw new Error('File assignment unavailable');
        } catch (_) {
            say('Der Browser konnte den Screenshot nicht übernehmen. Bitte die Datei über die Dateiauswahl auswählen.', true);
            return;
        }
        syncFile();
        paste.focus();
    }
    picker.addEventListener('change', () => { if (!busy && !reading) syncFile(); });
    remove.addEventListener('click', () => {
        if (busy || reading) return;
        picker.value = '';
        syncFile();
        source.focus();
    });
    form.addEventListener('paste', event => {
        const data = event.clipboardData;
        // Excel can provide both cell text and a rendered image. In the table
        // field, preserve native text insertion (including selection and undo).
        if (event.target === source && data?.getData('text/plain')) return;
        const images = Array.from(data?.items || []).filter(item => item.kind === 'file' && item.type.startsWith('image/')).map(item => item.getAsFile()).filter(Boolean);
        if (!images.length) images.push(...Array.from(data?.files || []).filter(file => file.type.startsWith('image/')));
        if (!images.length) return; // Native text/Excel paste stays unchanged.
        event.preventDefault();
        if (busy || reading) return;
        stageImages(images);
    });
    paste.addEventListener('click', async () => {
        if (busy || reading) return;
        if (!navigator.clipboard?.read) {
            say('Die Zwischenablage ist über diesen Button nicht verfügbar. Bitte den Screenshot mit ⌘V oder Strg+V einfügen.', true);
            return;
        }
        reading = true;
        picker.disabled = true;
        paste.disabled = recognise.disabled = direct.disabled = remove.disabled = true;
        say('Screenshot wird aus der Zwischenablage gelesen …');
        try {
            // Read only on this explicit user gesture; never poll or inspect unrelated clipboard formats.
            const items = await navigator.clipboard.read();
            const images = [];
            for (const item of items) {
                const type = item.types.find(type => imageTypes.has(type));
                if (type) images.push(await item.getType(type));
            }
            if (!images.length) say('Die Zwischenablage enthält keinen unterstützten Screenshot. Bitte PNG, JPG oder WebP verwenden.', true);
            else stageImages(images);
        } catch (_) {
            say('Die Zwischenablage konnte nicht gelesen werden. Bitte den Screenshot mit ⌘V oder Strg+V einfügen.', true);
        } finally {
            reading = false;
            picker.disabled = initialPickerDisabled;
            for (const button of [paste, recognise, remove]) button.disabled = initialDisabled.get(button);
            direct.disabled = initialDisabled.get(direct) || !!picker.files.length;
            paste.focus();
        }
    });
    form.addEventListener('submit', event => {
        if (busy || reading) { event.preventDefault(); return; }
        if (event.defaultPrevented || event.submitter !== recognise) return;
        if (fileError || (!picker.files.length && !source.value.trim())) {
            event.preventDefault();
            say(fileError || 'Bitte eine Tabelle oder einen Screenshot einfügen.', true);
            return;
        }
        busy = true;
        form.setAttribute('aria-busy', 'true');
        progress.hidden = false;
        label.textContent = 'KI-Erkennung läuft …';
        spinner.hidden = false;
        if (searchIcon) searchIcon.hidden = true;
        recognise.setAttribute('aria-disabled', 'true');
        // Keep the submitter enabled so freight_ai_action=recognize reaches PHP.
        for (const button of [paste, direct, remove]) button.disabled = true;
        say();
        progress.scrollIntoView({block: 'nearest', behavior: 'auto'});
    });
    window.addEventListener('pageshow', () => {
        // A return from the preview/network error must not leave the form stuck in its pending state.
        busy = reading = false;
        picker.disabled = initialPickerDisabled;
        form.removeAttribute('aria-busy');
        recognise.removeAttribute('aria-disabled');
        progress.hidden = true;
        spinner.hidden = true;
        if (searchIcon) searchIcon.hidden = false;
        label.textContent = 'Mit KI erkennen';
        for (const [button, disabled] of initialDisabled) button.disabled = disabled;
        syncFile();
    });
    paste.hidden = false;
    syncFile();
})();
