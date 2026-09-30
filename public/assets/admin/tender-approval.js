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
