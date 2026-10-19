<?php
declare(strict_types=1);
        $contentLabel = $content === 'mail' ? 'Mail' : 'Anhang';
        $targetLabel = $target === 'customer' ? 'Unternehmen' : 'Lead';
        \page_back_action($backUrl, 'Zurück zu WeMail');
        \page_start($contentLabel.' zuordnen', $contentLabel.' aus WeMail einem bestehenden '.$targetLabel.' zuordnen.');
        if (!empty($_GET['error'])) { echo '<div class="uk-alert-danger" uk-alert>'.\e((string)$_GET['error']).'</div>'; }
        echo '<div class="w-actionbar"><div><h2 class="w-card-title">'.$contentLabel.' zu bestehendem '.$targetLabel.'</h2><p class="w-card-subtitle">'.\e((string)($message['subject'] ?? '(ohne Betreff)')).'</p></div></div>';
        if ($content === 'attachments' && empty($message['hasAttachments'])) {
            echo '<div class="uk-alert-warning" uk-alert>Diese Nachricht enthält keine Anhänge.</div>';
        } else {
            echo '<form method="post" action="/mail/assign" class="uk-card uk-card-default uk-card-body w-card">'.\csrf_field().\App\Tenancy\TenantCustomerDocumentForm::fields($customerDocumentImportForm??null).'<input type="hidden" name="message_id" value="'.\e($messageId).'"><input type="hidden" name="connection_id" value="'.(int)$context['selection']['connection_id'].'"><input type="hidden" name="mailbox_id" value="'.(int)$context['selection']['mailbox_id'].'"><input type="hidden" name="folder_id" value="'.\e((string)$context['selection']['folder_id']).'"><input type="hidden" name="assign_to" value="'.\e($target).'"><input type="hidden" name="content" value="'.\e($content).'">';
            echo '<div id="weMailAssignmentPicker" data-target="'.\e($target).'" data-contact-addresses="'.\e((string)json_encode($contactAddresses??[], JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)).'"><label for="assignCompanySearch">Unternehmen suchen</label>';
            echo '<div class="uk-flex" style="gap:8px"><input class="uk-input" id="assignCompanySearch" type="search" autocomplete="off" required role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="assignCompanyResults" placeholder="Firma, Kundennummer, Ort, UID oder E-Mail …" value="'.\e((string)($selectedCustomer['name']??'')).'"><button class="uk-button uk-button-default" id="assignCompanyClear" type="button">Auswahl löschen</button></div>';
            echo '<input type="hidden" id="assignCompanyId" name="customer_id" value="'.\e((string)($selectedCustomer['id']??'')).'">';
            echo '<div id="assignCompanyResults" role="listbox" aria-label="Gefundene Unternehmen" hidden></div><p id="assignCompanyStatus" class="uk-text-meta" role="status">'.\e($matchLabel).'</p>';
            if ($target === 'lead') {
                echo '<div class="uk-margin"><label for="assignLeadSearch">Leads der Firma durchsuchen</label><input class="uk-input" id="assignLeadSearch" type="search" autocomplete="off" placeholder="Betreff oder Leadnummer …"></div>';
                echo '<label for="assignLeadId">Lead auswählen</label><select class="uk-select" id="assignLeadId" name="target_id" required><option value="">Bitte einen Lead auswählen</option>';
                if ($selectedLead) { echo '<option value="'.(int)$selectedLead['id'].'" selected>'.\e($selectedLead['name']).'</option>'; }
                echo '</select><p id="assignLeadStatus" class="uk-text-meta" role="status"></p><button class="uk-button uk-button-default uk-button-small" type="button" id="assignLeadMore" hidden>Weitere Leads laden</button>';
                echo '<div class="uk-margin"><label for="assignContactId">Ansprechpartner im Lead</label><select class="uk-select" id="assignContactId" name="customer_contact_id"><option value="">Bisherigen Ansprechpartner beibehalten</option>';
                foreach ($contactOptions??[] as $contact) { echo '<option value="'.(int)$contact['id'].'"'.((int)($selectedContactId??0)===(int)$contact['id']?' selected':'').'>'.\e($contact['name']).'</option>'; }
                echo '</select><p id="assignContactStatus" class="uk-text-meta" role="status">'.\e($contactMatchLabel??'').'</p><p class="uk-text-meta">Der ausgewählte Ansprechpartner wird beim Zuordnen im Lead hinterlegt. Ohne Auswahl bleibt die bisherige Zuordnung erhalten.</p></div>';
            } else {
                echo '<input type="hidden" id="assignCustomerTarget" name="target_id" value="'.(int)$selectedTargetId.'">';
            }
            echo '</div><noscript><p>Bitte JavaScript für die Firmen-Livesuche aktivieren.</p></noscript><div class="uk-margin-top"><button class="wc-button wc-button--primary'.($content === 'attachments' ? ' wemail-attachment-save' : '').'" type="submit">'.($content === 'mail' ? '<span uk-icon="mail"></span> Mail zuordnen' : 'Anhänge speichern').'</button></div></form>';
            echo '<script src="/assets/admin/wemail-assignment.js?v='.(string)substr(hash_file('sha256', dirname(__DIR__,3).'/public/assets/admin/wemail-assignment.js'),0,16).'" defer></script>';
        }
        \page_end();
