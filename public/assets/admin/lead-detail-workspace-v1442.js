(function(){
    var tabs=Array.prototype.slice.call(document.querySelectorAll('[data-lead-tab]'));
    var panels=Array.prototype.slice.call(document.querySelectorAll('[data-lead-panel]'));
    function activate(name,updateHash){
        tabs.forEach(function(tab){var active=tab.getAttribute('data-lead-tab')===name;tab.setAttribute('aria-selected',active?'true':'false');tab.setAttribute('tabindex',active?'0':'-1');tab.classList.toggle('is-active',active);});
        panels.forEach(function(panel){panel.hidden=panel.getAttribute('data-lead-panel')!==name;});
        if(updateHash&&history.replaceState){history.replaceState(null,'','#lead-tab-'+name);}
    }
    tabs.forEach(function(tab,index){
        tab.addEventListener('click',function(){activate(tab.getAttribute('data-lead-tab'),true);});
        tab.addEventListener('keydown',function(event){
            var next=index;
            if(event.key==='ArrowRight')next=(index+1)%tabs.length;
            else if(event.key==='ArrowLeft')next=(index-1+tabs.length)%tabs.length;
            else if(event.key==='Home')next=0;
            else if(event.key==='End')next=tabs.length-1;
            else return;
            event.preventDefault();
            tabs[next].focus();
            activate(tabs[next].getAttribute('data-lead-tab'),true);
        });
    });
    var hash=window.location.hash||'';
    if(hash==='#lead-documents'||hash==='#lead-tab-documents')activate('documents',false);
    else if(hash==='#lead-tab-details')activate('details',false);
    else activate('activity',false);
    document.querySelectorAll('.js-lead-open-activity').forEach(function(btn){btn.addEventListener('click',function(){activate('activity',false);var target=document.getElementById('lead-entry-form');if(target){target.scrollIntoView({behavior:'smooth',block:'start'});setTimeout(function(){var field=entryEditorField();if(field)field.focus();},350);}});});

    var status=document.getElementById('leadQuickStatus'),followWrap=document.getElementById('leadQuickFollowupWrap'),followInput=document.getElementById('leadQuickFollowup');
    function syncStatus(){if(!status||!followWrap)return;var closed=status.value==='completed'||status.value==='cancelled';followWrap.hidden=closed;if(followInput)followInput.disabled=closed;}
    if(status){status.addEventListener('change',syncStatus);syncStatus();}

    var entryForm=document.getElementById('leadEntryForm'),entryText=document.getElementById('leadEntryText'),entrySubmit=document.getElementById('leadEntrySubmit'),entryFeedback=document.getElementById('leadEntryFeedback');
    function entryEditorField(){if(!entryText)return null;if(entryText._wenzelEditorJS&&entryText.nextElementSibling){return entryText.nextElementSibling.querySelector('[contenteditable="true"]')||entryText;}return entryText;}
    function entryHasVisibleText(){if(((entryText&&entryText.value)||'').trim())return true;var field=entryEditorField();return !!(field&&field!==entryText&&((field.textContent||'').trim()));}
    if(entryForm){entryForm.addEventListener('submit',function(ev){var hasText=entryHasVisibleText();if(!hasText){ev.preventDefault();if(entryFeedback){entryFeedback.hidden=false;entryFeedback.className='uk-alert-danger uk-padding-small uk-margin-small-top';entryFeedback.textContent='Bitte zuerst einen Verlaufstext eingeben.';}var invalidField=entryEditorField();if(invalidField)invalidField.focus();return;}if(entrySubmit){entrySubmit.disabled=true;entrySubmit.innerHTML='Speichert …';}});}

    document.addEventListener('click',function(ev){
        var comment=ev.target.closest('.js-lead-entry-comment');
        if(comment){var cArticle=comment.closest('.w-lead-entry');document.querySelectorAll('.w-lead-entry.is-commenting').forEach(function(item){if(item!==cArticle)item.classList.remove('is-commenting');});cArticle.classList.toggle('is-commenting');setTimeout(function(){var field=cArticle.querySelector('.w-lead-entry-comment-form textarea');if(field)field.focus();},40);return;}
        var commentCancel=ev.target.closest('.js-lead-comment-cancel');if(commentCancel){commentCancel.closest('.w-lead-entry').classList.remove('is-commenting');return;}
        var edit=ev.target.closest('.js-lead-entry-edit');if(edit){var article=edit.closest('.w-lead-entry');document.querySelectorAll('.w-lead-entry.is-editing').forEach(function(item){if(item!==article)item.classList.remove('is-editing');});article.classList.add('is-editing');return;}
        var cancel=ev.target.closest('.js-lead-entry-cancel');if(cancel){cancel.closest('.w-lead-entry').classList.remove('is-editing');return;}
        var appointment=ev.target.closest('.js-lead-followup-appointment');if(appointment){var entry=document.getElementById('leadFollowupEntryId'),modal=document.getElementById('lead-followup-appointment-modal');if(entry)entry.value=appointment.getAttribute('data-entry-id')||'';if(window.UIkit&&modal)UIkit.modal(modal).show();}
    });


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
            fetch((function(){var field=document.querySelector('[name="_lead_tenant"]');return field?url+(url.indexOf('?')<0?'?':'&')+'tenant='+encodeURIComponent(field.value):url;})(),{credentials:'same-origin',headers:{'Accept':'application/json'},signal:controller.signal}).then(function(response){return response.json().then(function(data){if(!response.ok||!data.ok)throw new Error(data.error||'Suche fehlgeschlagen.');return data;});}).then(render).catch(function(error){if(error&&error.name==='AbortError')return;setState(error&&error.message?error.message:'Suche derzeit nicht möglich.');});
        }
        input.addEventListener('focus',function(){if(!results.classList.contains('is-open'))search();});
        input.addEventListener('input',function(){chosen=null;hidden.value='';submit.disabled=true;selected.hidden=true;clearTimeout(timer);timer=setTimeout(search,(Number(document.documentElement.dataset.liveSearchDelay)||300));});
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

/* v1442 – Lead-Stammdaten direkt im Reiter Details bearbeiten */
(function(){
    'use strict';
    var card=document.getElementById('lead-master-card'),form=card&&card.querySelector('[data-lead-master-form]'),view=card&&card.querySelector('[data-lead-master-view]');
    if(!card||!form||!view)return;
    var editButtons=Array.prototype.slice.call(document.querySelectorAll('.js-lead-master-edit,.js-lead-open-master-edit'));
    var cancel=form.querySelector('.js-lead-master-cancel'),validation=form.querySelector('[data-lead-master-validation]');
    var customerInput=document.getElementById('leadMasterCustomerSearch'),customerId=document.getElementById('leadMasterCustomerId'),customerResults=document.getElementById('leadMasterCustomerResults'),customerSelected=document.getElementById('leadMasterCustomerSelected');
    var contactInput=document.getElementById('leadMasterContactSearch'),contactId=document.getElementById('leadMasterContactId'),contactResults=document.getElementById('leadMasterContactResults'),contactSelected=document.getElementById('leadMasterContactSelected');
    var offer=document.getElementById('leadMasterOffer'),customerAddress=document.getElementById('leadMasterCustomerAddress'),addressPicker=document.getElementById('leadMasterAddressPicker'),location=document.getElementById('leadMasterLocation'),type=document.getElementById('leadMasterType'),status=document.getElementById('leadMasterStatus'),followup=document.getElementById('leadMasterFollowup'),followupWrap=form.querySelector('[data-lead-master-followup]'),locationWrap=form.querySelector('[data-lead-master-location]'),teams=document.getElementById('leadMasterTeams'),subject=document.getElementById('leadMasterSubject'),result=document.getElementById('leadMasterResult');
    var attendeesWrap=form.querySelector('[data-lead-master-attendees]'),attendeeInputs=attendeesWrap?Array.prototype.slice.call(attendeesWrap.querySelectorAll('select,textarea,input')):[];
    if(!customerInput||!customerId||!customerResults||!customerSelected||!contactInput||!contactId||!contactResults||!contactSelected||!offer||!customerAddress||!addressPicker||!location||!type||!status||!subject)return;
    var chainLocked=!!(customerInput&&customerInput.readOnly),customerTimer=null,contactTimer=null,customerController=null,contactController=null,contextController=null;
    // 16.11.2026: Mehrere Ansprechpartner; #leadMasterContactId bleibt Hauptansprechpartner.
    var mcInputs=document.getElementById('leadMasterAdditionalContactInputs'),mcCards=document.getElementById('leadMasterContactCards'),masterMulti=!!(mcInputs&&mcCards),mcData={};
    function mcEsc(v){return String(v==null?'':v).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c];});}
    function mcInitials(v){var p=String(v||'').trim().split(/\s+/).filter(Boolean);return ((p[0]||'A').charAt(0)+(p.length>1?p[p.length-1].charAt(0):'')).toUpperCase();}
    function mcIds(){return masterMulti?Array.prototype.slice.call(mcInputs.querySelectorAll('input[name="additional_contact_ids[]"]')).map(function(i){return String(i.value);}).filter(Boolean):[];}
    function mcSet(ids){if(!masterMulti)return;Array.prototype.slice.call(mcInputs.querySelectorAll('input[name="additional_contact_ids[]"]')).forEach(function(i){i.remove();});ids.forEach(function(id){var i=document.createElement('input');i.type='hidden';i.name='additional_contact_ids[]';i.value=id;mcInputs.appendChild(i);});}
    function mcCard(id,primary){var d=mcData[id]||{name:'Ansprechpartner #'+id,meta:''},meta=[primary?'Hauptansprechpartner':'',d.meta].filter(Boolean).join(' · ');return '<div class="w-lead-selected-value is-active"><span class="w-lead-selected-value__mark">'+mcEsc(mcInitials(d.name))+'</span><span class="w-lead-selected-value__copy" title="'+mcEsc([d.name,meta].filter(Boolean).join(' · '))+'"><strong>'+mcEsc(d.name)+'</strong><span>'+mcEsc(meta||'Ansprechpartner ausgewählt')+'</span></span>'+(primary?'':'<button type="button" class="wc-button wc-button--ghost wc-button--icon" data-contact-primary="'+mcEsc(id)+'" aria-label="'+mcEsc(d.name)+' als Hauptansprechpartner festlegen" title="Als Hauptansprechpartner festlegen"><span aria-hidden="true" uk-icon="star"></span></button>')+'<button type="button" class="wc-button wc-button--ghost wc-button--icon" data-contact-remove="'+mcEsc(id)+'" aria-label="'+mcEsc(d.name)+' entfernen" title="Ansprechpartner entfernen"><span aria-hidden="true" uk-icon="close"></span></button></div>';}
    function mcRender(){if(!masterMulti)return;contactSelected.hidden=true;var html='';if(contactId.value)html+=mcCard(String(contactId.value),true);mcIds().forEach(function(id){html+=mcCard(id,false);});mcCards.innerHTML=html;}
    if(masterMulti){if(contactId.value)mcData[String(contactId.value)]={name:contactId.dataset.name||'',meta:contactId.dataset.meta||''};Array.prototype.slice.call(mcInputs.querySelectorAll('input[name="additional_contact_ids[]"]')).forEach(function(i){mcData[String(i.value)]={name:i.dataset.name||'',meta:i.dataset.meta||''};});}
    var initialAdditional=mcIds();
    var initial={customerId:customerId.value,customerName:customerInput.value,customerSelected:customerSelected.innerHTML,customerAddressId:customerAddress.value,contactId:contactId.value,contactName:contactInput.value,contactSelected:contactSelected.innerHTML,contactHidden:contactSelected.hidden,offerId:offer.value,location:location.value};
    function text(value){return String(value==null?'':value);}
    function closeResults(box){if(box){box.classList.remove('is-open');box.innerHTML='';}}
    function state(box,message){box.innerHTML='';var row=document.createElement('div');row.className='w-lead-master-result-state';row.textContent=message;box.appendChild(row);box.classList.add('is-open');}
    function showValidation(message,focus){if(!validation)return;validation.hidden=!message;validation.textContent=message||'';if(message&&focus){focus.focus();focus.setAttribute('aria-invalid','true');}}
    function clearValidation(){showValidation('');form.querySelectorAll('[aria-invalid="true"]').forEach(function(el){el.removeAttribute('aria-invalid');});}
    function announceCustomerChange(){try{document.dispatchEvent(new CustomEvent('lead:customer-changed',{detail:{customerId:customerId.value}}));}catch(error){}}
    function showDetailsTab(){var tab=document.querySelector('[data-lead-tab="details"]');if(tab)tab.click();}
    function openEditor(){showDetailsTab();view.hidden=true;form.hidden=false;card.classList.add('is-editing');setTimeout(function(){(subject||customerInput).focus();card.scrollIntoView({behavior:'smooth',block:'start'});},40);}
    function restoreInitial(){form.reset();customerId.value=initial.customerId;customerInput.value=initial.customerName;customerSelected.innerHTML=initial.customerSelected;contactId.value=initial.contactId;contactInput.value=initial.contactName;contactSelected.innerHTML=initial.contactSelected;contactSelected.hidden=initial.contactHidden;mcSet(initialAdditional);mcRender();closeResults(customerResults);closeResults(contactResults);loadContext(initial.customerId,initial.offerId,initial.customerAddressId);announceCustomerChange();clearValidation();syncPlanning();}
    function closeEditor(){restoreInitial();form.hidden=true;view.hidden=false;card.classList.remove('is-editing');}
    editButtons.forEach(function(button){button.addEventListener('click',function(event){event.preventDefault();openEditor();});});
    if(cancel)cancel.addEventListener('click',closeEditor);

    function selectedBox(box,title,meta){box.innerHTML='';var strong=document.createElement('strong');strong.textContent=title||'';var span=document.createElement('span');span.textContent=meta||'';box.appendChild(strong);box.appendChild(span);box.hidden=!title;}
    function renderItems(box,items,kind,choose){box.innerHTML='';if(!items.length){state(box,kind==='customer'?'Kein passendes Unternehmen gefunden.':'Kein passender Ansprechpartner gefunden.');return;}items.forEach(function(item){var button=document.createElement('button');button.type='button';button.className='w-lead-master-result';var icon=document.createElement('span');icon.className='w-lead-master-result-icon';icon.setAttribute('uk-icon',kind==='customer'?'database':'user');var copy=document.createElement('span');copy.className='w-lead-master-result-copy';var title=document.createElement('strong');title.textContent=text(item.name);var meta=document.createElement('span');meta.textContent=text(item.subline||(kind==='contact'?item.customer_name:''));copy.appendChild(title);copy.appendChild(meta);button.appendChild(icon);button.appendChild(copy);button.addEventListener('mousedown',function(event){event.preventDefault();});button.addEventListener('click',function(){choose(item);});box.appendChild(button);});box.classList.add('is-open');}
    function fetchJson(url,controllerSetter){var controller=new AbortController();controllerSetter(controller);return fetch((function(){var field=document.querySelector('[name="_lead_tenant"]');return field?url+(url.indexOf('?')<0?'?':'&')+'tenant='+encodeURIComponent(field.value):url;})(),{headers:{'Accept':'application/json'},signal:controller.signal,credentials:'same-origin'}).then(function(response){return response.text().then(function(raw){var payload={};try{payload=raw?JSON.parse(raw):{};}catch(parseError){throw new Error(response.status===403?'Keine Berechtigung für diese Suche.':'Die Suche liefert aktuell keine gültige Antwort.');}if(!response.ok||payload.ok===false)throw new Error(payload.error||('HTTP '+response.status));return payload;});});}
    function chooseCustomer(item,preserveContact){if(!item||!item.id)return;customerId.value=String(item.id);customerInput.value=text(item.name);selectedBox(customerSelected,text(item.name),text(item.subline||item.number||item.place));closeResults(customerResults);if(!preserveContact){contactId.value='';contactInput.value='';contactSelected.hidden=true;contactSelected.innerHTML='';mcSet([]);mcRender();}loadContext(String(item.id),'','');announceCustomerChange();clearValidation();}
    function chooseContact(item){if(!item||!item.id)return;if(masterMulti){var itemId=String(item.id);mcData[itemId]={name:text(item.name),meta:text(item.subline)};contactInput.value='';closeResults(contactResults);clearValidation();if(contactId.value&&contactId.value!==itemId){if(mcIds().indexOf(itemId)<0&&(!item.customer_id||String(item.customer_id)===customerId.value))mcSet(mcIds().concat([itemId]));mcRender();return;}if(contactId.value===itemId){mcRender();return;}}var itemCustomerId=String(item.customer_id||'');if(itemCustomerId&&itemCustomerId!==customerId.value&&!chainLocked){chooseCustomer({id:item.customer_id,name:item.customer_name||('Unternehmen #'+item.customer_id),subline:[item.customer_number,item.customer_place].filter(Boolean).join(' · ')},true);}contactId.value=String(item.id);contactInput.value=masterMulti?'':text(item.name);selectedBox(contactSelected,text(item.name),text(item.subline));if(masterMulti){mcSet(mcIds().filter(function(id){return id!==String(item.id);}));mcRender();}closeResults(contactResults);clearValidation();}
    function searchCustomers(){if(chainLocked)return;var q=customerInput.value.trim();if(customerController)customerController.abort();state(customerResults,'Suche läuft …');fetchJson(card.dataset.customerSearchUrl+'?q='+encodeURIComponent(q),function(c){customerController=c;}).then(function(payload){renderItems(customerResults,payload.items||[],'customer',function(item){chooseCustomer(item,false);});}).catch(function(error){if(error.name!=='AbortError')state(customerResults,error&&error.message?error.message:'Unternehmenssuche derzeit nicht verfügbar.');});}
    function searchContacts(){var q=contactInput.value.trim(),cid=customerId.value;if(!cid&&q.length<2){state(contactResults,'Für die globale Suche mindestens zwei Zeichen eingeben.');return;}if(contactController)contactController.abort();state(contactResults,'Suche läuft …');fetchJson(card.dataset.contactSearchUrl+(card.dataset.contactSearchUrl.indexOf('?')<0?'?':'&')+'customer_id='+encodeURIComponent(cid)+'&q='+encodeURIComponent(q),function(c){contactController=c;}).then(function(payload){var contactItems=payload.items||[];if(masterMulti){var taken=[String(contactId.value)].concat(mcIds());contactItems=contactItems.filter(function(item){return taken.indexOf(String(item.id))<0;});}renderItems(contactResults,contactItems,'contact',chooseContact);}).catch(function(error){if(error.name!=='AbortError')state(contactResults,error&&error.message?error.message:'Kontaktsuche derzeit nicht verfügbar.');});}
    function fillSelect(select,items,placeholder,selectedValue){select.innerHTML='';var empty=document.createElement('option');empty.value='';empty.textContent=placeholder;select.appendChild(empty);(items||[]).forEach(function(item){var option=document.createElement('option');option.value=String(item.id);option.textContent=text(item.label);select.appendChild(option);});select.value=String(selectedValue||'');}
    function fillCustomerAddresses(items,selectedValue){customerAddress.innerHTML='';var hasMain=false;(items||[]).forEach(function(item){var id=item.customer_address_id==null?'':String(item.customer_address_id),formatted=text(item.formatted||item.value);if(id==='')hasMain=true;var option=document.createElement('option');option.value=id;option.dataset.formatted=formatted;option.textContent=text(item.label||'Adresse')+(formatted?' · '+formatted:'');customerAddress.appendChild(option);});if(!hasMain){var main=document.createElement('option');main.value='';main.textContent='Hauptadresse';customerAddress.insertBefore(main,customerAddress.firstChild);}customerAddress.value=String(selectedValue||'');if(customerAddress.selectedIndex<0)customerAddress.value='';}
    function addAddressOption(parent,item){var option=document.createElement('option');option.value=text(item.value);option.textContent=text(item.label)+(text(item.value)?' · '+text(item.value):'');parent.appendChild(option);}
    function fillAddresses(items,groups){addressPicker.innerHTML='';var empty=document.createElement('option');empty.value='';empty.textContent='Freitext verwenden';addressPicker.appendChild(empty);if(groups&&groups.length){groups.forEach(function(group){if(!group||!group.items||!group.items.length)return;var optgroup=document.createElement('optgroup');optgroup.label=text(group.label||'Adressen');group.items.forEach(function(item){addAddressOption(optgroup,item);});addressPicker.appendChild(optgroup);});}else{(items||[]).forEach(function(item){addAddressOption(addressPicker,item);});}}
    function loadContext(id,selectedOffer,selectedAddress){if(contextController)contextController.abort();if(!id){fillSelect(offer,[],'Kein Angebot','');fillCustomerAddresses([],'');fillAddresses([],[]);return;}fetchJson(card.dataset.customerContextUrl+'?customer_id='+encodeURIComponent(id),function(c){contextController=c;}).then(function(payload){fillSelect(offer,payload.offers||[],'Kein Angebot',selectedOffer);fillCustomerAddresses(payload.customer_addresses||payload.addresses||[],selectedAddress);fillAddresses(payload.addresses||[],payload.address_groups||[]);}).catch(function(error){if(error.name!=='AbortError'){fillSelect(offer,[],'Angebote konnten nicht geladen werden','');fillCustomerAddresses([],'');fillAddresses([],[]);}});}

    if(customerInput&&!chainLocked){customerInput.addEventListener('input',function(){if(customerId.value&&customerInput.value.trim()!==initial.customerName){customerId.value='';customerSelected.hidden=true;customerSelected.innerHTML='';contactId.value='';contactInput.value='';contactSelected.hidden=true;contactSelected.innerHTML='';mcSet([]);mcRender();}clearTimeout(customerTimer);customerTimer=setTimeout(searchCustomers,(Number(document.documentElement.dataset.liveSearchDelay)||300));});customerInput.addEventListener('focus',searchCustomers);}
    if(contactInput){contactInput.addEventListener('input',function(){if(contactId.value&&!masterMulti){contactId.value='';contactSelected.hidden=true;contactSelected.innerHTML='';}clearTimeout(contactTimer);contactTimer=setTimeout(searchContacts,(Number(document.documentElement.dataset.liveSearchDelay)||300));});contactInput.addEventListener('focus',searchContacts);}
    var customerClear=form.querySelector('[data-lead-master-customer-clear]');if(customerClear)customerClear.addEventListener('click',function(){customerId.value='';customerInput.value='';customerSelected.hidden=true;customerSelected.innerHTML='';contactId.value='';contactInput.value='';contactSelected.hidden=true;contactSelected.innerHTML='';mcSet([]);mcRender();loadContext('','','');announceCustomerChange();customerInput.focus();});
    var contactClear=form.querySelector('[data-lead-master-contact-clear]');if(contactClear)contactClear.addEventListener('click',function(){if(masterMulti){contactInput.value='';closeResults(contactResults);contactInput.focus();return;}contactId.value='';contactInput.value='';contactSelected.hidden=true;contactSelected.innerHTML='';contactInput.focus();});
    if(masterMulti){mcCards.addEventListener('click',function(event){var remove=event.target.closest('[data-contact-remove]'),primary=event.target.closest('[data-contact-primary]');if(remove){event.preventDefault();var rid=String(remove.dataset.contactRemove),rest=mcIds();if(contactId.value===rid){contactId.value=rest.shift()||'';mcSet(rest);}else{mcSet(rest.filter(function(id){return id!==rid;}));}mcRender();contactInput.focus();}else if(primary){event.preventDefault();var pid=String(primary.dataset.contactPrimary),others=mcIds().filter(function(id){return id!==pid;});if(contactId.value)others.unshift(String(contactId.value));contactId.value=pid;mcSet(others);mcRender();}});mcRender();}
    document.addEventListener('click',function(event){if(customerResults&&!customerResults.contains(event.target)&&event.target!==customerInput)closeResults(customerResults);if(contactResults&&!contactResults.contains(event.target)&&event.target!==contactInput)closeResults(contactResults);});
    if(addressPicker)addressPicker.addEventListener('change',function(){if(this.value){location.value=this.value;location.focus();}});
    if(customerAddress)customerAddress.addEventListener('change',function(){var option=this.selectedOptions&&this.selectedOptions[0],formatted=option&&text(option.dataset.formatted).trim();if(formatted&&type.value==='appointment'&&!(teams&&teams.checked)){location.value=formatted;}});

    function syncPlanning(){var appointment=type.value==='appointment',closed=status.value==='completed'||status.value==='cancelled';if(locationWrap)locationWrap.hidden=!appointment;if(attendeesWrap)attendeesWrap.hidden=!appointment;attendeeInputs.forEach(function(input){input.disabled=!appointment;});if(followupWrap)followupWrap.hidden=closed;if(followup)followup.disabled=closed;if(teams){if(teams.checked){if(location.value&&location.value!=='Microsoft Teams')location.dataset.previousValue=location.value;location.value='Microsoft Teams';location.readOnly=true;}else{location.readOnly=false;if(location.value==='Microsoft Teams')location.value=location.dataset.previousValue||'';}}}
    if(type)type.addEventListener('change',syncPlanning);if(status)status.addEventListener('change',syncPlanning);if(teams)teams.addEventListener('change',syncPlanning);syncPlanning();
    form.addEventListener('submit',function(event){clearValidation();if(!customerId.value){event.preventDefault();showValidation('Bitte ein Unternehmen über die Livesuche auswählen.',customerInput);return;}if(masterMulti&&contactInput.value.trim()){event.preventDefault();showValidation('Bitte den Ansprechpartner aus der Trefferliste auswählen oder das Suchfeld leeren.',contactInput);return;}if(!subject.value.trim()){event.preventDefault();showValidation('Bitte einen aussagekräftigen Betreff eintragen.',subject);return;}if(type.value==='appointment'&&!teams.checked&&!location.value.trim()){event.preventDefault();showValidation('Bitte einen Terminort eintragen oder Microsoft Teams aktivieren.',location);return;}var start=document.getElementById('leadMasterStart'),end=document.getElementById('leadMasterEnd');if(start.value&&end.value&&new Date(end.value)<new Date(start.value)){event.preventDefault();showValidation('Das Terminende darf nicht vor dem Beginn liegen.',end);return;}if(result&&result.value==='Neuen Termin vereinbaren'&&!followup.value){event.preventDefault();showValidation('Bitte eine Wiedervorlage festlegen.',followup);return;}var submit=form.querySelector('button[type="submit"]');if(submit){submit.disabled=true;submit.innerHTML='<span uk-spinner="ratio: .7"></span> Speichert …';}});
    if(new URLSearchParams(window.location.search).has('master_error'))openEditor();
})();

