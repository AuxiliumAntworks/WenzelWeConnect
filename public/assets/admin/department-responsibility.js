(() => {
    'use strict';
    document.querySelectorAll('.w-responsibility-matrix').forEach(root => {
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
        const refresh=()=>choices.querySelectorAll('[data-remove-leader]').forEach(button=>button.hidden=choices.children.length===1);
        add.hidden=false;
        add.addEventListener('click',()=>{
            const choice=choices.firstElementChild.cloneNode(true);
            choice.querySelector('select').value='';
            choices.appendChild(choice);refresh();choice.querySelector('select').focus();
        });
        choices.addEventListener('click',event=>{
            const button=event.target.closest('[data-remove-leader]');
            if (!button || choices.children.length===1) return;
            button.closest('.wc-leader-choice').remove();refresh();
        });
        refresh();
    });
})();
