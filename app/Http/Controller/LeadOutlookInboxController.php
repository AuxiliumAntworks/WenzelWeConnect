<?php

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use RuntimeException;
use Throwable;

final class LeadOutlookInboxController extends AbstractController
{
    public function index(): string
    {
        $context = $this->context();
        $pdo = $context['pdo'];
        $currentUserId = $context['user_id'];
        $inbox=$context['inbox'];

        if (!isset($_GET['refreshed'])) {
            try {
                $bindingId=$inbox->currentBinding();
                if($inbox->access) {
                    $connectionSt=$pdo->prepare('SELECT last_delta_at FROM lead_calendar_sync_states WHERE user_id=? AND binding_id=?');
                    $connectionSt->execute([$currentUserId,$bindingId]);$connection=$connectionSt->fetch()?:['last_delta_at'=>null];
                } else {
                $connectionSt = $pdo->prepare('SELECT c.user_id,s.last_delta_at FROM user_m365_calendar_connections c LEFT JOIN lead_calendar_sync_states s ON s.user_id=c.user_id WHERE c.connection_status="connected" AND c.user_id=:uid LIMIT 1');
                $connectionSt->execute([':uid' => $currentUserId]);
                $connection = $connectionSt->fetch();                }

                if ($connection && (empty($connection['last_delta_at']) || strtotime((string)$connection['last_delta_at']) < time() - 60)) {
                    \App\Services\LeadCalendarDeltaService::apply(\current_user_id(), $_SERVER, $pdo, $currentUserId, false, true, $bindingId);
                }
            } catch (Throwable) {
            }
        }

        $filter=$inbox->filter();
        $st = $pdo->prepare('SELECT i.*,u.name user_name FROM lead_outlook_inbox i LEFT JOIN users u ON u.id=i.user_id WHERE i.status="pending" AND '.$filter['sql'].' ORDER BY i.start_at ASC,i.id ASC');
        $st->execute($filter['params']);
        $rows = $st->fetchAll();

        ob_start();
        \page_start('Outlook-Termine', $inbox->access?'Neue Termine aus Ihrem zugeordneten WeConnect-Kalender, die noch als Lead fertig bearbeitet werden müssen.':'Neue Termine aus Ihrem Kalender Wenzel WeConnect, die noch als Lead fertig bearbeitet werden müssen.');
        if (isset($_GET['ignored'])) {
            echo '<div class="uk-alert-success" uk-alert>Outlook-Eintrag wurde ignoriert.</div>';
        }
        if (isset($_GET['refreshed'])) {
            echo '<div class="uk-alert-primary" uk-alert><strong>Outlook-Abgleich abgeschlossen.</strong> '.(int)($_GET['imported'] ?? 0).' neue Einträge übernommen, '.(int)($_GET['processed'] ?? 0).' Ereignisse geprüft, '.(int)($_GET['deleted'] ?? 0).' Löschungen erkannt'.((int)($_GET['failed'] ?? 0) > 0 ? ', '.(int)$_GET['failed'].' Fehler' : '').'.</div>';
        }
        echo '<div class="w-actionbar"><div><h2 class="w-card-title">Meine zu bearbeitenden Outlook-Termine</h2><p class="w-card-subtitle">Es werden ausschließlich Outlook-Einträge Ihres angemeldeten Benutzerkontos angezeigt.</p></div><div class="w-actions"><form method="post" action="/system/leads/outlook-inbox/refresh" style="display:inline">'.\csrf_field().\App\Tenancy\LeadRequestContext::formFields($pdo).'<button class="uk-button uk-button-default" type="submit"><span uk-icon="refresh"></span> Jetzt aus meinem Outlook abrufen</button></form><a class="uk-button uk-button-default" href="'.\e(\App\Tenancy\LeadRequestContext::url('/system/leads/calendar')).'">Kalender</a></div></div>';
        if (!$rows) {
            echo '<div class="uk-alert-success" uk-alert>Keine neuen Outlook-Termine für Ihren Benutzer zu bearbeiten.</div>';
        } else {
            echo '<div class="uk-card uk-card-default uk-card-body w-card"><table class="uk-table uk-table-divider uk-table-middle uk-table-small"><thead><tr><th>Termin</th><th>Datum</th><th class="uk-text-right">Aktion</th></tr></thead><tbody>';
            foreach ($rows as $row) {
                echo '<tr><td><strong>'.\e($row['subject']).'</strong><div class="w-small w-muted">Aus Ihrem Outlook übernommen · noch nicht typisiert</div></td><td>'.\e(date('d.m.Y H:i', strtotime($row['start_at']))).'<div class="w-small w-muted">bis '.\e(date('d.m.Y H:i', strtotime($row['end_at']))).'</div></td><td class="uk-text-right"><a class="uk-button w-primary uk-button-small" href="'.\e(\App\Tenancy\LeadRequestContext::url('/system/leads/outlook-inbox/edit?id='.(int)$row['id'])).'">Fertig bearbeiten</a> <form method="post" action="/system/leads/outlook-inbox/ignore" style="display:inline" onsubmit="return confirm(\'Diesen Outlook-Eintrag ignorieren?\');">'.\csrf_field().\App\Tenancy\LeadRequestContext::formFields($pdo).'<input type="hidden" name="id" value="'.(int)$row['id'].'"><button class="uk-button uk-button-default uk-button-small">Ignorieren</button></form></td></tr>';
            }
            echo '</tbody></table></div>';
        }
        \page_end();
        return (string)ob_get_clean();
    }

