<?php declare(strict_types=1);

use App\Auth\Auth;
use App\Admin\Layout;
use App\Views\OfferContactCardRenderer;
use App\Services\MailOfferNoteService as MailNoteNormalizer;

    $tenantOfferRights = is_array($offerActionRights ?? null) ? $offerActionRights : null;
    $canOfferAction = static fn(string $action): bool => $tenantOfferRights === null || !empty($tenantOfferRights[$action]);
    // Further tenants: targets not yet released stay visible but disabled (decisions C4/C7); always open for the legacy owner.
    $tenantOpen = static fn(string $path): bool => \App\Http\TenantAreaBoundary::opens($path);
    $tenantClosed = 'Im aktuellen Mandanten noch nicht freigegeben';
    $offerCustomerHeaderName = trim((string)($o['customer_name'] ?? '')) ?: 'Kunde nicht zugeordnet';
    page_back_action('/system/offers/', 'Zurück zur Übersicht');
    Layout::pageStart('Angebot '.$o['offer_number'], (string)$o['title'], Auth::user(), $offerCustomerHeaderName); alert_saved();
    if (isset($_GET['logistics_imported'])) { echo '<div class="uk-alert-success" uk-alert><strong>Logistikdaten übernommen.</strong><br>Die Logistikbausteine und Frachtkostentabellen wurden als unabhängige Kopien in dieses Angebot importiert. Bitte Inhalte und Reihenfolge prüfen.</div>'; }
    if ($automaticIntroTemplateApplied > 0) { echo '<div class="uk-alert-success" uk-alert>Die Textvorlage <strong>'.e($automaticIntroTemplateTitle).'</strong> wurde passend zur Angebotsart automatisch für den Einleitungstext übernommen.</div>'; }
    if (!empty($customerPriceListUsage)) { $activeUsage=array_values(array_filter($customerPriceListUsage,static fn(array $row): bool=>(string)($row['status']??'')==='active')); echo '<div class="uk-alert-primary" uk-alert><strong>Mit Formular-Preisliste verknüpft.</strong> Aus diesem Angebot wurden '.count($customerPriceListUsage).' Preislistenversion(en) erzeugt.'.($activeUsage?' Eine Version ist derzeit aktiv.':'').'<br><span class="w-small">Angebotsänderungen verändern die erzeugten Preislisten nicht.</span></div>'; }
    if (isset($_GET['status_saved'])) { echo '<div class="uk-alert-success" uk-alert>Angebotsstatus wurde geändert.'.($offerBlocksLocked?' Die Bearbeitung ist jetzt gesperrt.':' Die Bearbeitung ist wieder freigegeben.').'</div>'; }
    if (isset($_GET['status_error'])) { echo '<div class="uk-alert-danger" uk-alert>Der Angebotsstatus konnte nicht geändert werden.</div>'; }
    if (isset($_GET['operational_saved'])) { echo '<div class="uk-alert-success" uk-alert>Die operativen Auftragsdaten wurden gespeichert.</div>'; }
    if (isset($_GET['operational_error'])) { echo '<div class="uk-alert-danger" uk-alert>Die operativen Auftragsdaten konnten nicht gespeichert werden. Bitte Datenbankstand und Eingabe prüfen.</div>'; }
    if (isset($_GET['approval_approved'])) { echo '<div class="uk-alert-success" uk-alert>Angebot wurde freigegeben.</div>'; }
    if (isset($_GET['approval_rejected'])) { echo '<div class="uk-alert-success" uk-alert>Änderungen wurden angefordert.</div>'; }
    if (isset($_GET['approval_notice_error'])) { echo '<div class="uk-alert-warning" uk-alert>Die Freigabe wurde gespeichert, die Benachrichtigung konnte jedoch nicht versendet werden.</div>'; }
    if (isset($_GET['cooperation_saved'])) { echo '<div class="uk-alert-success" role="status">Der Einleitungstext der Kooperationsvereinbarung wurde gespeichert.</div>'; }
    if (isset($_GET['cooperation_deleted'])) { echo '<div class="uk-alert-success" uk-alert>Kooperationsvereinbarung '.e((string)($_GET['cooperation_number'] ?? '')).' wurde gelöscht.</div>'; }
    if (isset($_GET['edit_locked'])) { echo '<div class="uk-alert-warning" uk-alert>Dieses Angebot ist gesperrt und wurde nicht verändert. Status: '.e($offerEditLockReason ?: 'gesperrt').'.</div>'; }
    $companyRule=(string)($_GET['company_rule']??'');
    if ($companyRule==='standard_on_intermodal') {
        echo '<div class="uk-alert-danger" uk-alert><strong>Leistung nicht zulässig.</strong><br>Die Firma <strong>'.e((string)($o['offer_company_name']??'')).'</strong> ist als „Nur Intermodal“ konfiguriert. Für Stückgut, Teilladung, Komplettladung und Tagespreise muss bei dieser Firma der Leistungsumfang „Alle außer Intermodal“ eingestellt sein. '.($tenantOpen('/system/settings/offer-numbering') ? '<a href="/system/settings/offer-numbering">Firmeneinstellung prüfen</a>' : '<span title="'.$tenantClosed.'"><span uk-icon="icon: lock; ratio: 0.8"></span> Firmeneinstellung prüfen</span>').'.</div>';
    } elseif ($companyRule==='intermodal_on_standard') {
        $intermodalInstances=[];
        foreach ((array)($blockInstances??[]) as $candidate) {
            $identity=strtolower(implode(' ',[(string)($candidate['block_code']??''),(string)($candidate['library_code']??''),(string)($candidate['group_code']??''),(string)($candidate['structure_area_key']??''),(string)($candidate['library_structure_area_key']??'')]));
            if (!str_contains($identity,'intermodal')) continue;
            $intermodalInstances[]=[
                'id'=>(int)($candidate['id']??0),
                'name'=>trim((string)(($candidate['library_name']??'')?:($candidate['title']??'Intermodale Zustellung'))),
                'code'=>trim((string)(($candidate['block_code']??'')?:($candidate['library_code']??'intermodal.delivery'))),
            ];
        }
        echo '<div class="uk-alert-danger" uk-alert><strong>Intermodal-Baustein nicht zulässig.</strong><br>Dieses Angebot gehört zu <strong>'.e((string)($o['offer_company_name']??'')).'</strong>. Intermodal ist ausschließlich bei einer als „Nur Intermodal“ konfigurierten Firma möglich.';
        if ($intermodalInstances) {
            echo '<div class="uk-margin-small-top"><strong>Gefundener Baustein:</strong><ul class="uk-margin-small-top">';
            foreach ($intermodalInstances as $intermodalInstance) {
                echo '<li>'.e($intermodalInstance['name']).' <code>'.e($intermodalInstance['code']).'</code>'.($intermodalInstance['id']>0 && $canOfferAction('edit')?' – <a href="'.\App\Views\OfferBlockRemovalLinks::href($blockRemovalLinks ?? null,(int)$o['id'],(int)$intermodalInstance['id']).'">Baustein entfernen</a>':'').'</li>';
            }
            echo '</ul></div>';
        } else {
            echo '<div class="uk-margin-small-top"><strong>Im Angebot selbst wurde kein Intermodal-Baustein gefunden.</strong> Damit stammt <code>intermodal.delivery</code> aus der gerade gewählten Vorlage. Bitte den Baustein „Intermodale Zustellung“ aus dieser Vorlage entfernen.</div>';
        }
        echo '</div>';
    }
    if (isset($_GET['pdf_archived'])) { echo '<div class="uk-alert-success" uk-alert>Der PDF-Originalstand wurde mit Datum und Uhrzeit am Host archiviert.</div>'; }
    if (\App\Auth\Auth::can('offers.edit') && $canOfferAction('edit') && !\App\Services\SalesAssignmentPolicy::canManage()) { echo '<p>'.($tenantOpen('/system/sales-assignment-requests/create') ? '<a class="uk-button uk-button-default uk-button-small" href="/system/sales-assignment-requests/create?entity_type=offer&amp;entity_id='.(int)$id.'">Kundenbetreuer: Änderung anfordern</a>' : '<button class="uk-button uk-button-default uk-button-small" type="button" disabled title="'.$tenantClosed.'"><span uk-icon="lock"></span> Kundenbetreuer: Änderung anfordern</button>').'</p>'; }
    if (isset($_GET['mail_log_error'])) { echo '<div class="uk-alert-warning" uk-alert>Das Versandprotokoll konnte nicht gespeichert werden. Bitte den Versand prüfen, bevor die E-Mail erneut gesendet wird.</div>'; }
    elseif (isset($_GET['mail_followup_error'])) { echo '<div class="uk-alert-warning" uk-alert>Die E-Mail wurde versendet. Ein nachgelagerter Verarbeitungsschritt konnte jedoch nicht abgeschlossen werden.</div>'; }
    if (isset($_GET['pdf_archive_error'])) { echo '<div class="uk-alert-danger" uk-alert>Der Vorgang wurde ausgeführt, der PDF-Originalstand konnte jedoch nicht archiviert werden. Bitte Migration 174 und die Schreibrechte für <code>storage/offer_pdf_archive</code> prüfen.</div>'; }
    if(isset($_GET['blocks_cleared'])){ $clearedCount=(int)$_GET['blocks_cleared']; echo '<div class="uk-alert-success" uk-alert>Alle eingefügten Bausteine wurden aus diesem Angebot entfernt. Deaktivierte Bausteine: '.(int)$clearedCount.'.'.(isset($_GET['defaults_loaded'])?' Allgemeine Standardbausteine neu geladen: '.(int)$_GET['defaults_loaded'].'.':'').'</div>'; } if(($_GET['mail_sent'] ?? '')==='1'){ echo '<div class="uk-alert-success" uk-alert>Angebot wurde per E-Mail versendet'.(isset($_GET['mail_log_error']) ? '' : ' und protokolliert').'.</div>'; } if(($_GET['mail_error'] ?? '')==='1'){ echo '<div class="uk-alert-danger" uk-alert>Mailversand fehlgeschlagen. Details stehen im Versandprotokoll.</div>'; } if(($_GET['offer_comment_saved'] ?? '')==='1'){ $createdCommentLeadId=(int)($_GET['lead_id'] ?? 0); echo '<div class="uk-alert-success" uk-alert>Kommentar wurde als Lead zum Angebot und Kunden gespeichert.'.($createdCommentLeadId>0?($tenantOpen('/system/leads/show') ? ' <a href="/system/leads/show?id='.$createdCommentLeadId.'">Lead öffnen</a>' : ' <span title="'.$tenantClosed.'"><span uk-icon="icon: lock; ratio: 0.8"></span> Lead öffnen</span>'):'').'</div>'; } if(($_GET['offer_comment_error'] ?? '')==='empty'){ echo '<div class="uk-alert-danger" uk-alert>Bitte zuerst einen Kommentar eingeben.</div>'; } if(($_GET['offer_comment_error'] ?? '')==='failed'){ echo '<div class="uk-alert-danger" uk-alert>Kommentar konnte nicht als Lead gespeichert werden. Details stehen im PHP-Error-Log.</div>'; } if(($_GET['offer_note_saved'] ?? '')==='1'){ echo '<div class="uk-alert-success" uk-alert>Notiz wurde nur im Angebot gespeichert.</div>'; } if(($_GET['offer_note_error'] ?? '')==='empty'){ echo '<div class="uk-alert-danger" uk-alert>Bitte zuerst eine Notiz eingeben.</div>'; } if(($_GET['offer_note_error'] ?? '')==='failed'){ echo '<div class="uk-alert-danger" uk-alert>Notiz konnte nicht gespeichert werden. Details stehen im PHP-Error-Log.</div>'; }
    if((int)($_GET['sales_notice_sent']??0)>0){echo '<div class="uk-alert-success" uk-alert>Der zugeordnete Kundenbetreuer wurde automatisch über den Angebotsversand informiert.</div>';}
    if((int)($_GET['sales_notice_already_informed']??0)>0){echo '<div class="uk-alert-primary" uk-alert>Der zugeordnete Kundenbetreuer war bereits Empfänger der Kundenmail und wurde nicht doppelt angeschrieben.</div>';}
    if((int)($_GET['sales_notice_failed']??0)>0){echo '<div class="uk-alert-warning" uk-alert>Das Angebot wurde erfolgreich an den Kunden versendet, aber mindestens eine Kundenbetreuer-Information ist fehlgeschlagen. Details stehen im Versandprotokoll.</div>';}
    if(($_GET['sales_notice_missing']??'')==='1'){echo '<div class="uk-alert-warning" uk-alert>Das Angebot wurde versendet, aber es ist kein aktiver Kundenbetreuer mit gültiger E-Mail-Adresse zugeordnet.</div>';}

    if (!isset($fmtDateTime) || !is_callable($fmtDateTime)) {
        $fmtDateTime = function($value): string {
            $value = trim((string)$value);
            if ($value === '' || $value === '0000-00-00 00:00:00' || $value === '0000-00-00') { return '—'; }
            $ts = strtotime($value);
            return $ts ? date('d.m.Y H:i', $ts) : $value;
        };
    }



    require __DIR__.'/ai-note-display.php';

    $offerInternalNoteText = trim(editorjs_plain_text(MailNoteNormalizer::normalize((string)($o['internal_note'] ?? ''))));
    if ($offerInternalNoteText !== '' && $canOfferAction('comments.view')) {
        $offerInternalNoteUpdated = $fmtDateTime($o['updated_at'] ?? '');
        $offerInternalNoteJson = json_encode($offerInternalNoteText, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
        $offerInternalNoteStorageKey = 'wenzel_offer_internal_note_ack_'.(int)$id.'_'.substr(hash('sha256', $offerInternalNoteText), 0, 16);
        echo '<style>
.w-offer-internal-note-modal .uk-modal-dialog{max-width:760px;border-radius:18px;overflow:hidden;box-shadow:0 22px 70px rgba(17,20,41,.28)}
.w-offer-internal-note-head{display:flex;gap:14px;align-items:flex-start;background:#111429;color:#fff;margin:-30px -30px 24px;padding:24px 30px}
.w-offer-internal-note-icon{width:42px;height:42px;border-radius:14px;background:rgba(130,188,33,.18);display:flex;align-items:center;justify-content:center;color:#82BC21;flex:0 0 auto}
.w-offer-internal-note-head h2{color:#fff;margin:0;font-size:1.45rem;line-height:1.2}
.w-offer-internal-note-meta{color:rgba(255,255,255,.72);font-size:.86rem;margin-top:4px}
.w-offer-internal-note-body{font-size:1rem;line-height:1.65;white-space:pre-wrap;background:#f7f8fa;border:1px solid rgba(17,20,41,.08);border-radius:14px;padding:18px;color:#111429;max-height:55vh;overflow:auto}
.w-offer-internal-note-banner{border-left:5px solid #82BC21;background:#f7fbf1;border-radius:14px;padding:14px 16px;margin-bottom:18px;display:flex;align-items:center;justify-content:space-between;gap:14px}
.w-offer-internal-note-banner strong{color:#111429}
</style>';
        echo '<div class="w-offer-internal-note-banner"><div><strong>Interne Notiz vorhanden</strong><div class="w-small w-muted">Diese Notiz wird beim Öffnen des Angebots automatisch angezeigt.</div></div><button class="uk-button uk-button-default uk-button-small" type="button" data-open-offer-internal-note><span uk-icon="warning"></span> Notiz anzeigen</button></div>';
        echo '<div id="offer-internal-note-modal" class="w-offer-internal-note-modal" uk-modal><div class="uk-modal-dialog uk-modal-body"><button class="uk-modal-close-default" type="button" uk-close></button><div class="w-offer-internal-note-head"><div class="w-offer-internal-note-icon"><span uk-icon="warning"></span></div><div><h2 class="uk-modal-title">Interne Notiz</h2><div class="w-offer-internal-note-meta">Angebot '.e((string)($o['offer_number'] ?? '')).' · '.e((string)($o['title'] ?? '')).($offerInternalNoteUpdated !== '—' ? ' · aktualisiert '.$offerInternalNoteUpdated : '').'</div></div></div><div class="w-offer-internal-note-body" id="offer-internal-note-modal-body">'.nl2br(e($offerInternalNoteText)).'</div><div class="uk-margin-top uk-text-right"><button class="uk-button w-primary uk-modal-close" type="button" data-ack-offer-internal-note>Verstanden</button></div></div></div>';
        echo '<script>
(function(){
  var modalEl=document.getElementById("offer-internal-note-modal");
  if(!modalEl){return;}

  var storageKey='.json_encode($offerInternalNoteStorageKey, JSON_UNESCAPED_SLASHES).';

  function isAcknowledged(){
    try { return window.sessionStorage.getItem(storageKey) === "1"; }
    catch(e) { return false; }
  }

  function acknowledge(){
    try { window.sessionStorage.setItem(storageKey, "1"); }
    catch(e) {}
  }

  function openNote(attempt, force){
    attempt = attempt || 0;
    force = force === true;
    if(!force && isAcknowledged()){return;}
    if(window.UIkit && typeof window.UIkit.modal === "function"){
      window.UIkit.modal(modalEl).show();
      return;
    }
    if(attempt < 20){
      window.setTimeout(function(){ openNote(attempt + 1, force); }, 150);
    }
  }

  function bindButtons(){
    document.querySelectorAll("[data-open-offer-internal-note]").forEach(function(btn){
      if(btn.getAttribute("data-note-bound") === "1"){return;}
      btn.setAttribute("data-note-bound", "1");
      btn.addEventListener("click", function(){ openNote(0, true); });
    });
    document.querySelectorAll("[data-ack-offer-internal-note]").forEach(function(btn){
      if(btn.getAttribute("data-note-ack-bound") === "1"){return;}
      btn.setAttribute("data-note-ack-bound", "1");
      btn.addEventListener("click", acknowledge);
    });
  }

  bindButtons();
  if(document.readyState === "loading"){
    document.addEventListener("DOMContentLoaded", function(){
      bindButtons();
      window.setTimeout(function(){ openNote(0, false); }, 220);
    });
  } else {
    window.setTimeout(function(){ bindButtons(); openNote(0, false); }, 220);
  }
  window.addEventListener("load", bindButtons);
})();
</script>';
    }

    if ($sectionErrors || $debugShow) {
        echo '<div class="'.($sectionErrors?'uk-alert-warning':'uk-alert-primary').'" uk-alert><h3>Diagnose Angebotsdetailseite</h3>';
        echo '<ul>';
        echo '<li>Angebot-ID: '.(int)$id.'</li>';
        echo '<li>Bausteine installiert: '.($blocksReady?'ja':'nein').'</li>';
        echo '<li>Baustein-Editor vollständig: '.($blockEditorReady?'ja':'nein').'</li>';
        echo '<li>Anzahl geladene Bausteine: '.count($blockInstances).'</li>';
        echo '<li>Anzahl Bibliotheksbausteine: '.count($availableBlocks).'</li>';
        echo '<li>Anzahl Frachtpositionen: '.count($freightLines).'</li>';
        foreach($sectionErrors as $err) echo '<li><strong>Fehler:</strong> '.e($err).'</li>';
        echo '</ul></div>';
    }

    $customerContactName = \App\Services\PersonNameService::listLabel(['title'=>$o['contact_title'] ?? '', 'first_name'=>$o['contact_first_name'] ?? '', 'last_name'=>$o['contact_last_name'] ?? '']);
    $isSuperAdmin = current_user_is_superadmin();
    $fmtDateTime = function($value): string {
        $value = trim((string)$value);
        if ($value === '' || $value === '0000-00-00 00:00:00' || $value === '0000-00-00') { return '—'; }
        $ts = strtotime($value);
        return $ts ? date('d.m.Y H:i', $ts) : $value;
    };
    $fmtDate = function($value): string {
        $value = trim((string)$value);
        if ($value === '' || $value === '0000-00-00') { return '—'; }
        $ts = strtotime($value);
        return $ts ? date('d.m.Y', $ts) : $value;
    };
    $deliveredAt = (string)($o['delivered_at'] ?? '');
    if ($deliveredAt === '') { $deliveredAt = (string)($o['sent_at'] ?? ''); }
    $downloadedAt = (string)($o['downloaded_at'] ?? '');
    $reminderDueAt = (string)($o['sales_reminder_due_at'] ?? '');
    $reminderSentAt = (string)($o['sales_reminder_sent_at'] ?? '');
    $reminderDays = (int)($o['sales_reminder_days'] ?? 0);
    $deliveryStatus = trim($deliveredAt) !== '' ? 'Zugestellt' : 'Noch nicht zugestellt';
    $reminderStatus = $reminderDays <= 0 ? 'Deaktiviert' : (trim($reminderDueAt) !== '' ? 'Geplant' : (trim($reminderSentAt) !== '' ? 'Gesendet' : 'Nicht geplant'));

    $approvalStatus = \App\Services\OfferApprovalService::status($o);
    $approvalMeta = \App\Services\OfferApprovalService::statusMeta($approvalStatus);

    $approvalApproverNames = array_values(array_filter(array_map(
        static fn(array $row): string => trim((string)($row['approver_name'] ?? '')),
        $approvalRows
    )));
    $approvalApproverLabel = $approvalApproverNames ? implode(', ', $approvalApproverNames) : 'keine Freigebenden';
    $currentStatusRaw = (string)($o['status'] ?? 'draft');
    $statusVisualMap = [
        'draft'=>['tone'=>'neutral','icon'=>'file-edit'],
        'calculation'=>['tone'=>'info','icon'=>'settings'],
        'review'=>['tone'=>'warning','icon'=>'search'],
        'approval_pending'=>['tone'=>'pending','icon'=>'clock'],
        'sent'=>['tone'=>'sent','icon'=>'mail'],
        'accepted'=>['tone'=>'success','icon'=>'check'],
        'rejected'=>['tone'=>'danger','icon'=>'ban'],
        'expired'=>['tone'=>'muted','icon'=>'history'],
        'cancelled'=>['tone'=>'danger','icon'=>'close'],
        'archived'=>['tone'=>'muted','icon'=>'folder'],
    ];
    $currentStatusVisual = $statusVisualMap[$currentStatusKey] ?? ['tone'=>'neutral','icon'=>'tag'];
    $offerCustomerSendAllowed = \App\Services\OfferApprovalService::customerSendAllowed($o);
    $offerRejectionReasonLabel = trim((string)($o['rejection_reason_label'] ?? ''));
    $offerRejectionNoteText = trim((string)($o['rejection_note'] ?? ''));
    $offerRejectionAt = trim((string)($o['rejected_at'] ?? ''));
    $offerRejectionVisible = ($currentStatusKey === 'rejected' && $offerRejectionReasonLabel !== '');
    $offerCustomerRejectionReason = trim((string)($o['customer_response_reason'] ?? ''));
    $offerCustomerRejectionAt = trim((string)($o['customer_response_at'] ?? ''));
    $offerCustomerRejectionVisible = ((string)($o['customer_response_status'] ?? '') === 'rejected' && $offerCustomerRejectionReason !== '');
    $offerCommentsShouldOpen = isset($_GET['offer_comment_saved']) || isset($_GET['offer_comment_error']) || isset($_GET['offer_note_saved']) || isset($_GET['offer_note_error']);
    $offerCanCreateCooperation = \App\Services\CooperationAgreementService::isAccepted($o);
    $offerCanDeleteCooperation = Auth::can('offers.edit') && $canOfferAction('cooperation.delete');
    $offerOwnerName = trim((string)($o['owner_name'] ?? ''));
    $offerOwnerEmail = trim((string)($o['owner_email'] ?? ''));
    $offerOwnerLabel = $offerOwnerName !== '' ? $offerOwnerName : ($offerOwnerEmail !== '' ? $offerOwnerEmail : 'Nicht zugeordnet');
    $offerOwnerInitials = static function (string $name): string {
        $parts = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (!$parts) { return '—'; }
        $first = mb_substr((string)$parts[0], 0, 1);
        $last = count($parts) > 1 ? mb_substr((string)$parts[count($parts) - 1], 0, 1) : '';
        return mb_strtoupper($first.$last);
    };


    echo "\n<!-- WENZEL_BUILD:v1418_offer_rejection_modal -->\n";
    if (!empty($o['hidden_at'])) {
        echo '<div class="uk-alert-warning" uk-alert><h3>Angebot liegt im Papierkorb</h3><p>Dieses Angebot ist in der normalen Angebotsübersicht ausgeblendet. Es wurde nicht gelöscht und kann jederzeit wiederhergestellt werden.</p><div class="uk-flex uk-flex-wrap uk-flex-middle" style="gap:8px">'.($canOfferAction('trash.restore')?'<form method="post" action="/system/offers/restore">'.csrf_field().'<input type="hidden" name="offer_id" value="'.(int)$o['id'].'"><button class="uk-button w-primary" type="submit"><span uk-icon="refresh"></span> Wiederherstellen</button></form>':'').'<a class="uk-button uk-button-default" href="/system/offers/trash"><span uk-icon="trash"></span> Papierkorb</a></div></div>';
    }
    if (isset($_GET['restored'])) { echo '<div class="uk-alert-success" uk-alert>Angebot wurde wiederhergestellt.</div>'; }
    require __DIR__.'/customer-change-request.php';

    echo '<section class="w-offer-action-surface tone-'.e((string)$currentStatusVisual['tone']).' uk-margin-bottom" aria-label="Angebotsaktionen">';
    echo '<div class="w-offer-action-surface__head">';
    echo '<div class="w-offer-action-surface__identity">';
    echo '<span class="w-offer-action-surface__icon"><span uk-icon="'.e((string)$currentStatusVisual['icon']).'"></span></span>';
    echo '<div><span class="w-offer-action-surface__eyebrow">Angebotsaktionen</span><h2>'.e($currentStatusLabel).'</h2><div class="w-offer-action-surface__chips">';
    echo '<span class="w-offer-action-chip '.($offerBlocksLocked?'is-locked':'is-open').'"><span uk-icon="'.($offerBlocksLocked?'lock':'unlock').'"></span>'.($offerBlocksLocked?' Inhalt geschützt':' Bearbeitung offen').'</span>';
    echo '<span class="w-offer-action-chip is-approval"><span uk-icon="'.e((string)($approvalMeta['icon'] ?? 'lock')).'"></span>'.e((string)$approvalMeta['label']).'</span>';
    echo '<span class="w-offer-action-chip wc-offer-owner-chip" title="'.e($offerOwnerLabel).'" uk-tooltip="title: '.e($offerOwnerLabel).'; pos: top"><span class="wc-owner-avatar'.($offerOwnerName === '' ? ' wc-owner-avatar--empty' : '').'">'.e($offerOwnerInitials($offerOwnerName !== '' ? $offerOwnerName : $offerOwnerEmail)).'</span><span><small>Inhaber</small><strong>'.e($offerOwnerLabel).'</strong></span></span>';
    echo '</div></div></div>';
    if ($canOfferAction('status.change')) echo '<form method="post" action="/system/offers/status-update" class="w-offer-action-status" id="offerStatusForm">'.csrf_field().'<input type="hidden" name="offer_id" value="'.(int)$o['id'].'"><label for="offerStatusSelect">Status ändern</label><div><select class="uk-select" id="offerStatusSelect" name="status" aria-label="Angebotsstatus">';
    if ($canOfferAction('status.change')) {
        foreach ($offerStatusOptions as $statusKey=>$statusLabel) { echo '<option value="'.e($statusKey).'"'.selected($currentStatusKey, (string)$statusKey).'>'.e($statusLabel).'</option>'; }
        echo '</select><button class="uk-button w-primary" type="submit" title="Status übernehmen"><span uk-icon="check"></span><span>Übernehmen</span></button></div></form>';
    }
    echo '</div>';

    echo '<div class="w-offer-action-facts" aria-label="Angebotsdaten">';
    echo '<div><span>Angebotsdatum</span><strong>'.e($fmtDate($o['offer_date'] ?? '')).'</strong></div>';
    echo '<div><span>Gültig bis</span><strong>'.e($fmtDate($o['valid_until'] ?? '')).'</strong></div>';
    echo '<div><span>Freigabe</span><strong>'.e((string)$approvalMeta['label']).'</strong><small>'.e($approvalApproverLabel).'</small></div>';
    echo '<div><span>Zustellung</span><strong>'.e($deliveryStatus).'</strong><small>'.e($fmtDateTime($deliveredAt)).'</small></div>';
    echo '<div><span>Letzter Download</span><strong>'.e($fmtDateTime($downloadedAt)).'</strong></div>';
    echo '<div><span>Reminder</span><strong>'.e($reminderStatus).'</strong></div>';
    if ($offerRejectionVisible) {
        echo '<button type="button" class="w-offer-rejection-fact" uk-toggle="target: #offer-rejection-reason-modal"><span>Ablehnungsgrund</span><strong>'.e($offerRejectionReasonLabel).'</strong></button>';
    }
    echo '</div>';

    echo '<div class="w-offer-action-groups-compact">';

    echo '<div class="w-offer-action-cluster"><div class="w-offer-action-cluster__title"><span uk-icon="file-edit"></span><span>Bearbeitung &amp; Freigabe</span></div><div class="w-offer-action-cluster__buttons">';
    if ($offerBlocksLocked) {
        echo '<span class="w-offer-action-button is-disabled" title="Bearbeitung gesperrt: '.e($offerEditLockReason).'"><span uk-icon="lock"></span><span>Gesperrt</span></span>';
    } elseif ($canOfferAction('edit')) {
        echo '<a class="w-offer-action-button" href="/system/offers/edit?id='.(int)$o['id'].'"><span uk-icon="pencil"></span><span>Bearbeiten</span></a>';
    }
    if ($canOfferAction('approval.view')) echo '<a class="w-offer-action-button" href="/system/offers/approval?id='.(int)$o['id'].'"><span uk-icon="git-branch"></span><span>Freigabe</span></a>';
    if (!empty($offerPreviousVersions)) {
        echo '<button class="w-offer-action-button" type="button" uk-toggle="target: #offer-previous-versions"><span uk-icon="history"></span><span>Die vorigen Angebote zeigen</span></button>';
    }
    if (empty($o['hidden_at']) && Auth::can('offers.edit') && $canOfferAction('logistics.reuse')) {
        echo $tenantOpen('/system/offers/reuse-logistics') ? '<a class="w-offer-action-button'.($offerBlocksLocked ? ' is-primary' : '').'" href="/system/offers/reuse-logistics?source_id='.(int)$o['id'].'"><span uk-icon="forward"></span><span>Logistik übernehmen</span></a>' : '<span class="w-offer-action-button'.($offerBlocksLocked ? ' is-primary' : '').' is-disabled" title="'.$tenantClosed.'"><span uk-icon="lock"></span><span>Logistik übernehmen</span></span>';
    }
    echo '</div></div>';

    require __DIR__.'/customer-delivery-actions.php';

    echo '<div class="w-offer-action-cluster"><div class="w-offer-action-cluster__title"><span uk-icon="folder"></span><span>Dokumente &amp; Portal</span></div><div class="w-offer-action-cluster__buttons">';
    if ($canOfferAction('pdf.open')) echo '<a class="w-offer-action-button" href="/system/offers/pdf?id='.(int)$o['id'].'" target="wc-offer-pdf-'.(int)$o['id'].'"><span uk-icon="file-pdf"></span><span>PDF öffnen</span></a>';
    if ($canOfferAction('pdf.download')) echo '<a class="w-offer-action-button" href="/system/offers/pdf-download?id='.(int)$o['id'].'"><span uk-icon="download"></span><span>Download</span></a>';
    if ($canOfferAction('documents.view')) echo $tenantOpen('/system/offers/documents') ? '<a class="w-offer-action-button is-primary" href="/system/offers/documents?id='.(int)$o['id'].'"><span uk-icon="folder"></span><span>Dokumente</span><b>'.(int)$offerDocumentCount.'</b></a>' : '<span class="w-offer-action-button is-primary is-disabled" title="'.$tenantClosed.'"><span uk-icon="lock"></span><span>Dokumente</span><b>'.(int)$offerDocumentCount.'</b></span>';
    if ($canOfferAction('download_log.view')) echo '<a class="w-offer-action-button" href="/system/offers/download-log?id='.(int)$o['id'].'"><span uk-icon="history"></span><span>Download-Protokoll</span><b>'.(int)$offerPublicPdfAccessCount.'</b></a>';
    if ($offerCanCreateCooperation && ($canOfferAction('cooperation.create') || $canOfferAction('cooperation.open'))) {
        if ($cooperationAgreementNumber !== '' && $canOfferAction('cooperation.open')) {
            echo '<a class="w-offer-action-button is-primary" href="/system/offers/cooperation-pdf?number='.rawurlencode($cooperationAgreementNumber).'&v='.time().'" target="_blank" rel="noopener noreferrer" title="Kooperationsvereinbarung '.e($cooperationAgreementNumber).' öffnen"><span uk-icon="file-text"></span><span>Kooperationsvereinbarung</span><b>'.e($cooperationAgreementNumber).'</b></a>';
            if (Auth::can('offers.edit') && $canOfferAction('cooperation.create') && !Auth::isViewAsActive() && !Auth::isImpersonating()) {
                echo '<a class="w-offer-action-button" href="/system/offers/cooperation-edit?offer_id='.(int)$o['id'].'&amp;agreement_id='.(int)$cooperationAgreementId.'"><span uk-icon="pencil"></span><span>KV bearbeiten</span></a>';
            }
            if (Auth::can('offers.mail') && $canOfferAction('pdf.send')) {
                echo $tenantOpen('/system/offers/cooperation-mail') ? '<a class="w-offer-action-button" href="/system/offers/cooperation-mail?offer_id='.(int)$o['id'].'&amp;agreement_id='.(int)$cooperationAgreementId.'"><span uk-icon="mail"></span><span>Kooperationsvereinbarung senden</span></a>' : '<span class="w-offer-action-button is-disabled" title="'.$tenantClosed.'"><span uk-icon="lock"></span><span>Kooperationsvereinbarung senden</span></span>';
            }
            if ($offerCanDeleteCooperation) {
                echo '<form method="post" action="/system/offers/cooperation-delete" onsubmit="return confirm(&quot;Kooperationsvereinbarung '.e($cooperationAgreementNumber).' wirklich löschen? Das ursprüngliche Angebot bleibt erhalten.&quot;);">'.csrf_field().'<input type="hidden" name="agreement_id" value="'.(int)$cooperationAgreementId.'"><input type="hidden" name="return_to" value="offer"><button class="w-offer-action-button is-danger" type="submit"><span uk-icon="trash"></span><span>KV löschen</span></button></form>';
            }
        } elseif ($cooperationAgreementNumber === '' && $canOfferAction('cooperation.create')) {
            echo '<a class="w-offer-action-button is-primary" href="/system/offers/cooperation-create?offer_id='.(int)$o['id'].'"><span uk-icon="file-text"></span><span>Kooperationsvereinbarung</span></a>';
        }
    } elseif (!$offerCanCreateCooperation) {
        echo '<span class="w-offer-action-button is-disabled" title="Erst möglich, wenn das Angebot angenommen wurde"><span uk-icon="lock"></span><span>Kooperationsvereinbarung</span></span>';
    }
    if ($canOfferAction('archives.view')) echo '<a class="w-offer-action-button" href="/system/offers/pdf-archives?id='.(int)$o['id'].'"><span uk-icon="album"></span><span>Originalstände</span><b>'.(int)$offerPdfArchiveCount.'</b></a>';
    echo '</div></div>';

    echo '<div class="w-offer-communication-column">';
    echo '<div class="w-offer-action-cluster"><div class="w-offer-action-cluster__title"><span uk-icon="comment"></span><span>Kommunikation</span></div><div class="w-offer-action-cluster__buttons">';
    if ($offerCustomerRejectionVisible) {
        echo '<button class="w-offer-action-button is-danger" type="button" uk-toggle="target: #offer-customer-rejection-modal"><span uk-icon="warning"></span><span>Kunden-Ablehnungsgrund</span></button>';
    }
    if ($canOfferAction('comments.view')) echo '<button class="w-offer-action-button" type="button" uk-toggle="target: #offer-comments"><span uk-icon="comment"></span><span>Kommentare</span>'.($offerCommentCount>0?'<b>'.(int)$offerCommentCount.'</b>':'').'</button>';
    if ($canOfferAction('internal.send')) echo $tenantOpen('/system/offers/send-internal-mail') ? '<a class="w-offer-action-button" href="/system/offers/send-internal-mail?id='.(int)$o['id'].'"><span uk-icon="mail"></span><span>Intern senden</span></a>' : '<span class="w-offer-action-button is-disabled" title="'.$tenantClosed.'"><span uk-icon="lock"></span><span>Intern senden</span></span>';
    echo '</div></div>';

    require __DIR__.'/sales-potential-summary.php';
    echo '</div>'; // Communication column, including planning below it.
    echo '</div>'; // Action groups.

    $lockHint = $offerBlocksLocked
        ? ($offerCustomerSendAllowed ? 'Der Angebotsinhalt ist geschützt. Kundenversand und erneuter Versand bleiben ausdrücklich möglich.' : 'Der Angebotsinhalt ist geschützt. Vor dem Kundenversand ist eine Freigabe erforderlich.')
        : 'Angebot und Bausteine können bearbeitet werden.';
    echo '<div class="w-offer-action-surface__footer"><div class="w-offer-action-hint"><span uk-icon="info"></span><span>'.e($lockHint).'</span></div>';
    echo '<details class="w-offer-admin-more"><summary><span uk-icon="settings"></span><span>Verwaltung</span><span uk-icon="chevron-down"></span></summary><div class="w-offer-admin-more__panel">';
    if (empty($o['hidden_at']) && Auth::can('offers.edit')) {
        if ($canOfferAction('logistics.reuse')) echo $tenantOpen('/system/offers/reuse-logistics') ? '<form method="get" action="/system/offers/reuse-logistics"><input type="hidden" name="source_id" value="'.(int)$o['id'].'"><button type="submit"><span uk-icon="forward"></span><span>Logistik für anderen Kunden</span></button></form>' : '<button type="button" disabled title="'.$tenantClosed.'"><span uk-icon="lock"></span><span>Logistik für anderen Kunden</span></button>';
        if ($canOfferAction('version.create')) echo '<form method="get" action="/system/offers/create-version"><input type="hidden" name="source_id" value="'.(int)$o['id'].'"><button type="submit"><span uk-icon="copy"></span><span>Neue Version anlegen</span></button></form>';
        if ($canOfferAction('duplicate')) echo '<form method="get" action="/system/offers/duplicate"><input type="hidden" name="source_id" value="'.(int)$o['id'].'"><button type="submit"><span uk-icon="copy"></span><span>Duplizieren</span></button></form>';
    }
    if (empty($o['hidden_at']) && $canOfferAction('trash.move')) {
        echo '<form method="post" action="/system/offers/hide" onsubmit="return confirm(&quot;Angebot in den Papierkorb verschieben? Es wird nur ausgeblendet und kann wiederhergestellt werden.&quot;);">'.csrf_field().'<input type="hidden" name="offer_id" value="'.(int)$o['id'].'"><input type="hidden" name="return_to" value="show"><button type="submit"><span uk-icon="trash"></span><span>In den Papierkorb</span></button></form>';
    } elseif (!empty($o['hidden_at']) && $canOfferAction('trash.restore')) {
        echo '<form method="post" action="/system/offers/restore">'.csrf_field().'<input type="hidden" name="offer_id" value="'.(int)$o['id'].'"><button type="submit"><span uk-icon="refresh"></span><span>Wiederherstellen</span></button></form>';
    }
    if (!$offerBlocksLocked && $canOfferAction('edit')) {
        echo '<form method="post" action="/system/offers/clear-blocks/" onsubmit="return confirm(&quot;Wirklich alle eingefügten Bausteine aus diesem Angebot löschen und Deckblatt, Einleitung sowie allgemeine Kontaktbausteine neu laden? Die Bausteinbibliothek bleibt unverändert.&quot;);">'.csrf_field().'<input type="hidden" name="offer_id" value="'.(int)$o['id'].'"><button type="submit" class="is-danger"><span uk-icon="trash"></span><span>Bausteine leeren</span></button></form>';
    }
    echo '</div></details></div>';
    echo '</section>';
    if (!empty($offerPreviousVersions)) { require __DIR__.'/previous-versions.php'; }

    if ($canOfferAction('status.change')) echo '<div id="offer-rejection-modal" class="uk-flex-top" uk-modal><div class="uk-modal-dialog uk-modal-body uk-margin-auto-vertical" style="max-width:620px;border-radius:18px"><button class="uk-modal-close-default" type="button" uk-close></button><div class="w-page-kicker">Statusänderung</div><h2 class="uk-modal-title">Angebot ablehnen</h2><p class="w-muted">Wählen Sie einen Ablehnungsgrund. Der Zusatztext ist optional und wird gemeinsam mit dem Angebot protokolliert.</p><form method="post" action="/system/offers/status-update" id="offerRejectionForm">'.csrf_field().'<input type="hidden" name="offer_id" value="'.(int)$o['id'].'"><input type="hidden" name="status" value="rejected"><div class="uk-margin"><label class="uk-form-label" for="offerRejectionReason"><strong>Ablehnungsgrund *</strong></label><select class="uk-select" id="offerRejectionReason" name="rejection_reason_id" required><option value="">Bitte auswählen</option>';
    if ($canOfferAction('status.change')) {
        foreach ($offerRejectionReasons as $reason) { echo '<option value="'.(int)$reason['id'].'">'.e((string)$reason['label']).'</option>'; }
        echo '</select></div><div class="uk-margin"><label class="uk-form-label" for="offerRejectionNote">Zusatzinformation <span class="w-muted">(optional)</span></label><textarea class="uk-textarea" id="offerRejectionNote" name="rejection_note" rows="4" maxlength="4000" data-editorjs="off" placeholder="Weitere Information zur Ablehnung …"></textarea></div><div class="uk-flex uk-flex-right uk-flex-middle" style="gap:10px"><button class="uk-button uk-button-default uk-modal-close" type="button">Abbrechen</button><button class="uk-button uk-button-danger" type="submit"><span uk-icon="ban"></span> Als abgelehnt speichern</button></div></form></div></div>';
        echo '<script>(function(){var form=document.getElementById("offerStatusForm"),select=document.getElementById("offerStatusSelect"),modal=document.getElementById("offer-rejection-modal");if(!form||!select||!modal)return;form.addEventListener("submit",function(ev){if(select.value!=="rejected")return;ev.preventDefault();if(window.UIkit&&UIkit.modal){UIkit.modal(modal).show();}});if(new URLSearchParams(window.location.search).get("status_error")==="rejection_reason"&&window.UIkit&&UIkit.modal){UIkit.modal(modal).show();}})();</script>';
    }

    if ($offerRejectionVisible) {
        echo '<div id="offer-rejection-reason-modal" class="uk-flex-top" uk-modal><div class="uk-modal-dialog uk-modal-body uk-margin-auto-vertical" style="max-width:560px;border-radius:18px"><button class="uk-modal-close-default" type="button" uk-close></button><div class="w-page-kicker">Angebot abgelehnt</div><h2 class="uk-modal-title">'.e($offerRejectionReasonLabel).'</h2>'.($offerRejectionNoteText !== '' ? '<p>'.nl2br(e($offerRejectionNoteText)).'</p>' : '').($offerRejectionAt !== '' ? '<p class="w-muted" style="margin-top:10px;font-size:11px">Abgelehnt am '.e($fmtDateTime($offerRejectionAt)).'</p>' : '').'</div></div>';
    }

    if ($offerCustomerRejectionVisible) {
        echo '<div id="offer-customer-rejection-modal" class="uk-flex-top" uk-modal><div class="uk-modal-dialog uk-modal-body uk-margin-auto-vertical" style="max-width:560px;border-radius:18px"><button class="uk-modal-close-default" type="button" uk-close></button><div class="w-page-kicker">Kundenrückmeldung</div><h2 class="uk-modal-title">Kunden-Ablehnungsgrund</h2><p>'.nl2br(e($offerCustomerRejectionReason)).'</p>'.($offerCustomerRejectionAt !== '' ? '<p class="w-muted" style="margin-top:10px;font-size:11px">Abgelehnt am '.e($fmtDateTime($offerCustomerRejectionAt)).'</p>' : '').'</div></div>';
    }

    if ($canOfferAction('comments.view')) {
        echo '<div id="offer-comments" class="w-offer-comments-offcanvas" class="w-offer-comments-offcanvas" uk-offcanvas="flip: true; overlay: true"><div class="uk-offcanvas-bar"><button class="uk-offcanvas-close" type="button" uk-close aria-label="Kommentare schließen"></button>'.$offerCommentsHtml.'</div></div>';
        echo '<script>(function(){function openOfferComments(){if(!window.UIkit)return;var el=document.getElementById("offer-comments");if(el){UIkit.offcanvas(el).show();}}var autoOpen='.(($offerCommentsShouldOpen)?'true':'false').';if(window.location.hash==="#offer-comments"){autoOpen=true;}if(autoOpen){if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",function(){window.setTimeout(openOfferComments,80);});}else{window.setTimeout(openOfferComments,80);}}})();</script>';
    }
    echo '<script>(function(){var menus=document.querySelectorAll(".w-offer-admin-more");if(!menus.length)return;document.addEventListener("click",function(event){menus.forEach(function(menu){if(menu.open&&!menu.contains(event.target)){menu.removeAttribute("open");}});});document.addEventListener("keydown",function(event){if(event.key!=="Escape")return;menus.forEach(function(menu){if(menu.open){menu.removeAttribute("open");var summary=menu.querySelector("summary");if(summary){summary.focus();}}});});})();</script>';

    // Freigabe-Details bleiben auf /system/offers/approval?id=...; die Angebotsseite zeigt den kompakten Status direkt in der Aktionsfläche.


    $customerCardName = $customerContactName !== '' ? $customerContactName : 'Nicht ausgewählt';
    $customerCardRole = trim((string)(($o['contact_position'] ?? '') ?: ($o['contact_department'] ?? '')));
    $customerCardPhone = trim((string)(($o['contact_mobile'] ?? '') ?: ($o['contact_phone'] ?? '')));
    $customerCardEmail = trim((string)($o['contact_email'] ?? ''));
    // v1226: Keine direkten Array-Zugriffe in der Ausgabe der Kundenkarte.
    // Alle Werte werden vor der Ausgabe in skalare Helper-Variablen überführt.
    $offerCustomerName = trim((string)($o['customer_name'] ?? ''));
    $offerCustomerNumber = trim((string)($o['main_customer_number'] ?? ''));
    $offerCustomerEmail = trim((string)($o['customer_email'] ?? ''));
    $offerCustomerPhone = trim((string)($o['customer_phone'] ?? ''));
    $offerCustomerAddressLabel = trim((string)($o['customer_address_label'] ?? ''));
    $offerCustomerAddress = trim((string)($o['street'] ?? '').', '.trim((string)($o['zip'] ?? '').' '.(string)($o['city'] ?? '')), ' ,');
    if (trim((string)($o['country_code'] ?? '')) !== '') { $offerCustomerAddress .= ($offerCustomerAddress !== '' ? ' · ' : '').\App\Services\CountryDisplayService::name((string)$o['country_code']); }
    $offerCustomerId = (int)($o['customer_id'] ?? 0);
    $offerCustomerContactId = (int)($o['customer_contact_id'] ?? 0);

    // v1355: Kontaktkanäle explizit verlinken. Dadurch bleibt auch eine
    // Durchwahl wie „+43 3136 60 60 – 6203“ vollständig innerhalb des Links.
    $offerPhoneLinkHtml = static function (string $phone): string {
        $display = trim($phone);
        if ($display === '') { return '<span class="w-muted">—</span>'; }
        $base = $display;
        $extension = '';
        if (preg_match('/^(.*?)(?:\s+(?:DW|Durchwahl|Ext\.?|x)\s*|\s+[–—-]\s+)(\d{1,8})$/iu', $display, $match)) {
            $base = trim((string)$match[1]);
            $extension = preg_replace('/\D+/', '', (string)$match[2]) ?: '';
        }
        $dial = preg_replace('/[^0-9+]/', '', $base) ?: '';
        if ($dial === '') { return e($display); }
        $href = 'tel:'.$dial.($extension !== '' ? ';ext='.$extension : '');
        return '<a class="wc-contact-channel-link" href="'.e($href).'" aria-label="'.e('Telefon '.$display).'">'.e($display).'</a>';
    };
    $offerEmailLinkHtml = static function (string $email): string {
        $email = trim($email);
        if ($email === '') { return '<span class="w-muted">—</span>'; }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { return e($email); }
        return '<a class="wc-contact-channel-link" href="mailto:'.e($email).'">'.e($email).'</a>';
    };
    $offerContactChannelsHtml = static function (string $emailHtml, string $phoneHtml): string {
        return '<div class="w-small wc-contact-channel-row">'.$emailHtml.'<span class="wc-contact-channel-separator" aria-hidden="true">·</span>'.$phoneHtml.'</div>';
    };

    $offerCustomerNameHtml = e($offerCustomerName !== '' ? $offerCustomerName : '—');
    if ($offerCustomerId > 0 && Auth::can('customers.view')) {
        $offerCustomerNameHtml = '<a class="wc-entity-overview-link" href="/system/customers/show?id='.$offerCustomerId.'" target="_blank" rel="noopener noreferrer" title="Kundenübersicht in neuem Fenster öffnen">'.$offerCustomerNameHtml.' <span uk-icon="icon: arrow-right; ratio: .72" aria-hidden="true"></span></a>';
    }
    $offerCustomerContactNameHtml = e($customerCardName);
    if ($offerCustomerId > 0 && $offerCustomerContactId > 0 && Auth::can('customers.view')) {
        $offerCustomerContactNameHtml = '<a class="wc-entity-overview-link" href="/system/customers/show?id='.$offerCustomerId.'#customer-contact-'.$offerCustomerContactId.'" target="_blank" rel="noopener noreferrer" title="Ansprechpartnerübersicht in neuem Fenster öffnen">'.$offerCustomerContactNameHtml.' <span uk-icon="icon: arrow-right; ratio: .72" aria-hidden="true"></span></a>';
    }

    $offerCustomerContactsHtml = '';
    foreach (\App\Services\PersonNameService::sorted($offerCustomerContacts) as $customerContact) {
        $contactId = (int)($customerContact['id'] ?? 0);
        $contactName = \App\Services\PersonNameService::listLabel($customerContact);
        if ($contactName === '') { $contactName = 'Kontakt #'.$contactId; }
        $contactNameHtml = e($contactName);
        if ($offerCustomerId > 0 && $contactId > 0 && Auth::can('customers.view')) {
            $contactNameHtml = '<a class="wc-entity-overview-link" href="/system/customers/show?id='.$offerCustomerId.'#customer-contact-'.$contactId.'" target="_blank" rel="noopener noreferrer">'.$contactNameHtml.'</a>';
        }
        $role = trim((string)(($customerContact['position'] ?? '') ?: ($customerContact['department'] ?? '')));
        $phone = trim((string)(($customerContact['mobile'] ?? '') ?: ($customerContact['phone'] ?? '')));
        $email = trim((string)($customerContact['email'] ?? ''));
        $offerCustomerContactsHtml .= '<div'.($offerCustomerContactsHtml !== '' ? ' class="uk-margin-small-top"' : '').'><div class="w-card-title">'.$contactNameHtml.(!empty($customerContact['is_primary']) ? ' <span class="uk-label">Hauptansprechpartner</span>' : '').'</div><div class="w-small w-muted">'.e($role ?: '—').'</div>'.$offerContactChannelsHtml($offerEmailLinkHtml($email), $offerPhoneLinkHtml($phone)).'</div>';
    }
    if ($offerCustomerContactsHtml === '') {
        $offerCustomerContactsHtml = '<div class="w-card-title">'.$offerCustomerContactNameHtml.'</div><div class="w-small w-muted">'.e($customerCardRole ?: '—').'</div>'.$offerContactChannelsHtml($offerEmailLinkHtml($customerCardEmail), $offerPhoneLinkHtml($customerCardPhone));
    }

    echo '<div class="w-offer-contact-grid uk-margin-bottom">';
    echo '<div class="uk-card uk-card-default uk-card-body w-card w-offer-info-card"><div class="w-kpi-label">Kunde</div><div class="w-card-title">'.$offerCustomerNameHtml.'</div><div class="w-small w-muted">Kundennummer: '.e($offerCustomerNumber !== '' ? $offerCustomerNumber : '—').'</div>'.($offerCustomerAddress !== ''?'<div class="w-small w-muted">'.($offerCustomerAddressLabel!==''?'<strong>'.e($offerCustomerAddressLabel).'</strong> · ':'').e($offerCustomerAddress).'</div>':'').$offerContactChannelsHtml($offerEmailLinkHtml($offerCustomerEmail), $offerPhoneLinkHtml($offerCustomerPhone)).'</div>';
    echo '<div class="uk-card uk-card-default uk-card-body w-card w-offer-info-card"><div class="w-kpi-label">Ansprechpartner des Kunden</div>'.$offerCustomerContactsHtml.'</div>';
    echo \App\Views\OfferContactCardRenderer::render('Innendienst', $processorContact, (int)$o['id'], $canOfferAction('edit'));
    echo \App\Views\OfferContactCardRenderer::render('Kundenbetreuer', $salesContact, (int)$o['id'], $canOfferAction('edit'));
    echo OfferContactCardRenderer::multiple('Disponenten', $dispatcherContacts, (int)$o['id'], $canOfferAction('edit'));
    require __DIR__.'/external-orders.php';
    echo '</div>';


    // Kommentare und Notizen werden bei Bedarf im rechten Offcanvas geöffnet.

    if ($blocksReady && count($blockInstances) > 0) {
        $validationStatus = (string)($check['status'] ?? ($check['ready'] ? 'green' : 'red'));
        $validationMeta = \App\Services\OfferValidationService::statusMeta($validationStatus);
        $issues = is_array($check['issues'] ?? null) ? $check['issues'] : [];
        $redCount = (int)($check['red_count'] ?? 0);
        $yellowCount = (int)($check['yellow_count'] ?? 0);
        $greenCount = (int)($check['green_count'] ?? 0);
        $validationHasProblems = in_array($validationStatus, ['yellow', 'red'], true);
        echo '<div id="validation" class="uk-card uk-card-default uk-card-body w-card w-validation-card w-validation-compact w-validation-ultra-compact '.e((string)($validationMeta['class'] ?? '')).' uk-margin-bottom">';
        echo '<div class="w-validation-compact-head"><div><h2 class="w-card-title uk-margin-remove">Angebotsprüfung</h2>';
        if ($validationHasProblems) {
            $moduleLabels = is_array($check['module_labels'] ?? null) ? $check['module_labels'] : [];
            echo '<p class="w-card-subtitle uk-margin-remove">Prüfmodule: '.e(implode(' + ', $moduleLabels) ?: 'Basis').' · Es bestehen Hinweise oder blockierende Punkte.</p>';
        }
        echo '</div>';
        echo '<div class="w-validation-compact-meta"><span class="uk-label '.e((string)($validationMeta['badge'] ?? 'w-badge-locked')).'"><span uk-icon="'.e((string)($validationMeta['icon'] ?? 'warning')).'"></span> '.e((string)($validationMeta['label'] ?? 'Status')).' · '.e((string)($validationMeta['title'] ?? '')).'</span>';
        if ($validationHasProblems) {
            echo '<span class="w-validation-mini-kpi w-validation-mini-red"><strong>'.(int)$redCount.'</strong> blockierend</span>';
            echo '<span class="w-validation-mini-kpi w-validation-mini-yellow"><strong>'.(int)$yellowCount.'</strong> Hinweise</span>';
        }
        echo '</div></div>';
        $validationSummary = trim((string)($check['summary'] ?? ''));
        if ($validationHasProblems && $validationSummary !== '') { echo '<div class="w-validation-compact-summary">'.e($validationSummary).'</div>'; }
        $visibleIssues = $validationHasProblems
            ? array_values(array_filter($issues, static function($issue): bool { return in_array((string)($issue['level'] ?? 'yellow'), ['yellow', 'red'], true); }))
            : [];
        $renderIssue = function(array $issue) use ($issueGroupCandidates, $o, $canOfferAction, $tenantOpen, $tenantClosed): void {
            $level = (string)($issue['level'] ?? 'yellow');
            $meta = \App\Services\OfferValidationService::statusMeta($level);
            echo '<div class="w-validation-issue w-validation-issue-'.e($level).'"><div class="w-validation-issue-main"><span class="uk-label '.e((string)($meta['badge'] ?? 'w-badge-disabled')).'"><span uk-icon="'.e((string)($meta['icon'] ?? 'warning')).'"></span> '.e((string)($meta['label'] ?? $level)).'</span><div><strong>'.e((string)($issue['title'] ?? '')).'</strong><div class="w-small w-muted">'.e((string)($issue['message'] ?? '')).'</div></div></div>';
            if ($canOfferAction('edit') && ($issue['action_type'] ?? '') === 'load_group' && !empty($issue['group_code'])) {
                $groupCodeIssue = (string)$issue['group_code'];
                $candidates = ($issueGroupCandidates[$groupCodeIssue] ?? []);
                if ($candidates) {
                    echo '<form method="post" action="/system/offers/load-block-group/" class="w-validation-add-form">'.csrf_field().'<input type="hidden" name="offer_id" value="'.(int)$o['id'].'"><input type="hidden" name="return_url" value="/system/offers/show/?id='.(int)$o['id'].'&amp;validation_updated=1#validation"><input type="hidden" name="group_code" value="'.e($groupCodeIssue).'">';
                    if (count($candidates) === 1) {
                        echo '<input type="hidden" name="block_id" value="'.(int)$candidates[0]['id'].'"><button class="uk-button w-primary uk-button-small" type="submit"><span uk-icon="plus"></span> Baustein hinzufügen</button>';
                    } else {
                        echo '<div class="uk-flex uk-flex-middle uk-flex-wrap" style="gap:6px"><select class="uk-select uk-form-small" name="block_id" style="max-width:220px">';
                        foreach ($candidates as $candidate) {
                            $label = trim(((string)($candidate['default_display_number'] ?? '') !== '' ? (string)$candidate['default_display_number'].' · ' : '').(string)$candidate['name']);
                            echo '<option value="'.(int)$candidate['id'].'">'.e($label).'</option>';
                        }
                        echo '</select><button class="uk-button w-primary uk-button-small" type="submit"><span uk-icon="plus"></span> Hinzufügen</button></div>';
                    }
                    echo '</form>';
                } else {
                    echo $tenantOpen('/system/offers/blocks') ? '<a class="uk-button uk-button-default uk-button-small" href="/system/offers/blocks?group_code='.rawurlencode($groupCodeIssue).'">Baustein anlegen</a>' : '<button class="uk-button uk-button-default uk-button-small" type="button" disabled title="'.$tenantClosed.'"><span uk-icon="lock"></span> Baustein anlegen</button>';
                }
            } elseif ($canOfferAction('edit') && !empty($issue['action_url'])) { echo '<a class="uk-button uk-button-default uk-button-small" href="'.e((string)$issue['action_url']).'">'.e((string)($issue['action_label'] ?? 'Öffnen')).'</a>'; }
            echo '</div>';
        };
        if ($validationHasProblems && $visibleIssues) {
            echo '<div class="w-validation-issues uk-margin-small-top">';
            foreach (array_slice($visibleIssues, 0, 4) as $issue) { $renderIssue($issue); }
            echo '</div>';
            if (count($visibleIssues) > 4) { echo '<details class="w-validation-more"><summary>'.(count($visibleIssues)-4).' weitere Prüfpunkte anzeigen</summary><div class="w-validation-issues uk-margin-small-top">'; foreach (array_slice($visibleIssues, 4) as $issue) { $renderIssue($issue); } echo '</div></details>'; }
        }
        echo '</div>';
    }

    if ($blocksReady) {
        if (isset($serviceGroupForms)) $serviceGroupForms = $serviceGroupForms->withDraft($_SESSION, is_string($_GET['group_draft'] ?? null) ? $_GET['group_draft'] : '');
        $serviceGroupForms = $serviceGroupForms ?? null;
        $serviceGroupFields = \App\Views\OfferServiceGroupForms::fields($serviceGroupForms, (int)$o['id'], (string)($serviceGroupUi['revision'] ?? ''));
        echo (new \App\Views\ViewRenderer())->render('offers/block-overview-assets');
        // v1226: Sicherheitsnetz direkt vor der Baustein-Ausgabe.
        $sentEditQuerySuffix = isset($sentEditQuerySuffix) ? (string)$sentEditQuerySuffix : '';
        $sentEditOverrideInput = isset($sentEditOverrideInput) ? (string)$sentEditOverrideInput : '';
        echo '<style>.w-logistics-child-row td:first-child,.w-contact-child-row td:first-child{padding-left:26px}.w-contact-child-row td:nth-child(3){padding-left:22px}.w-logistics-child-row,.w-contact-child-row{background:rgba(17,20,41,.018)}.w-child-arrow{display:inline-block;margin-right:6px;color:#82BC21;font-weight:800}.w-blocks-locked-table tbody tr{opacity:.50}.w-blocks-locked-table .w-table-actions .uk-button{pointer-events:none;opacity:.45;filter:grayscale(1)}.w-blocks-locked-table tbody tr:hover{background:transparent}.w-offer-block-number{white-space:nowrap;width:1%;min-width:58px}.w-offer-block-actions{white-space:nowrap;width:1%}.w-offer-block-actions .w-table-actions{display:flex;flex-wrap:nowrap;justify-content:flex-end;gap:4px}.w-icon-button{width:34px;min-width:34px;padding-left:0!important;padding-right:0!important;display:inline-flex;align-items:center;justify-content:center}</style>';
        if ($offerBlocksLocked) {
            echo $offerBlockLockWarningHtml;
        }
        if (isset($_GET['blocks_finished'])) {
            echo '<div class="uk-alert-success uk-margin-top" uk-alert>'.((int)$_GET['blocks_finished'] > 0 ? (int)$_GET['blocks_finished'].' Baustein(e) wurden als fertig markiert.' : 'Alle Bausteine waren bereits als fertig markiert.').'</div>';
        }
        if (isset($_GET['blocks_finish_error'])) {
            echo '<div class="uk-alert-danger uk-margin-top" uk-alert>Die Bausteine konnten nicht gesammelt als fertig markiert werden.'.((string)$_GET['blocks_finish_error']==='locked'?' Das Angebot ist für Bearbeitungen gesperrt.':'').'</div>';
        }
        if (isset($_GET['service_groups_reload'])) echo '<div class="uk-alert-warning" role="alert">Die Bausteinverwaltung wurde aktualisiert. Bitte die gewünschte Aktion in dieser Ansicht erneut ausführen. Es wurden keine Bausteine geändert.</div>';
        if (!empty($serviceGroupUi)) echo (new \App\Views\ViewRenderer())->render('offers/service-groups/toolbar',compact('o','serviceGroupUi','serviceGroupForms'));
        $unfinishedBlockCount=count(array_filter($blockInstances,static fn(array $block): bool => !empty($block['is_enabled']) && (string)($block['edit_status'] ?? 'open') !== 'complete'));
        echo '<div id="offer-blocks" data-offer-id="'.(int)$o['id'].'" class="uk-grid-small uk-margin-large-top" uk-grid>';
        if (($_GET['remove_link_refreshed'] ?? '') === '1') echo '<div class="uk-width-1-1"><div class="uk-alert-primary" uk-alert role="status">Die Angebotsansicht wurde aktualisiert. Es wurde kein Baustein entfernt. Bitte prüfen Sie den aktuellen Stand und klicken Sie beim gewünschten Baustein erneut auf „Entfernen“.</div></div>';

        echo '<div class="uk-width-2-3@m"><div class="uk-card uk-card-default w-card w-table-card '.($offerBlocksLocked ? 'w-blocks-locked-table' : '').'"><div class="w-actionbar uk-margin-remove"><div><h3 class="w-card-title">Angebotsbausteine</h3><p class="w-card-subtitle">'.(int)$unfinishedBlockCount.' Baustein(e) noch nicht fertig.</p></div><div class="w-actions">'.(!$offerBlocksLocked&&$canOfferAction('edit')&&$unfinishedBlockCount>0?'<form method="post" action="/system/offers/blocks-finish-all" onsubmit="return confirm(&quot;Wirklich alle Bausteine dieses Angebots als fertig markieren?&quot;);">'.csrf_field().'<input type="hidden" name="offer_id" value="'.(int)$o['id'].'"><button class="uk-button w-primary uk-button-small" type="submit"><span uk-icon="check"></span> Alle als fertig markieren</button></form>':'').'</div></div><table class="uk-table uk-table-divider uk-table-hover"><thead><tr><th>Nr.</th><th aria-label="Gruppe"></th><th>Baustein</th><th>Status</th><th class="uk-text-right">Aktion</th></tr></thead><tbody>';
        $logisticsOverviewNumberMap = \App\Services\OfferBlockNumberingService::logisticsGroupNumberMap($blockInstances);
        $contactOverviewNumberMap = \App\Services\OfferBlockNumberingService::contactGroupNumberMap($blockInstances);
        $overviewUnits = \App\Services\OfferStructureService::units($blockInstances);
        $logisticsToggleChildren = [];
        $logisticsToggleParents = [];
        foreach ($overviewUnits as $unit) {
            if (\App\Services\OfferServiceGroupPolicy::code($unit['parent']) !== 'logistics.services') continue;
            $parentId = (int)$unit['parent']['id'];
            foreach ($unit['children'] as $child) {
                $childId = (int)$child['id'];
                $logisticsToggleChildren[$parentId][] = 'moved-'.$childId;
                $logisticsToggleParents[$childId] = $parentId;
            }
        }
        $serviceGroupMarkers = !empty($serviceGroupUi) ? \App\Services\OfferServiceGroupViewData::markers($blockInstances, $overviewUnits) : [];
        $arrowDirections = \App\Services\OfferManualOrder::directions($overviewUnits);
        foreach ($blockInstances as $b) {
            $statusBadge = match($b['edit_status'] ?? 'open') { 'complete' => '<span class="uk-label w-badge-active">fertig</span>', 'skipped' => '<span class="uk-label w-badge-disabled">übersprungen</span>', default => '<span class="uk-label w-badge-locked">offen</span>' };
            $overviewTitle = trim((string)($b['title'] ?? ''));
            $freightScopeHint = '';
            if (\App\Services\OfferBlockEditorRegistry::isFreightMatrix($b)) {
                $freightScopeData = json_decode((string)($b['data_json'] ?? ''), true);
                $freightScope = is_array($freightScopeData) ? ($freightScopeData['freight_matrix_basis_country_scope'] ?? '') : '';
                if (is_string($freightScope) && trim($freightScope) !== '') {
                    $freightScopeHint = '<div class="w-small w-muted uk-text-break">'.e(trim($freightScope)).'</div>';
                }
            }
            $displayNumber = \App\Services\OfferBlockNumberingService::isExempt($b) ? '—' : (string)($b['display_number'] ?: '—');
            $rowClass = '';
            $blockId = (int)($b['id'] ?? 0);
            if (isset($logisticsOverviewNumberMap[$blockId])) {
                $displayNumber = (string)$logisticsOverviewNumberMap[$blockId]['number'];
                $rowClass = ' class="w-logistics-child-row"';
            } elseif (isset($contactOverviewNumberMap[$blockId])) {
                $displayNumber = (string)$contactOverviewNumberMap[$blockId]['number'];
                $rowClass = ' class="w-contact-child-row"';
            }
            $serviceRowAttrs='';$serviceHandle='';$serviceRowActions='';
            $serviceMarker=$serviceGroupMarkers[$blockId]??['text'=>'–','title'=>'Ohne Gruppenzuordnung'];
            $serviceMarkerLabelClass=!empty($serviceMarker['full_label'])?' w-service-group-label':'';
            $serviceMarkerClass=!empty($serviceMarker['full_label'])?' w-service-group-full-label':'';
            $isManagedGroup=\App\Services\OfferServiceGroupPolicy::isGroup($b);
            $serviceParentId=(int)($b['service_group_id']??0);
            if (!empty($serviceGroupUi['canEdit']) && !\App\Services\OfferServiceGroupPolicy::isGeneral($b) && ($isManagedGroup || \App\Services\OfferServiceGroupPolicy::code($b)!=='logistics.services')) {
                $allowedKinds=$serviceGroupUi['catalog'][(int)$b['block_id']]['kinds']??[];
                $serviceIsTerms=$serviceParentId>0?!empty($b['service_group_terms']):!empty($serviceGroupUi['catalog'][(int)$b['block_id']]['terms']);
                $serviceRowAttrs=' data-service-allowed="'.e(json_encode($allowedKinds)).'" data-service-category="'.e((string)($b['service_group_kind']??'')).'" data-service-row="'.$blockId.'" data-service-kind="'.($isManagedGroup?'group':'block').'" data-service-group="'.($isManagedGroup?$blockId:$serviceParentId).'" data-service-terms="'.($serviceIsTerms?'1':'0').'" data-service-title="'.e($overviewTitle).'"';
                $assignUrl=\App\Views\OfferServiceGroupForms::url($serviceGroupForms,(int)$o['id'],$isManagedGroup?'move_group':'assign',$blockId);
                $serviceHandle='<button type="button" class="wc-helper-icon w-service-group-handle'.$serviceMarkerClass.'" data-service-handle data-assign-url="'.e($assignUrl).'" title="'.e($serviceMarker['text'].' · '.$serviceMarker['title'].' – Ziehen oder Gruppe zuordnen').'" aria-label="'.e($overviewTitle.': '.$serviceMarker['text'].' · '.$serviceMarker['title']).': ziehen oder mit Enter zuordnen"><span class="wc-helper-icon__symbol'.$serviceMarkerLabelClass.'">'.e($serviceMarker['text']).'</span></button>';
                $serviceRowActions=(new \App\Views\ViewRenderer())->render('offers/service-groups/row-actions',compact('o','b','serviceGroupForms'));
            }
            if (!empty($serviceGroupUi['canEdit']) && \App\Services\OfferServiceGroupPolicy::isLegacyGroup($b)) {
                $serviceRowAttrs=' data-service-row="'.$blockId.'" data-service-kind="legacy-group" data-service-group="'.$blockId.'" data-service-title="'.e($overviewTitle).'"';
            }
            $serviceMarkerStatic=isset($serviceGroupMarkers[$blockId])?'<span class="wc-helper-icon w-service-group-marker'.$serviceMarkerClass.'" title="'.e($serviceMarker['title']).'"><span class="wc-helper-icon__symbol'.$serviceMarkerLabelClass.'">'.e($serviceMarker['text']).'</span></span>':'';
            if ($serviceHandle==='') $serviceHandle=$serviceMarkerStatic;
            if ($isManagedGroup) $overviewTitle=trim((string)$b['title']);
            $overviewRowAttrs = isset($logisticsToggleParents[$blockId]) ? ' data-logistics-parent="'.$logisticsToggleParents[$blockId].'"' : '';
            $overviewTitleHtml = '<strong>'.e($isManagedGroup?$b['title']:($b['library_name'] ?: $b['block_code'])).'</strong>';
            $overviewToggleHtml = '';
            if (!empty($logisticsToggleChildren[$blockId])) {
                $toggleLabel = ($overviewTitle !== '' ? $overviewTitle : 'Logistik-Leistungen');
                $overviewToggleHtml = '<button type="button" class="wc-helper-icon w-offer-group-toggle" data-logistics-toggle="'.$blockId.'" data-logistics-title="'.e($toggleLabel).'" aria-expanded="true" aria-controls="'.e(implode(' ', $logisticsToggleChildren[$blockId])).'" aria-label="'.e($toggleLabel.' zuklappen').'" title="'.e($toggleLabel.' zuklappen').'" hidden><span uk-icon="icon: chevron-down; ratio: .7" aria-hidden="true"></span></button>';
            }
            if ($offerBlocksLocked || !$canOfferAction('edit')) {
                $lockedActions = '';
                if ($offerBlocksLocked) {
                    $lockedActions = '<span class="uk-button uk-button-default uk-button-small uk-disabled" title="Gesperrt durch Angebotsstatus oder Kundenversand.">Bearbeiten gesperrt</span>';
                    if (\App\Services\OfferBlockEditorRegistry::isFreightMatrix($b)) { $lockedActions .= '<span class="uk-button uk-button-default uk-button-small uk-disabled" title="Frachtbearbeitung gesperrt.">Fracht gesperrt</span>'; }
                    $lockedActions .= '<span class="uk-button uk-button-default uk-button-small uk-disabled" title="Entfernen gesperrt.">Entfernen gesperrt</span>';
                }
                echo '<tr id="moved-'.$blockId.'"'.$rowClass.$overviewRowAttrs.'><td class="w-offer-block-number"><strong>'.e($displayNumber).'</strong></td><td class="w-offer-block-group"><span class="w-offer-block-group-controls">'.$serviceMarkerStatic.$overviewToggleHtml.'</span></td><td>'.$overviewTitleHtml.$freightScopeHint.($offerBlocksLocked?'<div class="w-small w-muted">Gesperrt: aktueller Angebotsstatus.</div>':'').'</td><td>'.$statusBadge.'</td><td><div class="w-table-actions">'.$lockedActions.'</div></td></tr>';
            } else {
                $moveButtons = '<a class="uk-button uk-button-default uk-button-small" title="Im gleichen Bereich nach oben" href="/system/offers/move-block?offer_id='.(int)$o['id'].'&id='.(int)$b['id'].'&direction=up">↑</a><a class="uk-button uk-button-default uk-button-small" title="Im gleichen Bereich nach unten" href="/system/offers/move-block?offer_id='.(int)$o['id'].'&id='.(int)$b['id'].'&direction=down">↓</a>';
                if (!empty($serviceGroupUi['canEdit'])) $moveButtons=(new \App\Views\ViewRenderer())->render('offers/service-groups/arrows',compact('o','b','serviceGroupUi','arrowDirections','serviceGroupForms'));
                elseif ($isManagedGroup || $serviceParentId>0) $moveButtons='';
                $moveButtons=$serviceRowActions.$moveButtons;
                echo '<tr id="moved-'.(int)$b['id'].'"'.$rowClass.$serviceRowAttrs.$overviewRowAttrs.'><td class="w-offer-block-number"><strong>'.e($displayNumber).'</strong></td><td class="w-offer-block-group"><span class="w-offer-block-group-controls">'.$serviceHandle.$overviewToggleHtml.'</span></td><td>'.$overviewTitleHtml.$freightScopeHint.'</td><td>'.$statusBadge.'</td><td class="w-offer-block-actions"><div class="w-table-actions">'.$moveButtons.'<a class="uk-button uk-button-default uk-button-small w-icon-button" title="Baustein bearbeiten" aria-label="Baustein bearbeiten" href="/system/offers/block-edit/?offer_id='.(int)$o['id'].'&id='.(int)$b['id'].($sentEditQuerySuffix ?? '').'"><span uk-icon="pencil"></span></a>'.(\App\Services\OfferBlockEditorRegistry::isFreightMatrix($b)?'<a class="uk-button uk-button-default uk-button-small" href="/system/offers/freight?offer_id='.(int)$o['id'].'&block_instance_id='.(int)$b['id'].($sentEditQuerySuffix ?? '').'">Fracht</a>':'').'<a class="uk-button uk-button-default uk-button-small w-icon-button" title="Baustein entfernen" aria-label="Baustein entfernen" href="'.($isManagedGroup?\App\Views\OfferServiceGroupForms::url($serviceGroupForms,(int)$o['id'],'delete',(int)$b['id']):\App\Views\OfferBlockRemovalLinks::href($blockRemovalLinks ?? null,(int)$o['id'],(int)$b['id'],($sentEditQuerySuffix ?? ''))).'"><span uk-icon="trash"></span></a></div></td></tr>';
            }
        }
        if (!$blockInstances) echo '<tr><td colspan="5"><div class="w-empty">Noch keine Bausteine geladen. Starte mit einer Vorlage oder der Bausteinauswahl rechts.</div></td></tr>';
        echo '</tbody></table></div></div>';

        echo '<div class="uk-width-1-3@m"><div class="uk-card uk-card-default uk-card-body w-card"><h2 class="w-card-title">Baustein laden</h2><p class="w-card-subtitle">Mehrstufige Auswahl: Sparte → Typ → Thema → konkreter Baustein. Reihenfolge und Nummerierung erfolgen automatisch nach Angebotsstruktur.</p>';
        if ($offerBlocksLocked || !$canOfferAction('edit')) { echo '<div class="uk-alert-warning" uk-alert>'.($offerBlocksLocked?'Bausteine können nicht geladen oder geändert werden, solange das Angebot gesperrt ist. Status auf Entwurf/Kalkulation zurücksetzen oder eine neue Version anlegen.':'Bausteine können ohne Bearbeitungsrecht nicht geladen oder geändert werden.').'</div></div></div></div>'; } else {
        if ($blockTemplatesReady) {
            if ($tpls) {
                echo '<div class="w-soft uk-padding-small uk-margin-small-bottom"><h3 class="w-section-title">Vorlage laden</h3><p class="w-small w-muted">Fügt mehrere Bausteine gleichzeitig ein, z. B. Standard Stückgut Österreich.</p><form method="post" action="'.(!empty($serviceGroupUi)?'/system/offers/service-groups':'/system/offers/load-block-template').'" onsubmit="return confirm(&quot;Ausgewählte Vorlage in dieses Angebot laden?&quot;);">'.csrf_field().'<input type="hidden" name="offer_id" value="'.(int)$o['id'].'">'.$sentEditOverrideInput.(!empty($serviceGroupUi)?$serviceGroupFields.'<input type="hidden" name="action" value="template"><input type="hidden" name="revision" value="'.e($serviceGroupUi['revision']).'">':'').'<select class="uk-select uk-margin-small-bottom" name="template_id">';
                echo \App\Views\OfferServiceGroupForms::unavailableOption($serviceGroupForms?->value('template','template_id'), array_column($tpls,'id'));
                foreach($tpls as $tpl){ echo '<option value="'.(int)$tpl['id'].'"'.(($serviceGroupForms?->value('template','template_id'))===(string)$tpl['id']?' selected':'').'>'.e($tpl['name']).' · '.(int)$tpl['item_count'].' Bausteine</option>'; }
                echo '</select><button class="uk-button w-primary uk-width-1-1" type="submit"><span uk-icon="bolt"></span> Vorlage einfügen</button><div class="w-small uk-margin-small-top">'.($tenantOpen('/system/settings/block-templates') ? '<a href="/system/settings/block-templates">Vorlagen administrieren</a>' : '<span title="'.$tenantClosed.'"><span uk-icon="icon: lock; ratio: 0.8"></span> Vorlagen administrieren</span>').'</div></form></div>';
            } else {
                echo '<div class="w-soft uk-padding-small uk-margin-small-bottom"><strong>Vorlage laden</strong><div class="w-small w-muted">Noch keine aktive Vorlage vorhanden. '.($tenantOpen('/system/settings/block-templates') ? '<a href="/system/settings/block-templates">Vorlagen administrieren</a>' : '<span title="'.$tenantClosed.'"><span uk-icon="icon: lock; ratio: 0.8"></span> Vorlagen administrieren</span>').'</div></div>';
            }
        }
        if ($availableBlocks) {
            $blockPayload = [];
            $seenPickerBlocks = [];
            foreach ($availableBlocks as $block) {
                if (!empty($serviceGroupUi) && $block['code']==='logistics.services') continue;
                $sectorName = $block['picker_sector_label'];
                $typeCode = trim((string)($block['group_code'] ?? '')) ?: trim((string)($block['block_type'] ?? 'custom'));
                $typeName = trim((string)($block['group_name'] ?? '')) ?: $typeCode;
                $topic = trim((string)($block['default_title'] ?? '')) ?: trim((string)($block['name'] ?? ''));
                if ($topic === '') { $topic = trim((string)($block['category_name'] ?? 'Allgemein')); }
                $number = trim((string)($block['default_display_number'] ?? ''));
                // Standardnummern werden in der Auswahl nicht angezeigt, bleiben aber suchbar.
                $displayName = trim((string)$block['name']);
                if ($sectorName !== '') { $displayName .= ' ('.$sectorName.')'; }
                if (isset($seenPickerBlocks[(int)$block['id']])) { continue; }
                $seenPickerBlocks[(int)$block['id']] = true;
                $blockPayload[] = [
                    'id' => (int)$block['id'],
                    'requires_service_group' => !\App\Services\OfferServiceGroupPolicy::isGeneral($block),
                    'sector_name' => $sectorName,
                    'type_code' => $typeCode,
                    'type_name' => $typeName,
                    'topic' => $topic,
                    'name' => (string)$block['name'],
                    'code' => (string)$block['code'],
                    'number' => $number,
                    'label' => $displayName,
                    'search' => mb_strtolower(trim($number.' '.$displayName.' '.$sectorName.' '.$typeName.' '.$topic.' '.(string)$block['code'].' '.(string)$block['description']), 'UTF-8'),
                ];
            }
            echo '<form method="post" action="'.(!empty($serviceGroupUi)?'/system/offers/service-groups':'/system/offers/load-block/').'" class="uk-margin" id="offerBlockPickerForm">'.csrf_field().'<input type="hidden" name="offer_id" value="'.(int)$o['id'].'">'.$sentEditOverrideInput.'<input type="hidden" name="block_id" id="offerBlockPickerBlockId" value="">';
            if (!empty($serviceGroupUi)) {
                echo $serviceGroupFields.'<input type="hidden" name="action" value="load_block"><input type="hidden" name="revision" value="'.e($serviceGroupUi['revision']).'"><div class="uk-margin-small"><label for="block-target-group">Leistungsgruppe</label><select class="uk-select" id="block-target-group" name="group_id" required><option value="">Bitte auswählen</option>';
                echo \App\Views\OfferServiceGroupForms::unavailableOption($serviceGroupForms?->value('load_block','group_id'), ['','0',...array_column($serviceGroupUi['groups'],'id')]);
                foreach ($serviceGroupUi['groups'] as $g) echo '<option value="'.(int)$g['id'].'"'.(($serviceGroupForms?->value('load_block','group_id'))===(string)$g['id']?' selected':'').'>'.e($g['title']).'</option>';
                echo '</select><div id="block-target-group-error" class="w-small uk-text-danger" hidden>Bitte eine Leistungsgruppe auswählen.</div></div>';
            }
            echo '<div class="uk-margin-small"><label>Baustein suchen</label><input class="uk-input" id="offerBlockPickerFilter" type="search" autocomplete="off" placeholder="Bezeichnung, Sparte, Typ oder Code eingeben …"><div class="w-small w-muted">Die Sparte wird direkt hinter der Baustein-Bezeichnung in Klammern angezeigt.</div></div>';
            echo '<div class="uk-margin-small"><label>Baustein wählen</label><select class="uk-select" id="offerBlockPickerSelect" size="8"><option value="">Bitte Suchbegriff eingeben oder Baustein auswählen</option></select></div>';
            echo '<div class="w-soft uk-padding-small uk-margin-small-top" id="offerBlockPickerInfo">Baustein über Eingabefilter suchen und auswählen.</div>';
            echo '<button class="uk-button w-primary uk-width-1-1 uk-margin-small-top" id="offerBlockPickerSubmit" disabled><span uk-icon="plus"></span> Baustein hinzufügen</button></form>';
            if (!empty($serviceGroupUi['canEdit']) && \App\Services\OfferDestinationGroupChoice::required($blockInstances)) {
                echo (new \App\Views\ViewRenderer())->render('offers/service-groups/destination-choice', compact('serviceGroupUi', 'serviceGroupForms', 'blockPayload', 'serviceGroupMarkers', 'blockInstances'));
            }
            echo '<script>window.offerBlockPickerData = '.json_encode($blockPayload, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).';
(function(){
var data=window.offerBlockPickerData||[];
var filter=document.getElementById("offerBlockPickerFilter"), select=document.getElementById("offerBlockPickerSelect"), hidden=document.getElementById("offerBlockPickerBlockId"), submit=document.getElementById("offerBlockPickerSubmit"), info=document.getElementById("offerBlockPickerInfo");
function normalize(v){return String(v||"").toLowerCase();}
function render(){
  var q=normalize(filter.value).trim();
  hidden.value=""; submit.disabled=true; select.innerHTML="";
  var rows=data.filter(function(x){ return !q || normalize(x.search).indexOf(q)!==-1 || normalize(x.label).indexOf(q)!==-1 || normalize(x.code).indexOf(q)!==-1; }).slice(0,80);
  if(!rows.length){ var empty=document.createElement("option"); empty.value=""; empty.textContent="Keine passenden Bausteine gefunden"; select.appendChild(empty); info.textContent="Kein Treffer. Bitte Suchbegriff ändern."; return; }
  rows.forEach(function(x){ var opt=document.createElement("option"); opt.value=String(x.id); opt.textContent=x.label+" · "+x.type_name+" ["+x.code+"]"; select.appendChild(opt); });
  info.textContent=rows.length+" Baustein"+(rows.length===1?"":"e")+" gefunden. Bitte Baustein markieren und hinzufügen.";
}
filter.addEventListener("input", render);
select.addEventListener("change", function(){ hidden.value=select.value||""; submit.disabled=!hidden.value; var b=data.find(function(x){return String(x.id)===String(select.value);}); info.textContent=b?("Gewählt: "+b.label+" · "+b.type_name+" · "+b.code):"Baustein über Eingabefilter suchen und auswählen."; });
render();'.(($serviceGroupForms?->value('load_block','block_id')) !== null ? '
var restored=data.find(function(x){return String(x.id)==='.json_encode($serviceGroupForms->value('load_block','block_id'), JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).';});
if(restored){
  filter.value=restored.label;render();
  if(!Array.from(select.options).some(function(o){return o.value===String(restored.id);})){var opt=document.createElement("option");opt.value=String(restored.id);opt.textContent=restored.label+" · "+restored.type_name+" ["+restored.code+"]";select.appendChild(opt);}
  select.value=String(restored.id);select.dispatchEvent(new Event("change"));
}else{info.textContent="Die zuvor gewählte Bausteinauswahl ist nicht mehr verfügbar ("+'.json_encode($serviceGroupForms->value('load_block','block_id'), JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).'+"). Bitte erneut auswählen.";}
' : '').'
})();</script>';
            if (!empty($serviceGroupUi)) {
                echo '<script src="/assets/admin/offer-block-group-validation.js?v='.hash_file('sha256', dirname(__DIR__,3).'/public/assets/admin/offer-block-group-validation.js').'" defer></script>';
            }
        } else {
            echo '<div class="w-empty">Keine Bausteine in der Bibliothek verfügbar.</div>';
        }
        if (!empty($serviceGroupUi['canEdit'])) {
            echo '<hr><a class="uk-button uk-button-default" href="'.e(\App\Views\OfferServiceGroupForms::url($serviceGroupForms,(int)$o['id'])).'">Leistungsgruppe hinzufügen</a>';
        }
        echo '</div></div>';
        }

        echo '</div>';
    }

    // Fracht-/Tarifpositionen werden in der Angebotsdetailseite nicht mehr separat ausgegeben.

    if ($items) {
        echo '<div class="uk-card uk-card-default w-card w-table-card uk-margin-large-top"><table class="uk-table uk-table-divider uk-table-hover"><thead><tr><th>Position</th><th>Menge</th><th>Einheit</th><th>Positionspreis</th><th>Summe</th></tr></thead><tbody>';
        foreach($items as $it) echo '<tr><td><strong>'.e($it['title']).'</strong><div class="w-small w-muted">'.e($it['description']).'</div></td><td>'.e((string)$it['quantity']).'</td><td>'.e($it['unit']).'</td><td>'.number_format((float)$it['unit_price'],2,',','.').'</td><td>'.number_format((float)$it['gross_total'],2,',','.').'</td></tr>';
        echo '</tbody></table></div>';
    }

    page_end();
