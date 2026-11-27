(function () {
    'use strict';
    if (window.WenzelCompanyPicker) return;
    let nextId = 0;
    const node = (tag, className, text) => {
        const el = document.createElement(tag); el.className = className;
        if (text != null) el.textContent = text;
        return el;
    };
    const initials = name => {
        const words = String(name || '').trim().split(/\s+/);
        return ((words[0] || 'U')[0] + (words.length > 1 ? words.at(-1)[0] : '')).toUpperCase();
    };
    const meta = item => item.subline || [item.number || item.main_customer_number, item.place || [item.zip, item.city].filter(Boolean).join(' ')].filter(Boolean).join(' · ');
    function mount(config) {
        const input = config.input, value = config.value;
        if (!input || !value) return null;
        if (input.companyPicker) return input.companyPicker;
        const contact = config.kind === 'contact';
        const address = config.kind === 'address';
        const entity = address ? 'Adresse' : (contact ? 'Ansprechpartner' : 'Unternehmen');
        const selectionMessage = address ? 'Bitte eine Adresse aus der Trefferliste auswählen.' : contact ? 'Bitte einen Ansprechpartner aus der Trefferliste auswählen.' : 'Bitte ein Unternehmen aus der Trefferliste auswählen.';
        const itemMeta = config.meta || meta;
        const hasSelection = config.hasSelection || (id => !!id && id !== '0');
        if (!input.id) input.id = 'company-search-' + (++nextId);
        const existingLabel = input.labels?.[0] || input.closest('.wc-field')?.querySelector(':scope > label:not([for])');
        if (existingLabel && !existingLabel.contains(input)) existingLabel.htmlFor = input.id;
        const root = node('div', 'wc-company-picker');
        root.dataset.pickerKind = address ? 'address' : (contact ? 'contact' : 'company');
        input.before(root);
        const label = node('div', 'wc-company-picker__label');
        label.append(node('span', '', config.label || entity), node('span', 'wc-company-picker__badge', 'Livesuche'));
        if (existingLabel && !existingLabel.contains(input)) {
            existingLabel.hidden = false; existingLabel.classList.remove('uk-hidden');
            label.firstElementChild.replaceWith(existingLabel);
        } else { label.firstElementChild.id = input.id + '-label'; input.setAttribute('aria-labelledby', label.firstElementChild.id); }
        const control = node('div', 'wc-company-picker__control');
        const icon = node('span', 'wc-company-picker__search-icon', '⌕'); icon.setAttribute('aria-hidden', 'true');
        const clear = node('button', 'wc-company-picker__clear', '×'); clear.type = 'button'; clear.setAttribute('aria-label', entity + ' entfernen');
        const results = node('div', 'wc-company-picker__results'); results.id = 'company-results-' + (++nextId); results.setAttribute('role', 'listbox'); results.setAttribute('aria-label', entity);
        const selected = node('div', 'wc-company-picker__selected'); selected.setAttribute('aria-live', 'polite');
        const idleHint = value.dataset.companyPickerHint ?? 'Tippen genügt. Die Trefferliste reagiert sofort.';
        const hint = node('div', 'wc-company-picker__hint', idleHint); hint.id = results.id + '-hint'; hint.setAttribute('role', 'status');
        root.append(label, control, selected, hint); control.append(icon, input, clear, results);
        input.classList.add('wc-company-picker__input'); input.autocomplete = 'off';
        input.placeholder = address ? 'Adresse, Kunde, PLZ oder Ort suchen …' : contact ? 'Name, E-Mail oder Funktion …' : 'Firmenname, Kundennummer oder Ort …';
        input.setAttribute('role', 'combobox'); input.setAttribute('aria-autocomplete', 'list'); input.setAttribute('aria-controls', results.id); input.setAttribute('aria-describedby', hint.id);
        let version = 0, timer, request, active = -1, currentItem = config.initial, dispatching = false;
        function emitChange() {
            dispatching = true;
            try { value.dispatchEvent(new Event('change', {bubbles: true})); } finally { dispatching = false; }
        }
        function close() {
            clearTimeout(timer); version++; request?.abort(); results.replaceChildren(); results.hidden = true;
            input.setAttribute('aria-expanded', 'false'); input.removeAttribute('aria-activedescendant'); active = -1;
        }
        function state(text) {
            results.replaceChildren(node('div', 'wc-company-picker__empty', text)); results.hidden = false; input.setAttribute('aria-expanded', 'true');
        }
        function renderSelected(item) {
            icon.hidden = input.value !== '';
            control.classList.toggle('has-value', input.value !== '');
            selected.replaceChildren(); selected.hidden = !item; clear.hidden = config.canClear === false || (!item && !input.value);
            if (!item) return;
            const copy = node('span', 'wc-company-picker__copy'); copy.append(node('strong', '', item.name), node('span', '', itemMeta(item) || entity + ' ausgewählt'));
            selected.append(node('span', 'wc-company-picker__mark', initials(address ? (item.customer_name || item.name) : item.name)), copy, node('span', '', '✓'));
        }
        async function choose(item) {
            close(); const current = version;
            hint.textContent = config.resolve ? 'Kundendaten werden geladen …' : '';
            try {
                const resolved = config.resolve ? await config.resolve(item) : item;
                if (current !== version) return;
                item = {...item, ...resolved};
                if (value.tagName === 'SELECT' && !Array.from(value.options).some(o => o.value === String(item.id))) value.add(new Option(item.name, item.id));
                currentItem = item; value.value = String(item.id); input.value = item.name; input.setCustomValidity(''); renderSelected(item);
                hint.textContent = entity + ' ausgewählt.';
                config.onSelect?.(item);
                emitChange();
            } catch (_) {
                if (current === version) { hint.textContent = 'Kundendaten konnten nicht geladen werden. Bitte erneut auswählen.'; input.setCustomValidity(hint.textContent); }
            }
        }
        async function search() {
            if (input.disabled || input.readOnly) return;
            close(); const current = version, q = input.value.trim();
            if (q.length < (config.minLength ?? 2)) { if (q) state('Mindestens zwei Zeichen eingeben.'); return; }
            state(entity + ' werden gesucht …'); request = new AbortController();
            try {
                const items = await config.search(q, request.signal);
                if (current !== version) return;
                if (!items.length) { state(address ? 'Keine passende Adresse gefunden.' : 'Keine passenden ' + entity + ' gefunden.'); return; }
                results.replaceChildren();
                items.forEach((item, index) => {
                    const button = node('button', 'wc-company-picker__result'); button.type = 'button'; button.tabIndex = -1; button.id = results.id + '-' + index;
                    button.setAttribute('role', 'option'); button.setAttribute('aria-selected', 'false');
                    const copy = node('span', 'wc-company-picker__copy'); copy.append(node('strong', '', item.name), node('span', '', itemMeta(item) || entity));
                    button.append(node('span', 'wc-company-picker__avatar', initials(address ? (item.customer_name || item.name) : item.name)), copy);
                    button.addEventListener('click', () => choose(item)); results.append(button);
                });
            } catch (error) { if (current === version && error.name !== 'AbortError') state((address ? 'Adresssuche' : contact ? 'Kontaktsuche' : 'Unternehmenssuche') + ' derzeit nicht verfügbar. Bitte erneut versuchen.'); }
        }
        function invalidate() {
            close(); currentItem = null; value.value = config.emptyValue ?? ''; renderSelected(null); config.onClear?.();
            input.setCustomValidity(config.requireSelection !== false && (input.value || input.required) ? selectionMessage : '');
            emitChange();
        }
        input.addEventListener('input', () => { invalidate(); hint.textContent = idleHint; timer = setTimeout(search, (Number(document.documentElement.dataset.liveSearchDelay)||300)); });
        input.addEventListener('focus', () => { if (!hasSelection(value.value)) timer = setTimeout(search, (Number(document.documentElement.dataset.liveSearchDelay)||300)); });
        input.addEventListener('keydown', event => {
            const buttons = Array.from(results.querySelectorAll('button'));
            if (event.key === 'Escape' || event.key === 'Tab') { close(); return; }
            if (event.key === 'Enter') { event.preventDefault(); if (active >= 0 && buttons[active]) buttons[active].click(); else search(); return; }
            if (!['ArrowDown', 'ArrowUp'].includes(event.key) || !buttons.length) return;
            event.preventDefault(); active = Math.max(0, Math.min(buttons.length - 1, active + (event.key === 'ArrowDown' ? 1 : -1)));
            buttons.forEach((button, i) => { button.classList.toggle('is-keyboard-active', i === active); button.setAttribute('aria-selected', String(i === active)); });
            input.setAttribute('aria-activedescendant', buttons[active].id); buttons[active].scrollIntoView({block: 'nearest'});
        });
        clear.addEventListener('click', () => { input.value = ''; invalidate(); hint.textContent = address ? 'Bitte eine Adresse auswählen.' : contact ? 'Bitte einen Ansprechpartner auswählen.' : 'Bitte ein Unternehmen auswählen.'; input.focus(); });
        results.addEventListener('pointerdown', event => { if (event.target.closest('button')) event.preventDefault(); });
        document.addEventListener('click', event => { if (!event.composedPath().includes(root)) close(); });
        root.addEventListener('focusout', event => { if (!root.contains(event.relatedTarget)) close(); });
        const form = value.form || input.form;
        form?.addEventListener('reset', () => setTimeout(() => { close(); sync(); input.setCustomValidity(''); }, 0));
        function sync() {
            const option = value.tagName === 'SELECT' ? value.selectedOptions[0] : null;
            const hasValue = hasSelection(value.value);
            if (value.tagName === 'SELECT') input.value = hasValue && option ? (config.optionItem ? config.optionItem(option).name : option.textContent) : '';
            renderSelected(hasValue ? (currentItem?.id == value.value ? currentItem : (option && config.optionItem ? config.optionItem(option) : {id: value.value, name: input.value})) : null);
            input.disabled = value.disabled || false;
            clear.disabled = input.disabled || input.readOnly;
        }
        value.addEventListener('change', () => { if (!dispatching) {sync();input.setCustomValidity('');} }); close(); sync();
        return input.companyPicker = {root, results, selected, clear, search, choose, sync, refresh:()=>{close();currentItem=null;sync();input.setCustomValidity('');}};
    }
    function enhanceSelect(select, config = {}) {
        if (select.dataset.companyPickerReady || select.multiple) return;
        select.dataset.companyPickerReady = '1';
        const contact = config.kind === 'contact';
        const emptyValue = Array.from(select.options).some(o => o.value === '') ? '' : '0';
        const hasEmptyOption = Array.from(select.options).some(o=>o.value==='' || o.value==='0');
        const optionItem = o => {
            const parts = o.textContent.split(' · ');
            const name = parts.shift();
            return {id:o.value, name:o.dataset.name || name, subline:[parts.join(' · '),o.dataset.email,o.dataset.position,o.dataset.phone].filter(Boolean).join(' · ')};
        };
        const input = node('input', 'uk-input'); input.type = 'search'; input.id = (select.id || 'company-select-' + (++nextId)) + '-search'; input.required = select.required || (contact && !hasEmptyOption);
        if (select.hasAttribute('form')) input.setAttribute('form', select.getAttribute('form'));
        let label = select.labels?.[0];
        if (!label && select.previousElementSibling?.tagName === 'LABEL') label = select.previousElementSibling;
        // Replace an enclosing label with a neutral container: the picker adds buttons and its own label.
        if (label?.contains(select)) {
            const container = node('div', label.className);
            const caption = node('label', '', label.querySelector('span')?.textContent || Array.from(label.childNodes).filter(n=>n.nodeType===Node.TEXT_NODE).map(n=>n.textContent.trim()).filter(Boolean).join(' ') || 'Ansprechpartner');
            label.before(container); while(label.firstChild)container.append(label.firstChild);label.remove();
            const oldCaption = container.querySelector('span'); if(oldCaption)oldCaption.replaceWith(caption);else {Array.from(container.childNodes).filter(n=>n.nodeType===Node.TEXT_NODE).forEach(n=>n.remove());container.prepend(caption);}
            label=caption;
        }
        if (label) label.htmlFor = input.id;
        select.before(input); select.hidden = true; select.required = false; select.tabIndex = -1;
        const api = mount({input, value:select, kind:config.kind, label:label?.textContent || (contact?'Ansprechpartner':'Unternehmen'), minLength:0,
            ...(contact ? {emptyValue,hasSelection:id=>id!=='' && id!==emptyValue,optionItem,canClear:hasEmptyOption} : {}),
            search:async q=>Array.from(select.options).filter(o=>o.value!=='' && (contact?o.value!==emptyValue:o.value!=='0') && !o.disabled && !o.hidden && !(o.parentElement.tagName==='OPTGROUP'&&o.parentElement.disabled) && [o.textContent,o.dataset.email,o.dataset.position,o.dataset.phone].join(' ').toLocaleLowerCase('de').includes(q.toLocaleLowerCase('de'))).map(o=>contact?optionItem(o):({id:o.value,name:o.textContent}))});
        new MutationObserver(()=>api.refresh()).observe(select,{childList:true,subtree:true,attributes:true,attributeFilter:['disabled','selected','hidden','label']});
        return api;
    }
    window.WenzelCompanyPicker = {mount, enhanceSelect, initials};
    function init() {
        document.querySelectorAll('select[name="customer_id"],select[name^="customer_id["],select[name="offer_company_id"],#customerOfferCompanyFilter,select.sn-customer-choice').forEach(select => {
            if (select.matches('.w-lead-hidden-select,.w-offer-hidden-select') || select.hidden) return;
            enhanceSelect(select);
        });
        document.querySelectorAll('select').forEach(select=>{
            const name=select.name;
            if (select.multiple || select.hidden || select.matches('.w-lead-hidden-select,.w-offer-hidden-select,[data-contact-picker-native]')) return;
            if (/(^|_)(contact_id|recipient_id|responsible_user_id)$/.test(name) || name === 'lead_contact_ids[]' || select.id === 'assignContactId') enhanceSelect(select,{kind:'contact'});
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
