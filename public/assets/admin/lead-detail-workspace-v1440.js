(function(){
    var tabs=Array.prototype.slice.call(document.querySelectorAll('[data-lead-tab]'));
    var panels=Array.prototype.slice.call(document.querySelectorAll('[data-lead-panel]'));
    function activate(name,updateHash){
        tabs.forEach(function(tab){tab.setAttribute('aria-selected',tab.getAttribute('data-lead-tab')===name?'true':'false');});
        panels.forEach(function(panel){panel.hidden=panel.getAttribute('data-lead-panel')!==name;});
        if(updateHash&&history.replaceState){history.replaceState(null,'','#lead-tab-'+name);}
    }
    tabs.forEach(function(tab){tab.addEventListener('click',function(){activate(tab.getAttribute('data-lead-tab'),true);});});
    var hash=window.location.hash||'';
    if(hash==='#lead-documents'||hash==='#lead-tab-documents')activate('documents',false);
    else if(hash==='#lead-tab-details')activate('details',false);
    else activate('activity',false);
    document.querySelectorAll('.js-lead-open-activity').forEach(function(btn){btn.addEventListener('click',function(){activate('activity',false);var target=document.getElementById('lead-entry-form');if(target){target.scrollIntoView({behavior:'smooth',block:'start'});setTimeout(function(){var textarea=document.getElementById('leadEntryText');if(textarea)textarea.focus();},350);}});});

    var status=document.getElementById('leadQuickStatus'),followWrap=document.getElementById('leadQuickFollowupWrap'),followInput=document.getElementById('leadQuickFollowup');
    function syncStatus(){if(!status||!followWrap)return;var closed=status.value==='completed'||status.value==='cancelled';followWrap.hidden=closed;if(followInput)followInput.disabled=closed;}
    if(status){status.addEventListener('change',syncStatus);syncStatus();}

    var entryForm=document.getElementById('leadEntryForm'),entryText=document.getElementById('leadEntryText'),entryResult=document.getElementById('leadEntryResult'),entryFollowWrap=document.getElementById('leadEntryFollowUpWrap'),entryFollow=document.getElementById('leadEntryFollowUp'),entrySubmit=document.getElementById('leadEntrySubmit'),entryFeedback=document.getElementById('leadEntryFeedback');
    function syncEntryResult(){if(!entryResult)return;var on=entryResult.value==='new_appointment';if(entryFollowWrap)entryFollowWrap.hidden=!on;if(entryFollow)entryFollow.required=on;document.querySelectorAll('.w-lead-result-shortcut').forEach(function(btn){btn.classList.toggle('is-active',btn.getAttribute('data-result-code')===entryResult.value);});}
    document.querySelectorAll('.w-lead-result-shortcut').forEach(function(btn){btn.addEventListener('click',function(){if(entryResult){entryResult.value=btn.getAttribute('data-result-code')||'';syncEntryResult();}if(entryText)entryText.focus();});});
    if(entryResult){entryResult.addEventListener('change',syncEntryResult);syncEntryResult();}
    if(entryForm){entryForm.addEventListener('submit',function(ev){var text=(entryText&&entryText.value||'').trim();if(!text||(entryResult&&entryResult.value==='new_appointment'&&(!entryFollow||!entryFollow.value))){ev.preventDefault();if(entryFeedback){entryFeedback.hidden=false;entryFeedback.className='uk-alert-danger uk-padding-small uk-margin-small-top';entryFeedback.textContent=!text?'Bitte zuerst einen Verlaufstext eingeben.':'Bitte eine Wiedervorlage festlegen.';}(!text?entryText:entryFollow).focus();return;}if(entrySubmit){entrySubmit.disabled=true;entrySubmit.innerHTML='Speichert …';}});}

    document.addEventListener('click',function(ev){
        var comment=ev.target.closest('.js-lead-entry-comment');
        if(comment){var cArticle=comment.closest('.w-lead-entry');document.querySelectorAll('.w-lead-entry.is-commenting').forEach(function(item){if(item!==cArticle)item.classList.remove('is-commenting');});cArticle.classList.toggle('is-commenting');setTimeout(function(){var field=cArticle.querySelector('.w-lead-entry-comment-form textarea');if(field)field.focus();},40);return;}
        var commentCancel=ev.target.closest('.js-lead-comment-cancel');if(commentCancel){commentCancel.closest('.w-lead-entry').classList.remove('is-commenting');return;}
        var edit=ev.target.closest('.js-lead-entry-edit');if(edit){var article=edit.closest('.w-lead-entry');document.querySelectorAll('.w-lead-entry.is-editing').forEach(function(item){if(item!==article)item.classList.remove('is-editing');});article.classList.add('is-editing');return;}
        var cancel=ev.target.closest('.js-lead-entry-cancel');if(cancel){cancel.closest('.w-lead-entry').classList.remove('is-editing');return;}
        var appointment=ev.target.closest('.js-lead-followup-appointment');if(appointment){var entry=document.getElementById('leadFollowupEntryId'),modal=document.getElementById('lead-followup-appointment-modal');if(entry)entry.value=appointment.getAttribute('data-entry-id')||'';if(window.UIkit&&modal)UIkit.modal(modal).show();}
    });

    function syncEditResult(select){var form=select.closest('form'),wrap=form&&form.querySelector('.js-entry-followup-wrap'),input=form&&form.querySelector('.js-entry-followup'),on=select.value==='new_appointment';if(wrap)wrap.hidden=!on;if(input)input.required=on;}
    document.addEventListener('change',function(ev){if(ev.target.matches('.js-entry-result'))syncEditResult(ev.target);});document.querySelectorAll('.js-entry-result').forEach(syncEditResult);

    var historySearch=document.getElementById('leadHistorySearch'),historyEmpty=document.getElementById('leadHistoryEmpty');
    if(historySearch){historySearch.addEventListener('input',function(){var needle=(historySearch.value||'').toLocaleLowerCase('de-DE').trim(),visible=0;document.querySelectorAll('#leadTimeline .w-lead-entry').forEach(function(row){var hay=(row.getAttribute('data-history-search')||row.textContent||'').toLocaleLowerCase('de-DE'),show=!needle||hay.indexOf(needle)!==-1;row.hidden=!show;if(show)visible++;});if(historyEmpty)historyEmpty.hidden=visible!==0;});}

    var picker=document.getElementById('leadFollowupAddressPicker'),location=document.getElementById('leadFollowupLocation'),start=document.getElementById('leadFollowupStart'),end=document.getElementById('leadFollowupEnd');
    if(picker&&location){picker.addEventListener('change',function(){if(this.value)location.value=this.value;location.focus();});}
    if(start&&end){start.addEventListener('change',function(){var d=new Date(start.value);if(!isNaN(d.getTime())){d.setHours(d.getHours()+1);var z=function(n){return String(n).padStart(2,'0');};end.value=d.getFullYear()+'-'+z(d.getMonth()+1)+'-'+z(d.getDate())+'T'+z(d.getHours())+':'+z(d.getMinutes());}});}
})();

