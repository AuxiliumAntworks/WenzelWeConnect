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
