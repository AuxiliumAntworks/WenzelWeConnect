(function () {
    'use strict';
    document.querySelectorAll('[data-overview-recipients]').forEach(field => {
        const people = JSON.parse(field.dataset.overviewRecipients);
        const selected = new Set(JSON.parse(field.dataset.overviewSelected || '[]').map(String));
        const input = field.querySelector('input[type="search"]');
        const value = field.querySelector('[data-overview-value]');
        const list = field.querySelector('[data-overview-selection]');
        function render() {
            list.replaceChildren();
            people.filter(person => selected.has(String(person.id))).forEach(person => {
                const row = document.createElement('div'); row.className = 'wc-company-picker__selected';
                const copy = document.createElement('span'); copy.className = 'wc-company-picker__copy';
                const name = document.createElement('strong'); name.textContent = person.name; name.title = person.name;
                const meta = document.createElement('span'); meta.textContent = person.subline; meta.title = person.subline;
                copy.append(name, meta);
                const hidden = document.createElement('input'); hidden.type = 'hidden'; hidden.name = 'recipient_ids[]'; hidden.value = person.id;
                const remove = document.createElement('button'); remove.type = 'button'; remove.className = 'wc-button wc-button--secondary wc-button--icon'; remove.textContent = '×'; remove.title = 'Entfernen'; remove.setAttribute('aria-label', person.name + ' entfernen');
                remove.addEventListener('click', () => { selected.delete(String(person.id)); render(); });
                row.append(copy, hidden, remove); list.append(row);
            });
        }
        const api = WenzelCompanyPicker.mount({input, value, kind: 'contact', minLength: 0, requireSelection: false,
            search: async query => selected.size >= 20 ? [] : people.filter(person => !selected.has(String(person.id)) && (person.name + ' ' + person.subline).toLocaleLowerCase().includes(query.toLocaleLowerCase())),
            onSelect: person => { selected.add(String(person.id)); render(); input.value = ''; value.value = ''; api.refresh(); }
        });
        render();
    });
})();
