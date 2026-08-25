<?php

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use RuntimeException;
use Throwable;

final class LeadMailInboxController extends AbstractController
{
    public function wemail(): string
    {
        $_GET['wemail'] = '1';
        return $this->index();
    }

    public function index(): string
    {
        $weMailPath = (string)(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '');
        $isWeMail = !empty($_GET['wemail']) || in_array($weMailPath, ['/mail', '/admin/wemail'], true);
        $context = $this->context();
        $pdo = $context['pdo'];
        $currentUserId = $context['user_id'];
        $selection = $context['selection'];
        $connectionId = (int)$selection['connection_id'];
        $mailboxId = (int)$selection['mailbox_id'];
        $folderId = (string)$selection['folder_id'];
        $mailbox = $selection['mailbox'];
        $requestedCustomerId = max(0, (int)($_GET['customer_id'] ?? 0));
        $target = (string)($_GET['target'] ?? '');
        $targetOffer = in_array($target, ['offer', 'offer_document'], true);
        $targetOfferId = $target === 'offer_document' ? max(0, (int)($_GET['offer_id'] ?? 0)) : 0;

        $q = trim((string)($_GET['q'] ?? ''));
        $onlyAttachments = !empty($_GET['has_attachments']);
        $pagination = $this->paginationState();
        $rows = [];
        $error = '';
        $connected = false;
        $folders = [];
        $folderName = 'Posteingang';
        $hasNextPage = false;
        $folderTotal = null;

        try {
            if (!$mailbox) {
                throw new RuntimeException('Noch kein lesbares Microsoft-Postfach eingerichtet.');
            }
            $access = \wenzel_m365_mail_access_token($pdo, $currentUserId, $connectionId);
            $folders = \wenzel_m365_mail_folders($pdo, $currentUserId, $mailbox);
            $folderValid = false;
            foreach ($folders as $folder) {
                if ((string)$folder['id'] === $folderId) {
                    $folderValid = true;
                    $folderName = (string)($folder['displayName'] ?? $folderName);
                    $folderTotal = isset($folder['totalItemCount']) ? max(0, (int)$folder['totalItemCount']) : null;
                    break;
                }
            }
            if (!$folderValid && $folders) {
                $folderId = (string)$folders[0]['id'];
                $folderName = (string)($folders[0]['displayName'] ?? 'Posteingang');
                $folderTotal = isset($folders[0]['totalItemCount']) ? max(0, (int)$folders[0]['totalItemCount']) : null;
            }
            $connected = true;
            if ($q === '' && !$onlyAttachments && $folderTotal !== null) {
                $pagination['total'] = $folderTotal;
                $pagination['pages'] = max(1, (int)ceil($folderTotal / (int)$pagination['per_page']));
                if ((int)$pagination['page'] > (int)$pagination['pages']) {
                    $pagination['page'] = (int)$pagination['pages'];
                    $pagination['offset'] = ((int)$pagination['page'] - 1) * (int)$pagination['per_page'];
                }
            }
            $select = 'id,internetMessageId,conversationId,subject,from,toRecipients,receivedDateTime,bodyPreview,hasAttachments,isRead';
            $base = \wenzel_m365_mailbox_graph_base($mailbox);
            $top = (int)$pagination['per_page'] + 1;
            $skip = (int)$pagination['offset'];
            if ($q !== '') {
                $safe = str_replace('"', '', $q);
                $url = $base.'/messages?%24search='.\rawurlencode('"'.$safe.'"').'&%24top='.$top.'&%24select='.\rawurlencode($select).($skip > 0 ? '&%24skip='.$skip : '');
            } else {
                $url = $base.'/mailFolders/'.\rawurlencode($folderId).'/messages?%24top='.$top.'&%24orderby=receivedDateTime%20desc&%24select='.\rawurlencode($select).($skip > 0 ? '&%24skip='.$skip : '');
            }
            $result = \wenzel_graph_request('GET', $url, $access);
            foreach (($result['value'] ?? []) as $message) {
                if ($onlyAttachments && empty($message['hasAttachments'])) {
                    continue;
                }
                $rows[] = $message;
            }
            if (isset($pagination['total'], $pagination['pages'])) {
                $hasNextPage = (int)$pagination['page'] < (int)$pagination['pages'];
                if (count($rows) > (int)$pagination['per_page']) {
                    $rows = array_slice($rows, 0, (int)$pagination['per_page']);
                }
            } elseif (count($rows) > (int)$pagination['per_page']) {
                $hasNextPage = true;
                $rows = array_slice($rows, 0, (int)$pagination['per_page']);
            } elseif (!empty($result['@odata.nextLink'])) {
                $hasNextPage = true;
            }
            \wenzel_m365_mail_save_last_selection($pdo, $currentUserId, $connectionId, $mailboxId, $folderId, $folderName);
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }

        $selection['folder_id'] = $folderId;
        $existing = $targetOffer ? [] : $this->existingLeadMap($pdo, $rows, $currentUserId, $mailboxId, $mailbox);

        if ($isWeMail) {
            return $this->renderWeMailSurface($selection, $folders, $rows, $existing, $connectionId, $mailboxId, $folderId, $folderName, $mailbox, $q, $onlyAttachments, $error);
        }

        ob_start();
        \page_start('E-Mail einlesen', $targetOffer ? 'Kundenmail auswählen und in die Angebotserfassung übernehmen.' : 'Microsoft-Konto, Postfach und Ordner auswählen und eine Nachricht als Lead übernehmen.');
        if (isset($_GET['error'])) {
            echo '<div class="uk-alert-danger" uk-alert>'.\e((string)$_GET['error']).'</div>';
        }
        if ($error !== '') {
            echo '<div class="uk-alert-warning" uk-alert><strong>Microsoft-Zugriff nicht möglich.</strong><br>'.\e($error).'<div class="uk-margin-small-top"><a class="uk-button uk-button-default uk-button-small" href="/admin/leads/mail-accounts"><span uk-icon="settings"></span> Mailkonten verwalten</a></div><div class="w-small w-muted uk-margin-small-top">Für persönliche Postfächer wird Mail.Read, für Shared Mailboxes Mail.Read.Shared benötigt.</div></div>';
        }
        $mailInboxReturn = '/admin/leads/mail-inbox?'.http_build_query(array_filter(['target'=>$targetOffer ? $target : null, 'offer_id'=>$targetOfferId ?: null, 'customer_id'=>$requestedCustomerId ?: null]));
        $backUrl = $targetOfferId > 0 ? '/admin/offers/documents?id='.$targetOfferId : ($targetOffer ? '/admin/offers/create' : '/admin/leads/create'.($requestedCustomerId > 0 ? '?customer_id='.$requestedCustomerId : ''));
        echo '<div class="w-actionbar"><div><h2 class="w-card-title">'.($targetOffer ? 'Kundenmail für Angebot auswählen' : 'Neuen Lead aus E-Mail erstellen').'</h2><p class="w-card-subtitle">Mehrere Microsoft-Konten und Shared Mailboxes können als Quelle gewählt werden.</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="'.\e($backUrl).'"><span uk-icon="arrow-left"></span> '.($targetOfferId > 0 ? 'Zu den Dokumenten' : ($targetOffer ? 'Zur Angebotserfassung' : 'Zur Lead-Erfassung')).'</a><a class="uk-button uk-button-default" href="/admin/leads/mail-accounts"><span uk-icon="settings"></span> Mailkonten verwalten</a><a class="uk-button w-primary" href="/admin/leads/microsoft/connect?mode=personal_mail&return='.\rawurlencode($mailInboxReturn).'"><span uk-icon="plus"></span> Konto verbinden</a></div></div>';
        echo \wenzel_m365_mail_render_selection($selection, $folders, $q, $onlyAttachments, '/admin/leads/mail-inbox', '<input type="hidden" name="page" value="1"><input type="hidden" name="per_page" value="'.(int)$pagination['per_page'].'">'.($targetOffer ? '<input type="hidden" name="target" value="'.\e($target).'">' : '').($targetOfferId > 0 ? '<input type="hidden" name="offer_id" value="'.$targetOfferId.'">' : '').($requestedCustomerId > 0 ? '<input type="hidden" name="customer_id" value="'.$requestedCustomerId.'">' : ''));
        if ($connected) {
            echo $this->paginationControls($pagination, $hasNextPage);
            echo '<style>.w-mail-inbox-table{table-layout:fixed}.w-mail-inbox-table th:nth-child(1){width:58%}.w-mail-inbox-table th:nth-child(2){width:150px}.w-mail-inbox-table th:nth-child(3){width:92px}.w-mail-inbox-table th:nth-child(4){width:170px}.w-mail-inbox-from{font-weight:800;color:#111429;margin-bottom:3px}.w-mail-inbox-subject{font-weight:650;color:#273044;line-height:1.35}.w-mail-inbox-preview{color:#687080;line-height:1.45;margin-top:4px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}.w-mail-inbox-date{font-weight:700;color:#273044}.w-mail-inbox-attachment{white-space:nowrap}.w-mail-inbox-actions{white-space:nowrap}</style>';
            echo '<div class="uk-card uk-card-default uk-card-body w-card"><div class="uk-flex uk-flex-between uk-flex-middle"><h3 class="uk-margin-remove">'.\e((string)$mailbox['mailbox_address']).' · '.\e($folderName).'</h3><span class="uk-label">'.count($rows).' Treffer auf dieser Seite</span></div>';
            if (!$rows) {
                echo '<div class="w-empty uk-margin-top">Keine passenden E-Mails gefunden.</div>';
            } else {
                echo '<table class="uk-table uk-table-divider uk-table-middle uk-table-small w-mail-inbox-table"><thead><tr><th>Absender und E-Mail</th><th>Empfangen</th><th>Anhang</th><th class="uk-text-right">Aktion</th></tr></thead><tbody>';
                foreach ($rows as $message) {
                    $ref = \wenzel_lead_mail_source_reference($currentUserId, $message, $mailboxId, (string)$mailbox['mailbox_address']);
                    $leadId = (int)($existing[$ref] ?? 0);
                    $from = \wenzel_graph_mail_address_text(is_array($message['from'] ?? null) ? $message['from'] : null);
                    $dt = \wenzel_graph_mail_date_to_db((string)($message['receivedDateTime'] ?? ''));
                    echo '<tr><td><div class="w-mail-inbox-from">'.\e($from !== '' ? $from : 'Unbekannter Absender').'</div><div class="w-mail-inbox-subject">'.\e((string)($message['subject'] ?? '(ohne Betreff)')).'</div><div class="w-mail-inbox-preview">'.\e((string)($message['bodyPreview'] ?? '')).'</div></td><td><div class="w-mail-inbox-date">'.\e($dt ? date('d.m.Y H:i', strtotime($dt)) : '—').'</div>'.(!empty($message['isRead']) ? '' : '<div class="uk-margin-small-top"><span class="uk-label">Neu</span></div>').'</td><td><span class="w-mail-inbox-attachment">'.(!empty($message['hasAttachments']) ? '<span uk-icon="paperclip"></span> Ja' : '<span class="w-muted">Nein</span>').'</span></td><td class="uk-text-right w-mail-inbox-actions">';
                    if ($targetOffer) {
                        $offerMailAction = $targetOfferId > 0 ? '/admin/offers/source-mail-attach?offer_id='.$targetOfferId : '/admin/offers/create';
                        echo '<a class="uk-button w-primary uk-button-small" href="'.$offerMailAction.($targetOfferId > 0 ? '&' : '?').'mail_message_id='.\rawurlencode((string)($message['id'] ?? '')).'&connection_id='.$connectionId.'&mailbox_id='.$mailboxId.'&folder_id='.\rawurlencode($folderId).'"><span uk-icon="download"></span> '.($targetOfferId > 0 ? 'Mail als Dokument speichern' : 'Ins Angebot übernehmen').'</a>';
                        echo '</td></tr>';
                        continue;
                    }
                    if ($leadId > 0) {
                        echo '<a class="uk-button uk-button-default uk-button-small" href="/admin/leads/show?id='.$leadId.'"><span uk-icon="check"></span> Bereits übernommen</a>';
                    } else {
                        echo '<a class="uk-button w-primary uk-button-small" href="/admin/leads/mail-inbox/create?message_id='.\rawurlencode((string)($message['id'] ?? '')).'&connection_id='.$connectionId.'&mailbox_id='.$mailboxId.'&folder_id='.\rawurlencode($folderId).($requestedCustomerId > 0 ? '&customer_id='.$requestedCustomerId : '').'"><span uk-icon="download"></span> Als Lead übernehmen</a>';
                    }
                    echo '</td></tr>';
                }
                echo '</tbody></table>';
            }
            echo '</div>';
            echo $this->paginationControls($pagination, $hasNextPage);
        }
        \page_end();
        return (string)ob_get_clean();
    }

