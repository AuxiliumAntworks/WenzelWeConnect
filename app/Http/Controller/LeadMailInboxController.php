<?php

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Services\CustomerDocumentService;
use App\Services\LeadExternalMailService;
use RuntimeException;
use Throwable;

final class LeadMailInboxController extends AbstractController
{
    public function wemail(): string
    {
        $_GET['wemail'] = '1';
        return $this->index();
    }

    public function compose(): string
    {
        $context = $this->context();
        $mailbox = $context['selection']['mailbox'];
        $messageId = trim((string)($_GET['message_id'] ?? $_POST['message_id'] ?? ''));
        $action = strtolower(trim((string)($_GET['action'] ?? $_POST['action'] ?? 'reply')));
        if (!in_array($action, ['reply', 'reply_all', 'forward'], true)) { $action = 'reply'; }
        if (!$mailbox || $messageId === '') {
            $this->redirect($this->mailReturnUrl($context, ['mail_error'=>'Keine Nachricht für die Mailaktion ausgewählt.']));
        }

        $access = '';
        $message = [];
        $formError = '';
        try {
            $access = \App\Services\M365ConnectionTokenService::accessToken($context['pdo'], (int)$context['user_id'], (int)$context['selection']['connection_id']);
            $select = 'id,subject,from,replyTo,toRecipients,ccRecipients,receivedDateTime,body,hasAttachments';
            $message = \App\Services\GraphClient::request('GET', \App\Services\M365MailboxService::messageUrl($mailbox, $messageId).'?%24select='.\rawurlencode($select), $access);
        } catch (Throwable $exception) {
            $this->redirect($this->mailReturnUrl($context, ['message_id'=>$messageId, 'mail_error'=>'Nachricht konnte nicht für die Mailaktion geladen werden: '.$exception->getMessage()]));
        }

        $currentUser = Auth::user() ?: [];
        $ownEmails = [];
        foreach ([(string)($mailbox['mailbox_address'] ?? ''), (string)($currentUser['email'] ?? '')] as $ownEmail) {
            $ownEmail = strtolower(trim($ownEmail));
            if (filter_var($ownEmail, FILTER_VALIDATE_EMAIL)) { $ownEmails[$ownEmail] = true; }
        }
        $from = $this->graphRecipientEmails($message['replyTo'] ?? []);
        if (!$from) { $from = $this->graphRecipientEmails(isset($message['from']) ? [$message['from']] : []); }
        $originalTo = $this->graphRecipientEmails($message['toRecipients'] ?? []);
        $originalCc = $this->graphRecipientEmails($message['ccRecipients'] ?? []);
        $notOwn = static fn(string $email): bool => !isset($ownEmails[strtolower($email)]);
        $replyTarget = array_values(array_filter($from, $notOwn));
        if (!$replyTarget) { $replyTarget = array_values(array_filter($originalTo, $notOwn)); }

        $toDefault = [];
        $ccDefault = [];
        if ($action === 'reply') {
            $toDefault = $replyTarget ? [$replyTarget[0]] : [];
        } elseif ($action === 'reply_all') {
            $toDefault = $this->uniqueEmails(array_merge($replyTarget, array_values(array_filter($originalTo, $notOwn))));
            $toLower = array_map('strtolower', $toDefault);
            $ccDefault = $this->uniqueEmails(array_values(array_filter($originalCc, static fn(string $email): bool => $notOwn($email) && !in_array(strtolower($email), $toLower, true))));
        }

        $subjectOriginal = trim((string)($message['subject'] ?? ''));
        $subjectDefault = $action === 'forward'
            ? (preg_match('/^(WG|FW|FWD):/iu', $subjectOriginal) ? $subjectOriginal : 'WG: '.$subjectOriginal)
            : (preg_match('/^(AW|RE):/iu', $subjectOriginal) ? $subjectOriginal : 'AW: '.$subjectOriginal);
        $signatureHtml = (new LeadExternalMailService())->personalSignatureHtml($context['pdo'], (int)$context['user_id']);
        $originalBody = is_array($message['body'] ?? null) ? $message['body'] : [];
        $originalContent = (string)($originalBody['content'] ?? '');
        $originalHtml = strtolower((string)($originalBody['contentType'] ?? '')) === 'html'
            ? \wenzel_lead_content_sanitize_html($originalContent)
            : nl2br(\e($originalContent));
        $sender = $this->graphRecipientLabel(isset($message['from']) ? $message['from'] : []);
        $sentAt = !empty($message['receivedDateTime']) ? date('d.m.Y H:i', strtotime((string)$message['receivedDateTime'])) : '';
        $originalToLabel = implode(', ', $this->graphRecipientEmails($message['toRecipients'] ?? []));
        $quoteTitle = $action === 'forward' ? 'Weitergeleitete Nachricht' : 'Ursprüngliche Nachricht';
        $quoteMeta = '<p style="margin:0 0 10px"><strong>'.\e($quoteTitle).'</strong><br><strong>Von:</strong> '.\e($sender).'<br><strong>Gesendet:</strong> '.\e($sentAt)
            .($originalToLabel !== '' ? '<br><strong>An:</strong> '.\e($originalToLabel) : '').'<br><strong>Betreff:</strong> '.\e($subjectOriginal).'</p>';
        $quoteHtml = '<div class="wemail-original-message" style="margin-top:18px;padding-left:14px;border-left:3px solid #d8dee6;color:#4b5563">'.$quoteMeta.$originalHtml.'</div>';

        $toValue = (string)($_POST['to_email'] ?? implode(', ', $toDefault));
        $ccValue = (string)($_POST['cc_email'] ?? implode(', ', $ccDefault));
        $bccValue = (string)($_POST['bcc_email'] ?? '');
        $subjectValue = (string)($_POST['subject'] ?? $subjectDefault);
        $bodyValue = (string)($_POST['body'] ?? ('<p><br></p>'.$signatureHtml.$quoteHtml));

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            $draftId = '';
            $sendAttempted = false;
            try {
                $to = $this->composeRecipientList($toValue, 'An');
                $cc = $this->composeRecipientList($ccValue, 'CC');
                $bcc = $this->composeRecipientList($bccValue, 'BCC');
                if (!$to) { throw new RuntimeException('Mindestens ein Empfänger ist erforderlich.'); }
                $subjectValue = trim($subjectValue);
                if ($subjectValue === '') { throw new RuntimeException('Betreff fehlt.'); }
                $bodyValue = trim((string)\App\Services\MailEditorService::html($bodyValue));
                if (stripos($bodyValue, 'w-user-mail-signature') === false && $signatureHtml !== '') {
                    $marker = stripos($bodyValue, '<div class="wemail-original-message"');
                    $bodyValue = $marker === false ? $bodyValue.$signatureHtml : substr($bodyValue, 0, $marker).$signatureHtml.substr($bodyValue, $marker);
                }
                [$bodyValue, $inlineAttachments] = \App\Services\MailMimeBuilder::extractInlineImages($bodyValue);
                if (trim(strip_tags($bodyValue)) === '') { throw new RuntimeException('Nachrichtentext fehlt.'); }
                $attachments = $this->composeUploads($_FILES['attachments'] ?? null);

                $createAction = ['reply'=>'createReply', 'reply_all'=>'createReplyAll', 'forward'=>'createForward'][$action];
                $draft = \App\Services\GraphClient::request('POST', \App\Services\M365MailboxService::messageUrl($mailbox, $messageId).'/'.$createAction, $access);
                $draftId = trim((string)($draft['id'] ?? ''));
                if ($draftId === '') { throw new RuntimeException('Microsoft hat keinen Mailentwurf zurückgegeben.'); }
                $draftUrl = \App\Services\M365MailboxService::messageUrl($mailbox, $draftId);
                \App\Services\GraphClient::request('PATCH', $draftUrl, $access, [
                    'subject'=>$subjectValue,
                    'body'=>['contentType'=>'HTML', 'content'=>$bodyValue],
                    'toRecipients'=>$this->graphRecipientPayload($to),
                    'ccRecipients'=>$this->graphRecipientPayload($cc),
                    'bccRecipients'=>$this->graphRecipientPayload($bcc),
                ]);
                foreach ($attachments as $attachment) {
                    \App\Services\GraphClient::request('POST', $draftUrl.'/attachments', $access, [
                        '@odata.type'=>'#microsoft.graph.fileAttachment', 'name'=>$attachment['name'], 'contentType'=>$attachment['mime'], 'contentBytes'=>base64_encode($attachment['content']),
                    ]);
                }
                foreach ($inlineAttachments as $attachment) {
                    \App\Services\GraphClient::request('POST', $draftUrl.'/attachments', $access, [
                        '@odata.type'=>'#microsoft.graph.fileAttachment', 'name'=>$attachment['name'], 'contentType'=>$attachment['mime'], 'contentBytes'=>base64_encode($attachment['content']), 'isInline'=>true, 'contentId'=>$attachment['content_id'],
                    ]);
                }
                $sendAttempted = true;
                \App\Services\GraphClient::request('POST', $draftUrl.'/send', $access);
                Audit::log('wemail.message.'.$action.'.sent', (int)$context['user_id'], 'mail', $messageId, ['to'=>$to, 'cc'=>$cc, 'bcc_count'=>count($bcc), 'attachments'=>array_column($attachments, 'name'), 'inline_images'=>count($inlineAttachments), 'mailbox_id'=>(int)$context['selection']['mailbox_id']]);
                $notice = ['reply'=>'Antwort gesendet.', 'reply_all'=>'Antwort an alle gesendet.', 'forward'=>'Nachricht weitergeleitet.'][$action];
                $this->redirect($this->mailReturnUrl($context, ['message_id'=>$messageId, 'mail_notice'=>$notice]));
            } catch (Throwable $exception) {
                if ($draftId !== '' && !$sendAttempted) {
                    try { \App\Services\GraphClient::request('DELETE', \App\Services\M365MailboxService::messageUrl($mailbox, $draftId), $access); } catch (Throwable) {}
                }
                Audit::log('wemail.message.'.$action.'.failed', (int)$context['user_id'], 'mail', $messageId, ['error'=>$exception->getMessage(), 'draft_id'=>$draftId]);
                $formError = $exception->getMessage().($sendAttempted ? ' Der Outlook-Entwurf bleibt zur Kontrolle im Postfach erhalten.' : '');
            }
        }

