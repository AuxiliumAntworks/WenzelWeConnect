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
    function clear(){rows().forEach(r=>r.classList.remove('is-drop-target','is-drop-before','is-drop-after','is-dragging'));drag=null;}
    const isGroup=row=>['group','legacy-group'].includes(row.dataset.serviceKind);
    // Same visible sibling list as the arrows: children of one group (without terms) or groups among groups.
    const sameOrder=(source,row)=>source.dataset.serviceKind==='group'
        ? row.dataset.serviceKind==='group'
        : source.dataset.serviceKind==='block' && row.dataset.serviceKind==='block' && Number(source.dataset.serviceGroup)>0
            && source.dataset.serviceGroup===row.dataset.serviceGroup && source.dataset.serviceTerms==='0' && row.dataset.serviceTerms==='0';
    function targetAt(x,y){
        const row=document.elementFromPoint(x,y)?.closest('[data-service-row]');
        if(!row || row===drag?.row)return null;
        if(sameOrder(drag.row,row)){const box=row.getBoundingClientRect();return {row,mode:'order',position:y<box.top+box.height/2?'before':'after'};}
        if(drag.row.dataset.serviceKind==='group')return null;
        if(!Number(row.dataset.serviceGroup))return null;
        const allowed=JSON.parse(drag.row.dataset.serviceAllowed || '[]');
        const parent=rows().find(r=>isGroup(r) && r.dataset.serviceRow===row.dataset.serviceGroup);
        if(!parent || (parent.dataset.serviceKind!=='legacy-group' && allowed.length && !allowed.includes(parent.dataset.serviceCategory)))return null;
        // Terms retain their separate print position; only group ownership changes on a group header.
        if(!isGroup(row) && row.dataset.serviceTerms!==drag.row.dataset.serviceTerms)return null;
        return {row,mode:'assign',position:isGroup(row)?'into':'before'};
    }
    function submit(source,target){
        const values=target.mode==='order'
            ? {action:'move_drop',block_id:source.dataset.serviceRow,target_id:target.row.dataset.serviceRow,position:target.position,group_id:'',before_id:''}
            : {action:'assign',block_id:source.dataset.serviceRow,group_id:target.row.dataset.serviceGroup,
                before_id:isGroup(target.row)?'0':target.row.dataset.serviceRow,target_id:'',position:''};
        Object.entries(values).forEach(([k,v])=>form.elements.namedItem(k).value=v);
        status.textContent=target.mode==='order'?'Reihenfolge wird gespeichert …':'Zuordnung wird gespeichert …';form.requestSubmit();
    }
    document.addEventListener('pointerdown',event=>{
        const handle=event.target.closest('[data-service-handle]');if(!handle || event.button!==0)return;
        const row=handle.closest('[data-service-row]');if(!row)return;
        event.preventDefault();handle.setPointerCapture(event.pointerId);
        drag={row,handle,pointer:event.pointerId,target:null};row.classList.add('is-dragging');
        status.textContent='Zielposition wählen. Escape bricht ab.';
    });
    document.addEventListener('pointermove',event=>{
        if(!drag || drag.pointer!==event.pointerId)return;
        const target=targetAt(event.clientX,event.clientY);
        rows().forEach(r=>r.classList.remove('is-drop-target','is-drop-before','is-drop-after'));
        drag.target=target;
        if(target){const label={into:['is-drop-target','Zur Gruppe: '],before:['is-drop-before','Einfügen vor: '],after:['is-drop-after','Einfügen nach: ']}[target.position];
            target.row.classList.add(label[0]);status.textContent=label[1]+target.row.dataset.serviceTitle;}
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
