(() => {
    'use strict';
    const init=()=>document.querySelectorAll('.w-responsibility-matrix').forEach(root => {
        const search=root.querySelector('[data-department-search]');
        const rows=[...root.querySelectorAll('[data-department-row]')];
        search?.addEventListener('input',()=>{
            const term=search.value.trim().toLocaleLowerCase('de');
            rows.forEach(row=>row.hidden=!row.textContent.toLocaleLowerCase('de').includes(term));
            root.querySelector('[data-department-empty]').hidden=rows.some(row=>!row.hidden);
        });
        const choices=root.querySelector('[data-leader-choices]');
        const add=root.querySelector('[data-add-leader]');
        if (!choices || !add) return;
        const heading=root.querySelector('[data-leader-heading]');
        const refresh=()=>{
            choices.querySelectorAll('[data-remove-leader]').forEach(button=>button.hidden=choices.children.length===1);
            // Keep the first picker's accessible label and badge in the shared field-label row.
            const label=choices.firstElementChild?.querySelector('.wc-company-picker__label');
            if (heading && label) { heading.replaceChildren(...label.childNodes);label.remove(); }
        };
        choices.querySelectorAll('select').forEach(select=>window.WenzelCompanyPicker?.enhanceSelect(select,{kind:'contact'}));
        add.hidden=false;
        add.addEventListener('click',()=>{
            const choice=choices.firstElementChild.cloneNode(true);
            const select=choice.querySelector('select');
            choice.querySelectorAll('.wc-company-picker').forEach(picker=>picker.remove());
            select.value='';select.hidden=false;delete select.dataset.companyPickerReady;
            select.classList.remove('uk-hidden');
            const caption=document.createElement('label');caption.textContent='Bereichsleitung (optional)';select.before(caption);
            choices.appendChild(choice);
            const picker=window.WenzelCompanyPicker?.enhanceSelect(select,{kind:'contact'});
            refresh();
            (picker?.root.querySelector('input') || select).focus();
        });
        choices.addEventListener('click',event=>{
            const button=event.target.closest('[data-remove-leader]');
            if (!button || choices.children.length===1) return;
            button.closest('.wc-leader-choice').remove();refresh();
        });
        refresh();
    });
    if(document.readyState!=='complete') document.addEventListener('DOMContentLoaded',init); else init();
})();
