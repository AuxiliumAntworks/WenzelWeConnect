<?php
declare(strict_types=1);
        $sourceMailTenant = (int)($tenantSourceMail['tenant'] ?? 0);
        $sourceMailBack = $targetOffer && $targetOfferId > 0;
        $sourceMailBound = $sourceMailTenant > 0 && $sourceMailBack;
        if ($sourceMailBack) \page_back_action('/system/offers/documents?id='.$targetOfferId.($sourceMailTenant > 0 ? '&tenant='.$sourceMailTenant : ''), 'Zu den Dokumenten');
        \page_start('E-Mail einlesen', $targetOffer ? 'Kundenmail auswählen und in die Angebotserfassung übernehmen.' : 'Microsoft-Konto, Postfach und Ordner auswählen und eine Nachricht als Lead übernehmen.');
        if (!empty($tenantSourceMail['notice'])) echo \App\Admin\Ui::alert($tenantSourceMail['notice'], 'warning');
        if (isset($_GET['error'])) {
            echo '<div class="uk-alert-danger" uk-alert>'.\e((string)$_GET['error']).'</div>';
        }
        if ($error !== '') {
            echo '<div class="uk-alert-warning" uk-alert><strong>Microsoft-Zugriff nicht möglich.</strong><br>'.\e($error).'<div class="uk-margin-small-top"><a class="uk-button uk-button-default uk-button-small" href="/system/leads/mail-accounts"><span uk-icon="settings"></span> Mailkonten verwalten</a></div><div class="w-small w-muted uk-margin-small-top">Lesen benötigt Mail.Read beziehungsweise Mail.Read.Shared; Verschieben und Löschen zusätzlich Mail.ReadWrite beziehungsweise Mail.ReadWrite.Shared.</div></div>';
        }
        $mailInboxReturn = '/system/leads/mail-inbox?'.http_build_query(array_filter(['target'=>$targetOffer ? $target : null, 'offer_id'=>$targetOfferId ?: null, 'customer_id'=>$requestedCustomerId ?: null, 'tenant'=>$sourceMailTenant ?: null]));
        $backUrl = $targetOfferId > 0 ? '/system/offers/documents?id='.$targetOfferId : ($targetOffer ? '/system/offers/create' : '/system/leads/create'.($requestedCustomerId > 0 ? '?customer_id='.$requestedCustomerId : ''));
        echo '<div class="w-actionbar"><div><h2 class="w-card-title">'.($targetOffer ? 'Kundenmail für Angebot auswählen' : 'Neuen Lead aus E-Mail erstellen').'</h2><p class="w-card-subtitle">Mehrere Microsoft-Konten und Shared Mailboxes können als Quelle gewählt werden.</p></div><div class="w-actions">'.($sourceMailBack ? '' : '<a class="uk-button uk-button-default" href="'.\e($backUrl).'"><span uk-icon="arrow-left"></span> '.($targetOfferId > 0 ? 'Zu den Dokumenten' : ($targetOffer ? 'Zur Angebotserfassung' : 'Zur Lead-Erfassung')).'</a>').'<a class="uk-button uk-button-default" href="/system/leads/mail-accounts"><span uk-icon="settings"></span> Mailkonten verwalten</a><a class="uk-button w-primary" href="/system/leads/microsoft/connect?mode=personal_mail&return='.\rawurlencode($mailInboxReturn).'"><span uk-icon="plus"></span> Konto verbinden</a></div></div>';
        echo \App\Views\M365MailboxRenderer::selection($selection, $folders, $q, $onlyAttachments, '/system/leads/mail-inbox', ($sourceMailTenant > 0 ? '<input type="hidden" name="tenant" value="'.$sourceMailTenant.'">' : '').'<input type="hidden" name="page" value="1"><input type="hidden" name="per_page" value="'.(int)$pagination['per_page'].'">'.($targetOffer ? '<input type="hidden" name="target" value="'.\e($target).'">' : '').($targetOfferId > 0 ? '<input type="hidden" name="offer_id" value="'.$targetOfferId.'">' : '').($requestedCustomerId > 0 ? '<input type="hidden" name="customer_id" value="'.$requestedCustomerId.'">' : ''));
        if ($connected) {
            echo $paginationHtml;
            echo '<style>.w-mail-inbox-table{table-layout:fixed}.w-mail-inbox-table th:nth-child(1){width:58%}.w-mail-inbox-table th:nth-child(2){width:150px}.w-mail-inbox-table th:nth-child(3){width:92px}.w-mail-inbox-table th:nth-child(4){width:170px}.w-mail-inbox-from{font-weight:800;color:#111429;margin-bottom:3px}.w-mail-inbox-subject{font-weight:650;color:#273044;line-height:1.35}.w-mail-inbox-preview{color:#687080;line-height:1.45;margin-top:4px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}.w-mail-inbox-date{font-weight:700;color:#273044}.w-mail-inbox-attachment{white-space:nowrap}.w-mail-inbox-actions{white-space:nowrap}</style>';
            echo '<div class="uk-card uk-card-default uk-card-body w-card"><div class="uk-flex uk-flex-between uk-flex-middle'.($sourceMailBack ? ' uk-flex-wrap' : '').'"><h3 class="uk-margin-remove">'.\e((string)$mailbox['mailbox_address']).' · '.\e($folderName).'</h3><span class="uk-label">'.count($rows).' Treffer auf dieser Seite</span></div>';
            if (!$rows) {
                echo '<div class="w-empty uk-margin-top">Keine passenden E-Mails gefunden.</div>';
            } else {
                echo '<table class="uk-table uk-table-divider uk-table-middle uk-table-small '.($sourceMailBack ? 'wc-table--responsive wc-table--auto' : 'w-mail-inbox-table').'"><thead><tr><th'.($sourceMailBack ? ' scope="col"' : '').'>Absender und E-Mail</th><th'.($sourceMailBack ? ' scope="col"' : '').'>Empfangen</th><th'.($sourceMailBack ? ' scope="col"' : '').'>Anhang</th><th'.($sourceMailBack ? ' scope="col"' : '').' class="uk-text-right">Aktion</th></tr></thead><tbody>';
                foreach ($rows as $message) {
                    $ref = \App\Services\LeadMailMessageService::sourceReference($currentUserId, $message, $mailboxId, (string)$mailbox['mailbox_address']);
                    $leadId = (int)($existing[$ref] ?? 0);
                    $from = \App\Services\GraphMailMessageService::addressText(is_array($message['from'] ?? null) ? $message['from'] : null);
                    $dt = \App\Services\GraphMailMessageService::dateToDatabase((string)($message['receivedDateTime'] ?? ''));
                    echo '<tr'.(($tenantSourceMail['selected'] ?? '') !== '' && ($tenantSourceMail['selected'] ?? '') === ($message['id'] ?? '') ? ' class="wc-record-highlight" aria-label="Ausgewählte Nachricht"' : '').'><td'.($sourceMailBack ? ' data-label="Absender und E-Mail"' : '').'><div class="w-mail-inbox-from">'.\e($from !== '' ? $from : 'Unbekannter Absender').'</div><div class="w-mail-inbox-subject">'.\e((string)($message['subject'] ?? '(ohne Betreff)')).'</div><div class="w-mail-inbox-preview">'.\e((string)($message['bodyPreview'] ?? '')).'</div></td><td'.($sourceMailBack ? ' data-label="Empfangen"' : '').'><div class="w-mail-inbox-date">'.\e($dt ? date('d.m.Y H:i', strtotime($dt)) : '—').'</div>'.(!empty($message['isRead']) ? '' : '<div class="uk-margin-small-top"><span class="uk-label">Neu</span></div>').'</td><td'.($sourceMailBack ? ' data-label="Anhang"' : '').'><span class="w-mail-inbox-attachment'.(!empty($message['hasAttachments']) ? ' has-attachment' : '').'">'.(!empty($message['hasAttachments']) ? 'Ja' : '<span class="w-muted">Nein</span>').'</span></td><td'.($sourceMailBack ? ' data-label="Aktion" class="uk-text-right"' : ' class="uk-text-right w-mail-inbox-actions"').'>';
                    if ($sourceMailBound) {
                        $sourceMessageId = (string)($message['id'] ?? '');
                        $sourceForm = $tenantSourceMail['forms'][$sourceMessageId] ?? null;
                        if (is_array($sourceForm)) {
                            echo '<form method="post" action="/system/offers/source-mail-attach?tenant='.$sourceMailTenant.'">'.\csrf_field();
                            foreach ($sourceForm + ['offer_id'=>(string)$targetOfferId, 'connection_id'=>(string)$connectionId,
                                'mailbox_id'=>(string)$mailboxId, 'folder_id'=>$folderId, 'mail_message_id'=>$sourceMessageId] as $key=>$value) {
                                echo '<input type="hidden" name="'.\e($key).'" value="'.\e($value).'">';
                            }
                            echo \App\Admin\Ui::button('Mail als Dokument speichern', '', 'primary', 'download', ['type'=>'submit', 'title'=>'Mail als Dokument speichern']).'</form>';
                        }
                        echo '</td></tr>';
                        continue;
                    }
                    if ($targetOffer) {
                        $offerMailAction = $targetOfferId > 0 ? '/system/offers/source-mail-attach?offer_id='.$targetOfferId : '/system/offers/create';
                        if ($sourceMailBack) {
                            $sourceMailUrl = $offerMailAction.'&mail_message_id='.\rawurlencode((string)($message['id'] ?? '')).'&connection_id='.$connectionId.'&mailbox_id='.$mailboxId.'&folder_id='.\rawurlencode($folderId);
                            echo \App\Admin\Ui::button('Mail als Dokument speichern', $sourceMailUrl, 'primary', 'download', ['title'=>'Mail als Dokument speichern']);
                        } else {
                        echo '<a class="uk-button w-primary uk-button-small" href="'.$offerMailAction.($targetOfferId > 0 ? '&' : '?').'mail_message_id='.\rawurlencode((string)($message['id'] ?? '')).'&connection_id='.$connectionId.'&mailbox_id='.$mailboxId.'&folder_id='.\rawurlencode($folderId).'"><span uk-icon="download"></span> '.($targetOfferId > 0 ? 'Mail als Dokument speichern' : 'Ins Angebot übernehmen').'</a>';
                        }
                        echo '</td></tr>';
                        continue;
                    }
                    if ($leadId > 0) {
                        echo '<a class="uk-button uk-button-default uk-button-small" href="/system/leads/show?id='.$leadId.'"><span uk-icon="check"></span> Bereits übernommen</a>';
                    } else {
                        echo '<a class="uk-button w-primary uk-button-small" href="/system/leads/mail-inbox/create?message_id='.\rawurlencode((string)($message['id'] ?? '')).'&connection_id='.$connectionId.'&mailbox_id='.$mailboxId.'&folder_id='.\rawurlencode($folderId).($requestedCustomerId > 0 ? '&customer_id='.$requestedCustomerId : '').'"><span uk-icon="download"></span> Als Lead übernehmen</a>';
                    }
                    echo '</td></tr>';
                }
                echo '</tbody></table>';
            }
            echo '</div>';
            echo $paginationHtml;
        }
        \page_end();
