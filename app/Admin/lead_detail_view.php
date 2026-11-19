<?php
/**
 * Lead detail workspace (v1427)
 *
 * Expected variables:
 * $pdo, $leadId, $lead, $leadEntries, $leadEntryComments, $leadDocuments,
 * $followupUsers, $followupAddressOptions, $leadParent, $leadChildren,
 * $leadCompanyPresentationCampaign
 */

$leadParent = isset($leadParent) && is_array($leadParent) ? $leadParent : null;
$leadChildren = isset($leadChildren) && is_array($leadChildren) ? $leadChildren : [];
$leadCompanyPresentationCampaign = isset($leadCompanyPresentationCampaign) && is_array($leadCompanyPresentationCampaign) ? $leadCompanyPresentationCampaign : null;

$leadIsDeleted = !empty($lead['deleted_at']);
$canSendLeadMail = \App\Auth\Auth::can('offers.mail');
$canWriteCustomerMail = $canSendLeadMail && \App\Auth\Auth::can('customers.edit');
$isCustomerMailDraft = (string)($lead['source'] ?? '') === 'weconnect_mail_draft' && (string)($lead['status_code'] ?? '') === 'open';
$customerMailActionHref = $isCustomerMailDraft ? '/system/leads/send-external?mail_lead_id='.(int)$leadId : '/system/leads/send-external?id='.(int)$leadId;
$customerMailActionLabel = $isCustomerMailDraft ? 'Mail-Entwurf öffnen' : 'Mail an Kunde';
$canSendCompanyPresentation = \App\Auth\Auth::can('newsletters.manage') && in_array('presentation',\App\Tenancy\NewsletterTenantScope::menuTypes(),true);
$companyPresentationCampaignId=(int)($leadCompanyPresentationCampaign['id'] ?? 0);
$companyPresentationTemplates=[];
if ($canSendCompanyPresentation && \App\Core\DatabaseSchema::cachedTableExists($pdo,'newsletter_campaign_templates')) {
    try { $companyPresentationTemplates=\App\Services\NewsletterService::forRequest($pdo)->campaignTemplates('presentation'); }
    catch (Throwable $e) { error_log('Lead presentation templates load failed: '.$e->getMessage()); }
}
$companyPresentationTemplateOptions='';
foreach ($companyPresentationTemplates as $presentationTemplate) { $companyPresentationTemplateOptions.='<option value="'.(int)$presentationTemplate['id'].'">Vorlage · '.e((string)$presentationTemplate['name']).'</option>'; }
$companyPresentationHref=$companyPresentationCampaignId>0 ? '/system/newsletters/campaigns/edit?id='.$companyPresentationCampaignId : '/system/newsletters/campaigns/edit?preset=company_presentation&lead_id='.(int)$leadId;
$companyPresentationAccess=\App\Tenancy\LeadRequestContext::access($pdo);
$companyPresentationHref=\App\Services\LeadNewsletterNavigation::url($companyPresentationHref,$companyPresentationAccess);
$leadUrl=static fn(string $url):string=>\App\Tenancy\LeadRequestContext::urlFor($url,$companyPresentationAccess);
$customerMailActionHref=$leadUrl($customerMailActionHref);
$companyPresentationLabel=$companyPresentationCampaignId>0 ? 'Kampagne öffnen' : 'Unternehmensvorstellung';
$isOfferSentSystemEvent = (string)($lead['source'] ?? '') === 'offer_mail';
$leadTypeCaption = $isOfferSentSystemEvent ? 'Angebot gesendet' : \App\Services\LeadCatalogService::typeLabel((string)($lead['lead_type_code'] ?? ''));
$leadTypeIcon = \App\Services\LeadCatalogService::typeIcon((string)($lead['lead_type_code'] ?? ''));
$statusCode = (string)($lead['status_code'] ?? 'open');
$statusLabel = \App\Services\LeadCatalogService::label($leadStatusLabels, $statusCode);
$statusClass = match ($statusCode) {
    'completed' => 'is-completed',
    'cancelled' => 'is-cancelled',
    'waiting_customer' => 'is-waiting',
    'planned' => 'is-planned',
    'no_response' => 'is-warning',
    default => 'is-open',
};

$customerId = (int)($lead['customer_id'] ?? 0);
$contactId = (int)($lead['contact_id'] ?? $lead['customer_contact_id'] ?? 0);
$customerName = trim((string)($lead['customer_name'] ?? '')) ?: 'Kunde nicht zugeordnet';
$contactName = trim((string)($lead['contact_name'] ?? ''));
$hasSelectedCustomerAddress = (int)($lead['customer_address_id'] ?? 0) > 0;
$customerAddress = trim(implode(', ', array_filter([
    trim((string)($hasSelectedCustomerAddress ? ($lead['lead_address_name'] ?? '') : '')),
    trim((string)($hasSelectedCustomerAddress ? ($lead['lead_address_street'] ?? '') : ($lead['customer_street'] ?? ''))),
    trim(trim((string)($hasSelectedCustomerAddress ? ($lead['lead_address_zip'] ?? '') : ($lead['customer_zip'] ?? ''))).' '.trim((string)($hasSelectedCustomerAddress ? ($lead['lead_address_city'] ?? '') : ($lead['customer_city'] ?? '')))),
    \App\Services\CountryDisplayService::name((string)($hasSelectedCustomerAddress ? ($lead['lead_address_country_code'] ?? '') : ($lead['customer_country_code'] ?? ''))),
], static fn(string $value): bool => $value !== '')));
$customerAddressLabel = $hasSelectedCustomerAddress ? (trim((string)($lead['lead_address_label'] ?? '')) ?: 'Niederlassung') : 'Hauptadresse';

$contactMeta = array_values(array_filter(array_unique([
    trim((string)($lead['contact_position'] ?? '')),
    trim((string)($lead['contact_department'] ?? '')),
]), static fn(string $value): bool => $value !== ''));