(function(){
    var forms=Array.prototype.slice.call(document.querySelectorAll('.js-lead-link-form'));
    if(!forms.length)return;
    function esc(value){return String(value==null?'':value).replace(/[&<>'"]/g,function(ch){return {'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;'}[ch];});}
    forms.forEach(function(form){
        var input=form.querySelector('.js-lead-link-search'),results=form.querySelector('.js-lead-link-results'),selected=form.querySelector('.js-lead-link-selected'),hidden=form.querySelector('.js-lead-link-id'),submit=form.querySelector('.js-lead-link-submit');
        var mode=form.getAttribute('data-mode')||'parent',currentId=form.getAttribute('data-current-id')||'',currentParentId=parseInt(form.getAttribute('data-current-parent-id')||'0',10)||0;
        var timer=null,controller=null,rows=[],activeIndex=-1,chosen=null;
        function setState(text){results.innerHTML='<div class="w-lead-link-state">'+esc(text)+'</div>';results.classList.add('is-open');rows=[];activeIndex=-1;}
        function closeResults(){results.classList.remove('is-open');activeIndex=-1;}
        function syncActive(){var buttons=Array.prototype.slice.call(results.querySelectorAll('.w-lead-link-result:not(:disabled)'));buttons.forEach(function(btn,i){btn.classList.toggle('is-active',i===activeIndex);});if(activeIndex>=0&&buttons[activeIndex])buttons[activeIndex].scrollIntoView({block:'nearest'});}
        function choose(item){
            if(item.disabled||item.already_linked)return;
            chosen=item;hidden.value=String(item.id);submit.disabled=false;input.value=item.subject;
            var warning='';
            if(mode==='child'&&item.will_reassign){warning='<span class="is-warning">Aktuell Folgelead von #'+esc(item.parent_id)+' – wird nach Bestätigung umgehängt.</span>';}
            if(mode==='parent'&&currentParentId>0&&currentParentId!==item.id){warning='<span class="is-warning">Der bisherige vorige Lead #'+esc(currentParentId)+' wird ersetzt.</span>';}
            selected.innerHTML='<strong>'+esc(item.subject)+'</strong><span>'+esc(item.type)+' · '+esc(item.status)+' · '+esc(item.date)+' · Lead #'+esc(item.id)+'</span>'+warning;
            selected.hidden=false;closeResults();
        }
        function render(payload){
            var data=payload&&payload.results||[];results.innerHTML='';rows=data;
            if(!data.length){setState(payload&&payload.message?payload.message:'Keine passenden Leads dieses Unternehmens gefunden.');return;}
            data.forEach(function(item){
                var btn=document.createElement('button');btn.type='button';btn.className='w-lead-link-result';btn.disabled=!!item.disabled||!!item.already_linked;
                var note='';
                if(item.disabled)note='<span class="w-lead-link-result-note">'+esc(item.disabled_reason||'Diese Zuordnung ist nicht möglich.')+'</span>';
                else if(item.already_linked)note='<span class="w-lead-link-result-note">Bereits in dieser Position verknüpft.</span>';
                else if(mode==='child'&&item.will_reassign)note='<span class="w-lead-link-result-note">Aktuell Folgelead von #'+esc(item.parent_id)+(item.parent_subject?' · '+esc(item.parent_subject):'')+'.</span>';
                btn.innerHTML='<span class="w-lead-link-result-main"><span class="w-lead-link-result-title">'+esc(item.subject||('Lead #'+item.id))+'</span><span class="w-lead-link-result-meta">'+esc(item.type)+' · '+esc(item.status)+' · '+esc(item.date)+(item.user?' · '+esc(item.user):'')+'</span></span><span class="w-lead-link-result-id">#'+esc(item.id)+'</span>'+note;
                btn.addEventListener('click',function(){choose(item);});results.appendChild(btn);
            });
            results.classList.add('is-open');activeIndex=-1;
        }
        function search(){
            if(controller)controller.abort();controller=new AbortController();setState('Leads werden geladen …');
            var url='/system/leads/link-search?current_id='+encodeURIComponent(currentId)+'&mode='+encodeURIComponent(mode)+'&q='+encodeURIComponent(input.value.trim());
            fetch(url,{credentials:'same-origin',headers:{'Accept':'application/json'},signal:controller.signal}).then(function(response){return response.json().then(function(data){if(!response.ok||!data.ok)throw new Error(data.error||'Suche fehlgeschlagen.');return data;});}).then(render).catch(function(error){if(error&&error.name==='AbortError')return;setState(error&&error.message?error.message:'Suche derzeit nicht möglich.');});
        }
        input.addEventListener('focus',function(){if(!results.classList.contains('is-open'))search();});
        input.addEventListener('input',function(){chosen=null;hidden.value='';submit.disabled=true;selected.hidden=true;clearTimeout(timer);timer=setTimeout(search,220);});
        input.addEventListener('keydown',function(ev){
            var buttons=Array.prototype.slice.call(results.querySelectorAll('.w-lead-link-result:not(:disabled)'));
            if(ev.key==='ArrowDown'){ev.preventDefault();activeIndex=Math.min(activeIndex+1,buttons.length-1);syncActive();}
            else if(ev.key==='ArrowUp'){ev.preventDefault();activeIndex=Math.max(activeIndex-1,0);syncActive();}
            else if(ev.key==='Enter'&&activeIndex>=0&&buttons[activeIndex]){ev.preventDefault();buttons[activeIndex].click();}
            else if(ev.key==='Escape'){closeResults();}
        });
        form.addEventListener('submit',function(ev){
            if(!hidden.value){ev.preventDefault();input.setCustomValidity('Bitte einen Lead aus der Trefferliste auswählen.');input.reportValidity();input.setCustomValidity('');return;}
            if(chosen&&mode==='child'&&chosen.will_reassign&&!window.confirm('Dieser Lead ist bereits einem anderen vorigen Lead zugeordnet. Wirklich in diese Lead-Kette umhängen?')){ev.preventDefault();return;}
            if(chosen&&mode==='parent'&&currentParentId>0&&currentParentId!==chosen.id&&!window.confirm('Der bisherige vorige Lead wird ersetzt. Verknüpfung wirklich ändern?')){ev.preventDefault();return;}
            submit.disabled=true;submit.textContent='Verknüpft …';
        });
        document.addEventListener('click',function(ev){if(!form.contains(ev.target))closeResults();});
    });
    var modal=document.getElementById('lead-link-modal');
    if(modal&&window.UIkit&&UIkit.util){UIkit.util.on(modal,'shown',function(){var first=modal.querySelector('.js-lead-link-search');if(first){first.focus();}});}
})();