    public function refresh(): never
    {
        $context = $this->context();
        $pdo = $context['pdo'];
        $currentUserId = $context['user_id'];
        $inbox=$context['inbox'];
        \csrf_check();

        $imported = 0;
        $processed = 0;
        $deleted = 0;
        $failed = 0;
        $connectionSt = $pdo->prepare('SELECT user_id FROM user_m365_calendar_connections WHERE connection_status="connected" AND user_id=:uid LIMIT 1');
        $connectionSt->execute([':uid' => $currentUserId]);
        $connection = $connectionSt->fetch();
        if ($inbox->access || $connection) {
            try {
                $delta = \App\Services\LeadCalendarDeltaService::apply(\current_user_id(), $_SERVER, $pdo, $currentUserId, true, true, $inbox->currentBinding());
                $imported += (int)$delta['imported'];
                $processed += (int)$delta['processed'];
                $deleted += (int)$delta['deleted'];
                $failed += (int)$delta['failed'];
            } catch (Throwable) {
                $failed++;
            }
        }

        $this->redirect(\App\Tenancy\LeadRequestContext::url('/system/leads/outlook-inbox?refreshed=1&imported='.$imported.'&processed='.$processed.'&deleted='.$deleted.'&failed='.$failed));
    }

    public function ignore(): never
    {
        $context = $this->context();
        \csrf_check();
        $id = (int)($_POST['id'] ?? 0);
        $context['inbox']->ignore($id);
        $this->redirect(\App\Tenancy\LeadRequestContext::url('/system/leads/outlook-inbox?ignored=1'));
    }

    public function edit(): string
    {
        $context = $this->context();
        $pdo = $context['pdo'];
        $currentUserId = $context['user_id'];
        $inbox=$context['inbox'];
        $id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
        try {$item=$inbox->item($id);}catch(RuntimeException $error){http_response_code($error->getCode()===403?403:404);return \e($error->getMessage());}

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $this->convertToLead($item, $id);
        }