$normalizePhoneHref = static fn(string $phone): string => 'tel:'.(string)preg_replace('/[^0-9+]/', '', $phone);
$customerPhone = trim((string)($lead['customer_phone'] ?? ''));
$customerEmail = trim((string)($lead['customer_email'] ?? ''));
$contactPhone = trim((string)(($lead['contact_mobile'] ?? '') ?: ($lead['contact_phone'] ?? '')));
$contactEmail = trim((string)($lead['contact_email'] ?? ''));
$normalizeEmailAddress = static function(string $value): string {
    $value = html_entity_decode(trim($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $value = preg_replace('/^mailto:\s*/i', '', $value) ?? $value;
    if (preg_match('/[A-Z0-9.!#$%&\'*+\/=?^_`{|}~-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $value, $match)) {
        $value = (string)$match[0];
    }
    return filter_var($value, FILTER_VALIDATE_EMAIL) ? $value : '';
};
$customerEmailAddress = $normalizeEmailAddress($customerEmail);
$contactEmailAddress = $normalizeEmailAddress($contactEmail);
$customerEmailHref = $customerEmailAddress !== '' ? 'mailto:'.$customerEmailAddress : '';
$contactEmailHref = $contactEmailAddress !== '' ? 'mailto:'.$contactEmailAddress : '';
$primaryPhone = $contactPhone !== '' ? $contactPhone : $customerPhone;
$primaryEmailHref = $contactEmailHref !== '' ? $contactEmailHref : $customerEmailHref;

$leadEditContacts = isset($leadEditContacts) && is_array($leadEditContacts) ? $leadEditContacts : [];
$leadAdditionalContacts = isset($leadAdditionalContacts) && is_array($leadAdditionalContacts) ? $leadAdditionalContacts : [];
$leadAdditionalContactNames = array_map(static fn(array $row): string => trim(implode(' ', array_filter([trim((string)($row['title'] ?? '')), trim((string)($row['first_name'] ?? '')), trim((string)($row['last_name'] ?? ''))], static fn(string $value): bool => $value !== ''))), $leadAdditionalContacts);
$selectedAttendeeUsers = [];
$selectedAttendeeContacts = [];
$externalAttendeeLines = [];
foreach ($detailAttendees as $attendeeRow) {
    $attendeeType = (string)($attendeeRow['attendee_type'] ?? 'external');
    if ($attendeeType === 'internal_user' && !empty($attendeeRow['reference_id'])) {
        $selectedAttendeeUsers[] = (int)$attendeeRow['reference_id'];
    } elseif ($attendeeType === 'customer_contact' && !empty($attendeeRow['reference_id'])) {
        $selectedAttendeeContacts[] = (int)$attendeeRow['reference_id'];
    } else {
        $lineName = trim((string)($attendeeRow['display_name'] ?? ''));
        $lineEmail = trim((string)($attendeeRow['email'] ?? ''));
        if ($lineEmail !== '') {
            $externalAttendeeLines[] = $lineName !== '' ? $lineName.' <'.$lineEmail.'>' : $lineEmail;
        }
    }
}
$lastActivityAt = !empty($leadEntries[0]['created_at']) ? (string)$leadEntries[0]['created_at'] : (string)($lead['updated_at'] ?? $lead['created_at'] ?? '');
$createdAt = (string)($lead['created_at'] ?? '');
$followUpAt = !empty($lead['follow_up_at']) ? (string)$lead['follow_up_at'] : '';
$appointmentAt = ((string)($lead['lead_type_code'] ?? '') === 'appointment' && !empty($lead['start_at'])) ? (string)$lead['start_at'] : '';
$nextActionAt = $followUpAt !== '' ? $followUpAt : (($appointmentAt !== '' && strtotime($appointmentAt) >= time()) ? $appointmentAt : '');
$nextActionCaption = $followUpAt !== '' ? 'Wiedervorlage' : ($nextActionAt !== '' ? 'Termin' : 'Nächster Schritt');
$nextActionText = $nextActionAt !== '' ? date('d.m.Y H:i', strtotime($nextActionAt)) : (in_array($statusCode, ['completed','cancelled'], true) ? 'Abgeschlossen' : 'Nicht terminiert');
$nextActionState = 'is-neutral';
if ($nextActionAt !== '') {
    $nextTs = strtotime($nextActionAt);
    if ($nextTs < time()) { $nextActionState = 'is-overdue'; }
    elseif (date('Y-m-d', $nextTs) === date('Y-m-d')) { $nextActionState = 'is-today'; }
    else { $nextActionState = 'is-upcoming'; }
}

$outlookStatus = strtolower(trim((string)($lead['outlook_sync_status'] ?? '')));
$outlookEventId = trim((string)($lead['outlook_event_id'] ?? ''));
$outlookSyncError = trim((string)($lead['outlook_sync_error'] ?? ''));
$outlookMissingByError = $outlookSyncError !== '' && \App\Services\LeadCalendarGraphService::isMissing($outlookSyncError);
$outlookDeleted = in_array($outlookStatus, ['deleted_in_outlook','deleted','removed','not_found'], true)
    || ((string)($_GET['calendar_pulled'] ?? '') === 'deleted')
    || $outlookMissingByError;
if (!$outlookDeleted && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'lead_outlook_inbox')) {
    try {
        $deletedInbox = $pdo->prepare('SELECT id FROM lead_outlook_inbox WHERE converted_lead_id=:lead_id AND status IN ("deleted_in_outlook","deleted","removed","not_found") LIMIT 1');
        $deletedInbox->execute([':lead_id' => $leadId]);
        $outlookDeleted = (bool)$deletedInbox->fetchColumn();
    } catch (Throwable $ignored) {}
}
$hasStaleOutlookReference = $leadCalendarEligible && $outlookEventId !== '' && ($outlookDeleted || $outlookStatus === 'error' || $outlookMissingByError);
$shouldOfferOutlookRecreate = $outlookDeleted || $hasStaleOutlookReference || ($leadCalendarEligible && $outlookEventId === '' && in_array($outlookStatus, ['deleted_in_outlook','deleted','removed','not_found','error','not_synced'], true));
$outlookLabel = [
    'synced' => 'Synchronisiert',
    'conflict' => 'Konflikt',
    'deleted_in_outlook' => 'In Outlook gelöscht',
    'error' => 'Fehler',
    'not_required' => 'Nicht erforderlich',
    'not_synced' => 'Nicht synchronisiert',
][(string)($lead['outlook_sync_status'] ?? 'not_synced')] ?? (string)($lead['outlook_sync_status'] ?? 'Nicht synchronisiert');

$sourceLabel = [
    'manual' => 'Manuell',
    'outlook_import' => 'Outlook-Termin',
    'outlook_mail' => 'Outlook-E-Mail',
    'offer_mail' => 'Angebotsversand',
    'public_request' => 'Öffentliche Anfrage',
    'offer_comment' => 'Angebotskommentar',
    'lead_followup' => 'Folgelead',
][(string)($lead['source'] ?? '')] ?? ucfirst(str_replace('_', ' ', (string)($lead['source'] ?? '')));

$renderAlert = static function(string $class, string $content): void {
    echo '<div class="'.e($class).' w-lead-flash" uk-alert>'.$content.'</div>';
};

alert_saved();
if (isset($_GET['master_saved'])) $renderAlert('uk-alert-success', '<strong>Lead-Stammdaten gespeichert.</strong> Die Detailansicht wurde aktualisiert.');
if (!empty($_GET['master_error'])) $renderAlert('uk-alert-danger', '<strong>Stammdaten nicht gespeichert.</strong><br>'.e((string)$_GET['master_error']));
if (isset($_GET['status_saved'])) $renderAlert('uk-alert-success', 'Status und optionale Wiedervorlage wurden gespeichert.');
if (isset($_GET['entry_saved'])) $renderAlert('uk-alert-success', 'Verlaufseintrag wurde gespeichert.');
if (isset($_GET['entry_updated'])) $renderAlert('uk-alert-success', 'Verlaufseintrag wurde aktualisiert.');
if (isset($_GET['entry_deleted'])) $renderAlert('uk-alert-success', 'Verlaufseintrag wurde gelöscht.');
if (isset($_GET['followup_appointment_created'])) $renderAlert('uk-alert-success', '<strong>Folgetermin angelegt.</strong> Kunde, Kontakt und Bezug wurden übernommen.');
if (isset($_GET['followup_lead_created'])) $renderAlert('uk-alert-success', '<strong>Folgelead angelegt.</strong> Der Ausgangslead, Kunde und Ansprechpartner sind verknüpft.'.(isset($_GET['parent_lead_completed'])?' Der Ausgangslead wurde auf „Erledigt“ gesetzt.':''));
if (isset($_GET['lead_link_saved'])) {
    $leadLinkMessage = match ((string)$_GET['lead_link_saved']) {
        'parent_set' => '<strong>Voriger Lead verknüpft.</strong> Dieser Lead ist nun als Folgelead zugeordnet.',
        'child_set' => '<strong>Bestehender Folgelead verknüpft.</strong> Die Lead-Kette wurde aktualisiert.',
        'parent_removed' => '<strong>Verknüpfung gelöst.</strong> Dieser Lead hat keinen vorigen Lead mehr.',
        'child_removed' => '<strong>Folgelead gelöst.</strong> Der ausgewählte Lead ist nicht mehr nachgelagert.',
        default => 'Die Lead-Verknüpfung war bereits aktuell.',
    };
    $renderAlert('uk-alert-success', $leadLinkMessage);
}
if (isset($_GET['lead_link_error'])) $renderAlert('uk-alert-danger', '<strong>Lead-Verknüpfung nicht geändert.</strong><br>'.e((string)$_GET['lead_link_error']));
if (isset($_GET['followup_appointment_error'])) $renderAlert('uk-alert-danger', '<strong>Folgetermin konnte nicht angelegt werden.</strong> '.e((string)$_GET['followup_appointment_error']));
if (isset($_GET['followup_calendar_synced'])) $renderAlert('uk-alert-success', '<strong>Wiedervorlage synchronisiert.</strong> Der Eintrag in „Wenzel WeLead“ wurde aktualisiert.');
if (isset($_GET['followup_calendar_error'])) $renderAlert('uk-alert-danger', '<strong>Wiedervorlage gespeichert, Outlook jedoch nicht aktualisiert.</strong><br>'.e((string)$_GET['followup_calendar_error']));
if (isset($_GET['comment_saved'])) $renderAlert('uk-alert-success', 'Kommentar wurde gespeichert.');
if (isset($_GET['entry_edit_error'])) $renderAlert('uk-alert-danger', 'Der Verlaufseintrag konnte nicht gespeichert werden. Bitte Text und Berechtigung prüfen.');
if (($_GET['entry_error'] ?? '') === 'empty') $renderAlert('uk-alert-danger', 'Bitte einen Text für den Verlaufseintrag eingeben.');
if (isset($_GET['calendar_synced'])) $renderAlert('uk-alert-success', 'Outlook-Eintrag wurde synchronisiert.');
if (isset($_GET['calendar_recreated'])) $renderAlert('uk-alert-success', 'Outlook-Eintrag wurde neu angelegt.');
if (isset($_GET['calendar_pulled'])) {
    $pullStatus = (string)$_GET['calendar_pulled'];
    $pullText = [
        'updated' => 'Outlook-Änderungen wurden in den Lead übernommen.',
        'unchanged' => 'Der Outlook-Eintrag ist unverändert.',
        'conflict' => 'Konflikt erkannt: Der Eintrag wurde in Outlook und Wenzel geändert.',
        'deleted' => 'Der Outlook-Eintrag wurde gelöscht. Der Lead bleibt erhalten und kann neu synchronisiert werden.',
        'disabled' => 'Die Rücksynchronisierung ist deaktiviert.',
        'not_linked' => 'Der Lead ist mit keinem Outlook-Eintrag verknüpft.',
    ][$pullStatus] ?? 'Outlook-Abgleich abgeschlossen.';
    $renderAlert($pullStatus === 'conflict' || $pullStatus === 'deleted' ? 'uk-alert-warning' : 'uk-alert-success', e($pullText));
}
if (!empty($_GET['calendar_error'])) $renderAlert('uk-alert-danger', e((string)$_GET['calendar_error']));
if (isset($_GET['documents_uploaded'])) $renderAlert('uk-alert-success', (int)$_GET['documents_uploaded'].' Dokument(e) wurden hochgeladen.');
if (isset($_GET['document_deleted'])) $renderAlert('uk-alert-success', 'Dokument wurde gelöscht.');
if (!empty($_GET['document_error'])) $renderAlert('uk-alert-warning', e((string)$_GET['document_error']));
if (isset($_GET['lead_mail_sent'])) $renderAlert('uk-alert-success', 'Leaddaten und Dokumente wurden intern versendet.');
if (!empty($_GET['lead_mail_error'])) $renderAlert('uk-alert-danger', 'Interner Versand fehlgeschlagen: '.e((string)$_GET['lead_mail_error']));
if (isset($_GET['lead_external_mail_sent'])) $renderAlert('uk-alert-success', 'Die ausgewählten Lead-Dokumente wurden extern versendet.');
if (!empty($_GET['lead_external_mail_error'])) $renderAlert('uk-alert-danger', 'Externer Versand fehlgeschlagen: '.e((string)$_GET['lead_external_mail_error']));
if (isset($_GET['customer_mail_sent'])) $renderAlert('uk-alert-success', '<strong>Kundenmail versendet.</strong> Die Nachricht wurde über WeConnect gesendet und als dieser Mail-Lead erfasst.');
if ($isCustomerMailDraft) $renderAlert('uk-alert-primary', '<strong>Noch nicht versendet.</strong> Dieser Mail-Lead ist ein Entwurf. Öffnen Sie den Mail-Editor und lösen Sie den Versand dort separat aus.');
$mailImportMode = \App\Services\LeadMailMessageService::importMode((string)($_GET['import_mode'] ?? ''), true);
$mailImportModeLabel = match ($mailImportMode) {
    'eml' => 'Die vollständige Originalmail wurde als .eml-Datei übernommen.',
    'mail_only' => 'Nur der Mailtext wurde übernommen.',
    'attachments_only' => 'Nur die ausgewählten Anhänge wurden übernommen.',
    default => 'Mailtext und ausgewählte Anhänge wurden übernommen.',
};
if (isset($_GET['created_from_mail'])) $renderAlert('uk-alert-success', '<strong>Lead aus Outlook-E-Mail angelegt.</strong> '.$mailImportModeLabel);
if (isset($_GET['mail_already_imported'])) $renderAlert('uk-alert-primary', 'Diese Outlook-E-Mail wurde bereits als Lead übernommen. Der vorhandene Lead wurde geöffnet.');
if (isset($_GET['email_imported'])) $renderAlert('uk-alert-success', $mailImportMode === 'eml' ? 'Die vollständige Outlook-E-Mail wurde als .eml-Datei zum Lead hinzugefügt.' : ($mailImportMode === 'attachments_only' ? 'Outlook-Anhänge wurden zum Lead hinzugefügt.'.(((int)($_GET['attachments'] ?? 0) > 0) ? ' '.(int)$_GET['attachments'].' Anhang/Anhänge wurden gespeichert.' : '') : 'Outlook-E-Mail wurde zum Lead hinzugefügt.'.(((int)($_GET['attachments'] ?? 0) > 0) ? ' '.(int)$_GET['attachments'].' Anhang/Anhänge wurden gespeichert.' : '')));
if (isset($_GET['email_import_warning'])) $renderAlert('uk-alert-warning', e((string)$_GET['email_import_warning']));
if ($leadIsDeleted) {
    $renderAlert('uk-alert-warning', '<strong>Dieser Lead ist gelöscht.</strong><br>Gelöscht am '.e(date('d.m.Y H:i', strtotime((string)$lead['deleted_at']))).(!empty($lead['delete_reason']) ? '<br>Grund: '.e((string)$lead['delete_reason']) : ''));
}
?>
<link rel="stylesheet" href="/assets/admin/lead-detail-workspace-v1442.css?v=1444">
<link rel="stylesheet" href="/assets/admin/lead-imported-mail.css?v=1">
<link rel="stylesheet" href="/assets/admin/leads.css?v=11">
<link rel="stylesheet" href="/assets/admin/lead-detail-design-system.css?v=5">
<style>.wc-lead-presentation-choice{display:inline-flex;align-items:center;gap:6px;margin:0}.wc-lead-presentation-choice .wc-select{width:auto;min-width:190px;max-width:260px;min-height:40px}@media(max-width:760px){.wc-lead-presentation-choice{display:flex;width:100%;flex-wrap:wrap}.wc-lead-presentation-choice .wc-select,.wc-lead-presentation-choice .wc-button{width:100%;max-width:none}}</style>

<div class="w-lead-workspace">
    <section class="w-actionbar w-lead-action-surface" aria-label="Lead im Überblick">
        <div class="w-lead-action-surface__main">
            <div class="w-lead-action-surface__copy">
                <div class="w-lead-action-surface__badges">
                    <span class="w-lead-badge type"><span uk-icon="<?= e($leadTypeIcon) ?>"></span><?= e($leadTypeCaption) ?></span>
                    <span class="w-lead-badge status <?= e($statusClass) ?>"><?= e($statusLabel) ?></span>
                    <?php if ($leadIsDeleted): ?><span class="w-lead-badge status is-cancelled">Gelöscht</span><?php endif; ?>
                    <?php if ($leadParent): ?><a class="w-lead-badge relation" href="<?= e($leadUrl('/system/leads/show?id='.((int)$leadParent['id']))) ?>"><span uk-icon="link"></span> Folgelead von #<?= (int)$leadParent['id'] ?></a><?php endif; ?>
                </div>
                <h2 class="w-lead-action-surface__title">Lead im Überblick</h2>
                <div class="w-lead-action-surface__meta">
                    <span><span uk-icon="calendar"></span>Angelegt <?= e($createdAt !== '' ? date('d.m.Y H:i', strtotime($createdAt)) : '—') ?></span>
                    <span><span uk-icon="history"></span>Aktualisiert <?= e(!empty($lead['updated_at']) ? date('d.m.Y H:i', strtotime((string)$lead['updated_at'])) : '—') ?></span>
                    <span><span uk-icon="hashtag"></span>Lead #<?= (int)$leadId ?></span>
                </div>
            </div>
            <div class="w-lead-action-surface__actions">
                <?php if (!$isOfferSentSystemEvent && !$leadIsDeleted && \App\Auth\Auth::can('customers.edit')): ?>
                    <button class="wc-button wc-button--secondary js-lead-open-master-edit" type="button"><span uk-icon="pencil"></span> Stammdaten bearbeiten</button>
                <?php endif; ?>
                <?php if (!$leadIsDeleted): ?>
                    <button class="wc-button wc-button--primary js-lead-open-activity" type="button"><span uk-icon="plus-circle"></span> Aktivität erfassen</button>
                <?php endif; ?>
                <?php if ($primaryPhone !== ''): ?><a class="wc-button wc-button--secondary" href="<?= e($normalizePhoneHref($primaryPhone)) ?>"><span uk-icon="receiver"></span> Anrufen</a><?php endif; ?>
                <?php if (!$leadIsDeleted && $canWriteCustomerMail): ?><a class="wc-button wc-button--main-action" href="<?= e($customerMailActionHref) ?>"><span uk-icon="mail"></span> <?= e($customerMailActionLabel) ?></a><?php elseif ($primaryEmailHref !== ''): ?><a class="wc-button wc-button--secondary" href="<?= e($primaryEmailHref) ?>"><span uk-icon="mail"></span> E-Mail</a><?php endif; ?>
                <a class="wc-button wc-button--secondary" href="<?= e($leadUrl('/system/leads/pdf?id='.((int)$leadId))) ?>" target="_blank" rel="noopener"><span uk-icon="file-pdf"></span> PDF</a>
                <a class="wc-button wc-button--secondary" href="<?= e($leadUrl('/system/leads/pdf-with-documents?id='.((int)$leadId))) ?>" target="_blank" rel="noopener"><span uk-icon="copy"></span> PDF mit Dokumenten</a>
                <?php if (!$leadIsDeleted && $canSendLeadMail): ?><a class="wc-button wc-button--secondary" href="<?= e($leadUrl('/system/leads/send-internal?id='.((int)$leadId))) ?>"><span uk-icon="forward"></span> Intern senden</a><?php endif; ?>
                <?php if ($canSendCompanyPresentation && $companyPresentationCampaignId>0): ?><a class="wc-button wc-button--secondary" href="<?= e($companyPresentationHref) ?>"><span uk-icon="album"></span> <?= e($companyPresentationLabel) ?></a><?php elseif($canSendCompanyPresentation && !$leadIsDeleted && $contactId>0 && $contactEmailAddress!=='' && $companyPresentationTemplateOptions!==''): ?><form method="get" action="/system/newsletters/campaigns/edit" class="wc-lead-presentation-choice"><?php if($companyPresentationAccess): ?><input type="hidden" name="tenant" value="<?= $companyPresentationAccess->tenant ?>"><?php endif; ?><input type="hidden" name="preset" value="company_presentation"><input type="hidden" name="lead_id" value="<?= (int)$leadId ?>"><select class="wc-select" name="template_id" required aria-label="Vorstellungsvorlage"><?= $companyPresentationTemplateOptions ?></select><button class="wc-button wc-button--secondary" type="submit"><span uk-icon="album"></span> Unternehmensvorstellung</button></form><?php endif; ?>
                <?php if ($companyPresentationCampaignId>0 && !$leadIsDeleted && $canSendCompanyPresentation && $customerId>0 && $contactId>0 && $contactEmailAddress!=='' && $companyPresentationTemplateOptions!==''): ?><form method="post" action="/system/newsletters/company-presentation/customer" class="wc-lead-presentation-choice"><?= csrf_field() ?><?= \App\Tenancy\LeadRequestContext::formFields() ?><?= \App\Views\NewsletterViewState::fields() ?><input type="hidden" name="customer_id" value="<?= $customerId ?>"><input type="hidden" name="customer_contact_id" value="<?= $contactId ?>"><select class="wc-select" name="template_id" required aria-label="Vorstellungsvorlage"><?= $companyPresentationTemplateOptions ?></select><button class="wc-button wc-button--secondary" type="submit"><span uk-icon="plus-circle"></span> Neue Leadkampagne</button></form><?php endif; ?>
                <div class="uk-inline">
                    <button class="wc-button wc-button--secondary" type="button"><span uk-icon="more-vertical"></span> Mehr</button>
                    <div class="w-lead-more-menu" uk-dropdown="mode: click; pos: bottom-right; boundary: .w-lead-action-surface">
                        <ul class="uk-nav uk-dropdown-nav">
                            <li><a href="<?= e($leadUrl('/system/leads/pdf?id='.((int)$leadId))) ?>" target="_blank"><span uk-icon="file-pdf"></span> PDF-Bericht öffnen</a></li>
                            <li><a href="<?= e($leadUrl('/system/leads/pdf-with-documents?id='.((int)$leadId))) ?>" target="_blank"><span uk-icon="copy"></span> PDF mit Dokumenten öffnen</a></li>
                            <?php if ($canSendCompanyPresentation && $companyPresentationCampaignId>0): ?><li><a href="<?= e($companyPresentationHref) ?>"><span uk-icon="album"></span> Verknüpfte Kampagne öffnen</a></li><?php endif; ?>
                            <?php if ($companyPresentationCampaignId>0 && !$leadIsDeleted && $canSendCompanyPresentation && $customerId>0 && $contactId>0 && $contactEmailAddress!=='' && $companyPresentationTemplates): ?><li><a href="/system/customers/show?id=<?= $customerId ?>#customer-tab-leads"><span uk-icon="plus-circle"></span> Neue Leadkampagne anlegen</a></li><?php endif; ?>
                            <?php if (!$leadIsDeleted && \App\Auth\Auth::can('customers.edit')): ?><li><a href="<?= e($leadUrl('/system/leads/create?parent_lead_id='.((int)$leadId).'&type=appointment')) ?>"><span uk-icon="link"></span> Folgelead erstellen</a></li><?php endif; ?>
                            <?php if (!$leadIsDeleted && \App\Auth\Auth::can('customers.edit')): ?><li><a href="#lead-link-modal" uk-toggle><span uk-icon="git-branch"></span> Lead-Verknüpfung bearbeiten</a></li><?php endif; ?>
                            <?php if (!$leadIsDeleted && \App\Auth\Auth::can('offers.edit') && $customerId > 0): ?><li><a href="/system/offers/create?customer_id=<?= $customerId ?>&customer_contact_id=<?= $contactId ?>"><span uk-icon="file-edit"></span> Angebot anlegen</a></li><?php endif; ?>
                            <?php if (!$isOfferSentSystemEvent && !$leadIsDeleted && $leadCalendarEligible): ?>
                                <li class="uk-nav-divider"></li>
                                <?php if ($shouldOfferOutlookRecreate): ?>
                                    <li><form method="post" action="/system/leads/recreate-outlook" onsubmit="return confirm('Der Eintrag wird neu in Outlook angelegt. Fortfahren?');"><?= csrf_field() ?><?= \App\Tenancy\LeadRequestContext::formFields() ?><input type="hidden" name="id" value="<?= (int)$leadId ?>"><button type="submit"><span uk-icon="plus-circle"></span> Neu in Outlook anlegen</button></form></li>
                                <?php else: ?>
                                    <li><a href="<?= e($leadUrl('/system/leads/sync?id='.((int)$leadId))) ?>"><span uk-icon="upload"></span> Nach Outlook synchronisieren</a></li>
                                    <?php if ($outlookEventId !== ''): ?><li><a href="<?= e($leadUrl('/system/leads/pull?id='.((int)$leadId))) ?>"><span uk-icon="download"></span> Aus Outlook abgleichen</a></li><?php endif; ?>
                                <?php endif; ?>
                            <?php endif; ?>
                            <?php if (!$leadIsDeleted && !$isOfferSentSystemEvent && \App\Auth\Auth::can('customers.edit')): ?>
                                <li class="uk-nav-divider"></li>
                                <li class="danger"><form method="post" action="/system/leads/delete" onsubmit="return confirm('Lead wirklich löschen? Der Lead bleibt protokolliert.');"><?= csrf_field() ?><?= \App\Tenancy\LeadRequestContext::formFields() ?><input type="hidden" name="id" value="<?= (int)$leadId ?>"><button type="submit"><span uk-icon="trash"></span> Lead löschen</button></form></li>
                            <?php endif; ?>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="w-lead-kpis" aria-label="Lead-Kerninformationen und Kennzahlen">
        <div class="w-lead-kpi w-lead-kpi--span-2">
            <div class="w-lead-kpi-label">Unternehmen</div>
            <div class="w-lead-kpi-value"><?php if ($customerId > 0): ?><a href="/system/customers/show?id=<?= $customerId ?>"><?= e($customerName) ?></a><?php else: ?><?= e($customerName) ?><?php endif; ?></div>
            <div class="w-lead-kpi-sub"><?= e($customerAddress !== '' ? $customerAddressLabel.' · '.$customerAddress : 'Keine Adresse hinterlegt') ?></div>
        </div>
        <div class="w-lead-kpi">
            <div class="w-lead-kpi-label">Ansprechpartner</div>
            <div class="w-lead-kpi-value"<?= $leadAdditionalContactNames ? ' title="'.e(implode('; ', array_merge($contactName !== '' ? [$contactName] : [], $leadAdditionalContactNames))).'"' : '' ?>><?= e($contactName !== '' ? $contactName : 'Nicht zugeordnet') ?><?= $leadAdditionalContactNames ? ' +'.count($leadAdditionalContactNames) : '' ?></div>
            <div class="w-lead-kpi-sub"><?php if ($contactEmailHref !== '' && !$contactMeta): ?><a href="<?= e($contactEmailHref) ?>"><?= e($contactEmailAddress) ?></a><?php else: ?><?= e($contactMeta ? implode(' · ', $contactMeta) : ($contactEmail !== '' ? $contactEmail : ($contactPhone !== '' ? $contactPhone : 'Keine Kontaktdaten'))) ?><?php endif; ?></div>
        </div>
        <div class="w-lead-kpi">
            <div class="w-lead-kpi-label">Verantwortlich</div>
            <div class="w-lead-kpi-value"><?= e((string)($lead['user_name'] ?: 'Nicht zugeordnet')) ?></div>
            <div class="w-lead-kpi-sub"><?= e($sourceLabel) ?></div>
        </div>
        <div class="w-lead-kpi w-lead-kpi--span-2 <?= e($nextActionState) ?>">
            <div class="w-lead-kpi-label"><?= e($nextActionCaption) ?></div>
            <div class="w-lead-kpi-value"><?= e($nextActionText) ?></div>
            <div class="w-lead-kpi-sub"><?= $nextActionState === 'is-overdue' ? 'Überfällig' : ($nextActionState === 'is-today' ? 'Heute fällig' : ($nextActionAt !== '' ? 'Geplant' : 'Noch offen')) ?></div>
        </div>
        <div class="w-lead-kpi w-lead-kpi--span-2">
            <div class="w-lead-kpi-label">Letzte Aktivität</div>
            <div class="w-lead-kpi-value"><?= e($lastActivityAt !== '' ? date('d.m.Y H:i', strtotime($lastActivityAt)) : '—') ?></div>
            <div class="w-lead-kpi-sub"><?= count($leadEntries) ?> Verlaufseinträge · <?= count($leadDocuments) + count($leadAddressMapData['assigned'] ?? []) ?> Dokumente</div>
        </div>
    </section>

    <div class="w-lead-body">
        <main class="w-lead-main">
            <div class="w-lead-tabs wc-tabs" role="tablist" aria-label="Leadbereiche">
                <button class="w-lead-tab wc-tabs__item is-active" type="button" role="tab" aria-selected="true" tabindex="0" data-lead-tab="activity"><span uk-icon="comments"></span> Verlauf <span class="w-lead-tab-count"><?= count($leadEntries) ?></span></button>
                <button class="w-lead-tab wc-tabs__item" type="button" role="tab" aria-selected="false" tabindex="-1" data-lead-tab="details"><span uk-icon="info"></span> Details</button>
                <button class="w-lead-tab wc-tabs__item" type="button" role="tab" aria-selected="false" tabindex="-1" data-lead-tab="documents"><span uk-icon="folder"></span> Dokumente <span class="w-lead-tab-count"><?= count($leadDocuments) + count($leadAddressMapData['assigned'] ?? []) ?></span></button>
            </div>

            <section class="w-lead-panel" data-lead-panel="activity" id="lead-tab-activity">
                <?php if ($leadIsDeleted): ?>
                    <div class="w-lead-card"><div class="w-lead-empty"><strong>Lead gelöscht</strong><br>Neue Aktivitäten können nicht mehr erfasst werden.</div></div>
                <?php else: ?>
                    <div id="lead-entry-form" class="w-lead-card w-lead-composer">
                        <div class="w-lead-card-head">
                            <div><div class="w-lead-kicker">Aktivität dokumentieren</div><h2>Neuer Verlaufseintrag</h2><p>Gespräch, Rückmeldung, Vereinbarung oder nächsten Schritt direkt festhalten.</p></div>
                        </div>
                        <form method="post" action="/system/leads/show?id=<?= (int)$leadId ?>" id="leadEntryForm">
                            <?= csrf_field() ?><?= \App\Tenancy\LeadRequestContext::formFields() ?>
                            <input type="hidden" name="id" value="<?= (int)$leadId ?>">
                            <input type="hidden" name="lead_action" value="create_entry">
                            <textarea class="uk-textarea" name="entry_text" id="leadEntryText" data-editorjs="on" placeholder="Was wurde besprochen oder vereinbart?"></textarea>
                            <div id="leadEntryFeedback" class="w-small uk-margin-small-top" hidden></div>
                            <div class="w-lead-form-actions">
                                <button class="uk-button w-primary" type="submit" id="leadEntrySubmit"><span uk-icon="check"></span> Eintrag speichern</button>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>

                <div id="lead-history" class="w-lead-card">
                    <div class="w-lead-card-head">
                        <div><div class="w-lead-kicker">Chronologie</div><h2>Bearbeitungsverlauf</h2><p>Neueste Aktivität zuerst.</p></div>
                        <?php if ($leadEntries): ?><div class="w-lead-history-tools"><div class="w-lead-history-search"><span uk-icon="search"></span><input class="uk-input uk-form-small" type="search" id="leadHistorySearch" placeholder="Verlauf durchsuchen"></div></div><?php endif; ?>
                    </div>
                    <?php if ($leadEntries): ?>
                        <div class="w-lead-timeline" id="leadTimeline">
                            <?php foreach ($leadEntries as $entry):
                                $entryRaw = (string)$entry['entry_text'];
                                if (editorjs_is_json($entryRaw)) {
                                    $entryDisplayHtml = editorjs_html($entryRaw);
                                    $entryEditorValue = $entryRaw;
                                } else {
                                    $entryPlain = preg_replace('/[\t ]+\R/u', "\n", $entryRaw) ?? $entryRaw;
                                    $entryPlain = preg_replace('/\R{2,}/u', "\n", $entryPlain) ?? $entryPlain;
                                    $entryPlain = trim($entryPlain);
                                    $entryDisplayHtml = '<div class="w-editor-content">'.nl2br(e($entryPlain)).'</div>';
                                    $entryEditorValue = $entryPlain;
                                }
                                $entryId = (int)$entry['id'];
                                if (isset($leadImportedMails[$entryId])) {
                                    $entryDisplayHtml = \App\Views\LeadImportedMailRenderer::render($leadImportedMails[$entryId]);
                                }
                                $currentUid = (int)(current_user_id() ?: 0);
                                $canEditEntry = current_user_is_admin() || (int)($entry['user_id'] ?? 0) === $currentUid;
                                $canDeleteEntry = current_user_is_admin();
                                $wasEdited = !empty($entry['updated_at']) && strtotime((string)$entry['updated_at']) > strtotime((string)$entry['created_at']) + 2;
                                $searchSource = strip_tags(\App\Services\MailEditorService::plain($entryRaw).' '.(string)($entry['user_name'] ?? '').' '.\App\Services\LeadCatalogService::resultLabel((string)($entry['result_code'] ?? '')));
                                $searchText = function_exists('mb_strtolower') ? mb_strtolower($searchSource, 'UTF-8') : strtolower($searchSource);
                                $commentsForEntry = $leadEntryComments[$entryId] ?? [];
                            ?>
                                <article class="w-lead-entry" id="lead-entry-<?= $entryId ?>" data-history-search="<?= e($searchText) ?>">
                                    <div class="w-lead-entry-head">
                                        <div class="w-lead-entry-meta"><strong><?= e((string)($entry['user_name'] ?: 'System')) ?></strong> · <?= e(date('d.m.Y H:i', strtotime((string)$entry['created_at']))) ?><?= $wasEdited ? ' · bearbeitet' : '' ?></div>
                                        <div class="w-lead-entry-actions">
                                            <button type="button" class="wc-button wc-button--secondary wc-button--icon js-lead-entry-comment" aria-label="Kommentar hinzufügen" title="Kommentar hinzufügen"><span uk-icon="comment"></span></button>
                                            <?php if ($canEditEntry): ?><button type="button" class="wc-button wc-button--secondary wc-button--icon js-lead-entry-edit" aria-label="Eintrag bearbeiten" title="Eintrag bearbeiten"><span uk-icon="pencil"></span></button><?php endif; ?>
                                            <?php if ($canDeleteEntry): ?><form class="w-lead-entry-delete" method="post" action="/system/leads/show?id=<?= (int)$leadId ?>" onsubmit="return confirm('Diesen Verlaufseintrag wirklich löschen?');"><?= csrf_field() ?><?= \App\Tenancy\LeadRequestContext::formFields() ?><input type="hidden" name="id" value="<?= (int)$leadId ?>"><input type="hidden" name="lead_action" value="delete_entry"><input type="hidden" name="entry_id" value="<?= $entryId ?>"><button type="submit" class="wc-button wc-button--danger wc-button--icon" aria-label="Eintrag löschen" title="Eintrag löschen"><span uk-icon="trash"></span></button></form><?php endif; ?>
                                        </div>
                                    </div>
                                    <?php if (!empty($entry['follow_up_at'])): ?><div class="w-lead-entry-tags"><span class="w-lead-entry-tag followup"><span uk-icon="clock"></span><?= e(date('d.m.Y H:i', strtotime((string)$entry['follow_up_at']))) ?></span></div><?php endif; ?>
                                    <div class="w-lead-entry-text"><?= $entryDisplayHtml ?></div>
                                    <?php if ($commentsForEntry): ?><div class="w-lead-entry-comments"><strong>Kommentare</strong><?php foreach ($commentsForEntry as $commentRow): ?><div class="w-lead-entry-comment"><div class="w-lead-entry-comment-meta"><?= e((string)($commentRow['user_name'] ?: 'System')) ?> · <?= e(date('d.m.Y H:i', strtotime((string)$commentRow['created_at']))) ?></div><div><?= nl2br(e((string)$commentRow['comment_text'])) ?></div></div><?php endforeach; ?></div><?php endif; ?>
                                    <form class="w-lead-entry-comment-form" method="post" action="/system/leads/show?id=<?= (int)$leadId ?>"><?= csrf_field() ?><?= \App\Tenancy\LeadRequestContext::formFields() ?><input type="hidden" name="id" value="<?= (int)$leadId ?>"><input type="hidden" name="lead_action" value="add_entry_comment"><input type="hidden" name="entry_id" value="<?= $entryId ?>"><label>Kommentar</label><textarea class="uk-textarea" name="comment_text" rows="3" placeholder="Kommentar, Rückfrage oder Ergänzung" required></textarea><div class="uk-margin-small-top uk-flex uk-flex-right uk-grid-small" uk-grid><div><button type="button" class="uk-button uk-button-default uk-button-small js-lead-comment-cancel">Abbrechen</button></div><div><button type="submit" class="uk-button w-primary uk-button-small">Kommentar speichern</button></div></div></form>
                                    <?php if ($canEditEntry): ?>
                                        <form class="w-lead-entry-edit" method="post" action="/system/leads/show?id=<?= (int)$leadId ?>"><?= csrf_field() ?><?= \App\Tenancy\LeadRequestContext::formFields() ?><input type="hidden" name="id" value="<?= (int)$leadId ?>"><input type="hidden" name="lead_action" value="update_entry"><input type="hidden" name="entry_id" value="<?= $entryId ?>"><textarea class="uk-textarea" name="entry_text" data-editorjs="on" required><?= e($entryEditorValue) ?></textarea><div class="uk-margin-small-top uk-flex uk-flex-right uk-grid-small" uk-grid><div><button type="button" class="uk-button uk-button-default uk-button-small js-lead-entry-cancel">Abbrechen</button></div><div><button type="submit" class="uk-button w-primary uk-button-small">Änderung speichern</button></div></div></form>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        </div>
                        <div class="w-lead-empty" id="leadHistoryEmpty" hidden>Keine Verlaufseinträge entsprechen der Suche.</div>
                    <?php else: ?>
                        <div class="w-lead-empty">Noch keine Verlaufseinträge. Die erste Aktivität kann direkt oben erfasst werden.</div>
                    <?php endif; ?>
                </div>
            </section>

            <section class="w-lead-panel" data-lead-panel="details" id="lead-tab-details" hidden>
                <?php require __DIR__.'/lead_master_details.php'; ?>
            </section>

            <section class="w-lead-panel" data-lead-panel="documents" id="lead-documents" hidden>
                <div class="w-lead-card">
                    <div class="w-lead-card-head">
                        <div><div class="w-lead-kicker">Dateien & E-Mails</div><h2>Dokumente</h2><p>Dateien hochladen oder eine vollständige Outlook-E-Mail als .eml übernehmen.</p></div>
                        <a class="uk-button uk-button-default uk-button-small" href="<?= e($leadUrl('/system/leads/email-import?id='.((int)$leadId))) ?>"><span uk-icon="mail"></span> E-Mail hinzufügen</a>
                    </div>
                    <?php require dirname(__DIR__).'/Views/leads/address-maps.php'; ?>
                    <?php if (!$leadIsDeleted): ?><form method="post" action="/system/leads/document-upload" enctype="multipart/form-data" class="w-lead-document-upload uk-margin-bottom"><?= csrf_field() ?><?= \App\Tenancy\LeadRequestContext::formFields() ?><input type="hidden" name="lead_id" value="<?= (int)$leadId ?>"><?= \App\Admin\Ui::filePicker('documents[]', 'leadDocuments', true, '.pdf,.jpg,.jpeg,.png,.webp,.txt,.csv,.zip,.doc,.docx,.xls,.xlsx,.eml,message/rfc822', ['required' => true]) ?><button class="wc-button wc-button--primary" type="submit"><span uk-icon="upload"></span> Hochladen</button></form><?php endif; ?>
                    <?php if (!$leadDocuments): ?><div class="w-lead-empty">Noch keine Dateien hochgeladen.</div><?php else: ?><div class="w-lead-document-list"><?php foreach ($leadDocuments as $doc): ?><div class="w-lead-document"><div><div class="w-lead-document-name"><?= e((string)$doc['original_name']) ?></div><div class="w-lead-document-meta"><?= e(date('d.m.Y H:i', strtotime((string)$doc['created_at']))) ?> · <?= e((string)($doc['uploaded_by_name'] ?: 'System')) ?> · <?= e(number_format(((int)$doc['file_size']) / 1024, 1, ',', '.')) ?> KB</div></div><div class="w-lead-document-actions"><a class="wc-button wc-button--main-action wc-button--small" href="<?= e($leadUrl('/system/leads/document-download?id='.((int)$leadId).'&document_id='.((int)$doc['id']).'&disposition=inline')) ?>" target="_blank" rel="noopener" aria-label="Dokument in neuem Fenster öffnen" title="Dokument in neuem Fenster öffnen"><span uk-icon="external-link"></span> Öffnen</a><a class="wc-button wc-button--secondary wc-button--icon" href="<?= e($leadUrl('/system/leads/document-download?id='.((int)$leadId).'&document_id='.((int)$doc['id']))) ?>" aria-label="Dokument herunterladen" title="Dokument herunterladen"><span uk-icon="download"></span></a><?php if (!$leadIsDeleted): ?><form method="post" action="/system/leads/document-delete" onsubmit="return confirm('Dokument wirklich löschen?');"><?= csrf_field() ?><?= \App\Tenancy\LeadRequestContext::formFields() ?><input type="hidden" name="lead_id" value="<?= (int)$leadId ?>"><input type="hidden" name="document_id" value="<?= (int)$doc['id'] ?>"><button class="wc-button wc-button--danger wc-button--icon" type="submit" aria-label="Dokument löschen" title="Dokument löschen"><span uk-icon="trash"></span></button></form><?php endif; ?></div></div><?php endforeach; ?></div><?php endif; ?>
                </div>
            </section>
        </main>

        <aside class="w-lead-sidebar">
            <?php require dirname(__DIR__).'/Views/leads/status-form.php'; ?>

            <?php if ($leadParent || $leadChildren || (!$leadIsDeleted && \App\Auth\Auth::can('customers.edit'))): ?>
                <div class="w-lead-sidebar-card w-lead-chain-card" id="lead-chain">
                    <div class="w-lead-chain-head">
                        <div><div class="w-lead-kicker">Lead-Verknüpfung</div><h3>Lead-Kette</h3></div>
                        <?php if (!$leadIsDeleted && \App\Auth\Auth::can('customers.edit')): ?><button class="w-lead-chain-edit" type="button" uk-toggle="target: #lead-link-modal" title="Lead-Verknüpfung bearbeiten" aria-label="Lead-Verknüpfung bearbeiten"><span uk-icon="settings"></span></button><?php endif; ?>
                    </div>
                    <?php if ($leadChildren): ?>
                        <div class="w-lead-chain-section w-lead-chain-section--followup">
                            <div class="w-lead-chain-label">Folgeleads</div>
                            <?php foreach ($leadChildren as $childLead): ?>
                                <div class="w-lead-chain-row">
                                    <a class="w-lead-chain-item is-followup" href="<?= e($leadUrl('/system/leads/show?id='.((int)$childLead['id']))) ?>">
                                        <span class="w-lead-chain-icon" uk-icon="arrow-up"></span>
                                        <span class="w-lead-chain-copy"><strong><?= e((string)$childLead['subject']) ?></strong><small><?= e(\App\Services\LeadCatalogService::typeLabel((string)$childLead['lead_type_code'])) ?> · <?= e(\App\Services\LeadCatalogService::label($leadStatusLabels, (string)$childLead['status_code'])) ?> · Lead #<?= (int)$childLead['id'] ?></small></span>
                                    </a>
                                    <?php if (!$leadIsDeleted && \App\Auth\Auth::can('customers.edit')): ?>
                                        <form method="post" action="/system/leads/show?id=<?= (int)$leadId ?>" onsubmit="return confirm('Diesen Folgelead aus der Lead-Kette lösen?');">
                                            <?= csrf_field() ?><?= \App\Tenancy\LeadRequestContext::formFields() ?><input type="hidden" name="id" value="<?= (int)$leadId ?>"><input type="hidden" name="lead_action" value="unlink_child_lead"><input type="hidden" name="related_lead_id" value="<?= (int)$childLead['id'] ?>">
                                            <button class="w-lead-chain-unlink" type="submit" title="Folgelead lösen" aria-label="Folgelead lösen"><span uk-icon="close"></span></button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="w-lead-chain-empty w-lead-chain-empty--followup"><span uk-icon="arrow-up"></span><span>Noch keine Folgeleads zugeordnet.</span></div>
                    <?php endif; ?>

                    <div class="w-lead-chain-current" aria-label="Aktueller Lead">
                        <span class="w-lead-chain-current-line"></span>
                        <span class="w-lead-chain-current-pill"><span uk-icon="location"></span> Aktueller Lead #<?= (int)$leadId ?></span>
                        <span class="w-lead-chain-current-line"></span>
                    </div>

                    <?php if ($leadParent): ?>
                        <div class="w-lead-chain-section w-lead-chain-section--previous">
                            <div class="w-lead-chain-label">Voriger Lead</div>
                            <div class="w-lead-chain-row">
                                <a class="w-lead-chain-item is-parent" href="<?= e($leadUrl('/system/leads/show?id='.((int)$leadParent['id']))) ?>">
                                    <span class="w-lead-chain-icon" uk-icon="arrow-down"></span>
                                    <span class="w-lead-chain-copy"><strong><?= e((string)$leadParent['subject']) ?></strong><small><?= e(\App\Services\LeadCatalogService::typeLabel((string)$leadParent['lead_type_code'])) ?> · <?= e(\App\Services\LeadCatalogService::label($leadStatusLabels, (string)$leadParent['status_code'])) ?> · Lead #<?= (int)$leadParent['id'] ?></small></span>
                                </a>
                                <?php if (!$leadIsDeleted && \App\Auth\Auth::can('customers.edit')): ?>
                                    <form method="post" action="/system/leads/show?id=<?= (int)$leadId ?>" onsubmit="return confirm('Verknüpfung zum vorigen Lead wirklich lösen?');">
                                        <?= csrf_field() ?><?= \App\Tenancy\LeadRequestContext::formFields() ?><input type="hidden" name="id" value="<?= (int)$leadId ?>"><input type="hidden" name="lead_action" value="unlink_parent_lead">
                                        <button class="w-lead-chain-unlink" type="submit" title="Verknüpfung lösen" aria-label="Verknüpfung zum vorigen Lead lösen"><span uk-icon="close"></span></button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="w-lead-chain-empty w-lead-chain-empty--previous"><span uk-icon="arrow-down"></span><span>Noch kein voriger Lead zugeordnet.</span></div>
                    <?php endif; ?>
                    <?php if (!$leadIsDeleted && \App\Auth\Auth::can('customers.edit')): ?>
                        <div class="w-lead-chain-actions">
                            <a class="uk-button w-primary" href="<?= e($leadUrl('/system/leads/create?parent_lead_id='.((int)$leadId).'&type=appointment')) ?>"><span uk-icon="plus-circle"></span> Neuen Folgelead erstellen</a>
                            <button class="uk-button uk-button-default" type="button" uk-toggle="target: #lead-link-modal"><span uk-icon="git-branch"></span> Bestehenden Lead verknüpfen</button>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div class="w-lead-sidebar-card">
                <div class="w-lead-kicker">Kontakt</div><h3>Kunde & Ansprechpartner</h3>
                <div class="w-lead-contact-block">
                    <div class="w-lead-contact-title"><strong><?= e($customerName) ?></strong><?php if ($customerId > 0): ?><a href="/system/customers/show?id=<?= $customerId ?>">Kundenakt</a><?php endif; ?></div>
                    <?php if ($customerAddress !== ''): ?><div class="w-lead-contact-meta"><?= e($customerAddressLabel.' · '.$customerAddress) ?></div><?php endif; ?>
                    <div class="w-lead-contact-actions"><?php if ($customerPhone !== ''): ?><a href="<?= e($normalizePhoneHref($customerPhone)) ?>"><span uk-icon="receiver"></span><?= e($customerPhone) ?></a><?php endif; ?><?php if ($customerEmailHref !== ''): ?><a href="<?= e($customerEmailHref) ?>"><span uk-icon="mail"></span><?= e($customerEmailAddress) ?></a><?php endif; ?></div>
                </div>
                <div class="w-lead-contact-block">
                    <div class="w-lead-contact-title"><strong><?= e($contactName !== '' ? $contactName : 'Kein Ansprechpartner') ?></strong><?php if ($contactId > 0): ?><a href="/system/customer-contact/edit?customer_id=<?= $customerId ?>&id=<?= $contactId ?>">Öffnen</a><?php endif; ?></div>
                    <?php $primaryContactMeta = $leadAdditionalContacts && $contactName !== '' ? array_merge(['Hauptansprechpartner'], $contactMeta) : $contactMeta; ?>
                    <?php if ($primaryContactMeta): ?><div class="w-lead-contact-meta"><?= e(implode(' · ', $primaryContactMeta)) ?></div><?php endif; ?>
                    <div class="w-lead-contact-actions"><?php if ($contactPhone !== ''): ?><a href="<?= e($normalizePhoneHref($contactPhone)) ?>"><span uk-icon="receiver"></span><?= e($contactPhone) ?></a><?php endif; ?><?php if ($contactEmailHref !== ''): ?><a href="<?= e($contactEmailHref) ?>"><span uk-icon="mail"></span><?= e($contactEmailAddress) ?></a><?php endif; ?></div>
                </div>
                <?php foreach ($leadAdditionalContacts as $additionalIndex => $additionalContact): ?>
                    <?php
                    $additionalId = (int)($additionalContact['id'] ?? 0);
                    $additionalMeta = array_values(array_filter(array_unique([trim((string)($additionalContact['position'] ?? '')), trim((string)($additionalContact['department'] ?? ''))]), static fn(string $value): bool => $value !== ''));
                    $additionalPhone = trim((string)(($additionalContact['mobile'] ?? '') ?: ($additionalContact['phone'] ?? '')));
                    $additionalEmail = $normalizeEmailAddress(trim((string)($additionalContact['email'] ?? '')));
                    ?>
                <div class="w-lead-contact-block">
                    <div class="w-lead-contact-title"><strong><?= e($leadAdditionalContactNames[$additionalIndex] !== '' ? $leadAdditionalContactNames[$additionalIndex] : 'Ansprechpartner') ?></strong><?php if ($additionalId > 0): ?><a href="/system/customer-contact/edit?customer_id=<?= $customerId ?>&id=<?= $additionalId ?>">Öffnen</a><?php endif; ?></div>
                    <?php if ($additionalMeta): ?><div class="w-lead-contact-meta"><?= e(implode(' · ', $additionalMeta)) ?></div><?php endif; ?>
                    <div class="w-lead-contact-actions"><?php if ($additionalPhone !== ''): ?><a href="<?= e($normalizePhoneHref($additionalPhone)) ?>"><span uk-icon="receiver"></span><?= e($additionalPhone) ?></a><?php endif; ?><?php if ($additionalEmail !== ''): ?><a href="<?= e('mailto:'.$additionalEmail) ?>"><span uk-icon="mail"></span><?= e($additionalEmail) ?></a><?php endif; ?></div>
                </div>
                <?php endforeach; ?>
            </div>

            <div class="w-lead-sidebar-card">
                <div class="w-lead-kicker">Kontext</div><h3>Lead auf einen Blick</h3>
                <div class="w-lead-facts">
                    <div class="w-lead-fact"><div class="w-lead-fact-label">Verantwortlich</div><div class="w-lead-fact-value"><?= e((string)($lead['user_name'] ?: '—')) ?></div></div>
                    <div class="w-lead-fact"><div class="w-lead-fact-label">Angebot</div><div class="w-lead-fact-value"><?php if (!empty($lead['offer_id'])): ?><a href="/system/offers/show?id=<?= (int)$lead['offer_id'] ?>"><?= e((string)($lead['offer_number'] ?: 'Angebot öffnen')) ?></a><?php else: ?>—<?php endif; ?></div></div>
                    <div class="w-lead-fact"><div class="w-lead-fact-label">Ausschreibung</div><div class="w-lead-fact-value"><?php if (!empty($lead['tender_id'])): ?><a href="/system/tenders/show?id=<?= (int)$lead['tender_id'] ?>"><?= e((string)(($lead['tender_title'] ?? '') ?: 'Ausschreibung öffnen')) ?></a><?php else: ?>—<?php endif; ?></div></div>
                    <div class="w-lead-fact"><div class="w-lead-fact-label">Beginn</div><div class="w-lead-fact-value"><?= e(\App\Services\LeadDateService::format($lead, 'start_at')) ?></div></div>
                    <div class="w-lead-fact"><div class="w-lead-fact-label">Ort</div><div class="w-lead-fact-value"><?= e((string)(($lead['location'] ?? '') ?: '—')) ?></div></div>
                    <div class="w-lead-fact"><div class="w-lead-fact-label">Teams</div><div class="w-lead-fact-value"><?php if (!empty($lead['teams_join_url'])): ?><a href="<?= e((string)$lead['teams_join_url']) ?>" target="_blank" rel="noopener">Besprechung öffnen</a><?php elseif (!empty($lead['is_teams_meeting'])): ?>Wird bei Sync erstellt<?php else: ?>—<?php endif; ?></div></div>
                    <div class="w-lead-fact"><div class="w-lead-fact-label">Teilnehmer</div><div class="w-lead-fact-value"><?php if ($detailAttendees): ?><?php foreach ($detailAttendees as $attendee): ?><div><?= e(trim((string)($attendee['display_name'] ?? '')) ?: (string)($attendee['email'] ?? '')) ?></div><?php endforeach; ?><?php else: ?>—<?php endif; ?></div></div>
                    <div class="w-lead-fact"><div class="w-lead-fact-label">Quelle</div><div class="w-lead-fact-value"><?= e($sourceLabel) ?></div></div>
                    <div class="w-lead-fact"><div class="w-lead-fact-label">Outlook</div><div class="w-lead-fact-value"><span class="w-lead-sync-state <?= e($outlookStatus) ?>"><span class="w-lead-sync-dot"></span><?= e($outlookLabel) ?></span><?php if (!empty($lead['outlook_last_synced_at'])): ?><div class="w-small w-muted"><?= e(date('d.m.Y H:i', strtotime((string)$lead['outlook_last_synced_at']))) ?></div><?php endif; ?><?php if ($outlookSyncError !== ''): ?><div class="w-small uk-text-danger"><?= e($outlookSyncError) ?></div><?php endif; ?></div></div>
                </div>
            </div>
        </aside>
    </div>
</div>

<div id="lead-followup-appointment-modal" class="uk-modal-container w-lead-modal" uk-modal>
    <div class="uk-modal-dialog uk-modal-body">
        <button class="uk-modal-close-default" type="button" uk-close></button>
        <div class="w-lead-kicker">Folgeaktivität</div><h2 class="uk-modal-title uk-margin-remove">Folgetermin anlegen</h2><p class="w-small w-muted uk-margin-small-top">Kunde, Ansprechpartner sowie Angebots- und Ausschreibungsbezug werden automatisch übernommen.</p>
        <?php $defaultStart = date('Y-m-d\TH:i', strtotime('+1 day 09:00')); $defaultEnd = date('Y-m-d\TH:i', strtotime('+1 day 10:00')); ?>
        <form method="post" action="/system/leads/show?id=<?= (int)$leadId ?>" id="leadFollowupAppointmentForm" class="uk-margin-top">
            <?= csrf_field() ?><?= \App\Tenancy\LeadRequestContext::formFields() ?><input type="hidden" name="id" value="<?= (int)$leadId ?>"><input type="hidden" name="lead_action" value="create_followup_appointment"><input type="hidden" name="entry_id" id="leadFollowupEntryId" value="">
            <div class="uk-grid-small" uk-grid>
                <div class="uk-width-1-1"><label>Terminbezeichnung *</label><input class="uk-input" name="appointment_subject" required value="<?= e($customerName.' * Folgetermin * Termin') ?>"></div>
                <div class="uk-width-1-2@m"><label>Beginn *</label><input class="uk-input" type="datetime-local" name="appointment_start_at" id="leadFollowupStart" required value="<?= e($defaultStart) ?>"></div>
                <div class="uk-width-1-2@m"><label>Ende *</label><input class="uk-input" type="datetime-local" name="appointment_end_at" id="leadFollowupEnd" required value="<?= e($defaultEnd) ?>"></div>
                <div class="uk-width-1-2@m"><label>Kundenadresse</label><select class="uk-select" id="leadFollowupAddressPicker"><option value="">Freitext verwenden</option><?php if (!empty($followupAddressGroups) && is_array($followupAddressGroups)): ?><?php foreach ($followupAddressGroups as $addressGroup): ?><?php if (empty($addressGroup['items']) || !is_array($addressGroup['items'])) { continue; } ?><optgroup label="<?= e((string)($addressGroup['label'] ?? 'Adressen')) ?>"><?php foreach ($addressGroup['items'] as $addressOption): ?><option value="<?= e((string)$addressOption['value']) ?>"><?= e((string)$addressOption['label']) ?> · <?= e((string)$addressOption['value']) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?><?php else: ?><?php foreach ($followupAddressOptions as $addressOption): ?><option value="<?= e((string)$addressOption['value']) ?>"><?= e((string)$addressOption['label']) ?> · <?= e((string)$addressOption['value']) ?></option><?php endforeach; ?><?php endif; ?></select></div>
                <div class="uk-width-1-2@m"><label>Ort *</label><input class="uk-input" name="appointment_location" id="leadFollowupLocation" required placeholder="Adresse oder freier Ort"></div>
                <div class="uk-width-1-2@m"><label>Verantwortlich</label><select class="uk-select" name="appointment_responsible_user_id"><?php foreach (\App\Services\PersonNameService::forList($followupUsers) as $userRow): ?><option value="<?= (int)$userRow['id'] ?>"<?= (int)$userRow['id'] === (int)($lead['responsible_user_id'] ?? 0) ? ' selected' : '' ?>><?= e((string)$userRow['name']) ?></option><?php endforeach; ?></select></div>
                <div class="uk-width-1-2@m"><label>Interne Teilnehmer</label><select class="uk-select w-lead-attendee-native" name="attendee_user_ids[]" multiple size="5" data-attendee-user-select><?php foreach (\App\Services\PersonNameService::forList($followupUsers) as $userRow): ?><?php $userEmail = trim((string)($userRow['email'] ?? '')); if ($userEmail === '') { continue; } ?><option value="<?= (int)$userRow['id'] ?>"<?= in_array((int)$userRow['id'], $selectedAttendeeUsers, true) ? ' selected' : '' ?>><?= e((string)$userRow['name'].' · '.$userEmail) ?></option><?php endforeach; ?></select><div class="w-small w-muted">Per Livesuche auswählen.</div></div>
                <div class="uk-width-1-2@m"><label>Kundenkontakte</label><select class="uk-select w-lead-attendee-native" name="attendee_contact_ids[]" multiple size="5" data-attendee-contact-select data-customer-value="<?= (int)$customerId ?>"><?php foreach (\App\Services\PersonNameService::forList($leadEditContacts) as $contactRow): ?><?php $contactEmail = trim((string)($contactRow['email'] ?? '')); if ($contactEmail === '') { continue; } $contactLabel = \App\Services\PersonNameService::listLabel($contactRow); $contactCustomerId = (int)($contactRow['customer_id'] ?? 0); ?><option data-customer="<?= $contactCustomerId ?>" value="<?= (int)$contactRow['id'] ?>"<?= in_array((int)$contactRow['id'], $selectedAttendeeContacts, true) ? ' selected' : '' ?>><?= e(($contactLabel !== '' ? $contactLabel : 'Kontakt #'.(int)$contactRow['id']).' · '.$contactEmail) ?></option><?php endforeach; ?></select><div class="w-small w-muted">Nur Kontakte dieses Kunden, alphabetisch sortiert.</div></div>
                <div class="uk-width-1-1"><label>Externe Teilnehmer</label><textarea class="uk-textarea" name="external_attendees" rows="3" data-editorjs="off" data-plain-text="1" autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false" placeholder="name@firma.at oder Name &lt;name@firma.at&gt; - eine Adresse pro Zeile"><?= e(implode("\n", $externalAttendeeLines)) ?></textarea></div>
                <div class="uk-width-1-1"><label>Notiz <span class="w-muted">optional</span></label><textarea class="uk-textarea" name="appointment_note" rows="3" data-editorjs="off" placeholder="Besprechungsziel oder Vorbereitung"></textarea></div>
            </div>
            <div class="uk-margin-top uk-flex uk-flex-right uk-grid-small" uk-grid><div><button class="uk-button uk-button-default uk-modal-close" type="button">Abbrechen</button></div><div><button class="uk-button w-primary" type="submit"><span uk-icon="calendar"></span> Termin anlegen</button></div></div>
        </form>
    </div>
</div>


<?php if (!$leadIsDeleted && \App\Auth\Auth::can('customers.edit')): ?>
<div id="lead-link-modal" class="uk-modal-container w-lead-modal w-lead-link-modal" uk-modal>
    <div class="uk-modal-dialog uk-modal-body">
        <button class="uk-modal-close-default" type="button" uk-close></button>
        <div class="w-lead-kicker">Bestehende Leads zuordnen</div>
        <h2 class="uk-modal-title uk-margin-remove">Lead-Kette bearbeiten</h2>
        <p class="w-small w-muted uk-margin-small-top">Wählen Sie einen bereits vorhandenen Lead desselben Unternehmens. Ungültige Kreisverknüpfungen werden automatisch verhindert.</p>
        <?php if ($customerId < 1): ?>
            <div class="uk-alert-warning uk-margin-top" uk-alert>Bitte diesem Lead zuerst im Reiter <a href="#lead-tab-details" class="js-lead-open-master-edit">Details</a> ein Unternehmen zuordnen.</div>
        <?php else: ?>
            <div class="w-lead-link-grid uk-margin-top">
                <section class="w-lead-link-panel w-lead-link-panel--followup">
                    <div class="w-lead-link-panel-head"><span class="w-lead-link-panel-icon" uk-icon="arrow-up"></span><div><h3>Bestehenden Folgelead auswählen</h3><p>Der ausgewählte Lead wird oberhalb als nächster Schritt dieser Lead-Kette zugeordnet.</p></div></div>
                    <form method="post" action="/system/leads/show?id=<?= (int)$leadId ?>" class="js-lead-link-form" data-mode="child" data-current-id="<?= (int)$leadId ?>">
                        <?= csrf_field() ?><?= \App\Tenancy\LeadRequestContext::formFields() ?><input type="hidden" name="id" value="<?= (int)$leadId ?>"><input type="hidden" name="lead_action" value="set_child_lead"><input type="hidden" name="related_lead_id" class="js-lead-link-id" value="">
                        <label for="leadChildSearch">Lead suchen</label>
                        <div class="w-lead-link-search"><span uk-icon="search"></span><input class="uk-input js-lead-link-search" id="leadChildSearch" type="search" autocomplete="off" placeholder="Lead-ID, Betreff, Art oder Verantwortlicher …"></div>
                        <div class="w-lead-link-results js-lead-link-results" role="listbox"></div>
                        <div class="w-lead-link-selected js-lead-link-selected" hidden></div>
                        <button class="uk-button w-primary uk-width-1-1 js-lead-link-submit" type="submit" disabled><span uk-icon="link"></span> Als Folgelead zuordnen</button>
                    </form>
                </section>

                <section class="w-lead-link-panel w-lead-link-panel--previous">
                    <div class="w-lead-link-panel-head"><span class="w-lead-link-panel-icon is-parent" uk-icon="arrow-down"></span><div><h3>Vorigen Lead auswählen</h3><p>Dieser Lead wird unterhalb als Folgeschritt des ausgewählten Leads eingeordnet.</p></div></div>
                    <?php if ($leadParent): ?><div class="w-lead-link-current"><span>Aktuell</span><strong><?= e((string)$leadParent['subject']) ?></strong><small>Lead #<?= (int)$leadParent['id'] ?></small></div><?php endif; ?>
                    <form method="post" action="/system/leads/show?id=<?= (int)$leadId ?>" class="js-lead-link-form" data-mode="parent" data-current-id="<?= (int)$leadId ?>" data-current-parent-id="<?= (int)($leadParent['id'] ?? 0) ?>">
                        <?= csrf_field() ?><?= \App\Tenancy\LeadRequestContext::formFields() ?><input type="hidden" name="id" value="<?= (int)$leadId ?>"><input type="hidden" name="lead_action" value="set_parent_lead"><input type="hidden" name="related_lead_id" class="js-lead-link-id" value="">
                        <label for="leadParentSearch">Lead suchen</label>
                        <div class="w-lead-link-search"><span uk-icon="search"></span><input class="uk-input js-lead-link-search" id="leadParentSearch" type="search" autocomplete="off" placeholder="Lead-ID, Betreff, Art oder Verantwortlicher …"></div>
                        <div class="w-lead-link-results js-lead-link-results" role="listbox"></div>
                        <div class="w-lead-link-selected js-lead-link-selected" hidden></div>
                        <button class="uk-button w-primary uk-width-1-1 js-lead-link-submit" type="submit" disabled><span uk-icon="link"></span> Als vorigen Lead übernehmen</button>
                    </form>
                    <?php if ($leadParent): ?>
                        <form method="post" action="/system/leads/show?id=<?= (int)$leadId ?>" class="uk-margin-small-top" onsubmit="return confirm('Verknüpfung zum vorigen Lead wirklich lösen?');">
                            <?= csrf_field() ?><?= \App\Tenancy\LeadRequestContext::formFields() ?><input type="hidden" name="id" value="<?= (int)$leadId ?>"><input type="hidden" name="lead_action" value="unlink_parent_lead">
                            <button class="uk-button uk-button-danger uk-width-1-1" type="submit"><span uk-icon="close"></span> Vorigen Lead lösen</button>
                        </form>
                    <?php endif; ?>
                </section>
            </div>
            <div class="w-lead-link-note"><span uk-icon="info"></span><span>Hat der ausgewählte Lead bereits einen anderen vorigen Lead, wird er nach Bestätigung in diese Kette umgehängt. Alle Änderungen werden im Verlauf und Audit-Protokoll dokumentiert.</span></div>
        <?php endif; ?>
        <div class="uk-margin-top uk-flex uk-flex-right"><button class="uk-button uk-button-default uk-modal-close" type="button">Schließen</button></div>
    </div>
</div>
<?php endif; ?>

<script src="/assets/admin/lead-detail-workspace-v1442.js?v=<?= substr(hash_file('sha256', dirname(__DIR__, 2).'/public/assets/admin/lead-detail-workspace-v1442.js'),0,16) ?>" defer></script>
