<?php
/**
 * Inline-Bearbeitung der Lead-Stammdaten (v1441)
 * Erwartet: $lead, $leadId, $leadEditUsers, $leadEditOffers, $leadEditTenders, $leadEditAddresses,
 * $leadChainLocked, $leadTypeCaption, $statusLabel, $sourceLabel, $leadIsDeleted,
 * $isOfferSentSystemEvent, $customerName, $contactName.
 */
$canEditLeadMaster = !$leadIsDeleted && !$isOfferSentSystemEvent && \App\Auth\Auth::can('customers.edit');
$leadEditUsers = isset($leadEditUsers) && is_array($leadEditUsers) ? $leadEditUsers : [];
$leadEditContacts = isset($leadEditContacts) && is_array($leadEditContacts) ? $leadEditContacts : [];
$leadEditOffers = isset($leadEditOffers) && is_array($leadEditOffers) ? $leadEditOffers : [];
$leadEditTenders = isset($leadEditTenders) && is_array($leadEditTenders) ? $leadEditTenders : [];
$leadEditAddresses = isset($leadEditAddresses) && is_array($leadEditAddresses) ? $leadEditAddresses : [];
$leadEditCustomerAddresses = isset($leadEditCustomerAddresses) && is_array($leadEditCustomerAddresses) ? $leadEditCustomerAddresses : [];
$leadEditAddressGroups = isset($leadEditAddressGroups) && is_array($leadEditAddressGroups) ? $leadEditAddressGroups : [];
$selectedAttendeeUsers = isset($selectedAttendeeUsers) && is_array($selectedAttendeeUsers) ? $selectedAttendeeUsers : [];
$selectedAttendeeContacts = isset($selectedAttendeeContacts) && is_array($selectedAttendeeContacts) ? $selectedAttendeeContacts : [];
$externalAttendeeLines = isset($externalAttendeeLines) && is_array($externalAttendeeLines) ? $externalAttendeeLines : [];
$leadChainLocked = !empty($leadChainLocked);
$leadContactsEnabled = !empty($leadContactsEnabled);
$leadAdditionalContacts = isset($leadAdditionalContacts) && is_array($leadAdditionalContacts) ? $leadAdditionalContacts : [];
$leadContactCardMeta = static fn(array $row): string => trim(implode(' · ', array_filter([trim((string)($row['position'] ?? '')), trim((string)($row['email'] ?? '')), trim((string)(($row['mobile'] ?? '') ?: ($row['phone'] ?? '')))], static fn($value): bool => $value !== '')));
$currentCustomerId = (int)($lead['customer_id'] ?? 0);
$currentCustomerAddressId = (int)($lead['customer_address_id'] ?? 0);
$currentContactId = (int)($lead['customer_contact_id'] ?? $lead['contact_id'] ?? 0);
$currentOfferId = (int)($lead['offer_id'] ?? 0);
$currentTenderId = (int)($lead['tender_id'] ?? 0);
$leadTenderStatuses = class_exists(\App\Services\TenderCatalogService::class) ? \App\Services\TenderCatalogService::statuses(false) : [];
$currentResponsibleId = (int)($lead['responsible_user_id'] ?? 0);
$currentDescriptionText = \App\Services\LeadContentService::text($lead['description'] ?? '');
$currentResult = trim((string)($lead['result_text'] ?? ''));
$resultOptions = ['', 'kein Bedarf', 'Neuen Termin vereinbaren', 'Angebot legen', 'Auftrag erteilt'];
if ($currentResult !== '' && !in_array($currentResult, $resultOptions, true)) { $resultOptions[] = $currentResult; }
$formatLocalDateTime = static fn($value): string => !empty($value) ? date('Y-m-d\TH:i', strtotime((string)$value)) : '';
$customerMeta = trim(implode(' · ', array_filter([
    trim((string)($lead['main_customer_number'] ?? '')),
    trim((string)($lead['customer_zip'] ?? '').' '.(string)($lead['customer_city'] ?? '')),
], static fn($value): bool => $value !== '')));
$contactMetaLine = trim(implode(' · ', array_filter([
    trim((string)($lead['contact_position'] ?? '')),
    trim((string)($lead['contact_department'] ?? '')),
    trim((string)($lead['contact_email'] ?? '')),
], static fn($value): bool => $value !== '')));
?>
<?php if ((string)($lead['source'] ?? '') === 'public_request'): ?>
    <?= \App\Services\PublicRequestDetailRenderer::render($pdo, (int)$leadId) ?>
