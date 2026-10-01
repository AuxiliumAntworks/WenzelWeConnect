(function () {
    'use strict';
    document.querySelectorAll('[data-tender-approval-people]').forEach(root => {
        const people = JSON.parse(root.dataset.approvalPeople);
        const input = root.querySelector('input[type="search"]');
        const value = root.querySelector('[data-approval-selected]');
        const boxes = new Map(Array.from(root.querySelectorAll('input[type="checkbox"]'), box => [box.value, box]));
        const picker = WenzelCompanyPicker.mount({
            input, value, kind: 'contact', minLength: 0, requireSelection: false,
            search: async query => people.filter(person => !boxes.get(String(person.id))?.checked &&
                (person.name + ' ' + person.subline).toLocaleLowerCase().includes(query.toLocaleLowerCase())),
            onSelect: person => {
                const box = boxes.get(String(person.id));
                if (!box) return;
                box.checked = true;
                box.dispatchEvent(new Event('change', {bubbles: true}));
                // The visible checkbox card is the persistent multi-selection.
                value.value = '';
                input.value = '';
                picker.refresh();
            }
        });
        const validate = () => input.setCustomValidity(Array.from(boxes.values()).some(box => box.checked) ? '' : 'Bitte mindestens einen Prüfer auswählen.');
        boxes.forEach(box => box.addEventListener('change', validate));
        root.closest('form').addEventListener('submit', event => {
            validate();
            if (!input.checkValidity()) { event.preventDefault(); input.reportValidity(); }
        });
    });
})();

(function () {
    'use strict';
    const choice = document.querySelector('[data-approval-choice]');
    if (choice) {
        const sync = () => {
            [['tender-confirm-no-approval', 'none'], ['tender-request-approval', 'request']].forEach(([id, value]) => {
                const form = document.getElementById(id);
                if (form) form.hidden = choice.value !== value;
            });
        };
        choice.addEventListener('change', sync);
        sync();
    }
    const reveal = target => {
        for (let item = target; item; item = item.parentElement) {
            if (item.matches('details.wc-accordion')) item.open = true;
        }
    };
    const revealHash = () => {
        const target = document.getElementById(location.hash.slice(1));
        if (target) reveal(target);
    };
    window.addEventListener('hashchange', revealHash);
    document.addEventListener('invalid', event => reveal(event.target), true);
    revealHash();
})();
