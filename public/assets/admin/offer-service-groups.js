(() => {
    'use strict';
    const groupSelect=document.querySelector('#group-target');
    const beforeSelect=document.querySelector('#block-before');
    if(groupSelect && beforeSelect){
        const update=()=>{Array.from(beforeSelect.options).forEach(option=>{option.hidden=option.value!=='0' && option.dataset.beforeGroup!==groupSelect.value;option.disabled=option.hidden;});if(beforeSelect.selectedOptions[0]?.disabled)beforeSelect.value='0';};
        groupSelect.addEventListener('change',update);update();
    }
    const form=document.querySelector('[data-service-group-form]');
    if(!form)return;
    const status=document.querySelector('[data-service-group-status]');
    let drag=null;
    const rows=()=>Array.from(document.querySelectorAll('[data-service-row]'));
    function clear(){rows().forEach(r=>r.classList.remove('is-drop-target','is-drop-before','is-dragging'));drag=null;}
    const isGroup=row=>['group','legacy-group'].includes(row.dataset.serviceKind);
    function targetAt(x,y){
        const row=document.elementFromPoint(x,y)?.closest('[data-service-row]');
        if(!row || row===drag?.row)return null;
        if(drag.row.dataset.serviceKind==='group')return row.dataset.serviceKind==='group'?row:null;
        if(!Number(row.dataset.serviceGroup))return null;
        const allowed=JSON.parse(drag.row.dataset.serviceAllowed || '[]');
        const parent=rows().find(r=>isGroup(r) && r.dataset.serviceRow===row.dataset.serviceGroup);
        if(!parent || (parent.dataset.serviceKind!=='legacy-group' && allowed.length && !allowed.includes(parent.dataset.serviceCategory)))return null;
        // Terms retain their separate print position; only group ownership changes on a group header.
        if(!isGroup(row) && row.dataset.serviceTerms!==drag.row.dataset.serviceTerms)return null;
        return row;
    }
    function submit(source,target){
        const movingGroup=source.dataset.serviceKind==='group';
        const values={action:movingGroup?'move_group':'assign',block_id:source.dataset.serviceRow,
            group_id:movingGroup?source.dataset.serviceRow:target.dataset.serviceGroup,
            before_id:movingGroup?target.dataset.serviceRow:(isGroup(target)?'0':target.dataset.serviceRow)};
        Object.entries(values).forEach(([k,v])=>form.elements.namedItem(k).value=v);
        status.textContent='Zuordnung wird gespeichert …';form.requestSubmit();
    }
    document.addEventListener('pointerdown',event=>{
        const handle=event.target.closest('[data-service-handle]');if(!handle || event.button!==0)return;
        const row=handle.closest('[data-service-row]');if(!row)return;
        event.preventDefault();handle.setPointerCapture(event.pointerId);
        drag={row,handle,pointer:event.pointerId,target:null};row.classList.add('is-dragging');
        status.textContent='Zielgruppe wählen. Escape bricht ab.';
    });
    document.addEventListener('pointermove',event=>{
        if(!drag || drag.pointer!==event.pointerId)return;
        const target=targetAt(event.clientX,event.clientY);
        rows().forEach(r=>r.classList.remove('is-drop-target','is-drop-before'));
        drag.target=target;
        if(target){target.classList.add(isGroup(target) && drag.row.dataset.serviceKind!=='group'?'is-drop-target':'is-drop-before');status.textContent=(isGroup(target) && drag.row.dataset.serviceKind!=='group'?'Zur Gruppe: ':'Einfügen vor: ')+target.dataset.serviceTitle;}
        else status.textContent='Hier kann der Baustein nicht abgelegt werden.';
        if(event.clientY<70)window.scrollBy(0,-18);
        else if(event.clientY>window.innerHeight-70)window.scrollBy(0,18);
    });
    document.addEventListener('pointerup',event=>{
        if(!drag || drag.pointer!==event.pointerId)return;
        const row=drag.row,target=targetAt(event.clientX,event.clientY);clear();if(target)submit(row,target);else status.textContent='Verschieben abgebrochen.';
    });
    document.addEventListener('pointercancel',()=>{clear();status.textContent='Verschieben abgebrochen.';});
    document.addEventListener('keydown',event=>{if(event.key==='Escape' && drag){clear();status.textContent='Verschieben abgebrochen.';}});
    // The handle also exposes the complete keyboard/touch alternative without relying on dragging.
    document.querySelectorAll('[data-service-handle]').forEach(button=>button.addEventListener('keydown',event=>{
        if(event.key==='Enter'||event.key===' '){event.preventDefault();location.assign(button.dataset.assignUrl);}
    }));
})();
