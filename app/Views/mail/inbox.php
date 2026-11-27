<?php
declare(strict_types=1);
        \page_start('WeMail', 'Outlook light für WeConnect.');
        foreach (['wemail.css', 'wemail-resizable.css'] as $stylesheet) {
            $version = substr((string)hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/'.$stylesheet), 0, 12);
            echo '<link rel="stylesheet" href="/assets/admin/'.\e($stylesheet).'?v='.\e($version).'">';
        }
        echo '<div class="wemail-app" data-wemail-app>';
        if (!empty($query['mail_notice'])) { echo '<div class="wemail-flash is-success">'.\e((string)$query['mail_notice']).'</div>'; }
        if (!empty($query['mail_error'])) {
            $permissionAction = '';
            if (!empty($query['mail_write_permission'])) {
                $writeAccess = \App\Services\WeMailAccessPolicy::mailWriteAccess($selection, $mailbox);
                $returnUrl = '/mail?'.http_build_query(array_filter([
                    'connection_id'=>$connectionId ?: null,
                    'mailbox_id'=>$mailboxId ?: null,
                    'folder_id'=>$folderId !== '' ? $folderId : null,
                    'message_id'=>$selectedMessageId !== '' ? $selectedMessageId : null,
                    'q'=>$q !== '' ? $q : null,
                    'has_attachments'=>$onlyAttachments ? 1 : null,
                ], static fn($value): bool => $value !== null && $value !== ''));
                $reconnectUrl = '/system/leads/microsoft/connect?mode=renew&connection_id='.(int)$writeAccess['connection_id'].'&return='.\rawurlencode($returnUrl);
                if ((string)$writeAccess['email'] !== '') { $reconnectUrl .= '&login_hint='.\rawurlencode((string)$writeAccess['email']); }
                $permissionAction = '<a class="wc-button wc-button--secondary wc-button--small wemail-flash__action" href="'.\e($reconnectUrl).'"><span uk-icon="lock"></span> WeMail-Schreibzugriff freigeben</a>';
            }
            echo '<div class="wemail-flash is-error"><span>'.\e((string)$query['mail_error']).'</span>'.$permissionAction.'</div>';
        }
        echo '<header class="wemail-topbar"><div class="wemail-topbar__brand"><button class="wemail-icon-button" type="button" data-wemail-folders-toggle aria-controls="wemailFolders" aria-expanded="true" title="Postfach ein-/ausblenden"><span uk-icon="menu"></span></button><div><strong>WeMail</strong><span>Mail und Kundenarbeit verbunden</span></div></div><div class="wemail-topbar__search"><form method="get" action="/mail"><input type="hidden" name="connection_id" value="'.$connectionId.'"><input type="hidden" name="mailbox_id" value="'.$mailboxId.'"><input type="hidden" name="folder_id" value="'.\e($folderId).'"><span uk-icon="search"></span><input type="search" name="q" value="'.\e($q).'" placeholder="E-Mails durchsuchen"><label title="Nur Nachrichten mit Anhang"><input type="checkbox" name="has_attachments" value="1"'.($onlyAttachments ? ' checked' : '').'></label></form></div><div class="wemail-topbar__actions"><a class="wc-button wc-button--primary" href="/system/leads/send-external"><span uk-icon="pencil"></span> Neue Mail</a><a class="wc-button wc-button--ghost" href="/system" target="wenzel-weconnect"><span uk-icon="grid"></span> WeConnect</a></div></header>';
        echo '<button class="wemail-folder-backdrop" type="button" data-wemail-folders-close aria-label="Postfach schließen" hidden></button>';
        echo '<div class="wemail-workspace">';
        echo '<aside class="wemail-folders" id="wemailFolders" data-wemail-folders><div class="wemail-pane-head"><span class="wemail-pane-icon"><span uk-icon="mail"></span></span><div><strong>Postfach</strong><span>'.\e($mailboxAddress).'</span></div><button class="wemail-icon-button wemail-folders-close" type="button" data-wemail-folders-close aria-label="Postfach ausblenden"><span uk-icon="chevron-left"></span></button></div>';
        require __DIR__.'/mailbox-switcher.php';
        echo '<nav class="wemail-folder-list" aria-label="Mailordner">';
        foreach ($folders as $folder) {
            $fid = (string)($folder['id'] ?? '');
            if ($fid === '') { continue; }
            $active = $fid === $folderId;
            $folderQuery = $baseQuery + ['folder_id'=>$fid];
            $count = isset($folder['unreadItemCount']) && (int)$folder['unreadItemCount'] > 0 ? '<span>'.(int)$folder['unreadItemCount'].'</span>' : '';
            $folderLabel = trim((string)($folder['displayName'] ?? 'Ordner'));
            $folderLabel = trim((string)(preg_replace('~^Posteingang\s*/\s*~iu', '', $folderLabel) ?? $folderLabel));
            if ($folderLabel === '') { $folderLabel = 'Posteingang'; }
            echo '<a class="wemail-folder'.($active ? ' is-active' : '').'" href="/mail?'.\e(http_build_query(array_filter($folderQuery, static fn($value): bool => $value !== null && $value !== ''))).'"><span uk-icon="'.($fid === 'inbox' ? 'mail' : 'folder').'"></span><strong>'.\e($folderLabel).'</strong>'.$count.'</a>';
        }
        echo '</nav><div class="wemail-folders__foot"><a href="/system/leads/mail-accounts"><span uk-icon="settings"></span> Postfächer verwalten</a></div></aside>';
        echo '<div class="wemail-resizer" data-wemail-resizer="folders" role="separator" aria-orientation="vertical" aria-label="Breite der Ordnerspalte ändern" tabindex="0"></div>';
        $messageCountLabel = isset($pagination['total']) && $pagination['total'] !== null ? count($rows).' von '.(int)$pagination['total'].' Nachrichten' : count($rows).' Nachrichten geladen';
        echo '<section class="wemail-messages" aria-label="Nachrichten"><div class="wemail-pane-head"><div><strong>'.\e($visibleFolderName).'</strong><span>'.\e($messageCountLabel).'</span></div><a class="wemail-icon-button" href="/mail?'.\e(http_build_query(array_filter($baseQuery + ['folder_id'=>$folderId, 'refresh'=>1], static fn($value): bool => $value !== null && $value !== ''))).'" title="Aktualisieren"><span uk-icon="refresh"></span></a></div>';
        if ($error !== '') {
            echo '<div class="wemail-state is-error"><strong>Postfach nicht verfügbar</strong><span>'.\e($error).'</span></div>';
        } elseif (!$rows) {
            echo '<div class="wemail-state"><span uk-icon="mail"></span><strong>Keine Nachrichten</strong><span>In diesem Ordner wurden keine passenden E-Mails gefunden.</span></div>';
        } else {
            echo '<div class="wemail-message-list">';
            foreach ($rows as $message) {
                $messageId = (string)($message['id'] ?? '');
                $from = \App\Services\GraphMailMessageService::addressText(is_array($message['from'] ?? null) ? $message['from'] : null);
                $dt = \App\Services\GraphMailMessageService::dateToDatabase((string)($message['receivedDateTime'] ?? ''));
                $query = $baseQuery + ['folder_id'=>$folderId, 'message_id'=>$messageId, 'q'=>$q !== '' ? $q : null, 'has_attachments'=>$onlyAttachments ? 1 : null];
                $messageUrl = '/mail?'.http_build_query(array_filter($query, static fn($value): bool => $value !== null && $value !== ''));
                $messageRef = \App\Services\LeadMailMessageService::sourceReference((int)($userId ?: 0), $message, $mailboxId, $mailboxAddress);
                $messageLeadId = (int)($existing[$messageRef] ?? 0);
                $leadUrl = $messageLeadId > 0
                    ? '/system/leads/show?id='.$messageLeadId
                    : '/system/leads/mail-inbox/create?message_id='.\rawurlencode($messageId).'&connection_id='.$connectionId.'&mailbox_id='.$mailboxId.'&folder_id='.\rawurlencode($folderId);
                $assignBase = '/mail/attachments/assign?'.http_build_query($baseQuery + ['folder_id'=>$folderId, 'message_id'=>$messageId]);
                $composeBase = '/mail/compose?'.http_build_query($baseQuery + ['folder_id'=>$folderId, 'message_id'=>$messageId]);
                echo '<a class="wemail-message'.($messageId === $selectedMessageId ? ' is-active' : '').(!empty($message['isRead']) ? '' : ' is-unread').'" href="'.\e($messageUrl).'" data-wemail-message data-message-id="'.\e($messageId).'" data-message-url="'.\e($messageUrl).'" data-compose-url="'.\e($composeBase).'" data-lead-url="'.\e($leadUrl).'" data-lead-label="'.\e($messageLeadId > 0 ? 'Verknüpften Lead #'.$messageLeadId.' öffnen' : 'Lead zuordnen').'" data-has-attachments="'.(!empty($message['hasAttachments']) ? '1' : '0').'" data-attachment-customer-url="'.\e($assignBase.'&assign_to=customer').'" data-attachment-lead-url="'.\e($assignBase.'&assign_to=lead'.($messageLeadId > 0 ? '&target_id='.$messageLeadId : '')).'"><div class="wemail-message__line"><strong>'.\e($from !== '' ? $from : 'Unbekannter Absender').'</strong><span class="wemail-message__meta">'.(!empty($message['hasAttachments']) ? '<span class="wemail-message__attachment" title="Diese E-Mail enthält Anhänge" aria-label="Mit Anhängen"></span>' : '').'<time>'.\e($dt ? date('d.m. H:i', strtotime($dt)) : '').'</time></span></div><div class="wemail-message__subject">'.\e((string)($message['subject'] ?? '(ohne Betreff)')).'</div><div class="wemail-message__preview">'.\e((string)($message['bodyPreview'] ?? '')).'</div></a>';
            }
            echo '</div>';
            if ($hasNextPage && (int)$pagination['per_page'] < 1000) {
                $moreQuery = $query;
                unset($moreQuery['page'], $moreQuery['per_page'], $moreQuery['wemail']);
                $moreQuery['connection_id'] = $connectionId;
                $moreQuery['mailbox_id'] = $mailboxId;
                $moreQuery['folder_id'] = $folderId;
                $moreQuery['limit'] = min(1000, (int)$pagination['per_page'] + 25);
                echo '<div class="wemail-message-load-more"><a class="wc-button wc-button--secondary" href="/mail?'.\e(http_build_query($moreQuery)).'"><span uk-icon="chevron-down"></span> Mehr laden</a><span>Weitere 25 Nachrichten anzeigen</span></div>';
            }
        }
        echo '</section>';
        echo '<div class="wemail-resizer" data-wemail-resizer="messages" role="separator" aria-orientation="vertical" aria-label="Breite der Nachrichtenliste ändern" tabindex="0"></div>';
        echo '<main class="wemail-reader">';
        if (!$selectedMessage) {
            echo '<div class="wemail-state"><span uk-icon="file-text"></span><strong>Nachricht auswählen</strong><span>Wählen Sie links eine E-Mail aus.</span></div>';
        } else {
            $from = \App\Services\GraphMailMessageService::addressText(is_array($selectedMessage['from'] ?? null) ? $selectedMessage['from'] : null);
            $senderAddress = \App\Services\GraphMailMessageService::addressParts(is_array($selectedMessage['from'] ?? null) ? $selectedMessage['from'] : null);
            $avatarContext = $senderAvatars[(string)($senderAddress['email'] ?? '')];
            $dt = \App\Services\GraphMailMessageService::dateToDatabase((string)($selectedMessage['receivedDateTime'] ?? ''));
            $ref = \App\Services\LeadMailMessageService::sourceReference((int)($userId ?: 0), $selectedMessage, $mailboxId, $mailboxAddress);
            $leadId = (int)($existing[$ref] ?? 0);
            $leadActionQuery = ['message_id'=>$selectedMessageId, 'connection_id'=>$connectionId, 'mailbox_id'=>$mailboxId, 'folder_id'=>$folderId];
            $newLeadMailUrl = '/system/leads/mail-inbox/create?'.http_build_query($leadActionQuery + ['import_mode'=>'mail_with_attachments']);
            $newLeadAttachmentsUrl = '/system/leads/mail-inbox/create?'.http_build_query($leadActionQuery + ['import_mode'=>'attachments_only']);
            $existingLeadMailUrl = '/mail/assign?'.http_build_query($leadActionQuery + ['content'=>'mail', 'assign_to'=>'lead']);
            $existingLeadAttachmentsUrl = '/mail/assign?'.http_build_query($leadActionQuery + ['content'=>'attachments', 'assign_to'=>'lead']);
            $customerAttachmentsUrl = '/mail/assign?'.http_build_query($leadActionQuery + ['content'=>'attachments', 'assign_to'=>'customer']);
            $attachmentActionsAvailable = !empty($selectedMessage['hasAttachments']);
            // Nutzerentscheidung 26.11.2026: follow-up actions per released area and active tenant path, otherwise locked (D12).
            $leadOpen = \App\Tenancy\TenantWeMail::actionOpen('lead');
            $customerOpen = \App\Tenancy\TenantWeMail::actionOpen('customer');
            $lockedTitle = \App\Tenancy\TenantWeMail::LOCKED;
            $menuItem = static fn(bool $open, string $url, string $icon, string $label): string => $open
                ? '<a href="'.\e($url).'" role="menuitem"><span uk-icon="'.$icon.'"></span><span>'.$label.'</span></a>'
                : '<span class="is-disabled" aria-disabled="true" title="'.\e($lockedTitle).'"><span uk-icon="lock"></span><span>'.$label.'</span></span>';
            $leadMenu = '<div class="wemail-lead-action"><button class="wc-button wc-button--main-action" type="button" aria-haspopup="menu"><span uk-icon="link"></span> Lead <span uk-icon="chevron-down"></span></button><div class="wemail-lead-menu" uk-dropdown="mode: click; pos: bottom-right; offset: 8" role="menu">';
            if ($leadId > 0) { $leadMenu .= '<a class="wemail-lead-menu__current" href="/system/leads/show?id='.$leadId.'" role="menuitem"><span uk-icon="check"></span><span>Lead #'.$leadId.' öffnen</span></a><div class="wemail-lead-menu__separator"></div>'; }
            $leadMenu .= '<div class="wemail-lead-menu__label">Mail</div>'.$menuItem($leadOpen, $newLeadMailUrl, 'plus-circle', 'Neuer Lead').$menuItem($leadOpen, $existingLeadMailUrl, 'link', 'Zu bestehendem Lead').'<div class="wemail-lead-menu__separator"></div><div class="wemail-lead-menu__label">Anhang</div>';
            if ($attachmentActionsAvailable) {
                $leadMenu .= $menuItem($leadOpen, $newLeadAttachmentsUrl, 'plus-circle', 'Neuer Lead').$menuItem($leadOpen, $existingLeadAttachmentsUrl, 'link', 'Zu bestehendem Lead').$menuItem($customerOpen, $customerAttachmentsUrl, 'users', 'Zu Unternehmen');
            } else {
                $leadMenu .= '<span class="is-disabled" aria-disabled="true"><span uk-icon="plus-circle"></span><span>Neuer Lead</span></span><span class="is-disabled" aria-disabled="true"><span uk-icon="link"></span><span>Zu bestehendem Lead</span></span><span class="is-disabled" aria-disabled="true"><span uk-icon="users"></span><span>Zu Unternehmen</span></span>';
            }
            $leadMenu .= '</div></div>';
            $composeUrl = '/mail/compose?'.http_build_query($leadActionQuery);
            // Paket C-II-d d4 (decision D6): "Angebot aus Mail" also in the tenant offer mode (tenant path in MailOfferController).
            $lockedButton = static fn(string $variant, string $label): string => '<button class="wc-button wc-button--'.$variant.'" type="button" disabled title="'.\e($lockedTitle).'"><span uk-icon="lock"></span> '.$label.'</button>';
            $offerAction = \App\Auth\Auth::can('offers.edit')
                ? (\App\Tenancy\TenantWeMail::actionOpen('offer') ? '<a class="wc-button wc-button--primary" href="'.\e('/mail/offer?'.http_build_query($leadActionQuery)).'"><span uk-icon="file-edit"></span> Angebot aus Mail</a>' : $lockedButton('primary', 'Angebot aus Mail')) : '';
            $tenderOpen = \App\Tenancy\TenantWeMail::actionOpen('tender');
            $originalMailAction = !empty($resultMailAvailable) ? ($tenderOpen ? '<a class="wc-button wc-button--secondary" href="'.\e('/mail/tender-result?'.http_build_query($leadActionQuery + ['group'=>'original'])).'"><span uk-icon="link"></span> Als Originaldokument</a>' : $lockedButton('secondary', 'Als Originaldokument')) : '';
            $resultMailAction = !empty($resultMailAvailable) ? ($tenderOpen ? '<a class="wc-button wc-button--secondary" href="'.\e('/mail/tender-result?'.http_build_query($leadActionQuery)).'"><span uk-icon="link"></span> Als Ergebnisdokument</a>' : $lockedButton('secondary', 'Als Ergebnisdokument')) : '';
            echo '<div class="wemail-reader__toolbar"><a class="wc-button wc-button--secondary" href="'.\e($composeUrl.'&action=reply').'"><span uk-icon="reply"></span> Antworten</a><a class="wc-button wc-button--secondary" href="'.\e($composeUrl.'&action=reply_all').'"><span uk-icon="users"></span> Allen antworten</a><a class="wc-button wc-button--secondary" href="'.\e($composeUrl.'&action=forward').'"><span uk-icon="forward"></span> Weiterleiten</a><span class="wemail-toolbar-spacer"></span>'.$offerAction.$originalMailAction.$resultMailAction.$leadMenu.'</div>';
            $body = is_array($selectedMessage['body'] ?? null) ? $selectedMessage['body'] : [];
            $bodyContent = (string)($body['content'] ?? '');
            $bodyIsHtml = strtolower((string)($body['contentType'] ?? '')) === 'html';
            if ($bodyContent === '') { $bodyContent = (string)($selectedMessage['bodyPreview'] ?? ''); }
            if ($bodyIsHtml && $bodyContent !== '') {
                $bodyContent = \App\Services\WeMailInlineImageService::embedInlineImages($bodyContent, $inlineImages);
                $previewDocument = '<!doctype html><html><head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; img-src data: cid: https:; style-src \'unsafe-inline\'; font-src data: https:"><meta name="viewport" content="width=device-width,initial-scale=1"><base target="_blank"><style>html,body{min-height:100%;background:#fff}body{box-sizing:border-box;margin:0;padding:4px 2px;color:#222;font:14px/1.55 Arial,sans-serif;overflow-wrap:anywhere}img{max-width:100%;height:auto}table{max-width:100%}a{color:#315f00}</style></head><body>'.$bodyContent.'</body></html>';
                $messageBodyHtml = '<iframe class="wemail-reader__frame" title="Vollständiger Mailinhalt" sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox" referrerpolicy="no-referrer" srcdoc="'.\e($previewDocument).'"></iframe>';
            } else {
                $messageBodyHtml = '<div class="wemail-reader__text">'.nl2br(\e($bodyContent)).'</div>';
            }
            $attachmentsHtml = '';
            if ($messageAttachments) {
                $attachmentsHtml = '<div class="wemail-attachments"><div class="wemail-attachments__title"><strong>Anhänge</strong><span>'.count($messageAttachments).'</span></div><div class="wemail-attachments__list">';
                foreach ($messageAttachments as $attachment) {
                    $attachmentId = (string)$attachment['id'];
                    $attachmentName = trim((string)($attachment['name'] ?? 'Anhang')) ?: 'Anhang';
                    $attachmentSize = max(0, (int)($attachment['size'] ?? 0));
                    $attachmentQuery = ['connection_id'=>$connectionId, 'mailbox_id'=>$mailboxId, 'folder_id'=>$folderId, 'message_id'=>$selectedMessageId, 'attachment_id'=>$attachmentId];
                    $openUrl = '/mail/attachment?'.http_build_query($attachmentQuery + ['mode'=>'open']);
                    $downloadUrl = '/mail/attachment?'.http_build_query($attachmentQuery + ['mode'=>'download']);
                    $attachmentsHtml .= '<div class="wemail-attachment"><span class="wemail-attachment__icon" uk-icon="file-text"></span><span><strong>'.\e($attachmentName).'</strong><small>'.\e((string)($attachment['contentType'] ?? 'Datei')).($attachmentSize > 0 ? ' · '.\e(number_format($attachmentSize / 1024, 1, ',', '.')).' KB' : '').'</small></span><span class="wemail-attachment__actions"><a href="'.\e($openUrl).'" target="_blank" rel="noopener" title="Anhang öffnen" aria-label="Anhang öffnen"><span uk-icon="eye"></span></a><a href="'.\e($downloadUrl).'" title="Anhang herunterladen" aria-label="Anhang herunterladen"><span uk-icon="download"></span></a></span></div>';
                }
                $attachmentsHtml .= '</div></div>';
            } elseif ($attachmentLoadError !== '' && !empty($selectedMessage['hasAttachments'])) {
                $attachmentsHtml = '<div class="wemail-reader__warning"><strong>Anhänge konnten nicht geladen werden.</strong><span>'.\e($attachmentLoadError).'</span></div>';
            }
            echo '<article class="wemail-reader__content"><header><h1>'.\e((string)($selectedMessage['subject'] ?? '(ohne Betreff)')).'</h1><div class="wemail-reader__sender"><span class="wemail-avatar '.\e((string)$avatarContext['class']).'" title="'.\e((string)$avatarContext['label']).'" aria-label="'.\e((string)$avatarContext['label']).'"><span uk-icon="user"></span></span><div><strong>'.\e($from !== '' ? $from : 'Unbekannter Absender').'</strong><span>'.\e($dt ? date('d.m.Y H:i', strtotime($dt)) : '').' · an '.\e($mailboxAddress).'</span></div></div>'.$attachmentsHtml.'</header>'.($messageLoadError !== '' ? '<div class="wemail-reader__warning"><strong>Vollständiger Mailinhalt konnte nicht geladen werden.</strong><span>'.\e($messageLoadError).'</span></div>' : '').($inlineImageLoadError !== '' ? '<div class="wemail-reader__warning"><strong>Eingebettete Bilder konnten nicht vollständig geladen werden.</strong><span>'.\e($inlineImageLoadError).'</span></div>' : '').'<div class="wemail-reader__body">'.$messageBodyHtml.'</div></article>';
        }
        $contextFields = \csrf_field().'<input type="hidden" name="connection_id" value="'.$connectionId.'"><input type="hidden" name="mailbox_id" value="'.$mailboxId.'"><input type="hidden" name="folder_id" value="'.\e($folderId).'"><input type="hidden" name="message_id" value="" data-wemail-action-message>';
        echo '</main></div><form method="post" action="/mail/move" data-wemail-move-form hidden>'.$contextFields.'<input type="hidden" name="destination_id" value="" data-wemail-move-destination></form><form method="post" action="/mail/delete" data-wemail-delete-form hidden>'.$contextFields.'</form>';
        echo '<div class="wemail-context-menu" data-wemail-context-menu role="menu" hidden><a href="#" role="menuitem" data-wemail-context-open><span uk-icon="file-text"></span> Öffnen</a><a href="#" role="menuitem" target="_blank" rel="noopener" data-wemail-context-new><span uk-icon="push"></span> In neuem Fenster öffnen</a><div class="wemail-context-separator"></div><a href="#" role="menuitem" data-wemail-context-reply><span uk-icon="reply"></span> Antworten</a><a href="#" role="menuitem" data-wemail-context-reply-all><span uk-icon="users"></span> Allen antworten</a><a href="#" role="menuitem" data-wemail-context-forward><span uk-icon="forward"></span> Weiterleiten</a><div class="wemail-context-separator"></div><button type="button" role="menuitem" data-wemail-context-move><span uk-icon="folder"></span> Verschieben in Ordner <span class="wemail-context-chevron" uk-icon="chevron-right"></span></button><div class="wemail-context-submenu" data-wemail-context-folders data-ensure-url="/mail/folders/ensure-done" hidden>';
        foreach ($folders as $folder) {
            $destinationId = (string)($folder['id'] ?? '');
            if ($destinationId === '' || $destinationId === $folderId) { continue; }
            $destinationLabel = trim((string)($folder['displayName'] ?? 'Ordner'));
            $destinationLabel = trim((string)(preg_replace('~^Posteingang\s*/\s*~iu', '', $destinationLabel) ?? $destinationLabel)) ?: 'Posteingang';
            echo '<button type="button" role="menuitem" data-wemail-move-to="'.\e($destinationId).'"><span uk-icon="folder"></span> '.\e($destinationLabel).'</button>';
        }
        echo '</div><button class="is-danger" type="button" role="menuitem" data-wemail-context-delete><span uk-icon="trash"></span> Löschen</button><div class="wemail-context-separator"></div><a href="#" role="menuitem" data-wemail-context-attachment-customer><span uk-icon="users"></span> Anhang zu Kunde</a><a href="#" role="menuitem" data-wemail-context-attachment-lead><span uk-icon="link"></span> Anhang zu Lead</a><div class="wemail-context-separator"></div><a href="#" role="menuitem" data-wemail-context-lead><span uk-icon="link"></span> <span data-wemail-context-lead-label>Lead zuordnen</span></a></div></div><script src="/assets/admin/wemail.js?v=9"></script>';
        \page_end();
