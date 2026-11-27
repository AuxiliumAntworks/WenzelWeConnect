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
        extract(\App\Services\WeMailComposeService::defaults($message, $mailbox, $currentUser, $action), EXTR_SKIP);
        $signatureHtml = (new LeadExternalMailService())->personalSignatureHtml($context['pdo'], (int)$context['user_id']);
        $quoteHtml = \App\Views\WeMailComposeRenderer::quote($message, $action, $subjectOriginal);

        $toValue = (string)($_POST['to_email'] ?? implode(', ', $toDefault));
        $ccValue = (string)($_POST['cc_email'] ?? implode(', ', $ccDefault));
        $bccValue = (string)($_POST['bcc_email'] ?? '');
        $subjectValue = (string)($_POST['subject'] ?? $subjectDefault);
        $bodyValue = (string)($_POST['body'] ?? ('<p><br></p>'.$signatureHtml.$quoteHtml));

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            try {
                $attachments = \App\Http\WeMailUploads::read($_FILES['attachments'] ?? null);
                $notice = \App\Services\WeMailComposeService::send($context, $mailbox, $messageId, $action, $access, $signatureHtml, $toValue, $ccValue, $bccValue, $subjectValue, $bodyValue, $attachments);
                $this->redirect($this->mailReturnUrl($context, ['message_id'=>$messageId, 'mail_notice'=>$notice]));
            } catch (Throwable $exception) { $formError = $exception->getMessage(); }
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
            extract(\App\Services\WeMailAttachmentService::download($context, $mailbox, $messageId, $attachmentId), EXTR_SKIP);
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
            \App\Services\WeMailMessageActionService::move($context, $mailbox, $messageId, $destinationId);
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
            echo json_encode(\App\Services\WeMailMessageActionService::ensureDoneFolder($context, $mailbox), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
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
        $writeAccess = \App\Services\WeMailAccessPolicy::mailWriteAccess($context['selection'], $mailbox);
        if (!$writeAccess['allowed']) {
            $this->redirect($this->mailReturnUrl($context, [
                'message_id'=>$messageId,
                'mail_error'=>'Zum Löschen benötigt dieses Postfach einmalig den WeMail-Schreibzugriff.',
                'mail_write_permission'=>1,
            ]));
        }
        try {
            \App\Services\WeMailMessageActionService::delete($context, $mailbox, $messageId);
            $this->redirect($this->mailReturnUrl($context, ['mail_notice'=>'Nachricht gelöscht.']));
        } catch (Throwable $exception) {
            if (\App\Services\WeMailAccessPolicy::isGraphAccessDenied($exception)) {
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
        // Nutzerentscheidung 26.11.2026: follow-up action only with released area and active tenant path (TenantWeMail).
        if (!\App\Tenancy\TenantWeMail::actionOpen($target)) {
            $this->redirect($this->mailReturnUrl($context, ['message_id'=>$messageId, 'mail_error'=>'Diese WeMail-Aktion ist im aktuellen Mandanten noch nicht freigegeben.']));
        }
        if (!$mailbox || $messageId === '') {
            $this->redirect($this->mailReturnUrl($context, ['mail_error'=>'Keine Nachricht für die Anhangzuordnung ausgewählt.']));
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            $targetId = (int)($_POST['target_id'] ?? 0);
            if ($targetId < 1) {
                $this->redirect('/mail/assign?'.http_build_query($this->mailContextQuery($context) + ['message_id'=>$messageId, 'assign_to'=>$target, 'content'=>$content, 'customer_contact_id'=>(int)($_POST['customer_contact_id']??0), 'customer_id'=>(int)($_POST['customer_id']??0), 'error'=>'Bitte ein Ziel auswählen.']));
            }
            try {
                $result = \App\Services\WeMailAssignmentService::assign($context, $messageId, $target, $targetId, $content, (int)($_POST['customer_id'] ?? 0), (int)($_POST['customer_contact_id'] ?? 0), $_POST);
                if ($target === 'lead') { $this->redirect('/system/leads/show?id='.$targetId.'&mail_imported=1&documents_uploaded='.$result['count'].(!empty($result['tenant_id'])?'&tenant='.(int)$result['tenant_id']:'').'#lead-documents'); }
                $this->redirect('/system/customers/show?id='.$targetId.'&documents_uploaded='.$result['count'].(!empty($result['tenant_id'])?'&tenant='.(int)$result['tenant_id']:'').'#customer-tab-documents');
            } catch (Throwable $exception) {
                $this->redirect('/mail/assign?'.http_build_query($this->mailContextQuery($context) + ['message_id'=>$messageId, 'assign_to'=>$target, 'content'=>$content, 'customer_contact_id'=>(int)($_POST['customer_contact_id']??0), 'customer_id'=>(int)($_POST['customer_id']??0),'target_id'=>$targetId,'error'=>$exception->getMessage()]));
            }
        }

        $assignment = \App\Services\WeMailAssignmentService::pageData($context, $messageId, $target, $selectedTargetId, (int)($_GET['customer_id'] ?? 0), isset($_GET['customer_contact_id']) ? (int)$_GET['customer_contact_id'] : null);
        $selectedTargetId = $assignment['selectedTargetId'];
        extract($assignment, EXTR_SKIP);
        $backUrl = $this->mailReturnUrl($context, ['message_id'=>$messageId]);
        return $this->render('mail/assign', get_defined_vars());
    }

    public function index(): string
    {
        $weMailPath = (string)(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '');
        $isWeMail = !empty($_GET['wemail']) || in_array($weMailPath, ['/mail', '/system/wemail'], true);
        $tenantSourceMailPage = null;
        try {
            if (!$isWeMail && ($_GET['target'] ?? '') === 'offer_document' && \App\Tenancy\OfferReadMode::enabled()) {
                Auth::requireLogin(); Auth::requirePermission('offers.edit');
                \App\Http\OfferModuleAccess::requireReady();
                header('Cache-Control: private, no-store');
                $tenantSourceMailPage = new \App\Tenancy\TenantOfferSourceMailPage(Database::pdo());
                $tenantSourceMailPage->prepare($_GET, $_SESSION);
            }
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

            $tenantSourceMailPage?->bind($selection, $_GET);

            $q = trim((string)($_GET['q'] ?? ''));
            $onlyAttachments = !empty($_GET['has_attachments']);
            $pagination = $this->paginationState();
            if ($isWeMail) {
                $loadLimit = max(25, min(1000, (int)($_GET['limit'] ?? 25)));
                $pagination['page'] = 1;
                $pagination['per_page'] = $loadLimit;
                $pagination['offset'] = 0;
            }
            extract(\App\Services\WeMailListingService::pageData($pdo, $currentUserId, $selection, $q, $onlyAttachments, $pagination, $isWeMail, $targetOffer, !empty($_GET['refresh'])), EXTR_OVERWRITE);
            if ($isWeMail) {
                return $this->renderWeMailSurface($selection, $folders, $rows, $existing, $connectionId, $mailboxId, $folderId, $folderName, $mailbox, $q, $onlyAttachments, $error, $pagination, $hasNextPage);
            }

            if ($tenantSourceMailPage !== null) {
                $bound = $tenantSourceMailPage->complete($selection, $rows, $error, $_SESSION);
                $rows = $bound['rows']; $tenantSourceMail = $bound['tenantSourceMail'];
            }
            $paginationHtml = $this->paginationControls($pagination, $hasNextPage);
            return $this->render('mail/lead-inbox', get_defined_vars());
        } catch (Throwable $error) {
            if ($tenantSourceMailPage === null) throw $error;
            $known = $error instanceof \DomainException || $error instanceof \App\Tenancy\PermissionConflict;
            if (!$known) error_log('Tenant original mail selection failed: '.get_class($error));
            http_response_code($error instanceof \App\Tenancy\PermissionConflict ? 409 : 403);
            return $this->render('offers/source-mail-error', ['message'=>$known ? $error->getMessage() : 'Die Mailauswahl konnte nicht geladen werden.']);
        }
    }

    private function renderWeMailSurface(array $selection, array $folders, array $rows, array $existing, int $connectionId, int $mailboxId, string $folderId, string $folderName, ?array $mailbox, string $q, bool $onlyAttachments, string $error, array $pagination, bool $hasNextPage): string
    {
        $data = \App\Services\WeMailInboxService::surfaceData(Database::pdo(), (int)\current_user_id(), $_GET, $selection, $folders, $rows, $existing, $connectionId, $mailboxId, $folderId, $folderName, $mailbox, $q, $onlyAttachments, $error, $pagination, $hasNextPage);
        try {
            return (new \App\Tenancy\TenantWeMailDesign(Database::pdo()))->render((int)\current_user_id(), $_SESSION, fn()=>$this->render('mail/inbox', $data));
        } catch (\DomainException $error) {
            http_response_code(403);
            return \e($error->getMessage());
        }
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
            $this->redirect('/system/leads/mail-inbox?error='.\urlencode('Keine E-Mail ausgewählt.').($requestedCustomerId > 0 ? '&customer_id='.$requestedCustomerId : ''));
        }

        try {
            if (!$mailbox) {
                throw new RuntimeException('Bitte zuerst ein Microsoft-Konto und Postfach auswählen.');
            }
            $mailContext=\App\Services\LeadMailTenantContext::resolve($pdo,$currentUserId,$connectionId,$mailboxId);
            $access = $mailContext?->token() ?? \App\Services\M365ConnectionTokenService::accessToken($pdo, $currentUserId, $connectionId);
            $select = 'id,internetMessageId,conversationId,subject,from,toRecipients,ccRecipients,receivedDateTime,bodyPreview,body,hasAttachments';
            $message = \App\Services\GraphClient::request('GET', \App\Services\M365MailboxService::messageUrl($mailbox, $messageId).'?%24select='.\rawurlencode($select), $access);
            $sender = \App\Services\GraphMailMessageService::addressParts(is_array($message['from'] ?? null) ? $message['from'] : null);
            $sourceReference = \App\Services\LeadMailMessageService::sourceReference($currentUserId, $message, $mailboxId, (string)$mailbox['mailbox_address']);
            $duplicate = $pdo->prepare('SELECT id FROM leads WHERE source="outlook_mail" AND source_reference=:source_reference LIMIT 1');
            $duplicate->execute([':source_reference' => $sourceReference]);
            $existingLeadId = $mailContext?$mailContext->existing($sourceReference):(int)($duplicate->fetchColumn() ?: 0);
            if ($existingLeadId > 0) {
                $this->redirect('/system/leads/show?id='.$existingLeadId.'&mail_already_imported=1'.($mailContext?'&tenant='.$mailContext->access->tenant:''));
            }

            $match = \App\Services\LeadMailCustomerService::matchSender($pdo, (string)$sender['email']);
            [$customers, $contacts, $users] = \App\Services\LeadMailCustomerService::formData($pdo);
            if($mailContext)$users=array_values(array_filter($users,fn(array $u):bool=>(new \App\Tenancy\LeadRecordAccess($pdo,(int)$u['id'],$mailContext->access->tenant))->allowed()));
            $body = is_array($message['body'] ?? null) ? $message['body'] : [];
            $bodyContent = (string)($body['content'] ?? '');
            if (strtolower((string)($body['contentType'] ?? '')) === 'html' && trim($bodyContent) !== '') {
                $bodyContent = \App\Services\WeMailAttachmentService::embedMessageInlineImagesForPreview($mailbox, $messageId, $bodyContent, $access);
            }
            $bodyText = strtolower((string)($body['contentType'] ?? '')) === 'html' ? \App\Services\LeadMailMessageService::plainText($bodyContent) : trim($bodyContent);
            $mailDate = \App\Services\GraphMailMessageService::dateToDatabase((string)($message['receivedDateTime'] ?? ''));

            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
                $this->storeLeadFromMessage($message, $messageId, $mailbox, $sender, $sourceReference, $connectionId, $mailboxId, $folderId, $bodyText, $mailDate);
            }

            ob_start();
            \page_start('E-Mail als Lead übernehmen', 'Outlook-Mail prüfen, Unternehmen zuordnen und als Lead anlegen.');
            echo '<link rel="stylesheet" href="/assets/admin/leads.css?v=9">';
            if (isset($_GET['error'])) {
                echo '<div class="uk-alert-danger" uk-alert>Bitte Unternehmen und Betreff vollständig auswählen.</div>';
            }
            echo '<div class="w-actionbar"><div><h2 class="w-card-title">E-Mail als neuen Lead übernehmen</h2><p class="w-card-subtitle">'.\e((string)$mailbox['mailbox_address']).' · '.\e((string)($message['subject'] ?? '(ohne Betreff)')).'</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/system/leads/mail-inbox?connection_id='.$connectionId.'&mailbox_id='.$mailboxId.'&folder_id='.\rawurlencode($folderId).($requestedCustomerId > 0 ? '&customer_id='.$requestedCustomerId : '').'"><span uk-icon="arrow-left"></span> Zurück</a></div></div>';
            $this->renderCreateForm($message, $messageId, $mailbox, $sender, $match, $customers, $contacts, $users, $currentUserId, $connectionId, $mailboxId, $folderId, $bodyText, $bodyContent, strtolower((string)($body['contentType'] ?? '')) === 'html');
            \page_end();
            return (string)ob_get_clean();
        } catch (Throwable $e) {
            $ref = 'LEADMAIL-'.date('Ymd-His').'-'.substr(bin2hex(random_bytes(4)), 0, 8);
            error_log($ref.' '.$e->getMessage()."\n".$e->getTraceAsString());
            $this->redirect('/system/leads/mail-inbox?error='.\urlencode('E-Mail konnte nicht geladen werden. Fehlerreferenz: '.$ref).($requestedCustomerId > 0 ? '&customer_id='.$requestedCustomerId : ''));
        }
    }

    private function storeLeadFromMessage(array $message, string $messageId, array $mailbox, array $sender, string $sourceReference, int $connectionId, int $mailboxId, string $folderId, string $bodyText, ?string $mailDate): never
    {
        \csrf_check();
        try {
            $result = \App\Services\WeMailLeadCreationService::create(Database::pdo(), (int)\current_user_id(), $_POST, $message, $messageId, $mailbox, $sender, $sourceReference, $connectionId, $mailboxId, $folderId, $bodyText, $mailDate);
        } catch (\InvalidArgumentException $error) {
            $this->redirect('/system/leads/mail-inbox/create?message_id='.\rawurlencode($messageId).'&connection_id='.$connectionId.'&mailbox_id='.$mailboxId.'&folder_id='.\rawurlencode($folderId).'&customer_id='.(int)($_POST['customer_id'] ?? 0).'&error=validation');
        }
        $mailContext=\App\Services\LeadMailTenantContext::resolve(Database::pdo(),(int)\current_user_id(),$connectionId,$mailboxId);
        $this->redirect('/system/leads/show?id='.$result['leadId'].($mailContext?'&tenant='.$mailContext->access->tenant:'').'&created_from_mail=1&import_mode='.\rawurlencode($result['importMode']).($result['warning'] !== '' ? '&mail_warning='.\urlencode($result['warning']) : ''));
    }

    private function renderCreateForm(array $message, string $messageId, array $mailbox, array $sender, array $match, array $customers, array $contacts, array $users, int $currentUserId, int $connectionId, int $mailboxId, string $folderId, string $bodyText, string $bodyContent, bool $bodyIsHtml): void
    {
        $input = $_POST; $query = $_GET;
        $mailContext=\App\Services\LeadMailTenantContext::resolve(Database::pdo(),$currentUserId,$connectionId,$mailboxId);
        $statuses = \App\Services\LeadCatalogService::statuses(Database::pdo());
        echo $this->render('mail/lead-create', get_defined_vars());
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
        if (in_array($paginationPath, ['/mail', '/system/wemail'], true) || !empty($_GET['wemail'])) {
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
        $isWeMail = in_array($path, ['/mail', '/system/wemail'], true) || !empty($_GET['wemail']);
        if ($isWeMail) { unset($query['message_id'], $query['wemail']); }
        $query['page'] = max(1, $page);
        $query['per_page'] = $perPage;
        return ($isWeMail ? '/mail' : '/system/leads/mail-inbox').'?'.http_build_query($query);
    }

    private function mailContextQuery(array $context): array
    {
        return [
            'connection_id'=>(int)$context['selection']['connection_id'],
            'mailbox_id'=>(int)$context['selection']['mailbox_id'],
            'folder_id'=>(string)$context['selection']['folder_id'],
        ];
    }

    private function mailReturnUrl(array $context, array $extra = []): string
    {
        return '/mail?'.http_build_query($this->mailContextQuery($context) + $extra);
    }

    /** @param array<string,string> $inlineImages */

    /** @param list<string> $emails @return list<string> */

    /** @param list<string> $emails */

    private function context(): array
    {
        \require_login();
        Auth::requirePermission(in_array((string)($_GET['target'] ?? $_POST['target'] ?? ''), ['offer','offer_document'], true) ? 'offers.edit' : 'customers.edit');
        $pdo = Database::pdo();
        \App\Services\LeadSchemaService::ensure($pdo);
        \App\Services\LeadMailImportSchemaService::ensure($pdo);
        \App\Services\M365ConnectionSchemaService::ensure($pdo);
        $currentUserId = (int)(\current_user_id() ?: 0);
        $connectionId = (int)($_GET['connection_id'] ?? $_POST['connection_id'] ?? 0);
        $mailboxId = (int)($_GET['mailbox_id'] ?? $_POST['mailbox_id'] ?? 0);
        $folderId = trim((string)($_GET['folder_id'] ?? $_POST['folder_id'] ?? ''));
        $selection = \App\Services\M365SelectionService::selection($pdo, $currentUserId, $connectionId, $mailboxId, $folderId);
        return ['pdo' => $pdo, 'user_id' => $currentUserId, 'selection' => $selection];
    }

}
