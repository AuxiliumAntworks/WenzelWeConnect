(() => {
    'use strict';
    const normalize = value => value.toLocaleLowerCase('de').normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/ß/g, 'ss');
    document.querySelectorAll('[data-offer-recipient-search]').forEach(root => {
        const search = root.querySelector('input[type=search]');
        const recipient = root.closest('form').querySelector('[name=to_email]');
        const info = root.querySelector('[role=status]');
        const empty = root.querySelector('[data-recipient-empty]');
        const choices = Array.from(root.querySelectorAll('[data-recipient-email]'));
        const markSelection = () => choices.forEach(choice => choice.setAttribute('aria-pressed', String(choice.dataset.recipientEmail.toLowerCase() === recipient.value.trim().toLowerCase())));
        search.addEventListener('input', () => {
            const terms = normalize(search.value).split(/[\s,]+/).filter(Boolean);
            let count = 0;
            choices.forEach(choice => {
                const text = normalize(choice.dataset.recipientName + ' ' + choice.dataset.recipientEmail);
                choice.hidden = !terms.every(term => text.includes(term));
                if (!choice.hidden) count++;
            });
            empty.hidden = count > 0;
            info.textContent = count + ' Benutzer gefunden.';
        });
        search.addEventListener('keydown', event => {
            if (event.key === 'Enter') event.preventDefault();
            if (event.key === 'ArrowDown') {
                const first = choices.find(choice => !choice.hidden);
                if (first) { event.preventDefault(); first.focus(); }
            }
        });
        choices.forEach(choice => choice.addEventListener('click', () => {
            recipient.value = choice.dataset.recipientEmail;
            recipient.dispatchEvent(new Event('input', {bubbles: true}));
            recipient.dispatchEvent(new Event('change', {bubbles: true}));
            info.textContent = choice.dataset.recipientName + ' als Empfänger übernommen.';
        }));
        recipient.addEventListener('input', markSelection);
        markSelection();
    });
})();
