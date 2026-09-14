(() => {
    'use strict';
    const form = document.getElementById('reply-form');
    const input = document.getElementById('replyImages');
    if (!form || !input || typeof DataTransfer === 'undefined') return;
    const previews = form.querySelector('[data-image-previews]');
    const error = form.querySelector('[data-image-error]');
    const maxBytes = 5 * 1024 * 1024;
    let files = Array.from(input.files), urls = [];
    function render() {
        const transfer = new DataTransfer();
        files.forEach(file => transfer.items.add(file));
        input.files = transfer.files;
        urls.forEach(url => URL.revokeObjectURL(url));
        urls = [];
        previews.replaceChildren();
        files.forEach((file, index) => {
            const card = document.createElement('div');
            card.style.cssText = 'width:180px;max-width:100%';
            const image = document.createElement('img');
            const url = URL.createObjectURL(file); urls.push(url);
            image.src = url; image.alt = file.name;
            image.style.cssText = 'width:180px;height:120px;object-fit:contain;border-radius:8px';
            const name = document.createElement('div');
            name.textContent = file.name; name.className = 'w-small'; name.style.overflowWrap = 'anywhere';
            const remove = document.createElement('button');
            remove.type = 'button'; remove.className = 'uk-button uk-button-text';
            remove.textContent = 'Entfernen'; remove.setAttribute('aria-label', file.name + ' entfernen');
            remove.addEventListener('click', () => { files.splice(index, 1); clearError(); render(); });
            card.append(image, name, remove); previews.append(card);
        });
    }
    function clearError() { error.hidden = true; error.textContent = ''; }
    function add(incoming) {
        clearError();
        let message = '';
        if (incoming.some(file => !['image/png', 'image/jpeg', 'image/webp'].includes(file.type))) message = 'Bitte PNG-, JPEG- oder WebP-Bilder auswählen.';
        else if (files.length + incoming.length > 5) message = 'Höchstens fünf Bilder pro Antwort.';
        else if (incoming.some(file => file.size === 0 || file.size > maxBytes)) message = 'Ein Bild darf höchstens 5 MB groß sein.';
        else if ([...files, ...incoming].reduce((sum, file) => sum + file.size, 0) > maxBytes * 2) message = 'Die Bilder dürfen zusammen höchstens 10 MB groß sein.';
        if (message) { error.textContent = message; error.hidden = false; }
        else files.push(...incoming);
        render();
    }
    input.addEventListener('change', () => add(Array.from(input.files)));
    form.addEventListener('paste', event => {
        const images = Array.from(event.clipboardData?.items || [])
            .filter(item => item.kind === 'file' && item.type.startsWith('image/'))
            .map(item => item.getAsFile()).filter(Boolean);
        if (!images.length) return; // Ordinary text paste retains the browser's behavior.
        event.preventDefault();
        add(images);
    });
    render();
})();