    private function renderWeMailSurface(array $selection, array $folders, array $rows, array $existing, int $connectionId, int $mailboxId, string $folderId, string $folderName, ?array $mailbox, string $q, bool $onlyAttachments, string $error): string
    {
        $selectedMessageId = trim((string)($_GET['message_id'] ?? ''));
        $selectedMessage = null;
        foreach ($rows as $row) {
            if ($selectedMessageId !== '' && (string)($row['id'] ?? '') === $selectedMessageId) {
                $selectedMessage = $row;
                break;
            }
        }
        if (!$selectedMessage && $rows) {
            $selectedMessage = $rows[0];
            $selectedMessageId = (string)($selectedMessage['id'] ?? '');
        }
        $baseQuery = ['connection_id'=>$connectionId ?: null, 'mailbox_id'=>$mailboxId ?: null];
        $mailboxAddress = trim((string)($mailbox['mailbox_address'] ?? '')) ?: 'Kein Postfach verbunden';

        ob_start();
        \page_start('WeMail', 'Outlook light für WeConnect.');
        echo '<link rel="stylesheet" href="/assets/admin/wemail.css?v=1">';
        echo '<div class="wemail-app" data-wemail-app>';
        echo '<header class="wemail-topbar"><div class="wemail-topbar__brand"><button class="wemail-icon-button" type="button" data-wemail-folders-toggle aria-controls="wemailFolders" aria-expanded="true" title="Postfach ein-/ausblenden"><span uk-icon="menu"></span></button><div><strong>WeMail</strong><span>Mail und Kundenarbeit verbunden</span></div></div><div class="wemail-topbar__search"><form method="get" action="/mail"><input type="hidden" name="connection_id" value="'.$connectionId.'"><input type="hidden" name="mailbox_id" value="'.$mailboxId.'"><input type="hidden" name="folder_id" value="'.\e($folderId).'"><span uk-icon="search"></span><input type="search" name="q" value="'.\e($q).'" placeholder="E-Mails durchsuchen"><label title="Nur Nachrichten mit Anhang"><input type="checkbox" name="has_attachments" value="1"'.($onlyAttachments ? ' checked' : '').'> <span uk-icon="paperclip"></span></label></form></div><div class="wemail-topbar__actions"><a class="wc-button wc-button--primary" href="/admin/leads/send-external"><span uk-icon="pencil"></span> Neue Mail</a><a class="wc-button wc-button--ghost" href="/admin"><span uk-icon="grid"></span> WeConnect</a></div></header>';
        echo '<button class="wemail-folder-backdrop" type="button" data-wemail-folders-close aria-label="Postfach schließen" hidden></button>';
        echo '<div class="wemail-workspace">';
        echo '<aside class="wemail-folders" id="wemailFolders" data-wemail-folders><div class="wemail-pane-head"><span class="wemail-pane-icon" uk-icon="mail"></span><div><strong>Postfach</strong><span>'.\e($mailboxAddress).'</span></div><button class="wemail-icon-button wemail-folders-close" type="button" data-wemail-folders-close aria-label="Postfach ausblenden"><span uk-icon="chevron-left"></span></button></div>';
        echo '<nav class="wemail-folder-list" aria-label="Mailordner">';
        foreach ($folders as $folder) {
            $fid = (string)($folder['id'] ?? '');
            if ($fid === '') { continue; }
            $active = $fid === $folderId;
            $folderQuery = $baseQuery + ['folder_id'=>$fid];
            $count = isset($folder['unreadItemCount']) && (int)$folder['unreadItemCount'] > 0 ? '<span>'.(int)$folder['unreadItemCount'].'</span>' : '';
            echo '<a class="wemail-folder'.($active ? ' is-active' : '').'" href="/mail?'.\e(http_build_query(array_filter($folderQuery, static fn($value): bool => $value !== null && $value !== ''))).'"><span uk-icon="'.($fid === 'inbox' ? 'mail' : 'folder').' "></span><strong>'.\e((string)($folder['displayName'] ?? 'Ordner')).'</strong>'.$count.'</a>';
        }
        echo '</nav><div class="wemail-folders__foot"><a href="/admin/leads/mail-accounts"><span uk-icon="settings"></span> Postfächer verwalten</a></div></aside>';
        echo '<section class="wemail-messages" aria-label="Nachrichten"><div class="wemail-pane-head"><div><strong>'.\e($folderName).'</strong><span>'.count($rows).' Nachrichten geladen</span></div><a class="wemail-icon-button" href="/mail?'.\e(http_build_query(array_filter($baseQuery + ['folder_id'=>$folderId], static fn($value): bool => $value !== null && $value !== ''))).'" title="Aktualisieren"><span uk-icon="refresh"></span></a></div>';
        if ($error !== '') {
            echo '<div class="wemail-state is-error"><strong>Postfach nicht verfügbar</strong><span>'.\e($error).'</span></div>';
        } elseif (!$rows) {
            echo '<div class="wemail-state"><span uk-icon="mail"></span><strong>Keine Nachrichten</strong><span>In diesem Ordner wurden keine passenden E-Mails gefunden.</span></div>';
        } else {
            echo '<div class="wemail-message-list">';
            foreach ($rows as $message) {
                $messageId = (string)($message['id'] ?? '');
                $from = \wenzel_graph_mail_address_text(is_array($message['from'] ?? null) ? $message['from'] : null);
                $dt = \wenzel_graph_mail_date_to_db((string)($message['receivedDateTime'] ?? ''));
                $query = $baseQuery + ['folder_id'=>$folderId, 'message_id'=>$messageId, 'q'=>$q !== '' ? $q : null, 'has_attachments'=>$onlyAttachments ? 1 : null];
                echo '<a class="wemail-message'.($messageId === $selectedMessageId ? ' is-active' : '').(!empty($message['isRead']) ? '' : ' is-unread').'" href="/mail?'.\e(http_build_query(array_filter($query, static fn($value): bool => $value !== null && $value !== ''))).'"><div class="wemail-message__line"><strong>'.\e($from !== '' ? $from : 'Unbekannter Absender').'</strong><time>'.\e($dt ? date('d.m. H:i', strtotime($dt)) : '').'</time></div><div class="wemail-message__subject">'.\e((string)($message['subject'] ?? '(ohne Betreff)')).'</div><div class="wemail-message__preview">'.\e((string)($message['bodyPreview'] ?? '')).'</div>'.(!empty($message['hasAttachments']) ? '<span class="wemail-message__attachment" uk-icon="paperclip"></span>' : '').'</a>';
            }
            echo '</div>';
        }
        echo '</section>';
        echo '<main class="wemail-reader">';
        if (!$selectedMessage) {
            echo '<div class="wemail-state"><span uk-icon="file-text"></span><strong>Nachricht auswählen</strong><span>Wählen Sie links eine E-Mail aus.</span></div>';
        } else {
            $from = \wenzel_graph_mail_address_text(is_array($selectedMessage['from'] ?? null) ? $selectedMessage['from'] : null);
            $dt = \wenzel_graph_mail_date_to_db((string)($selectedMessage['receivedDateTime'] ?? ''));
            $ref = \wenzel_lead_mail_source_reference((int)(\current_user_id() ?: 0), $selectedMessage, $mailboxId, $mailboxAddress);
            $leadId = (int)($existing[$ref] ?? 0);
            echo '<div class="wemail-reader__toolbar"><button class="wc-button wc-button--secondary" type="button" disabled title="Antworten folgt mit der nächsten WeMail-Ausbaustufe"><span uk-icon="reply"></span> Antworten</button><button class="wc-button wc-button--secondary" type="button" disabled title="Weiterleiten folgt mit der nächsten WeMail-Ausbaustufe"><span uk-icon="forward"></span> Weiterleiten</button><span class="wemail-toolbar-spacer"></span>'.($leadId > 0 ? '<a class="wc-button wc-button--main-action" href="/admin/leads/show?id='.$leadId.'"><span uk-icon="check"></span> Lead #'.$leadId.'</a>' : '<a class="wc-button wc-button--main-action" href="/admin/leads/mail-inbox/create?message_id='.\rawurlencode($selectedMessageId).'&connection_id='.$connectionId.'&mailbox_id='.$mailboxId.'&folder_id='.\rawurlencode($folderId).'"><span uk-icon="link"></span> Lead zuordnen</a>').'</div>';
            echo '<article class="wemail-reader__content"><header><h1>'.\e((string)($selectedMessage['subject'] ?? '(ohne Betreff)')).'</h1><div class="wemail-reader__sender"><span class="wemail-avatar" uk-icon="user"></span><div><strong>'.\e($from !== '' ? $from : 'Unbekannter Absender').'</strong><span>'.\e($dt ? date('d.m.Y H:i', strtotime($dt)) : '').' · an '.\e($mailboxAddress).'</span></div></div></header><div class="wemail-reader__body">'.nl2br(\e((string)($selectedMessage['bodyPreview'] ?? ''))).'</div></article>';
        }
        echo '</main></div></div><script src="/assets/admin/wemail.js?v=1"></script>';
        \page_end();
        return (string)ob_get_clean();
    }