(function(){
    'use strict';
    var selects=Array.prototype.slice.call(document.querySelectorAll('[data-attendee-user-select],[data-attendee-contact-select]'));
    if(!selects.length)return;
    function norm(value){return String(value||'').toLocaleLowerCase('de-DE').normalize('NFD').replace(/[\u0300-\u036f]/g,'').trim();}
    function getCustomerId(select){var inputId=select.getAttribute('data-customer-input')||'',input=inputId?document.getElementById(inputId):null;return String(input?input.value:(select.getAttribute('data-customer-value')||''));}
    function setup(select){
        if(select.dataset.attendeeEnhanced==='1')return;
        select.dataset.attendeeEnhanced='1';
        select.classList.add('w-lead-attendee-native');
        var isContact=select.hasAttribute('data-attendee-contact-select');
        var options=Array.prototype.slice.call(select.options).filter(function(option){return option.value!=='';});
        options.sort(function(a,b){return a.textContent.localeCompare(b.textContent,'de',{numeric:true,sensitivity:'base'});});
        options.forEach(function(option){select.appendChild(option);});
        var picker=document.createElement('div');picker.className='w-lead-attendee-picker';
        var search=document.createElement('input');search.type='search';search.className='uk-input w-lead-attendee-search';search.autocomplete='off';search.placeholder=isContact?'Kundenkontakt suchen ...':'Internen Teilnehmer suchen ...';
        var chips=document.createElement('div');chips.className='w-lead-attendee-chips';
        var results=document.createElement('div');results.className='w-lead-attendee-results';results.setAttribute('role','listbox');
        picker.appendChild(search);picker.appendChild(chips);picker.appendChild(results);select.parentNode.insertBefore(picker,select);
        function allowed(option){return !isContact||!getCustomerId(select)||String(option.dataset.customer||'')===getCustomerId(select);}
        function deselectDisallowed(){if(!isContact)return;options.forEach(function(option){if(option.selected&&!allowed(option))option.selected=false;});}
        function close(){results.classList.remove('is-open');results.innerHTML='';}
        function renderChips(){
            chips.innerHTML='';
            options.filter(function(option){return option.selected&&allowed(option);}).forEach(function(option){
                var chip=document.createElement('button');chip.type='button';chip.className='w-lead-attendee-chip';chip.textContent=option.textContent;
                var x=document.createElement('span');x.textContent='×';x.setAttribute('aria-hidden','true');chip.appendChild(x);
                chip.addEventListener('click',function(){option.selected=false;select.dispatchEvent(new Event('change',{bubbles:true}));render();search.focus();});
                chips.appendChild(chip);
            });
            if(!chips.children.length){var empty=document.createElement('span');empty.className='w-lead-attendee-empty';empty.textContent=isContact?'Kein Kundenkontakt ausgewählt.':'Kein interner Teilnehmer ausgewählt.';chips.appendChild(empty);}
        }
        function renderResults(){
            var q=norm(search.value),rows=options.filter(function(option){return allowed(option)&&!option.selected&&(!q||norm(option.textContent).indexOf(q)!==-1);}).slice(0,12);
            results.innerHTML='';
            if(!rows.length){var empty=document.createElement('div');empty.className='w-lead-attendee-result-empty';empty.textContent=isContact?(getCustomerId(select)?'Keine passenden Kontakte dieses Kunden.':'Bitte zuerst ein Unternehmen auswählen.'):'Keine passenden internen Teilnehmer.';results.appendChild(empty);results.classList.add('is-open');return;}
            rows.forEach(function(option){
                var btn=document.createElement('button');btn.type='button';btn.className='w-lead-attendee-result';btn.textContent=option.textContent;
                btn.addEventListener('mousedown',function(event){event.preventDefault();});
                btn.addEventListener('click',function(){option.selected=true;select.dispatchEvent(new Event('change',{bubbles:true}));search.value='';render();search.focus();});
                results.appendChild(btn);
            });
            results.classList.add('is-open');
        }
        function render(){deselectDisallowed();renderChips();renderResults();}
        search.addEventListener('input',renderResults);
        search.addEventListener('focus',renderResults);
        select.addEventListener('change',renderChips);
        document.addEventListener('click',function(event){if(!picker.contains(event.target))close();});
        document.addEventListener('lead:customer-changed',function(){if(isContact){render();}});
        renderChips();
    }
    selects.forEach(setup);
})();
