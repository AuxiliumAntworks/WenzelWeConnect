<?php
declare(strict_types=1);

        $selectedCustomer = (int)($input['customer_id'] ?? $query['customer_id'] ?? $match['customer_id']);
        $selectedContact = (int)($input['customer_contact_id'] ?? $match['contact_id']);
        if ($selectedContact > 0) {
            $selectedContactCustomerId = 0;
            foreach (\App\Services\PersonNameService::forList($contacts) as $contact) {
                if ((int)($contact['id'] ?? 0) === $selectedContact) {
                    $selectedContactCustomerId = (int)($contact['customer_id'] ?? 0);
                    break;
                }
            }
            if ($selectedContactCustomerId !== $selectedCustomer) {
                $selectedContact = 0;
            }
        }
        $selectedCustomerRow = null;
        foreach ($customers as $customer) {
            if ((int)($customer['id'] ?? 0) === $selectedCustomer) { $selectedCustomerRow = $customer; break; }
        }
        echo '<div class="uk-alert-primary" uk-alert><strong>Quelle:</strong> '.\e((string)$mailbox['mailbox_address']).' · '.\e((string)$sender['email']).'<br>'.\e((string)$match['label']).'</div><form method="post" id="mailLeadCreateForm" class="uk-card uk-card-default uk-card-body w-card">'.(\csrf_field().(!empty($mailContext)?\App\Tenancy\LeadRequestContext::fieldsFor($mailContext->access):'')).'<input type="hidden" name="message_id" value="'.\e($messageId).'"><input type="hidden" name="connection_id" value="'.$connectionId.'"><input type="hidden" name="mailbox_id" value="'.$mailboxId.'"><input type="hidden" name="folder_id" value="'.\e($folderId).'"><div class="uk-grid-small" uk-grid><div class="uk-width-1-2@m"><div class="w-lead-entity-field" id="mailLeadCustomerPicker"><div class="w-lead-field-label"><label for="mailLeadCustomerFilter">Unternehmen *</label><span class="w-lead-live-badge"><span uk-icon="icon: search; ratio: .65"></span> Livesuche</span></div><div class="w-lead-search-control"><span class="w-lead-search-control__icon" uk-icon="search"></span><input class="uk-input" type="search" id="mailLeadCustomerFilter" autocomplete="off" placeholder="Firmenname, Kundennummer oder Ort …" aria-autocomplete="list" aria-controls="mailLeadCustomerResults" aria-required="true"><button class="w-lead-search-clear" type="button" id="mailLeadCustomerClear" aria-label="Unternehmen entfernen"><span uk-icon="close"></span></button></div><div class="w-lead-live-results" id="mailLeadCustomerResults" role="listbox"></div><div class="w-lead-selected-value" id="mailLeadCustomerSelected" aria-live="polite"></div><select class="w-lead-hidden-select" name="customer_id" id="mailLeadCustomer" aria-hidden="true" tabindex="-1"><option value="">Bitte wählen</option>';
        if ($selectedCustomerRow) {
            echo '<option value="'.(int)$selectedCustomerRow['id'].'" data-name="'.\e((string)$selectedCustomerRow['name']).'" data-number="'.\e((string)($selectedCustomerRow['main_customer_number'] ?? '')).'" selected>'.\e((string)$selectedCustomerRow['name']).'</option>';
        }
        echo '</select><div class="w-lead-help">Mindestens zwei Zeichen eingeben und das Unternehmen aus der Trefferliste wählen.</div></div></div><div class="uk-width-1-2@m"><label>Ansprechpartner</label><select class="uk-select" name="customer_contact_id" id="mailLeadContact"><option value="">Kein Ansprechpartner</option>';
        foreach (\App\Services\PersonNameService::forList($contacts) as $contact) {
            echo '<option value="'.(int)$contact['id'].'" data-customer="'.(int)$contact['customer_id'].'"'.\selected($selectedContact, (int)$contact['id']).'>'.\e(\App\Services\PersonNameService::listLabel($contact).' · '.(string)$contact['customer_name']).'</option>';
        }
        echo '</select></div><div class="uk-width-1-2@m"><label>Verantwortlich</label><select class="uk-select" name="responsible_user_id">';
        foreach (\App\Services\PersonNameService::forList($users) as $user) {
            echo '<option value="'.(int)$user['id'].'"'.\selected($currentUserId, (int)$user['id']).'>'.\e((string)$user['name']).'</option>';
        }
        echo '</select></div><div class="uk-width-1-2@m"><label>Status</label><select class="uk-select" name="status_code">';
        foreach ($statuses as $statusCode => $statusLabel) {
            echo '<option value="'.\e($statusCode).'">'.\e($statusLabel).'</option>';
        }
        $hasAttachments = !empty($message['hasAttachments']);
        $selectedImportMode = (string)($input['import_mode'] ?? $query['import_mode'] ?? ($hasAttachments ? 'mail_with_attachments' : 'mail_only'));
        if (!in_array($selectedImportMode, ['mail_with_attachments', 'mail_only', 'attachments_only'], true)) { $selectedImportMode = $hasAttachments ? 'mail_with_attachments' : 'mail_only'; }
        if (!$hasAttachments && $selectedImportMode !== 'mail_only') { $selectedImportMode = 'mail_only'; }
        $previewText = $bodyText !== '' ? $bodyText : (string)($message['bodyPreview'] ?? '');
        if ($bodyIsHtml && trim($bodyContent) !== '') {
            $previewDocument = '<!doctype html><html><head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; img-src data: cid: https:; style-src \'unsafe-inline\'"><meta name="viewport" content="width=device-width,initial-scale=1"><style>html{background:#fff}body{box-sizing:border-box;margin:0;padding:16px;color:#222;font:14px/1.45 Arial,sans-serif;overflow-wrap:anywhere}img{max-width:100%;height:auto}table{max-width:100%}</style></head><body>'.$bodyContent.'</body></html>';
            $mailPreview = '<iframe title="HTML-Vorschau des Mailinhalts" sandbox="" referrerpolicy="no-referrer" style="display:block;width:100%;height:600px;border:1px solid #dfe3e8;border-radius:4px;background:#fff" srcdoc="'.\e($previewDocument).'"></iframe>';
        } else {
            $mailPreview = '<div class="w-mail-body uk-text-break" style="white-space:pre-wrap">'.\e($previewText).'</div>';
        }
        echo '</select></div><div class="uk-width-1-1"><label>Betreff *</label><input class="uk-input" name="subject" required value="'.\e((string)($message['subject'] ?? '')).'"></div><div class="uk-width-1-3@m"><label>Wiedervorlage</label><input class="uk-input" type="datetime-local" name="follow_up_at"></div><div class="uk-width-1-1"><fieldset><legend><strong>Was soll eingelesen werden?</strong></legend><div class="uk-grid-small uk-child-width-1-3@m" uk-grid><label><input class="uk-radio" type="radio" name="import_mode" value="mail_with_attachments"'.($selectedImportMode === 'mail_with_attachments' ? ' checked' : '').($hasAttachments ? '' : ' disabled').'> Mail mit Anhängen</label><label><input class="uk-radio" type="radio" name="import_mode" value="mail_only"'.($selectedImportMode === 'mail_only' ? ' checked' : '').'> Nur Mail</label><label><input class="uk-radio" type="radio" name="import_mode" value="attachments_only"'.($selectedImportMode === 'attachments_only' ? ' checked' : '').($hasAttachments ? '' : ' disabled').'> Nur Anhänge</label></div></fieldset></div></div><div class="uk-margin-top uk-flex uk-flex-between uk-flex-middle"><div class="w-small w-muted">Konto, Postfach, Ordner, Message-ID, Conversation-ID und Importart werden protokolliert.</div><button class="uk-button w-primary"><span uk-icon="download"></span> Lead aus E-Mail anlegen</button></div></form><div class="uk-card uk-card-default uk-card-body w-card uk-margin"><h3>Mailinhalt</h3>'.$mailPreview.'</div><script src="/assets/admin/lead-mail-create.js?v='.substr(hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/lead-mail-create.js'),0,16).'"></script>';