    public function create(): string
    {
        $context = $this->context();
        $pdo = $context['pdo'];
        $currentUserId = $context['user_id'];
        $selection = $context['selection'];
        $connectionId = (int)$selection['connection_id'];
        $mailboxId = (int)$selection['mailbox_id'];
        $folderId = (string)$selection['folder_id'];
        $mailbox = $selection['mailbox'];
        $requestedCustomerId = max(0, (int)($_GET['customer_id'] ?? $_POST['customer_id'] ?? 0));
        $messageId = trim((string)($_GET['message_id'] ?? $_POST['message_id'] ?? ''));
        if ($messageId === '') {
            $this->redirect('/admin/leads/mail-inbox?error='.\urlencode('Keine E-Mail ausgewählt.').($requestedCustomerId > 0 ? '&customer_id='.$requestedCustomerId : ''));
        }

        try {
            if (!$mailbox) {
                throw new RuntimeException('Bitte zuerst ein Microsoft-Konto und Postfach auswählen.');
            }
            $access = \wenzel_m365_mail_access_token($pdo, $currentUserId, $connectionId);
            $select = 'id,internetMessageId,conversationId,subject,from,toRecipients,ccRecipients,receivedDateTime,bodyPreview,body,hasAttachments';
            $message = \wenzel_graph_request('GET', \wenzel_m365_mail_message_url($mailbox, $messageId).'?%24select='.\rawurlencode($select), $access);
            $sender = \wenzel_graph_mail_address_parts(is_array($message['from'] ?? null) ? $message['from'] : null);
            $sourceReference = \wenzel_lead_mail_source_reference($currentUserId, $message, $mailboxId, (string)$mailbox['mailbox_address']);
            $duplicate = $pdo->prepare('SELECT id FROM leads WHERE source="outlook_mail" AND source_reference=:source_reference LIMIT 1');
            $duplicate->execute([':source_reference' => $sourceReference]);
            $existingLeadId = (int)($duplicate->fetchColumn() ?: 0);
            if ($existingLeadId > 0) {
                $this->redirect('/admin/leads/show?id='.$existingLeadId.'&mail_already_imported=1');
            }

            $match = \wenzel_lead_mail_customer_match($pdo, (string)$sender['email']);
            [$customers, $contacts, $users] = \wenzel_lead_mail_form_master_data($pdo);
            $body = is_array($message['body'] ?? null) ? $message['body'] : [];
            $bodyContent = (string)($body['content'] ?? '');
            $bodyText = strtolower((string)($body['contentType'] ?? '')) === 'html' ? \wenzel_html_to_plain_text($bodyContent) : trim($bodyContent);
            $mailDate = \wenzel_graph_mail_date_to_db((string)($message['receivedDateTime'] ?? ''));

            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
                $this->storeLeadFromMessage($message, $messageId, $mailbox, $sender, $sourceReference, $connectionId, $mailboxId, $folderId, $bodyText, $mailDate);
            }

            ob_start();
            \page_start('E-Mail als Lead übernehmen', 'Outlook-Mail prüfen, Unternehmen zuordnen und als Lead anlegen.');
            if (isset($_GET['error'])) {
                echo '<div class="uk-alert-danger" uk-alert>Bitte Unternehmen und Betreff vollständig auswählen.</div>';
            }
            echo '<div class="w-actionbar"><div><h2 class="w-card-title">E-Mail als neuen Lead übernehmen</h2><p class="w-card-subtitle">'.\e((string)$mailbox['mailbox_address']).' · '.\e((string)($message['subject'] ?? '(ohne Betreff)')).'</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/admin/leads/mail-inbox?connection_id='.$connectionId.'&mailbox_id='.$mailboxId.'&folder_id='.\rawurlencode($folderId).($requestedCustomerId > 0 ? '&customer_id='.$requestedCustomerId : '').'"><span uk-icon="arrow-left"></span> Zurück</a></div></div>';
            $this->renderCreateForm($message, $messageId, $mailbox, $sender, $match, $customers, $contacts, $users, $currentUserId, $connectionId, $mailboxId, $folderId, $bodyText, $bodyContent, strtolower((string)($body['contentType'] ?? '')) === 'html');
            \page_end();
            return (string)ob_get_clean();
        } catch (Throwable $e) {
            $ref = 'LEADMAIL-'.date('Ymd-His').'-'.substr(bin2hex(random_bytes(4)), 0, 8);
            error_log($ref.' '.$e->getMessage()."\n".$e->getTraceAsString());
            $this->redirect('/admin/leads/mail-inbox?error='.\urlencode('E-Mail konnte nicht geladen werden. Fehlerreferenz: '.$ref).($requestedCustomerId > 0 ? '&customer_id='.$requestedCustomerId : ''));
        }
    }

    private function storeLeadFromMessage(array $message, string $messageId, array $mailbox, array $sender, string $sourceReference, int $connectionId, int $mailboxId, string $folderId, string $bodyText, ?string $mailDate): never
    {
        $pdo = Database::pdo();
        $currentUserId = (int)(\current_user_id() ?: 0);
        \csrf_check();
        $customerId = (int)($_POST['customer_id'] ?? 0);
        $contactId = (int)($_POST['customer_contact_id'] ?? 0);
        $responsibleUserId = (int)($_POST['responsible_user_id'] ?? 0) ?: $currentUserId;
        $subject = trim((string)($_POST['subject'] ?? ''));
        $status = trim((string)($_POST['status_code'] ?? 'open'));
        if (!array_key_exists($status, \wenzel_lead_status_options())) {
            $status = 'open';
        }
        $followUpRaw = trim((string)($_POST['follow_up_at'] ?? ''));
        $followUp = $followUpRaw !== '' ? str_replace('T', ' ', $followUpRaw).(strlen($followUpRaw) === 16 ? ':00' : '') : null;
        $importMode = \wenzel_lead_mail_import_mode((string)($_POST['import_mode'] ?? ''), true);
        if ($customerId < 1 || $subject === '') {
            $this->redirect('/admin/leads/mail-inbox/create?message_id='.\rawurlencode($messageId).'&connection_id='.$connectionId.'&mailbox_id='.$mailboxId.'&folder_id='.\rawurlencode($folderId).'&customer_id='.$customerId.'&error=validation');
        }
        if ($contactId > 0) {
            $contactCheck = $pdo->prepare('SELECT customer_id FROM customer_contacts WHERE id=:contact_id LIMIT 1');
            $contactCheck->execute([':contact_id' => $contactId]);
            if ((int)($contactCheck->fetchColumn() ?: 0) !== $customerId) {
                $contactId = 0;
            }
        }

        $metadata = [
            'origin' => 'outlook_mail',
            'source_connection_id' => $connectionId,
            'source_mailbox_id' => $mailboxId,
            'source_mailbox_address' => (string)$mailbox['mailbox_address'],
            'source_folder_id' => $folderId,
            'graph_message_id' => (string)($message['id'] ?? $messageId),
            'internet_message_id' => (string)($message['internetMessageId'] ?? ''),
            'conversation_id' => (string)($message['conversationId'] ?? ''),
            'sender_name' => (string)$sender['name'],
            'sender_email' => (string)$sender['email'],
            'import_mode' => $importMode,
            'datetime_schema_version' => 2,
            'datetime_timezone' => defined('WENZEL_APP_TIMEZONE') ? WENZEL_APP_TIMEZONE : 'Europe/Vienna',
        ];
        $insert = $pdo->prepare('INSERT INTO leads (customer_id,customer_contact_id,offer_id,responsible_user_id,created_by,updated_by,lead_type_code,status_code,subject,description,result_text,start_at,end_at,follow_up_at,completed_at,source,source_reference,metadata_json,created_at,updated_at) VALUES (:customer_id,:contact_id,NULL,:responsible_user_id,:created_by,:updated_by,"mail",:status_code,:subject,:description,NULL,:start_at,NULL,:follow_up_at,:completed_at,"outlook_mail",:source_reference,:metadata_json,NOW(),NOW())');
        $insert->execute([
            ':customer_id' => $customerId,
            ':contact_id' => $contactId ?: null,
            ':responsible_user_id' => $responsibleUserId,
            ':created_by' => $currentUserId ?: null,
            ':updated_by' => $currentUserId ?: null,
            ':status_code' => $status,
            ':subject' => $subject,
            ':description' => $importMode === 'attachments_only' ? '' : $bodyText,
            ':start_at' => $mailDate,
            ':follow_up_at' => $followUp,
            ':completed_at' => \wenzel_lead_status_is_closed($status) ? date('Y-m-d H:i:s') : null,
            ':source_reference' => $sourceReference,
            ':metadata_json' => json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
        $resolve = $pdo->prepare('SELECT id FROM leads WHERE source="outlook_mail" AND source_reference=:resolve_reference LIMIT 1');
        $resolve->execute([':resolve_reference' => $sourceReference]);
        $leadId = (int)($resolve->fetchColumn() ?: 0);
        if ($leadId < 1) {
            throw new RuntimeException('Der Lead wurde gespeichert, konnte aber nicht eindeutig ermittelt werden.');
        }

        $warning = '';
        try {
            $importResult = \wenzel_lead_import_outlook_message($pdo, $leadId, $messageId, $importMode !== 'mail_only', $connectionId, $mailboxId, $folderId, $importMode);
            if (!empty($importResult['errors'])) {
                $warning = implode(' | ', $importResult['errors']);
            }
        } catch (Throwable $importError) {
            $warning = 'Lead wurde angelegt, die vollständige E-Mail konnte jedoch nicht als Verlauf importiert werden: '.$importError->getMessage();
            error_log('Lead mail inbox import '.$leadId.': '.$importError->getMessage());
        }
        Audit::log('lead.created_from_outlook_mail', $currentUserId ?: null, 'lead', (string)$leadId, ['message_id' => $messageId, 'connection_id' => $connectionId, 'mailbox_id' => $mailboxId, 'mailbox' => (string)$mailbox['mailbox_address'], 'sender_email' => $sender['email'], 'customer_id' => $customerId, 'contact_id' => $contactId, 'import_mode' => $importMode]);
        $this->redirect('/admin/leads/show?id='.$leadId.'&created_from_mail=1&import_mode='.\rawurlencode($importMode).($warning !== '' ? '&mail_warning='.\urlencode($warning) : ''));
    }

    private function renderCreateForm(array $message, string $messageId, array $mailbox, array $sender, array $match, array $customers, array $contacts, array $users, int $currentUserId, int $connectionId, int $mailboxId, string $folderId, string $bodyText, string $bodyContent, bool $bodyIsHtml): void
    {
        $selectedCustomer = (int)($_POST['customer_id'] ?? $_GET['customer_id'] ?? $match['customer_id']);
        $selectedContact = (int)($_POST['customer_contact_id'] ?? $match['contact_id']);
        if ($selectedContact > 0) {
            $selectedContactCustomerId = 0;
            foreach ($contacts as $contact) {
                if ((int)($contact['id'] ?? 0) === $selectedContact) {
                    $selectedContactCustomerId = (int)($contact['customer_id'] ?? 0);
                    break;
                }
            }
            if ($selectedContactCustomerId !== $selectedCustomer) {
                $selectedContact = 0;
            }
        }
        echo '<div class="uk-alert-primary" uk-alert><strong>Quelle:</strong> '.\e((string)$mailbox['mailbox_address']).' · '.\e((string)$sender['email']).'<br>'.\e((string)$match['label']).'</div><form method="post" class="uk-card uk-card-default uk-card-body w-card">'.\csrf_field().'<input type="hidden" name="message_id" value="'.\e($messageId).'"><input type="hidden" name="connection_id" value="'.$connectionId.'"><input type="hidden" name="mailbox_id" value="'.$mailboxId.'"><input type="hidden" name="folder_id" value="'.\e($folderId).'"><div class="uk-grid-small" uk-grid><div class="uk-width-1-2@m"><label>Unternehmen *</label><select class="uk-select" name="customer_id" id="mailLeadCustomer" required><option value="">Bitte wählen</option>';
        foreach ($customers as $customer) {
            echo '<option value="'.(int)$customer['id'].'"'.\selected($selectedCustomer, (int)$customer['id']).'>'.\e((string)$customer['name']).'</option>';
        }
        echo '</select></div><div class="uk-width-1-2@m"><label>Ansprechpartner</label><select class="uk-select" name="customer_contact_id" id="mailLeadContact"><option value="">Kein Ansprechpartner</option>';
        foreach ($contacts as $contact) {
            echo '<option value="'.(int)$contact['id'].'" data-customer="'.(int)$contact['customer_id'].'"'.\selected($selectedContact, (int)$contact['id']).'>'.\e(trim((string)$contact['first_name'].' '.(string)$contact['last_name']).' · '.(string)$contact['customer_name']).'</option>';
        }
        echo '</select></div><div class="uk-width-1-2@m"><label>Verantwortlich</label><select class="uk-select" name="responsible_user_id">';
        foreach ($users as $user) {
            echo '<option value="'.(int)$user['id'].'"'.\selected($currentUserId, (int)$user['id']).'>'.\e((string)$user['name']).'</option>';
        }
        echo '</select></div><div class="uk-width-1-2@m"><label>Status</label><select class="uk-select" name="status_code">';
        foreach (\wenzel_lead_status_options() as $statusCode => $statusLabel) {
            echo '<option value="'.\e($statusCode).'">'.\e($statusLabel).'</option>';
        }
        $hasAttachments = !empty($message['hasAttachments']);
        $previewText = $bodyText !== '' ? $bodyText : (string)($message['bodyPreview'] ?? '');
        if ($bodyIsHtml && trim($bodyContent) !== '') {
            $previewDocument = '<!doctype html><html><head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; img-src data: cid: https:; style-src \'unsafe-inline\'"><meta name="viewport" content="width=device-width,initial-scale=1"><style>html{background:#fff}body{box-sizing:border-box;margin:0;padding:16px;color:#222;font:14px/1.45 Arial,sans-serif;overflow-wrap:anywhere}img{max-width:100%;height:auto}table{max-width:100%}</style></head><body>'.$bodyContent.'</body></html>';
            $mailPreview = '<iframe title="HTML-Vorschau des Mailinhalts" sandbox="" referrerpolicy="no-referrer" style="display:block;width:100%;height:600px;border:1px solid #dfe3e8;border-radius:4px;background:#fff" srcdoc="'.\e($previewDocument).'"></iframe>';
        } else {
            $mailPreview = '<div class="w-mail-body uk-text-break" style="white-space:pre-wrap">'.\e($previewText).'</div>';
        }
        echo '</select></div><div class="uk-width-1-1"><label>Betreff *</label><input class="uk-input" name="subject" required value="'.\e((string)($message['subject'] ?? '')).'"></div><div class="uk-width-1-3@m"><label>Wiedervorlage</label><input class="uk-input" type="datetime-local" name="follow_up_at"></div><div class="uk-width-1-1"><fieldset><legend><strong>Was soll eingelesen werden?</strong></legend><div class="uk-grid-small uk-child-width-1-3@m" uk-grid><label><input class="uk-radio" type="radio" name="import_mode" value="mail_with_attachments"'.($hasAttachments?' checked':' disabled').'> Mail mit Anhängen</label><label><input class="uk-radio" type="radio" name="import_mode" value="mail_only"'.(!$hasAttachments?' checked':'').'> Nur Mail</label><label><input class="uk-radio" type="radio" name="import_mode" value="attachments_only"'.($hasAttachments?'':' disabled').'> Nur Anhänge</label></div></fieldset></div></div><div class="uk-margin-top uk-flex uk-flex-between uk-flex-middle"><div class="w-small w-muted">Konto, Postfach, Ordner, Message-ID, Conversation-ID und Importart werden protokolliert.</div><button class="uk-button w-primary"><span uk-icon="download"></span> Lead aus E-Mail anlegen</button></div></form><div class="uk-card uk-card-default uk-card-body w-card uk-margin"><h3>Mailinhalt</h3>'.$mailPreview.'</div><script>(function(){var customer=document.getElementById("mailLeadCustomer"),contact=document.getElementById("mailLeadContact");function filter(){if(!customer||!contact)return;Array.from(contact.options).forEach(function(o,i){if(i===0)return;var show=!customer.value||o.dataset.customer===customer.value;o.hidden=!show;o.disabled=!show;});if(contact.selectedOptions[0]&&contact.selectedOptions[0].disabled)contact.value="";}customer&&customer.addEventListener("change",filter);filter();})();</script>';
    }

    private function existingLeadMap(mixed $pdo, array $rows, int $currentUserId, int $mailboxId, ?array $mailbox): array
    {
        if (!$rows) {
            return [];
        }
        $refs = [];
        foreach ($rows as $message) {
            $refs[] = \wenzel_lead_mail_source_reference($currentUserId, $message, $mailboxId, $mailbox ? (string)$mailbox['mailbox_address'] : '');
        }
        $placeholders = [];
        $params = [':mail_source' => 'outlook_mail'];
        foreach ($refs as $index => $ref) {
            $key = ':mail_ref_'.$index;
            $placeholders[] = $key;
            $params[$key] = $ref;
        }
        if (!$placeholders) {
            return [];
        }
        $existing = [];
        $st = $pdo->prepare('SELECT id,source_reference FROM leads WHERE source=:mail_source AND source_reference IN ('.implode(',', $placeholders).')');
        $st->execute($params);
        foreach ($st->fetchAll() ?: [] as $row) {
            $existing[(string)$row['source_reference']] = (int)$row['id'];
        }
        return $existing;
    }

    private function paginationState(): array
    {
        $allowed = [10, 25, 50, 100];
        $perPage = (int)($_GET['per_page'] ?? 25);
        if (!in_array($perPage, $allowed, true)) {
            $perPage = 25;
        }
        $page = max(1, (int)($_GET['page'] ?? 1));
        return [
            'page' => $page,
            'per_page' => $perPage,
            'offset' => ($page - 1) * $perPage,
            'allowed' => $allowed,
            'total' => null,
            'pages' => null,
        ];
    }

    private function paginationControls(array $state, bool $hasNextPage): string
    {
        $page = (int)$state['page'];
        $perPage = (int)$state['per_page'];
        $hasTotal = isset($state['total'], $state['pages']) && $state['total'] !== null && $state['pages'] !== null;
        $total = $hasTotal ? max(0, (int)$state['total']) : null;
        $pages = $hasTotal ? max(1, (int)$state['pages']) : null;
        $from = $hasTotal ? ($total > 0 ? (int)$state['offset'] + 1 : 0) : (int)$state['offset'] + 1;
        $to = $hasTotal ? min($total, (int)$state['offset'] + $perPage) : (int)$state['offset'] + $perPage;
        $query = $_GET;
        unset($query['_filter_reset']);

        $hidden = '';
        foreach ($query as $key => $value) {
            if (in_array((string)$key, ['page', 'per_page'], true)) {
                continue;
            }
            if (is_array($value)) {
                continue;
            }
            $hidden .= '<input type="hidden" name="'.\e((string)$key).'" value="'.\e((string)$value).'">';
        }

        $size = '<form method="get" class="w-pagination-size wc-pagination__size">'.$hidden.'<input type="hidden" name="page" value="1"><label>Einträge pro Seite</label><select class="uk-select uk-form-small wc-pagination__select" name="per_page" onchange="this.form.submit()">';
        foreach ((array)$state['allowed'] as $option) {
            $size .= '<option value="'.(int)$option.'"'.\selected($perPage, (int)$option).'>'.(int)$option.'</option>';
        }
        $size .= '</select></form>';

        $prev = $page > 1
            ? '<a class="wc-pagination__link wc-pagination__link--direction" href="'.\e($this->pageUrl($page - 1, $perPage)).'" rel="prev"><span aria-hidden="true">‹</span><span>Zurück</span></a>'
            : '<span class="wc-pagination__link wc-pagination__link--direction is-disabled" aria-disabled="true"><span aria-hidden="true">‹</span><span>Zurück</span></span>';
        $nextEnabled = $hasTotal ? $page < (int)$pages : $hasNextPage;
        $next = $nextEnabled
            ? '<a class="wc-pagination__link wc-pagination__link--direction" href="'.\e($this->pageUrl($page + 1, $perPage)).'" rel="next"><span>Weiter</span><span aria-hidden="true">›</span></a>'
            : '<span class="wc-pagination__link wc-pagination__link--direction is-disabled" aria-disabled="true"><span>Weiter</span><span aria-hidden="true">›</span></span>';

        $links = $prev;
        if ($hasTotal) {
            $window = [];
            for ($i = max(1, $page - 2); $i <= min((int)$pages, $page + 2); $i++) {
                $window[$i] = true;
            }
            $window[1] = true;
            $window[(int)$pages] = true;
            ksort($window);
            $last = 0;
            foreach (array_keys($window) as $number) {
                if ($last > 0 && $number > $last + 1) {
                    $links .= '<span class="wc-pagination__ellipsis" aria-hidden="true">…</span>';
                }
                if ($number === $page) {
                    $links .= '<span class="wc-pagination__link is-active" aria-current="page">'.(int)$number.'</span>';
                } else {
                    $links .= '<a class="wc-pagination__link" href="'.\e($this->pageUrl((int)$number, $perPage)).'">'.(int)$number.'</a>';
                }
                $last = (int)$number;
            }
        } else {
            $links .= '<span class="wc-pagination__link is-active" aria-current="page">'.(int)$page.'</span>';
        }
        $links .= $next;

        $meta = $hasTotal
            ? 'Seite '.(int)$page.' von '.(int)$pages.' · Einträge '.(int)$from.'–'.(int)$to.' von '.(int)$total
            : 'Seite '.(int)$page.' · Einträge '.(int)$from.'–'.(int)$to;

        return '<div class="w-paginationbar wc-pagination"><div class="w-pagination-meta wc-pagination__meta" aria-live="polite">'.$meta.'</div>'.$size.'<nav class="w-pagination-links wc-pagination__links" aria-label="Seitennavigation">'.$links.'</nav></div>';
    }

    private function pageUrl(int $page, int $perPage): string
    {
        $query = $_GET;
        unset($query['_filter_reset']);
        $query['page'] = max(1, $page);
        $query['per_page'] = $perPage;
        return '/admin/leads/mail-inbox?'.http_build_query($query);
    }

    private function context(): array
    {
        \require_login();
        Auth::requirePermission(in_array((string)($_GET['target'] ?? $_POST['target'] ?? ''), ['offer','offer_document'], true) ? 'offers.edit' : 'customers.edit');
        $pdo = Database::pdo();
        \wenzel_leads_schema_ensure($pdo);
        \wenzel_lead_email_import_schema_ensure($pdo);
        \wenzel_m365_mail_schema_ensure($pdo);
        $currentUserId = (int)(\current_user_id() ?: 0);
        $connectionId = (int)($_GET['connection_id'] ?? $_POST['connection_id'] ?? 0);
        $mailboxId = (int)($_GET['mailbox_id'] ?? $_POST['mailbox_id'] ?? 0);
        $folderId = trim((string)($_GET['folder_id'] ?? $_POST['folder_id'] ?? ''));
        $selection = \wenzel_m365_mail_selection($pdo, $currentUserId, $connectionId, $mailboxId, $folderId);
        return ['pdo' => $pdo, 'user_id' => $currentUserId, 'selection' => $selection];
    }
}