<?php endif; ?>

<div class="w-lead-card w-lead-master-card" id="lead-master-card"
     data-customer-search-url="/system/leads/customer-search"
     data-contact-search-url="/system/leads/contact-search?purpose=selection"
     data-customer-context-url="/system/leads/customer-context">
    <div class="w-lead-card-head w-lead-master-head">
        <div>
            <div class="w-lead-kicker">Stammdaten</div>
            <h2>Lead-Details</h2>
            <p>Zuordnung, Aktivität, Planung und Beschreibung zentral bearbeiten.</p>
        </div>
    </div>

    <div class="w-lead-master-view" data-lead-master-view>
        <?= (new \App\Views\ViewRenderer())->render('leads/transport-price-summary',['transportPrice'=>\App\Services\TransportPriceLeadService::forLead($pdo,(int)$leadId)]) ?>
        <div class="w-lead-master-subhead">Beschreibung und Kontext</div>
        <?php if (isset($leadSourceMail) || trim($currentDescriptionText) !== ''): ?>
            <div class="w-lead-content w-lead-master-description"><?= isset($leadSourceMail) ? \App\Views\LeadImportedMailRenderer::render($leadSourceMail) : \App\Services\LeadContentService::html($lead['description'] ?? '') ?></div>
        <?php else: ?>
            <div class="w-lead-empty w-lead-empty--compact">Für diesen Lead wurde keine zusätzliche Beschreibung hinterlegt.</div>
        <?php endif; ?>

        <div class="w-lead-master-subhead">Angebot, Ausschreibung und Ergebnis</div>
        <div class="w-lead-detail-grid w-lead-detail-grid--master">
            <div class="w-lead-detail-box"><div class="w-lead-detail-box-label">Angebot</div><div class="w-lead-detail-box-value"><?php if ($currentOfferId > 0): ?><a href="/system/offers/show?id=<?= $currentOfferId ?>"><?= e((string)($lead['offer_number'] ?: 'Angebot öffnen')) ?></a><?php else: ?>—<?php endif; ?></div></div>
            <div class="w-lead-detail-box"><div class="w-lead-detail-box-label">Ausschreibung</div><div class="w-lead-detail-box-value"><?php if ($currentTenderId > 0): ?><a href="/system/tenders/show?id=<?= $currentTenderId ?>"><?= e((string)(($lead['tender_title'] ?? '') ?: 'Ausschreibung öffnen')) ?></a><?php else: ?>—<?php endif; ?></div></div>
            <div class="w-lead-detail-box"><div class="w-lead-detail-box-label">Ergebnis</div><div class="w-lead-detail-box-value"><?= e($currentResult !== '' ? $currentResult : '—') ?></div></div>
        </div>

        <?= (new \App\Views\ViewRenderer())->render('leads/sales-potential-summary',['salesPotential'=>$leadSalesPotential??[]]) ?>
        <div class="w-lead-master-subhead">Planung</div>
        <div class="w-lead-detail-grid w-lead-detail-grid--master">
            <div class="w-lead-detail-box"><div class="w-lead-detail-box-label">Beginn</div><div class="w-lead-detail-box-value"><?= e(\App\Services\LeadDateService::format($lead, 'start_at')) ?></div></div>
            <div class="w-lead-detail-box"><div class="w-lead-detail-box-label">Ende</div><div class="w-lead-detail-box-value"><?= e(\App\Services\LeadDateService::format($lead, 'end_at')) ?></div></div>
            <div class="w-lead-detail-box"><div class="w-lead-detail-box-label">Wiedervorlage</div><div class="w-lead-detail-box-value"><?= e(\App\Services\LeadDateService::format($lead, 'follow_up_at')) ?></div></div>
            <div class="w-lead-detail-box"><div class="w-lead-detail-box-label">Ort</div><div class="w-lead-detail-box-value"><?= e((string)(($lead['location'] ?? '') ?: '—')) ?></div></div>
        </div>
    </div>

    <?php if ($canEditLeadMaster): ?>
        <?php require __DIR__.'/../Views/leads/appointment-defaults-script.php'; ?>
        <form class="w-lead-master-form" data-lead-master-form method="post" action="/system/leads/show?id=<?= (int)$leadId ?>" hidden novalidate>
            <?= csrf_field() ?><?= \App\Tenancy\LeadRequestContext::formFields() ?>
            <input type="hidden" name="id" value="<?= (int)$leadId ?>">
            <input type="hidden" name="lead_action" value="update_master_data">
            <div class="w-lead-master-validation" data-lead-master-validation hidden></div>

            <section class="w-lead-master-section">
                <div class="w-lead-master-section-head"><span uk-icon="users"></span><div><h3>Kunde und Zuordnung</h3><p>Unternehmen, Ansprechpartner, Angebot und Verantwortung.</p></div></div>
                <div class="w-lead-master-grid">
                    <div class="w-lead-master-field w-lead-master-field--full">
                        <label for="leadMasterCustomerSearch">Unternehmen *</label>
                        <div class="w-lead-master-search">
                            <span uk-icon="search"></span>
                            <input class="uk-input" id="leadMasterCustomerSearch" type="search" autocomplete="off" value="<?= e($customerName) ?>" placeholder="Firmenname, Kundennummer oder Ort …"<?= $leadChainLocked ? ' readonly aria-readonly="true"' : '' ?>>
                            <?php if (!$leadChainLocked): ?><button type="button" class="w-lead-master-clear" data-lead-master-customer-clear aria-label="Unternehmen entfernen"><span uk-icon="close"></span></button><?php endif; ?>
                        </div>
                        <input type="hidden" name="customer_id" id="leadMasterCustomerId" value="<?= $currentCustomerId ?>">
                        <div class="w-lead-master-results" id="leadMasterCustomerResults" role="listbox"></div>
                        <div class="w-lead-master-selected" id="leadMasterCustomerSelected">
                            <strong><?= e($customerName) ?></strong><span><?= e($customerMeta !== '' ? $customerMeta : 'Unternehmen ausgewählt') ?></span>
                        </div>
                        <?php if ($leadChainLocked): ?><div class="w-lead-master-note"><span uk-icon="lock"></span> Das Unternehmen ist wegen der bestehenden Lead-Kette gesperrt. Zum Ändern zuerst die Verknüpfung lösen.</div><?php endif; ?>
                    </div>

                    <div class="w-lead-master-field w-lead-master-field--full">
                        <label for="leadMasterCustomerAddress">Kundenadresse / Niederlassung</label>
                        <select class="uk-select" name="customer_address_id" id="leadMasterCustomerAddress">
                            <?php $masterHasMainAddress=false; foreach ($leadEditCustomerAddresses as $addressRow): ?>
                                <?php $addressId=(int)($addressRow['customer_address_id']??0); if($addressId===0){$masterHasMainAddress=true;} ?>
                                <option value="<?= $addressId>0?$addressId:'' ?>" data-formatted="<?= e((string)($addressRow['formatted']??$addressRow['value']??'')) ?>"<?= selected((string)$currentCustomerAddressId,(string)$addressId) ?>><?= e((string)($addressRow['label']??'Adresse').' · '.(string)($addressRow['formatted']??$addressRow['value']??'')) ?></option>
                            <?php endforeach; ?>
                            <?php if(!$masterHasMainAddress): ?><option value=""<?= selected((string)$currentCustomerAddressId,'0') ?>>Hauptadresse</option><?php endif; ?>
                        </select>
                        <div class="w-lead-master-help">Die Zuordnung bleibt unabhängig von einem Terminort am Lead gespeichert.</div>
                    </div>

                    <div class="w-lead-master-field w-lead-master-field--full">
                        <label for="leadMasterContactSearch">Ansprechpartner</label>
                        <div class="w-lead-master-search"><span uk-icon="user"></span><input class="uk-input" id="leadMasterContactSearch" type="search" autocomplete="off" value="<?= e($leadContactsEnabled ? '' : $contactName) ?>" placeholder="Name, Funktion, E-Mail oder Telefon …"><button type="button" class="w-lead-master-clear" data-lead-master-contact-clear aria-label="Ansprechpartner entfernen"><span uk-icon="close"></span></button></div>
                        <input type="hidden" name="customer_contact_id" id="leadMasterContactId" value="<?= $currentContactId ?>" data-name="<?= e($contactName) ?>" data-meta="<?= e($contactMetaLine) ?>">
                        <?php if ($leadContactsEnabled): ?><div id="leadMasterAdditionalContactInputs" hidden><input type="hidden" name="<?= e(\App\Services\LeadContactService::MARKER) ?>" value="1"><?php foreach ($leadAdditionalContacts as $additionalContactRow): ?><input type="hidden" name="<?= e(\App\Services\LeadContactService::FIELD) ?>[]" value="<?= (int)$additionalContactRow['id'] ?>" data-name="<?= e(trim((string)($additionalContactRow['first_name'] ?? '').' '.(string)($additionalContactRow['last_name'] ?? ''))) ?>" data-meta="<?= e($leadContactCardMeta($additionalContactRow)) ?>"><?php endforeach; ?></div><?php endif; ?>
                        <div class="w-lead-master-results" id="leadMasterContactResults" role="listbox"></div>
                        <div class="w-lead-master-selected" id="leadMasterContactSelected"<?= $currentContactId > 0 ? '' : ' hidden' ?>><strong><?= e($contactName) ?></strong><span><?= e($contactMetaLine !== '' ? $contactMetaLine : 'Ansprechpartner ausgewählt') ?></span></div>
                        <?php if ($leadContactsEnabled): ?><div id="leadMasterContactCards" aria-live="polite"></div><?php endif; ?>
                    </div>

                    <div class="w-lead-master-field">
                        <label for="leadMasterOffer">Angebot</label>
                        <select class="uk-select" name="offer_id" id="leadMasterOffer"><option value="">Kein Angebot</option><?php foreach ($leadEditOffers as $offerRow): ?><?php $offerLabel=trim((string)($offerRow['offer_number']??'').' · '.(string)($offerRow['title']??''),' ·'); ?><option value="<?= (int)$offerRow['id'] ?>"<?= selected((string)$currentOfferId,(string)$offerRow['id']) ?>><?= e($offerLabel !== '' ? $offerLabel : 'Angebot ohne Angebotsnummer') ?></option><?php endforeach; ?></select>
                    </div>
                    <div class="w-lead-master-field">
                        <label for="leadMasterTender">Ausschreibung</label>
                        <select class="uk-select" name="tender_id" id="leadMasterTender"><option value="">Keine Ausschreibung</option><?php foreach ($leadEditTenders as $tenderRow): ?><?php $tenderStatus=(string)($leadTenderStatuses[(string)($tenderRow['status_code']??'')]??($tenderRow['status_code']??'')); $tenderDeadline=!empty($tenderRow['submission_deadline'])?date('d.m.Y',strtotime((string)$tenderRow['submission_deadline'])):''; $tenderLabel=trim((string)($tenderRow['title']??'').($tenderStatus!==''?' · '.$tenderStatus:'').($tenderDeadline!==''?' · Frist '.$tenderDeadline:''),' ·'); ?><option value="<?= (int)$tenderRow['id'] ?>"<?= selected((string)$currentTenderId,(string)$tenderRow['id']) ?>><?= e($tenderLabel !== '' ? $tenderLabel : 'Ausschreibung #'.(int)$tenderRow['id']) ?></option><?php endforeach; ?></select>
                    </div>
                    <div class="w-lead-master-field">
                        <label for="leadMasterResponsible">Verantwortlicher User *</label>
                        <select class="uk-select" name="responsible_user_id" id="leadMasterResponsible"><?php foreach (\App\Services\PersonNameService::forList($leadEditUsers) as $userRow): ?><option value="<?= (int)$userRow['id'] ?>"<?= selected((string)$currentResponsibleId,(string)$userRow['id']) ?>><?= e((string)$userRow['name']) ?></option><?php endforeach; ?></select>
                    </div>
                </div>
            </section>

            <section class="w-lead-master-section">
                <div class="w-lead-master-section-head"><span uk-icon="comments"></span><div><h3>Aktivität</h3><p>Leadart, Betreff, Status und Ergebnis.</p></div></div>
                <div class="w-lead-master-grid">
                    <div class="w-lead-master-field"><label for="leadMasterType">Leadart *</label><select class="uk-select" name="lead_type_code" id="leadMasterType"><?php foreach (\App\Services\LeadCatalogService::types() as $code=>$label): ?><option value="<?= e($code) ?>"<?= selected((string)$lead['lead_type_code'],(string)$code) ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
                    <div class="w-lead-master-field"><label for="leadMasterStatus">Status *</label><select class="uk-select" name="status_code" id="leadMasterStatus"><?php foreach ($leadStatusOptions as $code=>$label): ?><option value="<?= e($code) ?>"<?= selected((string)$lead['status_code'],(string)$code) ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
                    <div class="w-lead-master-field w-lead-master-field--full"><label for="leadMasterSubject">Betreff *</label><input class="uk-input" name="subject" id="leadMasterSubject" value="<?= e((string)$lead['subject']) ?>" maxlength="255"></div>
                    <div class="w-lead-master-field w-lead-master-field--full"><label for="leadMasterResult">Ergebnis</label><select class="uk-select" name="result_text" id="leadMasterResult"><?php foreach ($resultOptions as $option): ?><option value="<?= e($option) ?>"<?= selected($currentResult,$option) ?>><?= e($option !== '' ? $option : 'Kein Ergebnis ausgewählt') ?></option><?php endforeach; ?></select></div>
                </div>
            </section>

            <?= (new \App\Views\ViewRenderer())->render('leads/sales-potential-fields',['salesPotential'=>$leadSalesPotential??[],'prefix'=>'leadMasterSales']) ?>
            <?= (new \App\Views\ViewRenderer())->render('leads/report-options',['reportOptions'=>$leadReportOptions??[],'prefix'=>'leadMasterReport']) ?>
            <section class="w-lead-master-section">
                <div class="w-lead-master-section-head"><span uk-icon="clock"></span><div><h3>Planung</h3><p>Zeit, Wiedervorlage und Terminort.</p></div></div>
                <div class="w-lead-master-grid">
                    <div class="w-lead-master-field"><label for="leadMasterStart">Beginn</label><input class="uk-input" type="datetime-local" name="start_at" id="leadMasterStart" value="<?= e($formatLocalDateTime($lead['start_at'] ?? null)) ?>"></div>
                    <div class="w-lead-master-field"><label for="leadMasterEnd">Ende</label><input class="uk-input" type="datetime-local" name="end_at" id="leadMasterEnd" value="<?= e($formatLocalDateTime($lead['end_at'] ?? null)) ?>"></div>
                    <div class="w-lead-master-field w-lead-master-field--full" data-lead-master-followup><label for="leadMasterFollowup">Wiedervorlage</label><input class="uk-input" type="datetime-local" name="follow_up_at" id="leadMasterFollowup" value="<?= e($formatLocalDateTime($lead['follow_up_at'] ?? null)) ?>"></div>
                    <div class="w-lead-master-field w-lead-master-field--full" data-lead-master-location>
                        <label for="leadMasterLocation">Terminort / Adresse</label>
                        <div class="w-lead-master-location-grid"><select class="uk-select" id="leadMasterAddressPicker"><option value="">Freitext verwenden</option><?php if ($leadEditAddressGroups): ?><?php foreach ($leadEditAddressGroups as $addressGroup): ?><?php if (empty($addressGroup['items']) || !is_array($addressGroup['items'])) { continue; } ?><optgroup label="<?= e((string)($addressGroup['label'] ?? 'Adressen')) ?>"><?php foreach ($addressGroup['items'] as $address): ?><option value="<?= e((string)$address['value']) ?>"><?= e((string)$address['label'].' · '.(string)$address['value']) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?><?php else: ?><?php foreach ($leadEditAddresses as $address): ?><option value="<?= e((string)$address['value']) ?>"><?= e((string)$address['label'].' · '.(string)$address['value']) ?></option><?php endforeach; ?><?php endif; ?></select><input class="uk-input" name="location" id="leadMasterLocation" value="<?= e((string)($lead['location'] ?? '')) ?>" placeholder="Adresse auswählen oder freien Ort eingeben"></div>
                        <label class="w-lead-master-check"><input class="uk-checkbox" type="checkbox" name="is_teams_meeting" id="leadMasterTeams" value="1"<?= !empty($lead['is_teams_meeting']) ? ' checked' : '' ?>> Microsoft-Teams-Besprechung</label>
                    </div>
                </div>
            </section>

            <section class="w-lead-master-section" data-lead-master-attendees>
                <div class="w-lead-master-section-head"><span uk-icon="users"></span><div><h3>Teilnehmer</h3><p>Interne, Kundenkontakte und externe E-Mail-Adressen für Outlook-Termine.</p></div></div>
                <div class="w-lead-master-grid">
                    <div class="w-lead-master-field">
                        <label>Interne Teilnehmer</label>
                        <select class="uk-select w-lead-attendee-native" name="attendee_user_ids[]" multiple size="6" data-attendee-user-select>
                            <?php foreach (\App\Services\PersonNameService::forList($leadEditUsers) as $userRow): ?><?php $userEmail = trim((string)($userRow['email'] ?? '')); if ($userEmail === '') { continue; } ?>
                                <option value="<?= (int)$userRow['id'] ?>"<?= in_array((int)$userRow['id'], $selectedAttendeeUsers, true) ? ' selected' : '' ?>><?= e((string)$userRow['name'].' · '.$userEmail) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="w-lead-master-help">Mehrfachauswahl mit Strg bzw. Cmd.</div>
                    </div>
                    <div class="w-lead-master-field">
                        <label>Kundenkontakte</label>
                        <select class="uk-select w-lead-attendee-native" name="attendee_contact_ids[]" multiple size="6" data-attendee-contact-select data-customer-input="leadMasterCustomerId">
                            <?php foreach (\App\Services\PersonNameService::forList($leadEditContacts) as $contactRow): ?><?php $contactEmail = trim((string)($contactRow['email'] ?? '')); if ($contactEmail === '') { continue; } $contactLabel = \App\Services\PersonNameService::listLabel($contactRow); $contactCustomerId = (int)($contactRow['customer_id'] ?? 0); ?>
                                <option data-customer="<?= $contactCustomerId ?>" value="<?= (int)$contactRow['id'] ?>"<?= in_array((int)$contactRow['id'], $selectedAttendeeContacts, true) ? ' selected' : '' ?>><?= e(($contactLabel !== '' ? $contactLabel : 'Kontakt #'.(int)$contactRow['id']).' · '.$contactEmail) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="w-lead-master-help">Es werden nur Kontakte des gewählten Kunden angezeigt.</div>
                    </div>
                    <div class="w-lead-master-field w-lead-master-field--full">
                        <label>Externe Teilnehmer</label>
                        <textarea class="uk-textarea" name="external_attendees" rows="3" data-editorjs="off" data-plain-text="1" autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false" placeholder="name@firma.at oder Name &lt;name@firma.at&gt; - eine Adresse pro Zeile"><?= e(implode("\n", $externalAttendeeLines)) ?></textarea>
                        <div class="w-lead-master-help">Semikolon wird ebenfalls als Trennzeichen akzeptiert.</div>
                    </div>
                </div>
            </section>

            <section class="w-lead-master-section">
                <div class="w-lead-master-section-head"><span uk-icon="file-text"></span><div><h3>Beschreibung und Kontext</h3><p>Bedarf, Gesprächsinhalt, Vereinbarung und nächste Schritte.</p></div></div>
                <div class="w-lead-master-field w-lead-master-field--full"><label for="leadMasterDescription">Beschreibung</label><textarea class="uk-textarea" name="description" id="leadMasterDescription" rows="7" data-editorjs="off" data-plain-text="1"><?= e($currentDescriptionText) ?></textarea></div>
            </section>

            <div class="w-lead-master-actions">
                <button class="uk-button uk-button-default js-lead-master-cancel" type="button"><span uk-icon="close"></span> Abbrechen</button>
                <button class="uk-button w-primary" type="submit"><span uk-icon="check"></span> Stammdaten speichern</button>
            </div>
        </form>
    <?php endif; ?>
</div>