        $users = $pdo->query('SELECT id,name,'.\App\Services\PersonNameQueryService::columns($pdo,'users').' FROM users WHERE status="active" ORDER BY name')->fetchAll();
        if($inbox->access)$users=array_values(array_filter($users,fn(array $user):bool=>(new \App\Tenancy\LeadRecordAccess($pdo,(int)$user['id'],$inbox->access->tenant))->allowed()));
        $types = $pdo->query('SELECT code,name FROM lead_types WHERE is_active=1 ORDER BY sort_order,name')->fetchAll();
        $statuses = $pdo->query('SELECT code,name FROM lead_statuses WHERE is_active=1 ORDER BY sort_order,name')->fetchAll();

        ob_start();
        \page_start('Outlook-Termin fertig bearbeiten', 'Den automatisch übernommenen Outlook-Termin einem Kunden zuordnen und als Lead typisieren.');
        if (isset($_GET['error'])) {
            echo '<div class="uk-alert-danger" uk-alert>Bitte Kunde und Betreff vollständig angeben.</div>';
        }
        echo '<form method="post" class="uk-card uk-card-default uk-card-body w-card" id="outlookLeadForm">'.\csrf_field().\App\Tenancy\LeadRequestContext::formFields($pdo).'<input type="hidden" name="id" value="'.(int)$id.'"><div class="uk-grid-small" uk-grid>';
        echo '<div class="uk-width-1-2@m"><label for="outlookCustomerSearch">Kunde *</label><div class="w-outlook-live-field" id="outlookCustomerPicker"><div class="uk-inline uk-width-1-1"><span class="uk-form-icon" uk-icon="search"></span><input class="uk-input" type="search" id="outlookCustomerSearch" autocomplete="off" placeholder="Firmenname, Kundennummer oder Ort ..." aria-autocomplete="list" aria-controls="outlookCustomerResults"></div><input type="hidden" name="customer_id" id="outlookCustomerId" value=""><div class="w-lead-live-results" id="outlookCustomerResults" role="listbox"></div><div class="w-lead-selected-value" id="outlookCustomerSelected" aria-live="polite"></div></div></div>';
        echo '<div class="uk-width-1-4@m"><label>Leadart *</label><select class="uk-select" name="lead_type_code" id="leadTypeSelect">';
        foreach ($types as $type) {
            echo '<option value="'.\e($type['code']).'">'.\e($type['name']).'</option>';
        }
        echo '</select></div><div class="uk-width-1-4@m"><label>Status</label><select class="uk-select" name="status_code">';
        foreach ($statuses as $status) {
            echo '<option value="'.\e($status['code']).'">'.\e($status['name']).'</option>';
        }
        echo '</select></div><div class="uk-width-1-1"><label>Betreff *</label><input class="uk-input" name="subject" value="'.\e($item['subject']).'" required></div><div class="uk-width-1-1"><label for="outlookLocation">Ort *</label><div class="uk-grid-small" uk-grid><div class="uk-width-1-2@m"><select class="uk-select" id="outlookAddressPicker" disabled><option value="">Freitext verwenden</option></select></div><div class="uk-width-1-2@m"><input class="uk-input" name="location" id="outlookLocation" value="'.\e((string)($_POST['location'] ?? '')).'" placeholder="Adresse auswählen oder freien Ort eingeben"></div></div><div class="w-small w-muted uk-margin-small-top">Kundenadresse auswählen oder den Ort frei eintragen.</div></div><div class="uk-width-1-2@m"><label>Verantwortlich</label><select class="uk-select" name="responsible_user_id">';
        foreach (\App\Services\PersonNameService::forList($users) as $user) {
            echo '<option value="'.(int)$user['id'].'"'.\selected((string)$item['user_id'], (string)$user['id']).'>'.\e($user['name']).'</option>';
        }
        echo '</select></div><div class="uk-width-1-4@m"><label>Beginn</label><input class="uk-input" value="'.\e(date('d.m.Y H:i', strtotime($item['start_at']))).'" disabled></div><div class="uk-width-1-4@m"><label>Ende</label><input class="uk-input" value="'.\e(date('d.m.Y H:i', strtotime($item['end_at']))).'" disabled></div><div class="uk-width-1-1"><label>Beschreibung</label><textarea class="uk-textarea" name="description" rows="5" data-editorjs="off">'.\e($item['body_preview']).'</textarea></div><div class="uk-width-1-1"><label>Wiedervorlage</label><input class="uk-input" type="datetime-local" name="follow_up_at"></div></div><div class="uk-margin-top uk-flex uk-flex-between"><a class="uk-button uk-button-default" href="'.\e(\App\Tenancy\LeadRequestContext::url('/system/leads/outlook-inbox')).'">Zurück</a><button class="uk-button w-primary">Als Lead übernehmen</button></div></form>';
        echo <<<'HTML'
<style>
.w-outlook-live-field{position:relative}
#outlookCustomerResults{position:absolute;z-index:40;left:0;right:0;margin-top:4px}
#outlookCustomerSelected{margin-top:6px}
</style>
<script>
(function(){
  const form=document.getElementById("outlookLeadForm");
  if(!form){return;}
  const tenant=form.querySelector('[name="_lead_tenant"]')?.value;
  const tenantQuery=tenant?'&tenant='+encodeURIComponent(tenant):'';
  const customerInput=document.getElementById("outlookCustomerSearch");
  const customerId=document.getElementById("outlookCustomerId");
  const customerResults=document.getElementById("outlookCustomerResults");
  const customerSelected=document.getElementById("outlookCustomerSelected");
  const addressPicker=document.getElementById("outlookAddressPicker");
  const locationInput=document.getElementById("outlookLocation");
  const typeSelect=document.getElementById("leadTypeSelect");
  let timer=null;
  let controller=null;
  function esc(v){return String(v||"").replace(/[&<>"]/g,function(c){return {"&":"&amp;","<":"&lt;",">":"&gt;","\"":"&quot;"}[c]||c;});}
  function closeResults(){customerResults.innerHTML="";customerResults.classList.remove("is-open");}
  function state(text){customerResults.innerHTML='<div class="w-live-result-empty">'+esc(text)+'</div>';customerResults.classList.add("is-open");}
  function addAddressOption(parent,address){
    const opt=document.createElement("option");
    opt.value=address.value||"";
    opt.textContent=(address.label||"Adresse")+(address.value?" · "+address.value:"");
    parent.appendChild(opt);
  }
  function fillAddresses(addresses,groups){
    addressPicker.innerHTML="";
    const free=document.createElement("option");
    free.value="";
    free.textContent="Freitext verwenden";
    addressPicker.appendChild(free);
    if(groups&&groups.length){
      groups.forEach(function(group){
        if(!group||!group.items||!group.items.length){return;}
        const optgroup=document.createElement("optgroup");
        optgroup.label=group.label||"Adressen";
        group.items.forEach(function(address){addAddressOption(optgroup,address);});
        addressPicker.appendChild(optgroup);
      });
    } else {
      (addresses||[]).forEach(function(address){addAddressOption(addressPicker,address);});
    }
    addressPicker.disabled=false;
  }
  function loadContext(id){
    addressPicker.disabled=true;
    addressPicker.innerHTML='<option value="">Adressen werden geladen ...</option>';
    fetch("/system/leads/customer-context?customer_id="+encodeURIComponent(id)+tenantQuery,{credentials:"same-origin",headers:{"Accept":"application/json"}})
      .then(function(response){return response.json();})
      .then(function(data){if(String(id)===customerId.value)fillAddresses(data&&data.addresses?data.addresses:[],data&&data.address_groups?data.address_groups:[]);})
      .catch(function(){if(String(id)!==customerId.value)return;addressPicker.innerHTML='<option value="">Freitext verwenden</option>';addressPicker.disabled=false;});
  }
  function chooseCustomer(item){
    customerId.value=String(item.id||"");
    customerInput.value=String(item.name||item.display||"");
    customerSelected.innerHTML='<strong>'+esc(item.name||item.display||"Kunde")+'</strong>'+(item.subline?'<div class="w-small w-muted">'+esc(item.subline)+'</div>':'');
    closeResults();
    loadContext(item.id);
  }
  customerResults.hidden=true;customerSelected.hidden=true;customerInput.required=true;
  customerInput.parentElement.querySelector(".uk-form-icon")?.remove();
  WenzelCompanyPicker.mount({input:customerInput,value:customerId,label:"Unternehmen *",
    search:async(q,signal)=>{const response=await fetch("/system/leads/customer-search?q="+encodeURIComponent(q)+tenantQuery,{signal:signal,headers:{Accept:"application/json"}});if(!response.ok)throw Error();return (await response.json()).items||[];},
    onSelect:chooseCustomer,
    onClear:()=>{addressPicker.replaceChildren(new Option("Freitext verwenden",""));addressPicker.disabled=true;}
  });
  addressPicker.addEventListener("change",function(){if(addressPicker.value){locationInput.value=addressPicker.value;}});
  document.addEventListener("click",function(event){const box=document.getElementById("outlookCustomerPicker");if(box&&!box.contains(event.target)){closeResults();}});
  form.addEventListener("submit",function(event){
    if(!customerId.value){
      event.preventDefault();
      customerInput.focus();
      state("Bitte ein Unternehmen aus der Livesuche auswählen.");
      return;
    }
    if(typeSelect&&typeSelect.value==="appointment"&&!locationInput.value.trim()){
      event.preventDefault();
      locationInput.focus();
    }
  });
})();
</script>
HTML;
        \page_end();
        return (string)ob_get_clean();
    }

    private function convertToLead(array $item, int $id): never
    {
        $pdo = Database::pdo();
        \csrf_check();
        $customer = (int)($_POST['customer_id'] ?? 0);
        $type = trim((string)($_POST['lead_type_code'] ?? 'appointment'));
        $subject = trim((string)($_POST['subject'] ?? ''));
        $responsible = (int)($_POST['responsible_user_id'] ?? $item['user_id']);
        if ($customer < 1 || $subject === '' || ($type === 'appointment' && trim((string)($_POST['location'] ?? '')) === '')) {
            $this->redirect(\App\Tenancy\LeadRequestContext::url('/system/leads/outlook-inbox/edit?id='.$id.'&error=validation'));
        }

        $creator=\current_user_id();
        $access=\App\Tenancy\LeadRequestContext::access($pdo);
        $inbox=new \App\Services\LeadOutlookInboxAccess($pdo,(int)$creator,$access);
        $result=\App\Services\LeadOutlookInboxConversionService::convert($pdo,$inbox,$id,$_POST);
        $leadId=$result['leadId'];$newCustomerLead=$result['newCustomerLead'];
        \App\Services\LeadCalendarSyncService::sync(\current_user_id(), $_SERVER, $pdo, $leadId, false);
        Audit::log('lead.outlook_import.converted', $creator, 'lead', (string)$leadId, ['inbox_id' => $id]);
        if (!empty($newCustomerLead)) { \App\Services\CustomerActivityNotificationService::notify($pdo,'customer_lead_created',$leadId,$creator); }
        $this->redirect(\App\Tenancy\LeadRequestContext::url('/system/leads/show?id='.$leadId.'&saved=1'));
    }

    private function context(): array
    {
        \require_login();
        Auth::requirePermission('customers.edit');
        $pdo = Database::pdo();
        \App\Services\LeadSchemaService::ensure($pdo);
        \App\Services\LeadCalendarSchemaService::ensure($pdo);
        $user=(int)\current_user_id();
        $access=\App\Tenancy\LeadRequestContext::access($pdo);
        return ['pdo' => $pdo, 'user_id' => $user,'inbox'=>new \App\Services\LeadOutlookInboxAccess($pdo,$user,$access)];
    }
}