        $actionLabel = ['reply'=>'Antworten', 'reply_all'=>'Allen antworten', 'forward'=>'Weiterleiten'][$action];
        $backUrl = $this->mailReturnUrl($context, ['message_id'=>$messageId]);
        $mailboxLabel = trim((string)($mailbox['display_name'] ?? '')) ?: (string)($mailbox['mailbox_address'] ?? '');
        ob_start();
        require dirname(__DIR__, 2).'/Views/mail/compose.php';
        return (string)ob_get_clean();
    }

    public function attachment(): never
    {
        $context = $this->context();
        $mailbox = $context['selection']['mailbox'];
        $messageId = trim((string)($_GET['message_id'] ?? ''));
        $attachmentId = trim((string)($_GET['attachment_id'] ?? ''));
        $openInline = (string)($_GET['mode'] ?? '') === 'open';
        if (!$mailbox || $messageId === '' || $attachmentId === '') {
            http_response_code(404);
            exit('Anhang nicht gefunden.');
        }
        try {
            $access = \App\Services\M365ConnectionTokenService::accessToken($context['pdo'], (int)$context['user_id'], (int)$context['selection']['connection_id']);
            $url = \App\Services\M365MailboxService::messageUrl($mailbox, $messageId).'/attachments/'.\rawurlencode($attachmentId);
            $attachment = \App\Services\GraphClient::request('GET', $url, $access);
            $binary = base64_decode((string)($attachment['contentBytes'] ?? ''), true);
            if ($binary === false || $binary === '') {
                throw new RuntimeException('Der Anhang enthält keine direkt herunterladbaren Dateidaten.');
            }
            $name = trim((string)($attachment['name'] ?? 'Anhang')) ?: 'Anhang';
            $name = str_replace(["\r", "\n", '/', '\\'], '_', $name);
            $mime = trim((string)($attachment['contentType'] ?? 'application/octet-stream')) ?: 'application/octet-stream';
            $inlineMimeTypes = ['application/pdf', 'text/plain', 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp', 'image/tiff'];
            $disposition = $openInline && in_array(strtolower($mime), $inlineMimeTypes, true) ? 'inline' : 'attachment';
            header('Content-Type: '.$mime);
            header('Content-Length: '.strlen($binary));
            header('Content-Disposition: '.$disposition.'; filename="'.addcslashes($name, '"\\').'"; filename*=UTF-8\'\''.\rawurlencode($name));
            header('X-Content-Type-Options: nosniff');
            echo $binary;
            exit;
        } catch (Throwable $exception) {
            http_response_code(502);
            exit('Anhang konnte nicht geladen werden: '.$exception->getMessage());
        }
    }

    public function move(): never
    {
        $context = $this->context();
        \csrf_check();
        $mailbox = $context['selection']['mailbox'];
        $messageId = trim((string)($_POST['message_id'] ?? ''));
        $destinationId = trim((string)($_POST['destination_id'] ?? ''));
        if (!$mailbox || $messageId === '' || $destinationId === '') {
            $this->redirect('/mail?mail_error='.\rawurlencode('Nachricht oder Zielordner fehlt.'));
        }
        try {
            $folders = \App\Services\M365FolderService::folders($context['pdo'], (int)$context['user_id'], $mailbox);
            $allowed = false;
            foreach ($folders as $folder) {
                if ((string)($folder['id'] ?? '') === $destinationId) { $allowed = true; break; }
            }
            if (!$allowed) { throw new RuntimeException('Der Zielordner ist nicht verfügbar.'); }
            $access = \App\Services\M365ConnectionTokenService::accessToken($context['pdo'], (int)$context['user_id'], (int)$context['selection']['connection_id']);
            \App\Services\GraphClient::request('POST', \App\Services\M365MailboxService::messageUrl($mailbox, $messageId).'/move', $access, ['destinationId'=>$destinationId]);
            Audit::log('wemail.message.moved', (int)$context['user_id'], 'mail', $messageId, ['destination_folder_id'=>$destinationId, 'mailbox_id'=>(int)$context['selection']['mailbox_id']]);
            $this->redirect($this->mailReturnUrl($context, ['mail_notice'=>'Nachricht verschoben.']));
        } catch (Throwable $exception) {
            $this->redirect($this->mailReturnUrl($context, ['mail_error'=>'Nachricht konnte nicht verschoben werden: '.$exception->getMessage()]));
        }
    }

    public function ensureDoneFolder(): never
    {
        $context = $this->context();
        \csrf_check();
        $mailbox = $context['selection']['mailbox'];
        header('Content-Type: application/json; charset=utf-8');
        if (!$mailbox) {
            http_response_code(404);
            echo json_encode(['ok'=>false, 'message'=>'Das Postfach ist nicht verfügbar.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $folderName = '» ERLEDIGT';
        try {
            $folders = \App\Services\M365FolderService::folders($context['pdo'], (int)$context['user_id'], $mailbox);
            $folder = null;
            foreach ($folders as $candidate) {
                $candidateName = trim((string)($candidate['displayName'] ?? ''));
                if (!str_contains($candidateName, '/') && mb_strtolower($candidateName, 'UTF-8') === mb_strtolower($folderName, 'UTF-8')) {
                    $folder = $candidate;
                    break;
                }
            }

            $created = false;
            if (!$folder) {
                $access = \App\Services\M365ConnectionTokenService::accessToken($context['pdo'], (int)$context['user_id'], (int)$context['selection']['connection_id']);
                try {
                    $folder = \App\Services\GraphClient::request('POST', \App\Services\M365MailboxService::graphBase($mailbox).'/mailFolders', $access, ['displayName'=>$folderName]);
                    $created = true;
                    \App\Services\M365FolderService::invalidateCache((int)$context['selection']['mailbox_id']);
                    Audit::log('wemail.folder.created', (int)$context['user_id'], 'mail_folder', (string)($folder['id'] ?? ''), ['display_name'=>$folderName, 'mailbox_id'=>(int)$context['selection']['mailbox_id']]);
                } catch (Throwable $createException) {
                    // Ein paralleles WeMail-Fenster kann den Ordner unmittelbar zuvor angelegt haben.
                    foreach (\App\Services\M365FolderService::folders($context['pdo'], (int)$context['user_id'], $mailbox, true) as $candidate) {
                        $candidateName = trim((string)($candidate['displayName'] ?? ''));
                        if (!str_contains($candidateName, '/') && mb_strtolower($candidateName, 'UTF-8') === mb_strtolower($folderName, 'UTF-8')) {
                            $folder = $candidate;
                            break;
                        }
                    }
                    if (!$folder) { throw $createException; }
                }
            }

            $folderId = trim((string)($folder['id'] ?? ''));
            if ($folderId === '') {
                throw new RuntimeException('Der Ordner wurde von Microsoft nicht bestätigt.');
            }
            echo json_encode(['ok'=>true, 'folder'=>['id'=>$folderId, 'displayName'=>$folderName], 'created'=>$created], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable $exception) {
            http_response_code(502);
            echo json_encode(['ok'=>false, 'message'=>'Der Ordner „'.$folderName.'“ konnte nicht bereitgestellt werden: '.$exception->getMessage()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        exit;
    }

    public function delete(): never
    {
        $context = $this->context();
        \csrf_check();
        $mailbox = $context['selection']['mailbox'];
        $messageId = trim((string)($_POST['message_id'] ?? ''));
        if (!$mailbox || $messageId === '') {
            $this->redirect('/mail?mail_error='.\rawurlencode('Keine Nachricht ausgewählt.'));
        }
        $writeAccess = $this->mailWriteAccess($context['selection'], $mailbox);
        if (!$writeAccess['allowed']) {
            $this->redirect($this->mailReturnUrl($context, [
                'message_id'=>$messageId,
                'mail_error'=>'Zum Löschen benötigt dieses Postfach einmalig den WeMail-Schreibzugriff.',
                'mail_write_permission'=>1,
            ]));
        }
        try {
            $access = \App\Services\M365ConnectionTokenService::accessToken($context['pdo'], (int)$context['user_id'], (int)$context['selection']['connection_id']);
            \App\Services\GraphClient::request('DELETE', \App\Services\M365MailboxService::messageUrl($mailbox, $messageId), $access);
            Audit::log('wemail.message.deleted', (int)$context['user_id'], 'mail', $messageId, ['mailbox_id'=>(int)$context['selection']['mailbox_id']]);
            $this->redirect($this->mailReturnUrl($context, ['mail_notice'=>'Nachricht gelöscht.']));
        } catch (Throwable $exception) {
            if ($this->isGraphAccessDenied($exception)) {
                $this->redirect($this->mailReturnUrl($context, [
                    'message_id'=>$messageId,
                    'mail_error'=>(string)($mailbox['mailbox_type'] ?? 'personal') === 'shared'
                        ? 'Microsoft verweigert das Löschen in dieser Shared Mailbox. Bitte Schreibzugriff erneut freigeben und in Exchange „Full Access“ für das Postfach prüfen.'
                        : 'Microsoft verweigert den Schreibzugriff. Bitte die Verbindung einmalig mit WeMail-Schreibzugriff erneuern.',
                    'mail_write_permission'=>1,
                ]));
            }
            $this->redirect($this->mailReturnUrl($context, ['message_id'=>$messageId, 'mail_error'=>'Nachricht konnte nicht gelöscht werden: '.$exception->getMessage()]));
        }
    }

    public function assignAttachments(): string
    {
        $context = $this->context();
        $pdo = $context['pdo'];
        $mailbox = $context['selection']['mailbox'];
        $messageId = trim((string)($_GET['message_id'] ?? $_POST['message_id'] ?? ''));
        $target = (string)($_GET['assign_to'] ?? $_POST['assign_to'] ?? 'lead');
        $content = (string)($_GET['content'] ?? $_POST['content'] ?? 'attachments');
        $selectedTargetId = max(0, (int)($_GET['target_id'] ?? $_POST['target_id'] ?? 0));
        if (!in_array($target, ['customer', 'lead'], true)) { $target = 'lead'; }
        if (!in_array($content, ['mail', 'attachments'], true)) { $content = 'attachments'; }
        if ($target === 'customer') { $content = 'attachments'; }
        if (!$mailbox || $messageId === '') {
            $this->redirect($this->mailReturnUrl($context, ['mail_error'=>'Keine Nachricht für die Anhangzuordnung ausgewählt.']));
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            $targetId = (int)($_POST['target_id'] ?? 0);
            if ($targetId < 1) {
                $this->redirect('/mail/assign?'.http_build_query($this->mailContextQuery($context) + ['message_id'=>$messageId, 'assign_to'=>$target, 'content'=>$content, 'error'=>'Bitte ein Ziel auswählen.']));
            }
            try {
                if ($target === 'lead') {
                    \wenzel_lead_full($pdo, $targetId);
                    $importMode = $content === 'mail' ? 'mail_with_attachments' : 'attachments_only';
                    $result = \wenzel_lead_import_outlook_message($pdo, $targetId, $messageId, true, (int)$context['selection']['connection_id'], (int)$context['selection']['mailbox_id'], (string)$context['selection']['folder_id'], $importMode);
                    Audit::log($content === 'mail' ? 'wemail.message.assigned_to_lead' : 'wemail.attachments.assigned_to_lead', (int)$context['user_id'], 'lead', (string)$targetId, ['message_id'=>$messageId, 'count'=>(int)($result['attachments'] ?? 0), 'import_mode'=>$importMode]);
                    $this->redirect('/admin/leads/show?id='.$targetId.'&mail_imported=1&documents_uploaded='.(int)($result['attachments'] ?? 0).'#lead-documents');
                }
                $files = $this->messageFileAttachments($context, $messageId);
                $stored = 0;
                foreach ($files as $file) {
                    CustomerDocumentService::storeExternalBytes($pdo, $targetId, (string)$file['name'], (string)$file['mime'], (string)$file['binary'], (int)$context['user_id']);
                    $stored++;
                }
                if ($stored < 1) { throw new RuntimeException('Diese Nachricht enthält keine speicherbaren Dateianhänge.'); }
                Audit::log('wemail.attachments.assigned_to_customer', (int)$context['user_id'], 'customer', (string)$targetId, ['message_id'=>$messageId, 'count'=>$stored]);
                $this->redirect('/admin/customers/show?id='.$targetId.'&documents_uploaded='.$stored.'#customer-tab-documents');
            } catch (Throwable $exception) {
                $this->redirect('/mail/assign?'.http_build_query($this->mailContextQuery($context) + ['message_id'=>$messageId, 'assign_to'=>$target, 'content'=>$content, 'error'=>$exception->getMessage()]));
            }
        }

        [$customers] = \wenzel_lead_mail_form_master_data($pdo);
        $leads = $pdo->query('SELECT l.id,l.subject,l.status_code,c.name AS customer_name FROM leads l JOIN customers c ON c.id=l.customer_id ORDER BY l.updated_at DESC,l.id DESC LIMIT 300')->fetchAll() ?: [];
        $access = \App\Services\M365ConnectionTokenService::accessToken($pdo, (int)$context['user_id'], (int)$context['selection']['connection_id']);
        $message = \App\Services\GraphClient::request('GET', \App\Services\M365MailboxService::messageUrl($mailbox, $messageId).'?%24select='.\rawurlencode('id,subject,hasAttachments'), $access);
        ob_start();
        $contentLabel = $content === 'mail' ? 'Mail' : 'Anhang';
        $targetLabel = $target === 'customer' ? 'Unternehmen' : 'Lead';
        \page_start($contentLabel.' zuordnen', $contentLabel.' aus WeMail einem bestehenden '.$targetLabel.' zuordnen.');
        if (!empty($_GET['error'])) { echo '<div class="uk-alert-danger" uk-alert>'.\e((string)$_GET['error']).'</div>'; }
        echo '<div class="w-actionbar"><div><h2 class="w-card-title">'.$contentLabel.' zu bestehendem '.$targetLabel.'</h2><p class="w-card-subtitle">'.\e((string)($message['subject'] ?? '(ohne Betreff)')).'</p></div><div class="w-actions"><a class="wc-button wc-button--secondary" href="'.\e($this->mailReturnUrl($context, ['message_id'=>$messageId])).'">Zurück zu WeMail</a></div></div>';
        if ($content === 'attachments' && empty($message['hasAttachments'])) {
            echo '<div class="uk-alert-warning" uk-alert>Diese Nachricht enthält keine Anhänge.</div>';
        } else {
            echo '<form method="post" action="/mail/assign" class="uk-card uk-card-default uk-card-body w-card">'.\csrf_field().'<input type="hidden" name="message_id" value="'.\e($messageId).'"><input type="hidden" name="connection_id" value="'.(int)$context['selection']['connection_id'].'"><input type="hidden" name="mailbox_id" value="'.(int)$context['selection']['mailbox_id'].'"><input type="hidden" name="folder_id" value="'.\e((string)$context['selection']['folder_id']).'"><input type="hidden" name="assign_to" value="'.\e($target).'"><input type="hidden" name="content" value="'.\e($content).'">';
            echo '<label>'.$targetLabel.' auswählen</label><select class="uk-select" name="target_id" required><option value="">Bitte wählen</option>';
            foreach ($target === 'customer' ? $customers : $leads as $item) {
                $label = $target === 'customer' ? (string)$item['name'] : '#'.(int)$item['id'].' · '.(string)$item['customer_name'].' · '.(string)$item['subject'];
                echo '<option value="'.(int)$item['id'].'"'.\selected($selectedTargetId, (int)$item['id']).'>'.\e($label).'</option>';
            }
            echo '</select><div class="uk-margin-top"><button class="wc-button wc-button--primary'.($content === 'attachments' ? ' wemail-attachment-save' : '').'" type="submit">'.($content === 'mail' ? '<span uk-icon="mail"></span> Mail zuordnen' : 'Anhänge speichern').'</button></div></form>';
        }
        \page_end();
        return (string)ob_get_clean();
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
        if ($isWeMail) {
            $loadLimit = max(25, min(1000, (int)($_GET['limit'] ?? 25)));
            $pagination['page'] = 1;
            $pagination['per_page'] = $loadLimit;
            $pagination['offset'] = 0;
        }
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
            $access = \App\Services\M365ConnectionTokenService::accessToken($pdo, $currentUserId, $connectionId);
            $folders = \App\Services\M365FolderService::folders($pdo, $currentUserId, $mailbox, !empty($_GET['refresh']));
            if ($isWeMail) {
                $hiddenFolderNames = ['synchronisierungsprobleme', 'sync issues'];
                $folders = array_values(array_filter($folders, static function (array $folder) use ($hiddenFolderNames): bool {
                    $name = mb_strtolower(trim((string)($folder['displayName'] ?? '')), 'UTF-8');
                    $pathSegments = preg_split('~\s*/\s*~u', $name) ?: [$name];
                    $rootName = trim((string)($pathSegments[0] ?? ''));
                    return !in_array($rootName, $hiddenFolderNames, true);
                }));
            }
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
            $base = \App\Services\M365MailboxService::graphBase($mailbox);
            $top = (int)$pagination['per_page'] + 1;
            $skip = (int)$pagination['offset'];
            if ($q !== '') {
                $safe = str_replace('"', '', $q);
                $url = $base.'/messages?%24search='.\rawurlencode('"'.$safe.'"').'&%24top='.$top.'&%24select='.\rawurlencode($select).($skip > 0 ? '&%24skip='.$skip : '');
            } else {
                $url = $base.'/mailFolders/'.\rawurlencode($folderId).'/messages?%24top='.$top.'&%24orderby=receivedDateTime%20desc&%24select='.\rawurlencode($select).($skip > 0 ? '&%24skip='.$skip : '');
            }
            $result = \App\Services\GraphClient::request('GET', $url, $access);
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
            \App\Services\M365SelectionService::saveLast($pdo, $currentUserId, $connectionId, $mailboxId, $folderId, $folderName);
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }

        $selection['folder_id'] = $folderId;
        $existing = $targetOffer ? [] : $this->existingLeadMap($pdo, $rows, $currentUserId, $mailboxId, $mailbox);

        if ($isWeMail) {
            return $this->renderWeMailSurface($selection, $folders, $rows, $existing, $connectionId, $mailboxId, $folderId, $folderName, $mailbox, $q, $onlyAttachments, $error, $pagination, $hasNextPage);
        }

        ob_start();
        \page_start('E-Mail einlesen', $targetOffer ? 'Kundenmail auswählen und in die Angebotserfassung übernehmen.' : 'Microsoft-Konto, Postfach und Ordner auswählen und eine Nachricht als Lead übernehmen.');
        if (isset($_GET['error'])) {
            echo '<div class="uk-alert-danger" uk-alert>'.\e((string)$_GET['error']).'</div>';
        }
        if ($error !== '') {
            echo '<div class="uk-alert-warning" uk-alert><strong>Microsoft-Zugriff nicht möglich.</strong><br>'.\e($error).'<div class="uk-margin-small-top"><a class="uk-button uk-button-default uk-button-small" href="/admin/leads/mail-accounts"><span uk-icon="settings"></span> Mailkonten verwalten</a></div><div class="w-small w-muted uk-margin-small-top">Lesen benötigt Mail.Read beziehungsweise Mail.Read.Shared; Verschieben und Löschen zusätzlich Mail.ReadWrite beziehungsweise Mail.ReadWrite.Shared.</div></div>';
        }
        $mailInboxReturn = '/admin/leads/mail-inbox?'.http_build_query(array_filter(['target'=>$targetOffer ? $target : null, 'offer_id'=>$targetOfferId ?: null, 'customer_id'=>$requestedCustomerId ?: null]));
        $backUrl = $targetOfferId > 0 ? '/admin/offers/documents?id='.$targetOfferId : ($targetOffer ? '/admin/offers/create' : '/admin/leads/create'.($requestedCustomerId > 0 ? '?customer_id='.$requestedCustomerId : ''));
        echo '<div class="w-actionbar"><div><h2 class="w-card-title">'.($targetOffer ? 'Kundenmail für Angebot auswählen' : 'Neuen Lead aus E-Mail erstellen').'</h2><p class="w-card-subtitle">Mehrere Microsoft-Konten und Shared Mailboxes können als Quelle gewählt werden.</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="'.\e($backUrl).'"><span uk-icon="arrow-left"></span> '.($targetOfferId > 0 ? 'Zu den Dokumenten' : ($targetOffer ? 'Zur Angebotserfassung' : 'Zur Lead-Erfassung')).'</a><a class="uk-button uk-button-default" href="/admin/leads/mail-accounts"><span uk-icon="settings"></span> Mailkonten verwalten</a><a class="uk-button w-primary" href="/admin/leads/microsoft/connect?mode=personal_mail&return='.\rawurlencode($mailInboxReturn).'"><span uk-icon="plus"></span> Konto verbinden</a></div></div>';
        echo \App\Views\M365MailboxRenderer::selection($selection, $folders, $q, $onlyAttachments, '/admin/leads/mail-inbox', '<input type="hidden" name="page" value="1"><input type="hidden" name="per_page" value="'.(int)$pagination['per_page'].'">'.($targetOffer ? '<input type="hidden" name="target" value="'.\e($target).'">' : '').($targetOfferId > 0 ? '<input type="hidden" name="offer_id" value="'.$targetOfferId.'">' : '').($requestedCustomerId > 0 ? '<input type="hidden" name="customer_id" value="'.$requestedCustomerId.'">' : ''));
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
                    echo '<tr><td><div class="w-mail-inbox-from">'.\e($from !== '' ? $from : 'Unbekannter Absender').'</div><div class="w-mail-inbox-subject">'.\e((string)($message['subject'] ?? '(ohne Betreff)')).'</div><div class="w-mail-inbox-preview">'.\e((string)($message['bodyPreview'] ?? '')).'</div></td><td><div class="w-mail-inbox-date">'.\e($dt ? date('d.m.Y H:i', strtotime($dt)) : '—').'</div>'.(!empty($message['isRead']) ? '' : '<div class="uk-margin-small-top"><span class="uk-label">Neu</span></div>').'</td><td><span class="w-mail-inbox-attachment'.(!empty($message['hasAttachments']) ? ' has-attachment' : '').'">'.(!empty($message['hasAttachments']) ? 'Ja' : '<span class="w-muted">Nein</span>').'</span></td><td class="uk-text-right w-mail-inbox-actions">';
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

    private function renderWeMailSurface(array $selection, array $folders, array $rows, array $existing, int $connectionId, int $mailboxId, string $folderId, string $folderName, ?array $mailbox, string $q, bool $onlyAttachments, string $error, array $pagination, bool $hasNextPage): string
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
        $messageLoadError = '';
        $messageAttachments = [];
        $inlineImages = [];
        $inlineImageLoadError = '';
        $attachmentLoadError = '';
        $access = '';
        if ($selectedMessage && $selectedMessageId !== '' && $mailbox) {
            try {
                $access = \App\Services\M365ConnectionTokenService::accessToken(Database::pdo(), (int)(\current_user_id() ?: 0), $connectionId);
            } catch (Throwable $exception) {
                $messageLoadError = $exception->getMessage();
            }
            if ($access !== '') {
                $select = 'id,internetMessageId,conversationId,subject,from,toRecipients,ccRecipients,receivedDateTime,bodyPreview,body,hasAttachments,isRead';
                $requests = [
                    'message' => \App\Services\M365MailboxService::messageUrl($mailbox, $selectedMessageId).'?%24select='.\rawurlencode($select),
                    // hasAttachments ist bei reinen Inline-Bildern laut Graph nicht zuverlässig wahr; daher immer parallel abfragen.
                    'attachments' => \App\Services\M365MailboxService::messageUrl($mailbox, $selectedMessageId).'/attachments?%24top=50&%24select='.\rawurlencode('id,name,contentType,size,isInline'),
                ];
                $results = \App\Services\GraphClient::multiGet($requests, $access);
                if (isset($results['message'])) {
                    if ($results['message']['ok'] && !empty($results['message']['data']['id'])) {
                        $selectedMessage = array_replace($selectedMessage, $results['message']['data']);
                    } elseif (!$results['message']['ok']) {
                        $messageLoadError = (string)($results['message']['error'] ?? '');
                    }
                }
                if (isset($results['attachments'])) {
                    $messageBody = is_array($selectedMessage['body'] ?? null) ? (string)($selectedMessage['body']['content'] ?? '') : '';
                    $bodyCidKeys = $this->inlineImageCidKeys($messageBody);
                    if ($results['attachments']['ok']) {
                        $inlineCandidates = [];
                        foreach ((array)($results['attachments']['data']['value'] ?? []) as $attachment) {
                            if (!is_array($attachment) || empty($attachment['id'])) { continue; }
                            $mime = strtolower(trim((string)($attachment['contentType'] ?? '')));
                            $name = strtolower(trim((string)($attachment['name'] ?? '')));
                            $imageCandidate = str_starts_with($mime, 'image/') || preg_match('/\.(png|jpe?g|gif|webp|bmp)$/iu', $name) === 1;
                            if (!empty($attachment['isInline']) || ($bodyCidKeys && $imageCandidate)) {
                                $inlineCandidates[] = $attachment;
                            } else {
                                $messageAttachments[] = $attachment;
                            }
                        }
                        if ($inlineCandidates) {
                            $inlineRequests = [];
                            foreach ($inlineCandidates as $index => $attachment) {
                                $inlineRequests['inline_'.$index] = \App\Services\M365MailboxService::messageUrl($mailbox, $selectedMessageId).'/attachments/'.\rawurlencode((string)$attachment['id']);
                            }
                            $inlineResults = \App\Services\GraphClient::multiGet($inlineRequests, $access);
                            $inlineTotal = 0;
                            foreach ($inlineCandidates as $index => $attachment) {
                                $result = $inlineResults['inline_'.$index] ?? null;
                                if (!is_array($result) || empty($result['ok']) || !is_array($result['data'] ?? null)) {
                                    $inlineImageLoadError = (string)($result['error'] ?? 'Ein eingebettetes Bild konnte nicht geladen werden.');
                                    if (empty($attachment['isInline'])) { $messageAttachments[] = $attachment; }
                                    continue;
                                }
                                $full = array_replace($attachment, $result['data']);
                                $mime = strtolower(trim((string)($full['contentType'] ?? '')));
                                $mime = ['image/jpg'=>'image/jpeg', 'image/pjpeg'=>'image/jpeg', 'image/x-png'=>'image/png'][$mime] ?? $mime;
                                if ($mime === '' || $mime === 'application/octet-stream') {
                                    $extension = strtolower((string)pathinfo((string)($full['name'] ?? ''), PATHINFO_EXTENSION));
                                    $mime = ['png'=>'image/png', 'jpg'=>'image/jpeg', 'jpeg'=>'image/jpeg', 'gif'=>'image/gif', 'webp'=>'image/webp', 'bmp'=>'image/bmp'][$extension] ?? $mime;
                                }
                                if (!in_array($mime, ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/bmp'], true)) {
                                    if (empty($attachment['isInline'])) { $messageAttachments[] = $attachment; }
                                    continue;
                                }
                                $binary = base64_decode((string)($full['contentBytes'] ?? ''), true);
                                if ($binary === false || $binary === '' || strlen($binary) > 5 * 1024 * 1024 || $inlineTotal + strlen($binary) > 15 * 1024 * 1024) {
                                    if (empty($attachment['isInline'])) { $messageAttachments[] = $attachment; }
                                    continue;
                                }
                                $inlineTotal += strlen($binary);
                                $dataUrl = 'data:'.$mime.';base64,'.base64_encode($binary);
                                $matched = false;
                                foreach ([$full['contentId'] ?? '', $full['name'] ?? ''] as $reference) {
                                    $key = $this->inlineImageReferenceKey((string)$reference);
                                    if ($key === '') { continue; }
                                    foreach ($bodyCidKeys as $bodyCidKey => $_) {
                                        $bodyCidFilename = explode('@', $bodyCidKey, 2)[0];
                                        if ($key === $bodyCidKey || $key === $bodyCidFilename) {
                                            $inlineImages[$bodyCidKey] = $dataUrl;
                                            $matched = true;
                                        }
                                    }
                                }
                                if (!$matched) {
                                    if (empty($attachment['isInline'])) {
                                        $messageAttachments[] = $attachment;
                                    } else {
                                        $inlineImageLoadError = 'Ein eingebettetes Bild konnte keiner Content-ID im Mailinhalt zugeordnet werden.';
                                    }
                                }
                            }
                        }
                    } else {
                        $attachmentLoadError = (string)($results['attachments']['error'] ?? '');
                        if ($bodyCidKeys) { $inlineImageLoadError = $attachmentLoadError; }
                    }
                }
            }
        }
        $baseQuery = ['connection_id'=>$connectionId ?: null, 'mailbox_id'=>$mailboxId ?: null];
        $mailboxAddress = trim((string)($mailbox['mailbox_address'] ?? '')) ?: 'Kein Postfach verbunden';
        $visibleFolderName = trim((string)(preg_replace('~^Posteingang\s*/\s*~iu', '', $folderName) ?? $folderName));
        if ($visibleFolderName === '') { $visibleFolderName = 'Posteingang'; }

        ob_start();
        \page_start('WeMail', 'Outlook light für WeConnect.');
        echo '<link rel="stylesheet" href="/assets/admin/wemail.css?v=1">';
        echo '<link rel="stylesheet" href="/assets/admin/wemail-resizable.css?v=19">';
        echo '<div class="wemail-app" data-wemail-app>';
        if (!empty($_GET['mail_notice'])) { echo '<div class="wemail-flash is-success">'.\e((string)$_GET['mail_notice']).'</div>'; }
        if (!empty($_GET['mail_error'])) {
            $permissionAction = '';
            if (!empty($_GET['mail_write_permission'])) {
                $writeAccess = $this->mailWriteAccess($selection, $mailbox);
                $returnUrl = '/mail?'.http_build_query(array_filter([
                    'connection_id'=>$connectionId ?: null,
                    'mailbox_id'=>$mailboxId ?: null,
                    'folder_id'=>$folderId !== '' ? $folderId : null,
                    'message_id'=>$selectedMessageId !== '' ? $selectedMessageId : null,
                    'q'=>$q !== '' ? $q : null,
                    'has_attachments'=>$onlyAttachments ? 1 : null,
                ], static fn($value): bool => $value !== null && $value !== ''));
                $reconnectUrl = '/admin/leads/microsoft/connect?mode=renew&connection_id='.(int)$writeAccess['connection_id'].'&return='.\rawurlencode($returnUrl);
                if ((string)$writeAccess['email'] !== '') { $reconnectUrl .= '&login_hint='.\rawurlencode((string)$writeAccess['email']); }
                $permissionAction = '<a class="wc-button wc-button--secondary wc-button--small wemail-flash__action" href="'.\e($reconnectUrl).'"><span uk-icon="lock"></span> WeMail-Schreibzugriff freigeben</a>';
            }
            echo '<div class="wemail-flash is-error"><span>'.\e((string)$_GET['mail_error']).'</span>'.$permissionAction.'</div>';
        }
        echo '<header class="wemail-topbar"><div class="wemail-topbar__brand"><button class="wemail-icon-button" type="button" data-wemail-folders-toggle aria-controls="wemailFolders" aria-expanded="true" title="Postfach ein-/ausblenden"><span uk-icon="menu"></span></button><div><strong>WeMail</strong><span>Mail und Kundenarbeit verbunden</span></div></div><div class="wemail-topbar__search"><form method="get" action="/mail"><input type="hidden" name="connection_id" value="'.$connectionId.'"><input type="hidden" name="mailbox_id" value="'.$mailboxId.'"><input type="hidden" name="folder_id" value="'.\e($folderId).'"><span uk-icon="search"></span><input type="search" name="q" value="'.\e($q).'" placeholder="E-Mails durchsuchen"><label title="Nur Nachrichten mit Anhang"><input type="checkbox" name="has_attachments" value="1"'.($onlyAttachments ? ' checked' : '').'></label></form></div><div class="wemail-topbar__actions"><a class="wc-button wc-button--primary" href="/admin/leads/send-external"><span uk-icon="pencil"></span> Neue Mail</a><a class="wc-button wc-button--ghost" href="/admin" target="wenzel-weconnect"><span uk-icon="grid"></span> WeConnect</a></div></header>';
        echo '<button class="wemail-folder-backdrop" type="button" data-wemail-folders-close aria-label="Postfach schließen" hidden></button>';
        echo '<div class="wemail-workspace">';
        echo '<aside class="wemail-folders" id="wemailFolders" data-wemail-folders><div class="wemail-pane-head"><span class="wemail-pane-icon"><span uk-icon="mail"></span></span><div><strong>Postfach</strong><span>'.\e($mailboxAddress).'</span></div><button class="wemail-icon-button wemail-folders-close" type="button" data-wemail-folders-close aria-label="Postfach ausblenden"><span uk-icon="chevron-left"></span></button></div>';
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
        echo '</nav><div class="wemail-folders__foot"><a href="/admin/leads/mail-accounts"><span uk-icon="settings"></span> Postfächer verwalten</a></div></aside>';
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
                $from = \wenzel_graph_mail_address_text(is_array($message['from'] ?? null) ? $message['from'] : null);
                $dt = \wenzel_graph_mail_date_to_db((string)($message['receivedDateTime'] ?? ''));
                $query = $baseQuery + ['folder_id'=>$folderId, 'message_id'=>$messageId, 'q'=>$q !== '' ? $q : null, 'has_attachments'=>$onlyAttachments ? 1 : null];
                $messageUrl = '/mail?'.http_build_query(array_filter($query, static fn($value): bool => $value !== null && $value !== ''));
                $messageRef = \wenzel_lead_mail_source_reference((int)(\current_user_id() ?: 0), $message, $mailboxId, $mailboxAddress);
                $messageLeadId = (int)($existing[$messageRef] ?? 0);
                $leadUrl = $messageLeadId > 0
                    ? '/admin/leads/show?id='.$messageLeadId
                    : '/admin/leads/mail-inbox/create?message_id='.\rawurlencode($messageId).'&connection_id='.$connectionId.'&mailbox_id='.$mailboxId.'&folder_id='.\rawurlencode($folderId);
                $assignBase = '/mail/attachments/assign?'.http_build_query($baseQuery + ['folder_id'=>$folderId, 'message_id'=>$messageId]);
                $composeBase = '/mail/compose?'.http_build_query($baseQuery + ['folder_id'=>$folderId, 'message_id'=>$messageId]);
                echo '<a class="wemail-message'.($messageId === $selectedMessageId ? ' is-active' : '').(!empty($message['isRead']) ? '' : ' is-unread').'" href="'.\e($messageUrl).'" data-wemail-message data-message-id="'.\e($messageId).'" data-message-url="'.\e($messageUrl).'" data-compose-url="'.\e($composeBase).'" data-lead-url="'.\e($leadUrl).'" data-lead-label="'.\e($messageLeadId > 0 ? 'Verknüpften Lead #'.$messageLeadId.' öffnen' : 'Lead zuordnen').'" data-has-attachments="'.(!empty($message['hasAttachments']) ? '1' : '0').'" data-attachment-customer-url="'.\e($assignBase.'&assign_to=customer').'" data-attachment-lead-url="'.\e($assignBase.'&assign_to=lead'.($messageLeadId > 0 ? '&target_id='.$messageLeadId : '')).'"><div class="wemail-message__line"><strong>'.\e($from !== '' ? $from : 'Unbekannter Absender').'</strong><span class="wemail-message__meta">'.(!empty($message['hasAttachments']) ? '<span class="wemail-message__attachment" title="Diese E-Mail enthält Anhänge" aria-label="Mit Anhängen"></span>' : '').'<time>'.\e($dt ? date('d.m. H:i', strtotime($dt)) : '').'</time></span></div><div class="wemail-message__subject">'.\e((string)($message['subject'] ?? '(ohne Betreff)')).'</div><div class="wemail-message__preview">'.\e((string)($message['bodyPreview'] ?? '')).'</div></a>';
            }
            echo '</div>';
            if ($hasNextPage && (int)$pagination['per_page'] < 1000) {
                $moreQuery = $_GET;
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
            $from = \wenzel_graph_mail_address_text(is_array($selectedMessage['from'] ?? null) ? $selectedMessage['from'] : null);
            $senderAddress = \wenzel_graph_mail_address_parts(is_array($selectedMessage['from'] ?? null) ? $selectedMessage['from'] : null);
            $avatarContext = $this->senderAvatarContext(Database::pdo(), (string)($senderAddress['email'] ?? ''));
            $dt = \wenzel_graph_mail_date_to_db((string)($selectedMessage['receivedDateTime'] ?? ''));
            $ref = \wenzel_lead_mail_source_reference((int)(\current_user_id() ?: 0), $selectedMessage, $mailboxId, $mailboxAddress);
            $leadId = (int)($existing[$ref] ?? 0);
            $leadActionQuery = ['message_id'=>$selectedMessageId, 'connection_id'=>$connectionId, 'mailbox_id'=>$mailboxId, 'folder_id'=>$folderId];
            $newLeadMailUrl = '/admin/leads/mail-inbox/create?'.http_build_query($leadActionQuery + ['import_mode'=>'mail_with_attachments']);
            $newLeadAttachmentsUrl = '/admin/leads/mail-inbox/create?'.http_build_query($leadActionQuery + ['import_mode'=>'attachments_only']);
            $existingLeadMailUrl = '/mail/assign?'.http_build_query($leadActionQuery + ['content'=>'mail', 'assign_to'=>'lead']);
            $existingLeadAttachmentsUrl = '/mail/assign?'.http_build_query($leadActionQuery + ['content'=>'attachments', 'assign_to'=>'lead']);
            $customerAttachmentsUrl = '/mail/assign?'.http_build_query($leadActionQuery + ['content'=>'attachments', 'assign_to'=>'customer']);
            $attachmentActionsAvailable = !empty($selectedMessage['hasAttachments']);
            $leadMenu = '<div class="wemail-lead-action"><button class="wc-button wc-button--main-action" type="button" aria-haspopup="menu"><span uk-icon="link"></span> Lead <span uk-icon="chevron-down"></span></button><div class="wemail-lead-menu" uk-dropdown="mode: click; pos: bottom-right; offset: 8" role="menu">';
            if ($leadId > 0) { $leadMenu .= '<a class="wemail-lead-menu__current" href="/admin/leads/show?id='.$leadId.'" role="menuitem"><span uk-icon="check"></span><span>Lead #'.$leadId.' öffnen</span></a><div class="wemail-lead-menu__separator"></div>'; }
            $leadMenu .= '<div class="wemail-lead-menu__label">Mail</div><a href="'.\e($newLeadMailUrl).'" role="menuitem"><span uk-icon="plus-circle"></span><span>Neuer Lead</span></a><a href="'.\e($existingLeadMailUrl).'" role="menuitem"><span uk-icon="link"></span><span>Zu bestehendem Lead</span></a><div class="wemail-lead-menu__separator"></div><div class="wemail-lead-menu__label">Anhang</div>';
            if ($attachmentActionsAvailable) {
                $leadMenu .= '<a href="'.\e($newLeadAttachmentsUrl).'" role="menuitem"><span uk-icon="plus-circle"></span><span>Neuer Lead</span></a><a href="'.\e($existingLeadAttachmentsUrl).'" role="menuitem"><span uk-icon="link"></span><span>Zu bestehendem Lead</span></a><a href="'.\e($customerAttachmentsUrl).'" role="menuitem"><span uk-icon="users"></span><span>Zu Unternehmen</span></a>';
            } else {
                $leadMenu .= '<span class="is-disabled" aria-disabled="true"><span uk-icon="plus-circle"></span><span>Neuer Lead</span></span><span class="is-disabled" aria-disabled="true"><span uk-icon="link"></span><span>Zu bestehendem Lead</span></span><span class="is-disabled" aria-disabled="true"><span uk-icon="users"></span><span>Zu Unternehmen</span></span>';
            }
            $leadMenu .= '</div></div>';
            $composeUrl = '/mail/compose?'.http_build_query($leadActionQuery);
            echo '<div class="wemail-reader__toolbar"><a class="wc-button wc-button--secondary" href="'.\e($composeUrl.'&action=reply').'"><span uk-icon="reply"></span> Antworten</a><a class="wc-button wc-button--secondary" href="'.\e($composeUrl.'&action=reply_all').'"><span uk-icon="users"></span> Allen antworten</a><a class="wc-button wc-button--secondary" href="'.\e($composeUrl.'&action=forward').'"><span uk-icon="forward"></span> Weiterleiten</a><span class="wemail-toolbar-spacer"></span>'.$leadMenu.'</div>';
            $body = is_array($selectedMessage['body'] ?? null) ? $selectedMessage['body'] : [];
            $bodyContent = (string)($body['content'] ?? '');
            $bodyIsHtml = strtolower((string)($body['contentType'] ?? '')) === 'html';
            if ($bodyContent === '') { $bodyContent = (string)($selectedMessage['bodyPreview'] ?? ''); }
            if ($bodyIsHtml && $bodyContent !== '') {
                $bodyContent = $this->embedInlineImages($bodyContent, $inlineImages);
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
            $access = \App\Services\M365ConnectionTokenService::accessToken($pdo, $currentUserId, $connectionId);
            $select = 'id,internetMessageId,conversationId,subject,from,toRecipients,ccRecipients,receivedDateTime,bodyPreview,body,hasAttachments';
            $message = \App\Services\GraphClient::request('GET', \App\Services\M365MailboxService::messageUrl($mailbox, $messageId).'?%24select='.\rawurlencode($select), $access);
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
            if (strtolower((string)($body['contentType'] ?? '')) === 'html' && trim($bodyContent) !== '') {
                $bodyContent = $this->embedMessageInlineImagesForPreview($mailbox, $messageId, $bodyContent, $access);
            }
            $bodyText = strtolower((string)($body['contentType'] ?? '')) === 'html' ? \wenzel_html_to_plain_text($bodyContent) : trim($bodyContent);
            $mailDate = \wenzel_graph_mail_date_to_db((string)($message['receivedDateTime'] ?? ''));

            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
                $this->storeLeadFromMessage($message, $messageId, $mailbox, $sender, $sourceReference, $connectionId, $mailboxId, $folderId, $bodyText, $mailDate);
            }

            ob_start();
            \page_start('E-Mail als Lead übernehmen', 'Outlook-Mail prüfen, Unternehmen zuordnen und als Lead anlegen.');
            echo '<link rel="stylesheet" href="/assets/admin/leads.css?v=9">';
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
        $selectedCustomerRow = null;
        foreach ($customers as $customer) {
            if ((int)($customer['id'] ?? 0) === $selectedCustomer) { $selectedCustomerRow = $customer; break; }
        }
        echo '<div class="uk-alert-primary" uk-alert><strong>Quelle:</strong> '.\e((string)$mailbox['mailbox_address']).' · '.\e((string)$sender['email']).'<br>'.\e((string)$match['label']).'</div><form method="post" id="mailLeadCreateForm" class="uk-card uk-card-default uk-card-body w-card">'.\csrf_field().'<input type="hidden" name="message_id" value="'.\e($messageId).'"><input type="hidden" name="connection_id" value="'.$connectionId.'"><input type="hidden" name="mailbox_id" value="'.$mailboxId.'"><input type="hidden" name="folder_id" value="'.\e($folderId).'"><div class="uk-grid-small" uk-grid><div class="uk-width-1-2@m"><div class="w-lead-entity-field" id="mailLeadCustomerPicker"><div class="w-lead-field-label"><label for="mailLeadCustomerFilter">Unternehmen *</label><span class="w-lead-live-badge"><span uk-icon="icon: search; ratio: .65"></span> Livesuche</span></div><div class="w-lead-search-control"><span class="w-lead-search-control__icon" uk-icon="search"></span><input class="uk-input" type="search" id="mailLeadCustomerFilter" autocomplete="off" placeholder="Firmenname, Kundennummer oder Ort …" aria-autocomplete="list" aria-controls="mailLeadCustomerResults" aria-required="true"><button class="w-lead-search-clear" type="button" id="mailLeadCustomerClear" aria-label="Unternehmen entfernen"><span uk-icon="close"></span></button></div><div class="w-lead-live-results" id="mailLeadCustomerResults" role="listbox"></div><div class="w-lead-selected-value" id="mailLeadCustomerSelected" aria-live="polite"></div><select class="w-lead-hidden-select" name="customer_id" id="mailLeadCustomer" aria-hidden="true" tabindex="-1"><option value="">Bitte wählen</option>';
        if ($selectedCustomerRow) {
            echo '<option value="'.(int)$selectedCustomerRow['id'].'" data-name="'.\e((string)$selectedCustomerRow['name']).'" data-number="'.\e((string)($selectedCustomerRow['main_customer_number'] ?? '')).'" selected>'.\e((string)$selectedCustomerRow['name']).'</option>';
        }
        echo '</select><div class="w-lead-help">Mindestens zwei Zeichen eingeben und das Unternehmen aus der Trefferliste wählen.</div></div></div><div class="uk-width-1-2@m"><label>Ansprechpartner</label><select class="uk-select" name="customer_contact_id" id="mailLeadContact"><option value="">Kein Ansprechpartner</option>';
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
        $selectedImportMode = (string)($_POST['import_mode'] ?? $_GET['import_mode'] ?? ($hasAttachments ? 'mail_with_attachments' : 'mail_only'));
        if (!in_array($selectedImportMode, ['mail_with_attachments', 'mail_only', 'attachments_only'], true)) { $selectedImportMode = $hasAttachments ? 'mail_with_attachments' : 'mail_only'; }
        if (!$hasAttachments && $selectedImportMode !== 'mail_only') { $selectedImportMode = 'mail_only'; }
        $previewText = $bodyText !== '' ? $bodyText : (string)($message['bodyPreview'] ?? '');
        if ($bodyIsHtml && trim($bodyContent) !== '') {
            $previewDocument = '<!doctype html><html><head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; img-src data: cid: https:; style-src \'unsafe-inline\'"><meta name="viewport" content="width=device-width,initial-scale=1"><style>html{background:#fff}body{box-sizing:border-box;margin:0;padding:16px;color:#222;font:14px/1.45 Arial,sans-serif;overflow-wrap:anywhere}img{max-width:100%;height:auto}table{max-width:100%}</style></head><body>'.$bodyContent.'</body></html>';
            $mailPreview = '<iframe title="HTML-Vorschau des Mailinhalts" sandbox="" referrerpolicy="no-referrer" style="display:block;width:100%;height:600px;border:1px solid #dfe3e8;border-radius:4px;background:#fff" srcdoc="'.\e($previewDocument).'"></iframe>';
        } else {
            $mailPreview = '<div class="w-mail-body uk-text-break" style="white-space:pre-wrap">'.\e($previewText).'</div>';
        }
        echo '</select></div><div class="uk-width-1-1"><label>Betreff *</label><input class="uk-input" name="subject" required value="'.\e((string)($message['subject'] ?? '')).'"></div><div class="uk-width-1-3@m"><label>Wiedervorlage</label><input class="uk-input" type="datetime-local" name="follow_up_at"></div><div class="uk-width-1-1"><fieldset><legend><strong>Was soll eingelesen werden?</strong></legend><div class="uk-grid-small uk-child-width-1-3@m" uk-grid><label><input class="uk-radio" type="radio" name="import_mode" value="mail_with_attachments"'.($selectedImportMode === 'mail_with_attachments' ? ' checked' : '').($hasAttachments ? '' : ' disabled').'> Mail mit Anhängen</label><label><input class="uk-radio" type="radio" name="import_mode" value="mail_only"'.($selectedImportMode === 'mail_only' ? ' checked' : '').'> Nur Mail</label><label><input class="uk-radio" type="radio" name="import_mode" value="attachments_only"'.($selectedImportMode === 'attachments_only' ? ' checked' : '').($hasAttachments ? '' : ' disabled').'> Nur Anhänge</label></div></fieldset></div></div><div class="uk-margin-top uk-flex uk-flex-between uk-flex-middle"><div class="w-small w-muted">Konto, Postfach, Ordner, Message-ID, Conversation-ID und Importart werden protokolliert.</div><button class="uk-button w-primary"><span uk-icon="download"></span> Lead aus E-Mail anlegen</button></div></form><div class="uk-card uk-card-default uk-card-body w-card uk-margin"><h3>Mailinhalt</h3>'.$mailPreview.'</div><script src="/assets/admin/lead-mail-create.js?v=1"></script>';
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
        $paginationPath = (string)(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '');
        if (in_array($paginationPath, ['/mail', '/admin/wemail'], true) || !empty($_GET['wemail'])) {
            unset($query['message_id'], $query['wemail']);
        }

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
        $path = (string)(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '');
        $isWeMail = in_array($path, ['/mail', '/admin/wemail'], true) || !empty($_GET['wemail']);
        if ($isWeMail) { unset($query['message_id'], $query['wemail']); }
        $query['page'] = max(1, $page);
        $query['per_page'] = $perPage;
        return ($isWeMail ? '/mail' : '/admin/leads/mail-inbox').'?'.http_build_query($query);
    }

    private function mailContextQuery(array $context): array
    {
        return [
            'connection_id'=>(int)$context['selection']['connection_id'],
            'mailbox_id'=>(int)$context['selection']['mailbox_id'],
            'folder_id'=>(string)$context['selection']['folder_id'],
        ];
    }

    private function senderAvatarContext(mixed $pdo, string $email): array
    {
        $email = mb_strtolower(trim($email), 'UTF-8');
        $match = \wenzel_lead_mail_customer_match($pdo, $email);
        if ((string)($match['match_type'] ?? '') === 'contact_email') {
            $contactName = trim((string)($match['contact_name'] ?? ''));
            return ['class'=>'is-contact', 'label'=>'Kontakt in WeConnect'.($contactName !== '' ? ': '.$contactName : '')];
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) && \db_table_exists($pdo, 'users')) {
            try {
                $columns = \db_table_columns($pdo, 'users');
                if (isset($columns['email'])) {
                    $statusSql = isset($columns['status']) ? " AND status='active'" : '';
                    $statement = $pdo->prepare('SELECT name FROM users WHERE LOWER(TRIM(email))=:email'.$statusSql.' ORDER BY id ASC LIMIT 1');
                    $statement->execute([':email'=>$email]);
                    $userName = trim((string)($statement->fetchColumn() ?: ''));
                    if ($userName !== '') { return ['class'=>'is-contact', 'label'=>'Kontakt in WeConnect: '.$userName]; }
                }
            } catch (Throwable) {
                // Die Kunden-/Domainzuordnung bleibt auch bei älteren Benutzerschemata verfügbar.
            }
        }
        if ((int)($match['customer_id'] ?? 0) > 0) {
            $customerName = trim((string)($match['customer_name'] ?? ''));
            return ['class'=>'is-company', 'label'=>'Unternehmensdomain in WeConnect'.($customerName !== '' ? ': '.$customerName : '')];
        }
        return ['class'=>'is-unknown', 'label'=>'Absender nicht in WeConnect'];
    }

    private function mailReturnUrl(array $context, array $extra = []): string
    {
        return '/mail?'.http_build_query($this->mailContextQuery($context) + $extra);
    }

    private function messageFileAttachments(array $context, string $messageId): array
    {
        $mailbox = $context['selection']['mailbox'];
        if (!$mailbox) { throw new RuntimeException('Das Postfach ist nicht verfügbar.'); }
        $access = \App\Services\M365ConnectionTokenService::accessToken($context['pdo'], (int)$context['user_id'], (int)$context['selection']['connection_id']);
        $base = \App\Services\M365MailboxService::messageUrl($mailbox, $messageId).'/attachments';
        $result = \App\Services\GraphClient::request('GET', $base.'?%24top=50', $access);
        $files = [];
        foreach ((array)($result['value'] ?? []) as $attachment) {
            if (!is_array($attachment) || (string)($attachment['@odata.type'] ?? '') !== '#microsoft.graph.fileAttachment' || !empty($attachment['isInline'])) { continue; }
            $attachmentId = (string)($attachment['id'] ?? '');
            if ($attachmentId === '') { continue; }
            $full = $attachment;
            if (empty($full['contentBytes'])) { $full = \App\Services\GraphClient::request('GET', $base.'/'.\rawurlencode($attachmentId), $access); }
            $binary = base64_decode((string)($full['contentBytes'] ?? ''), true);
            if ($binary === false || $binary === '') { continue; }
            $files[] = ['name'=>(string)($full['name'] ?? 'Mailanhang'), 'mime'=>(string)($full['contentType'] ?? 'application/octet-stream'), 'binary'=>$binary];
        }
        return $files;
    }

    private function embedMessageInlineImagesForPreview(array $mailbox, string $messageId, string $html, string $access): string
    {
        $bodyCidKeys = $this->inlineImageCidKeys($html);
        if (!$bodyCidKeys) { return $html; }

        try {
            $base = \App\Services\M365MailboxService::messageUrl($mailbox, $messageId).'/attachments';
            $list = \App\Services\GraphClient::request('GET', $base.'?%24top=50&%24select='.\rawurlencode('id,name,contentType,size,isInline'), $access);
            $candidates = [];
            foreach ((array)($list['value'] ?? []) as $attachment) {
                if (!is_array($attachment) || empty($attachment['id'])) { continue; }
                $mime = strtolower(trim((string)($attachment['contentType'] ?? '')));
                $name = strtolower(trim((string)($attachment['name'] ?? '')));
                if (str_starts_with($mime, 'image/') || preg_match('/\.(png|jpe?g|gif|webp|bmp)$/iu', $name) === 1) {
                    $candidates[] = $attachment;
                }
            }
            if (!$candidates) { return $html; }

            $requests = [];
            foreach ($candidates as $index => $attachment) {
                $requests['preview_inline_'.$index] = $base.'/'.\rawurlencode((string)$attachment['id']);
            }
            $results = \App\Services\GraphClient::multiGet($requests, $access);
            $inlineImages = [];
            $inlineTotal = 0;
            foreach ($candidates as $index => $attachment) {
                $result = $results['preview_inline_'.$index] ?? null;
                if (!is_array($result) || empty($result['ok']) || !is_array($result['data'] ?? null)) { continue; }
                $full = array_replace($attachment, $result['data']);
                $mime = strtolower(trim((string)($full['contentType'] ?? '')));
                $mime = ['image/jpg'=>'image/jpeg', 'image/pjpeg'=>'image/jpeg', 'image/x-png'=>'image/png'][$mime] ?? $mime;
                if ($mime === '' || $mime === 'application/octet-stream') {
                    $extension = strtolower((string)pathinfo((string)($full['name'] ?? ''), PATHINFO_EXTENSION));
                    $mime = ['png'=>'image/png', 'jpg'=>'image/jpeg', 'jpeg'=>'image/jpeg', 'gif'=>'image/gif', 'webp'=>'image/webp', 'bmp'=>'image/bmp'][$extension] ?? $mime;
                }
                if (!in_array($mime, ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/bmp'], true)) { continue; }
                $binary = base64_decode((string)($full['contentBytes'] ?? ''), true);
                if ($binary === false || $binary === '' || strlen($binary) > 5 * 1024 * 1024 || $inlineTotal + strlen($binary) > 15 * 1024 * 1024) { continue; }
                $inlineTotal += strlen($binary);
                $dataUrl = 'data:'.$mime.';base64,'.base64_encode($binary);
                foreach ([$full['contentId'] ?? '', $full['name'] ?? ''] as $reference) {
                    $key = $this->inlineImageReferenceKey((string)$reference);
                    if ($key === '') { continue; }
                    foreach ($bodyCidKeys as $bodyCidKey => $_) {
                        $bodyCidFilename = explode('@', $bodyCidKey, 2)[0];
                        if ($key === $bodyCidKey || $key === $bodyCidFilename) { $inlineImages[$bodyCidKey] = $dataUrl; }
                    }
                }
            }
            return $this->embedInlineImages($html, $inlineImages);
        } catch (Throwable $exception) {
            error_log('Lead-Mail-Vorschau: Inline-Bilder konnten nicht geladen werden: '.$exception->getMessage());
            return $html;
        }
    }

    private function inlineImageReferenceKey(string $reference): string
    {
        $reference = rawurldecode(html_entity_decode(trim($reference), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $reference = preg_replace('/^cid:/iu', '', $reference) ?? $reference;
        return mb_strtolower(trim($reference, " \t\n\r\0\x0B<>\"'"), 'UTF-8');
    }

    /** @return array<string,true> */
    private function inlineImageCidKeys(string $html): array
    {
        if (stripos($html, 'cid:') === false || preg_match_all('~cid:([^"\'\s)>]+)~iu', $html, $matches) < 1) { return []; }
        $keys = [];
        foreach ((array)($matches[1] ?? []) as $reference) {
            $key = $this->inlineImageReferenceKey((string)$reference);
            if ($key !== '') { $keys[$key] = true; }
        }
        return $keys;
    }

    /** @param array<string,string> $inlineImages */
    private function embedInlineImages(string $html, array $inlineImages): string
    {
        if (!$inlineImages || stripos($html, 'cid:') === false) { return $html; }
        return preg_replace_callback('~cid:([^"\'\s)>]+)~iu', function (array $match) use ($inlineImages): string {
            $key = $this->inlineImageReferenceKey((string)$match[1]);
            return $inlineImages[$key] ?? (string)$match[0];
        }, $html) ?? $html;
    }

    /** @return list<string> */
    private function graphRecipientEmails(mixed $recipients): array
    {
        $emails = [];
        foreach (is_array($recipients) ? $recipients : [] as $recipient) {
            $email = strtolower(trim((string)($recipient['emailAddress']['address'] ?? '')));
            if (filter_var($email, FILTER_VALIDATE_EMAIL)) { $emails[$email] = $email; }
        }
        return array_values($emails);
    }

    private function graphRecipientLabel(mixed $recipient): string
    {
        $name = trim((string)($recipient['emailAddress']['name'] ?? ''));
        $email = trim((string)($recipient['emailAddress']['address'] ?? ''));
        return $name !== '' ? $name.($email !== '' ? ' <'.$email.'>' : '') : $email;
    }

    /** @param list<string> $emails @return list<string> */
    private function uniqueEmails(array $emails): array
    {
        $unique = [];
        foreach ($emails as $email) {
            $email = strtolower(trim($email));
            if (filter_var($email, FILTER_VALIDATE_EMAIL)) { $unique[$email] = $email; }
        }
        return array_values($unique);
    }

    /** @return list<string> */
    private function composeRecipientList(string $value, string $label): array
    {
        $emails = [];
        foreach (preg_split('/[,;\r\n]+/', $value) ?: [] as $candidate) {
            $candidate = trim($candidate);
            if ($candidate === '') { continue; }
            if (!filter_var($candidate, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException($label.' enthält eine ungültige E-Mail-Adresse: '.$candidate); }
            $emails[strtolower($candidate)] = $candidate;
        }
        return array_values($emails);
    }

    /** @param list<string> $emails */
    private function graphRecipientPayload(array $emails): array
    {
        return array_map(static fn(string $email): array => ['emailAddress'=>['address'=>$email]], $emails);
    }

    /** @return list<array{name:string,mime:string,content:string}> */
    private function composeUploads(mixed $input): array
    {
        if (!is_array($input) || !isset($input['name'])) { return []; }
        $names = is_array($input['name']) ? $input['name'] : [$input['name']];
        $tmpNames = is_array($input['tmp_name'] ?? null) ? $input['tmp_name'] : [$input['tmp_name'] ?? ''];
        $sizes = is_array($input['size'] ?? null) ? $input['size'] : [$input['size'] ?? 0];
        $errors = is_array($input['error'] ?? null) ? $input['error'] : [$input['error'] ?? UPLOAD_ERR_NO_FILE];
        if (count($names) > 10) { throw new RuntimeException('Maximal zehn neue Anhänge sind pro Nachricht erlaubt.'); }
        $attachments = [];
        foreach ($names as $index => $originalName) {
            $error = (int)($errors[$index] ?? UPLOAD_ERR_NO_FILE);
            if ($error === UPLOAD_ERR_NO_FILE) { continue; }
            if ($error !== UPLOAD_ERR_OK) { throw new RuntimeException('Ein Anhang konnte nicht vollständig hochgeladen werden.'); }
            $size = max(0, (int)($sizes[$index] ?? 0));
            if ($size < 1 || $size > 3 * 1024 * 1024) { throw new RuntimeException('Neue Anhänge dürfen jeweils maximal 3 MB groß sein.'); }
            $tmpName = (string)($tmpNames[$index] ?? '');
            if ($tmpName === '' || !is_uploaded_file($tmpName)) { throw new RuntimeException('Ein hochgeladener Anhang ist nicht verfügbar.'); }
            $content = file_get_contents($tmpName);
            if ($content === false) { throw new RuntimeException('Ein Anhang konnte nicht gelesen werden.'); }
            $name = trim(str_replace(["\r", "\n", '/', '\\'], '_', (string)$originalName)) ?: 'Anhang';
            $mime = class_exists('finfo') ? (string)((new \finfo(FILEINFO_MIME_TYPE))->file($tmpName) ?: 'application/octet-stream') : 'application/octet-stream';
            $attachments[] = ['name'=>$name, 'mime'=>$mime, 'content'=>$content];
        }
        return $attachments;
    }

    private function context(): array
    {
        \require_login();
        Auth::requirePermission(in_array((string)($_GET['target'] ?? $_POST['target'] ?? ''), ['offer','offer_document'], true) ? 'offers.edit' : 'customers.edit');
        $pdo = Database::pdo();
        \wenzel_leads_schema_ensure($pdo);
        \wenzel_lead_email_import_schema_ensure($pdo);
        \App\Services\M365ConnectionSchemaService::ensure($pdo);
        $currentUserId = (int)(\current_user_id() ?: 0);
        $connectionId = (int)($_GET['connection_id'] ?? $_POST['connection_id'] ?? 0);
        $mailboxId = (int)($_GET['mailbox_id'] ?? $_POST['mailbox_id'] ?? 0);
        $folderId = trim((string)($_GET['folder_id'] ?? $_POST['folder_id'] ?? ''));
        $selection = \App\Services\M365SelectionService::selection($pdo, $currentUserId, $connectionId, $mailboxId, $folderId);
        return ['pdo' => $pdo, 'user_id' => $currentUserId, 'selection' => $selection];
    }

    private function mailWriteAccess(array $selection, ?array $mailbox): array
    {
        $connectionId = (int)($selection['connection_id'] ?? 0);
        $connection = null;
        foreach ((array)($selection['connections'] ?? []) as $candidate) {
            if ((int)($candidate['id'] ?? 0) === $connectionId) { $connection = $candidate; break; }
        }
        $shared = (string)($mailbox['mailbox_type'] ?? 'personal') === 'shared';
        $requiredScope = $shared ? 'Mail.ReadWrite.Shared' : 'Mail.ReadWrite';
        $scopes = (string)($connection['granted_scopes'] ?? '');

        return [
            'allowed'=>$connection !== null && \App\Services\M365ScopeService::has($scopes, $requiredScope),
            'connection_id'=>$connectionId,
            'email'=>trim((string)($connection['microsoft_email'] ?? '')),
            'required_scope'=>$requiredScope,
        ];
    }

    private function isGraphAccessDenied(Throwable $exception): bool
    {
        $message = strtolower($exception->getMessage());
        return $exception->getCode() === 403
            || str_contains($message, 'access is denied')
            || str_contains($message, 'erroraccessdenied')
            || str_contains($message, 'authorization_requestdenied');
    }
}
