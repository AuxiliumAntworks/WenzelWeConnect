<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use PDO;
use RuntimeException;
use Throwable;

final class LeadExternalMailService
{
    public function __construct(private readonly ?\Closure $tenantTransportFactory=null) {}

    public function handle(): void
    {
        require_login();
        Auth::requirePermission('customers.view');
        Auth::requirePermission('customers.edit');
        Auth::requirePermission('offers.mail');

        $pdo = Database::pdo();
        \App\Services\LeadSchemaService::ensure($pdo);
        \App\Services\LeadSchemaService::ensureDocuments($pdo);
        \App\Services\M365ConnectionSchemaService::ensure($pdo);

        $access=\App\Tenancy\LeadRequestContext::access($pdo);
        if($access){TenantMailTemplateStore::within($pdo,$access->tenant,fn()=>$this->handleForm($pdo));return;}
        $this->handleForm($pdo);
    }

    private function handleForm(PDO $pdo): void
    {
        $mailLeadId = max(0, (int)($_GET['mail_lead_id'] ?? $_POST['mail_lead_id'] ?? 0));
        $draft = $mailLeadId > 0 ? \App\Services\LeadDataService::find($pdo, $mailLeadId) : null;
        if ($draft && (string)($draft['source'] ?? '') === 'weconnect_mail' && (string)($draft['status_code'] ?? '') === 'completed') {
            redirect(\App\Tenancy\LeadRequestContext::url('/system/leads/show?id='.$mailLeadId));
        }
        if ($draft && (string)($draft['source'] ?? '') !== 'weconnect_mail_draft') {
            throw new RuntimeException('Der ausgewählte Lead ist kein bearbeitbarer Kundenmail-Entwurf.');
        }

        $draftMetadata = $this->metadata($draft['metadata_json'] ?? null);
        $parentLeadId = max(0, (int)($_POST['parent_lead_id'] ?? ($draft['parent_lead_id'] ?? ($_GET['id'] ?? 0))));
        $parentLead = $parentLeadId > 0 ? \App\Services\LeadDataService::find($pdo, $parentLeadId) : null;
        $user = Auth::user() ?: [];
        $testRecipientEmail = \App\Services\MailAddressService::validOrEmpty((string)($user['email'] ?? ''));

        $selectedCustomerId = max(0, (int)($_POST['customer_id'] ?? ($draft['customer_id'] ?? ($parentLead['customer_id'] ?? 0))));
        $selectedContactId = max(0, (int)($_POST['customer_contact_id'] ?? ($draft['customer_contact_id'] ?? ($parentLead['customer_contact_id'] ?? 0))));
        [$selectedCustomerLabel, $selectedContactLabel] = $this->selectionLabels($pdo, $selectedCustomerId, $selectedContactId);
        $selectedOfferId = LeadMailOfferReferenceService::selectedId($_POST, $draft, $parentLead, $selectedCustomerId);
        $selectedOfferLabel = LeadMailOfferReferenceService::label(LeadMailOfferReferenceService::find($pdo, $selectedCustomerId, $selectedOfferId));
        $ccDefault = (string)($_POST['cc_email'] ?? ($draftMetadata['cc_email'] ?? ''));
        $bccDefault = (string)($_POST['bcc_email'] ?? ($draftMetadata['bcc_email'] ?? ''));
        $senderMailboxId = max(0, (int)($_POST['sender_mailbox_id'] ?? ($draftMetadata['sender_mailbox_id'] ?? 0)));
        $senderOptions = LeadMailSenderService::options($pdo, (int)current_user_id());
        $senderError='';
        try {$senderSelected = LeadMailSenderService::selection($pdo, (int)current_user_id(), $senderMailboxId);}
        catch (\DomainException $error) {$senderSelected=null;$senderError=$error->getMessage();}

        $subjectDefault = trim((string)($_POST['subject'] ?? ($draft['subject'] ?? '')));
        if ($subjectDefault === '' && $parentLead) {
            $subjectTemplate = \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'lead_mail_external_subject', 'Nachricht zu {lead.subject}', TenantMailTemplateStore::forRecord($pdo, ($draft ?: $parentLead ?: [])));
            $subjectDefault = PhoneClearLineService::replace($subjectTemplate, \App\Services\LeadMailTemplateDataService::values($parentLead, $user, ''));
        }
        $bodyDefault = (string)($_POST['body'] ?? ($draft['description'] ?? ''));
        if ($bodyDefault === '') {
            $bodyDefault = \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'lead_mail_external_body', "Guten Tag,\n\nanbei erhalten Sie meine Nachricht zu {lead.subject}.", TenantMailTemplateStore::forRecord($pdo, ($draft ?: $parentLead ?: [])));
        }
        $bodyDefault = \App\Services\MailEditorService::html($bodyDefault);
        $signaturePreview = $this->personalSignatureHtml($pdo, (int)current_user_id());
        $draftDocuments = $mailLeadId > 0 ? \App\Services\LeadDocumentStorageService::rows($pdo, $mailLeadId) : [];
        $formError = $senderError;

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            try {
                $mailAction = (string)($_POST['mail_action'] ?? 'save');
                if ($mailAction === 'send' && $mailLeadId < 1) {
                    throw new RuntimeException('Bitte den Mail-Lead zuerst als Entwurf speichern.');
                }
                if ($mailAction === 'test' && $mailLeadId < 1) {
                    throw new RuntimeException('Bitte den Mail-Lead zuerst als Entwurf speichern.');
                }
                $mailLeadId = $this->saveDraft($pdo, $mailLeadId, $parentLeadId, $parentLead, $user);
                $uploadResult = \App\Services\LeadDocumentStorageService::upload($pdo, $mailLeadId, $_FILES['documents'] ?? null, current_user_id());

                if ($mailAction === 'test') {
                    $this->sendTestMail($pdo, $mailLeadId, $user);
                    $url = '/system/leads/send-external?mail_lead_id='.$mailLeadId.'&test_mail_sent=1';
                    if (!empty($uploadResult['errors'])) {
                        $url .= '&document_error='.urlencode(implode(' | ', $uploadResult['errors']));
                    }
                    redirect(\App\Tenancy\LeadRequestContext::url($url));
                }

                if ($mailAction === 'send') {
                    $this->sendDraft($pdo, $mailLeadId, $user);
                    $url = '/system/leads/show?id='.$mailLeadId.'&customer_mail_sent=1';
                    if (!empty($uploadResult['errors'])) {
                        $url .= '&document_error='.urlencode(implode(' | ', $uploadResult['errors']));
                    }
                    redirect(\App\Tenancy\LeadRequestContext::url($url));
                }

                $url = '/system/leads/send-external?mail_lead_id='.$mailLeadId.'&draft_saved=1';
                if (!empty($uploadResult['errors'])) {
                    $url .= '&document_error='.urlencode(implode(' | ', $uploadResult['errors']));
                }
                redirect(\App\Tenancy\LeadRequestContext::url($url));
            } catch (Throwable $exception) {
                $formError = $exception->getMessage();
                $draftDocuments = $mailLeadId > 0 ? \App\Services\LeadDocumentStorageService::rows($pdo, $mailLeadId) : [];
            }
        }

        require dirname(__DIR__).'/Views/leads/send-external.php';
    }

    private function saveDraft(PDO $pdo, int $mailLeadId, int $parentLeadId, ?array $parentLead, array $user): int
    {
        csrf_check();
        $customerId = max(0, (int)($_POST['customer_id'] ?? 0));
        $contactId = max(0, (int)($_POST['customer_contact_id'] ?? 0));
        $subject = trim((string)($_POST['subject'] ?? ''));
        $bodyRaw = trim((string)($_POST['body'] ?? ''));
        $bodyPlain = trim(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</li>'], "\n", \App\Services\MailEditorService::plain($bodyRaw))));
        $cc = $this->recipientList((string)($_POST['cc_email'] ?? ''), 'CC');
        $bcc = $this->recipientList((string)($_POST['bcc_email'] ?? ''), 'BCC');
        $senderMailboxId = max(0, (int)($_POST['sender_mailbox_id'] ?? 0));

        if ($customerId < 1) {
            throw new RuntimeException('Bitte ein Unternehmen auswählen.');
        }
        if ($contactId < 1) {
            throw new RuntimeException('Bitte einen Ansprechpartner mit E-Mail-Adresse auswählen.');
        }
        if ($subject === '') {
            throw new RuntimeException('Betreff fehlt.');
        }
        if ($bodyPlain === '') {
            throw new RuntimeException('Nachrichtentext fehlt.');
        }
        $recipient = $this->resolveRecipient($pdo, $customerId, $contactId);
        $existingDraft = $mailLeadId > 0 ? \App\Services\LeadDataService::find($pdo, $mailLeadId) : null;
        $offerId = LeadMailOfferReferenceService::validatedId($pdo, $customerId,
            LeadMailOfferReferenceService::selectedId($_POST, $existingDraft, $parentLead, $customerId));
        $sameCustomerParentId = $parentLeadId > 0 && (int)($parentLead['customer_id'] ?? 0) === $customerId ? $parentLeadId : 0;
        $metadata = json_encode([
            'direction' => 'outgoing',
            'mail_state' => 'draft',
            'recipient_email' => $recipient['email'],
            'recipient_contact_id' => $contactId,
            'cc_email' => $cc,
            'bcc_email' => $bcc,
            'sender_mailbox_id' => $senderMailboxId,
            'parent_lead_id' => $sameCustomerParentId ?: null,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
        $userId = (int)(current_user_id() ?: ($user['id'] ?? 0));

        $notificationBefore = $mailLeadId > 0 ? LeadChangeSnapshotService::snapshot($pdo, $mailLeadId) : null;
        $pdo->beginTransaction();
        try {
        $access=\App\Tenancy\LeadRequestContext::access($pdo);
        if($access){
            $before=$mailLeadId>0?$access->requireRecord($mailLeadId,true):null;
            if(!$before)$access->requireCreate();
            if($sameCustomerParentId>0){
                $parent=$access->requireRecord($sameCustomerParentId,true);
                if((int)$parent['customer_id']!==$customerId)throw new RuntimeException('Die Firmenzuordnung des Ausgangsleads wurde inzwischen geändert.');
            }
            if($before)[$offerId]=$access->retainProtectedReferences($before,$customerId,(int)$offerId,0);
            $access->validateReferences($customerId,$contactId,0,(int)$offerId,0,$before);
            $sender=LeadMailSenderService::forAccess($pdo,$access,$senderMailboxId);
            if($sender)(new \App\Tenancy\TenantM365SenderAccess($pdo))->requireSender($access->actor,$access->tenant,(int)$sender['id'],true);
            $mailMetadata=json_decode($metadata,true,512,JSON_THROW_ON_ERROR);
            $mailMetadata['sender_mailbox_id']=(int)($sender['id']??0);
            $metadata=json_encode($mailMetadata,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        }
        if ($mailLeadId > 0) {
            $statement = $pdo->prepare('UPDATE leads SET customer_id=:customer_id,customer_contact_id=:contact_id,offer_id=:offer_id,responsible_user_id=:responsible_user_id,updated_by=:updated_by,subject=:subject,description=:description,result_text="Mailentwurf – noch nicht versendet.",metadata_json=:metadata_json,parent_lead_id=:parent_lead_id,updated_at=NOW() WHERE id=:lead_id AND source="weconnect_mail_draft" AND status_code="open"');
            $statement->execute([
                ':customer_id' => $customerId,
                ':contact_id' => $contactId,
                ':offer_id' => $offerId,
                ':responsible_user_id' => $userId ?: null,
                ':updated_by' => $userId ?: null,
                ':subject' => $subject,
                ':description' => $bodyRaw,
                ':metadata_json' => $metadata,
                ':parent_lead_id' => $sameCustomerParentId ?: null,
                ':lead_id' => $mailLeadId,
            ]);
            if ($statement->rowCount() < 1) {
                $check = $pdo->prepare('SELECT id FROM leads WHERE id=:id AND source="weconnect_mail_draft" AND status_code="open" LIMIT 1');
                $check->execute([':id' => $mailLeadId]);
                if (!$check->fetchColumn()) {
                    throw new RuntimeException('Der Mail-Lead kann nicht mehr als Entwurf bearbeitet werden.');
                }
            }
        } else {
            $sourceReference = 'weconnect_mail_draft:'.bin2hex(random_bytes(16));
            $newCustomerLead=true;
            $leadTenantInsert = \App\Tenancy\LeadCreationTenant::parts($pdo, $sameCustomerParentId > 0 ? 'lead' : 'manual', $sameCustomerParentId);
            $statement = $pdo->prepare('INSERT INTO leads (customer_id'.$leadTenantInsert['column'].',customer_contact_id,offer_id,responsible_user_id,created_by,updated_by,lead_type_code,status_code,subject,location,is_teams_meeting,description,result_text,start_at,end_at,follow_up_at,completed_at,source,source_reference,metadata_json,parent_lead_id,created_at,updated_at) VALUES (:customer_id'.$leadTenantInsert['value'].',:contact_id,:offer_id,:responsible_user_id,:created_by,:updated_by,"mail","open",:subject,"",0,:description,"Mailentwurf – noch nicht versendet.",NULL,NULL,NULL,NULL,"weconnect_mail_draft",:source_reference,:metadata_json,:parent_lead_id,NOW(),NOW())');
            $statement->execute([
                ':customer_id' => $customerId,
                ':contact_id' => $contactId,
                ':offer_id' => $offerId,
                ':responsible_user_id' => $userId ?: null,
                ':created_by' => $userId ?: null,
                ':updated_by' => $userId ?: null,
                ':subject' => $subject,
                ':description' => $bodyRaw,
                ':source_reference' => $sourceReference,
                ':metadata_json' => $metadata,
                ':parent_lead_id' => $sameCustomerParentId ?: null,
            ]);
            $resolve = $pdo->prepare('SELECT id FROM leads WHERE source="weconnect_mail_draft" AND source_reference=:source_reference LIMIT 1');
            $resolve->execute([':source_reference' => $sourceReference]);
            $mailLeadId = (int)($resolve->fetchColumn() ?: 0);
            if ($mailLeadId < 1) {
                throw new RuntimeException('Die ID des Mail-Lead-Entwurfs konnte nicht verifiziert werden.');
            }
        }
        $pdo->commit();
        }catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}

        Audit::log('lead.mail.customer.draft_saved', $userId ?: null, 'lead', (string)$mailLeadId, ['customer_id' => $customerId, 'contact_id' => $contactId, 'cc' => $cc, 'bcc' => $bcc, 'parent_lead_id' => $sameCustomerParentId ?: null]);
        if ($notificationBefore === null || LeadChangeSnapshotService::changed($pdo, $mailLeadId, $notificationBefore)) {
            CustomerActivityNotificationService::notify($pdo,!empty($newCustomerLead)?'customer_lead_created':'customer_lead_changed',$mailLeadId,$userId);
        }
        return $mailLeadId;
    }

    private function sendDraft(PDO $pdo, int $mailLeadId, array $user): void
    {
        $draft = \App\Services\LeadDataService::find($pdo, $mailLeadId);
        if ((string)($draft['source'] ?? '') !== 'weconnect_mail_draft' || (string)($draft['status_code'] ?? '') !== 'open') {
            throw new RuntimeException('Dieser Mail-Lead wurde bereits versendet oder ist kein versandbereiter Entwurf.');
        }
        $subject = trim((string)($draft['subject'] ?? ''));
        $bodyRaw = trim((string)($draft['description'] ?? ''));
        $recipient = $this->resolveRecipient($pdo, (int)$draft['customer_id'], (int)$draft['customer_contact_id']);
        $metadata = $this->metadata($draft['metadata_json'] ?? null);
        $cc = $this->recipientList((string)($metadata['cc_email'] ?? ''), 'CC');
        $manualBcc = $this->recipientList((string)($metadata['bcc_email'] ?? ''), 'BCC');
        $bcc = \App\Tenancy\LeadTenantMode::enabled() ? $manualBcc : \App\Services\MailAddressService::merge($manualBcc, trim((string)\App\Services\SettingsReader::offer($pdo, 'offer_mail_archive_bcc', '')));
        $documents = \App\Services\LeadDocumentStorageService::rows($pdo, $mailLeadId);
        [$attachments, $attachmentNames] = $this->storedAttachments($documents);

        $mailContext = array_merge($draft, [
            'customer_name' => $recipient['customer_name'],
            'contact_name' => $recipient['contact_name'],
            'contact_email' => $recipient['email'],
        ]);
        $body = $this->infoMailBody($bodyRaw, $mailContext, $user, $pdo, (int)current_user_id());
        [$fromEmail, $fromName, $reply, $m365Sender, $transport] = $this->deliveryContext($pdo,$mailLeadId,(int)($metadata['sender_mailbox_id']??0),$user,true);

        $claim = LeadMailWriteScope::claim($pdo,$draft,(int)current_user_id());
        if ($claim->rowCount() !== 1) {
            throw new RuntimeException('Der Versand wurde bereits ausgelöst oder der Mailentwurf inzwischen geändert. Bitte den Entwurf erneut öffnen.');
        }

        try {
            LeadMailWriteScope::authorize($pdo,$mailLeadId);
            $sent = \App\Services\MailDeliveryService::attachments($recipient['email'], $subject, $body, $fromEmail, $fromName, $reply, $attachments, $cc, $bcc, true, $m365Sender,$transport);
        } catch (Throwable $exception) {
            $this->restoreDraftAfterSendFailure($pdo, $mailLeadId, $exception->getMessage());
            $this->logMail($pdo, $mailLeadId, $recipient['email'], $cc, $manualBcc, $subject, $bodyRaw, $attachmentNames, 'failed', $exception->getMessage(), $fromEmail, $m365Sender);
            throw new RuntimeException('Mail konnte nicht übergeben werden: '.$exception->getMessage());
        }
        if (!$sent) {
            $error = 'Mail konnte nicht übergeben werden.';
            $this->restoreDraftAfterSendFailure($pdo, $mailLeadId, $error);
            $this->logMail($pdo, $mailLeadId, $recipient['email'], $cc, $manualBcc, $subject, $bodyRaw, $attachmentNames, 'failed', $error, $fromEmail, $m365Sender);
            throw new RuntimeException($error);
        }

        $metadata['mail_state'] = 'sent';
        $metadata['sent_at'] = date(DATE_ATOM);
        $metadata['sender_email'] = $fromEmail;
        $metadata['sender_mailbox_id'] = (int)($m365Sender['id'] ?? 0);
        $metadata['sender_connection_id'] = (int)($m365Sender['connection_id'] ?? 0);
        $complete = LeadMailWriteScope::update($pdo,'UPDATE leads SET status_code="completed",source="weconnect_mail",result_text=:result_text,start_at=NOW(),completed_at=NOW(),metadata_json=:metadata_json,updated_by=:updated_by,updated_at=NOW() WHERE id=:lead_id AND source="weconnect_mail_draft" AND status_code="planned"', [
            ':result_text' => 'Über WeConnect an '.$recipient['contact_name'].' <'.$recipient['email'].'> versendet.',
            ':metadata_json' => json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
            ':updated_by' => current_user_id() ?: null,
            ':lead_id' => $mailLeadId,
        ]);
        if ($complete->rowCount() !== 1) {
            Audit::log('lead.mail.customer.capture_failed', current_user_id(), 'lead', (string)$mailLeadId, ['message' => 'Mail gesendet, Abschlussstatus konnte nicht gespeichert werden.']);
            throw new RuntimeException('Die Mail wurde versendet, der Lead konnte jedoch nicht abgeschlossen werden. Bitte nicht erneut senden und die Administration informieren.');
        }
        $this->logMail($pdo, $mailLeadId, $recipient['email'], $cc, $manualBcc, $subject, $bodyRaw, $attachmentNames, 'sent', '', $fromEmail, $m365Sender);

        $parentLeadId = (int)($draft['parent_lead_id'] ?? 0);
        if ($parentLeadId > 0) {
            try {
                LeadMailWriteScope::append($pdo,'lead_entries',[
                    'lead_id' => $parentLeadId,
                    'user_id' => current_user_id() ?: null,
                    'entry_text' => 'Kundenmail über WeConnect gesendet: '.$subject.' · Lead #'.$mailLeadId,
                    'result_code'=>null,'follow_up_at'=>null,
                ]);
            } catch (Throwable $exception) {
                Audit::log('lead.mail.customer.parent_history_failed', current_user_id(), 'lead', (string)$mailLeadId, ['parent_lead_id' => $parentLeadId, 'error' => $exception->getMessage()]);
            }
        }
        CustomerActivityNotificationService::notify($pdo,'customer_lead_changed',$mailLeadId,(int)($user['id']??0), 'Kundenmail versendet.');
        Audit::log('lead.mail.customer.sent', current_user_id(), 'lead', (string)$mailLeadId, ['to' => $recipient['email'], 'cc' => $cc, 'bcc' => $manualBcc, 'attachments' => $attachmentNames, 'from' => $fromEmail]);
    }

    private function sendTestMail(PDO $pdo, int $mailLeadId, array $user): void
    {
        $testRecipient = \App\Services\MailAddressService::validOrEmpty((string)($user['email'] ?? ''));
        if ($testRecipient === '') {
            throw new RuntimeException('Beim angemeldeten Benutzer ist keine gültige E-Mail-Adresse hinterlegt.');
        }

        $draft = \App\Services\LeadDataService::find($pdo, $mailLeadId);
        if ((string)($draft['source'] ?? '') !== 'weconnect_mail_draft' || (string)($draft['status_code'] ?? '') !== 'open') {
            throw new RuntimeException('Dieser Mail-Lead ist kein offener, testfähiger Entwurf.');
        }

        $subject = '[TEST] '.trim((string)($draft['subject'] ?? ''));
        $bodyRaw = trim((string)($draft['description'] ?? ''));
        $recipient = $this->resolveRecipient($pdo, (int)$draft['customer_id'], (int)$draft['customer_contact_id']);
        $metadata = $this->metadata($draft['metadata_json'] ?? null);
        [$attachments, $attachmentNames] = $this->storedAttachments(\App\Services\LeadDocumentStorageService::rows($pdo, $mailLeadId));
        $mailContext = array_merge($draft, [
            'customer_name' => $recipient['customer_name'],
            'contact_name' => $recipient['contact_name'],
            'contact_email' => $recipient['email'],
        ]);
        $body = $this->infoMailBody($bodyRaw, $mailContext, $user, $pdo, (int)current_user_id());
        [$fromEmail, $fromName, $reply, $m365Sender, $transport] = $this->deliveryContext($pdo,$mailLeadId,(int)($metadata['sender_mailbox_id']??0),$user,false);

        try {
            LeadMailWriteScope::authorize($pdo,$mailLeadId);
            $sent = \App\Services\MailDeliveryService::attachments($testRecipient, $subject, $body, $fromEmail, $fromName, $reply, $attachments, '', '', true, $m365Sender,$transport);
        } catch (Throwable $exception) {
            $this->logMail($pdo, $mailLeadId, $testRecipient, '', '', $subject, $bodyRaw, $attachmentNames, 'test_failed', $exception->getMessage(), $fromEmail, $m365Sender);
            Audit::log('lead.mail.customer.test_failed', current_user_id(), 'lead', (string)$mailLeadId, ['to' => $testRecipient, 'error' => $exception->getMessage()]);
            throw new RuntimeException('Testmail konnte nicht übergeben werden: '.$exception->getMessage());
        }
        if (!$sent) {
            $error = 'Testmail konnte nicht übergeben werden.';
            $this->logMail($pdo, $mailLeadId, $testRecipient, '', '', $subject, $bodyRaw, $attachmentNames, 'test_failed', $error, $fromEmail, $m365Sender);
            Audit::log('lead.mail.customer.test_failed', current_user_id(), 'lead', (string)$mailLeadId, ['to' => $testRecipient, 'error' => $error]);
            throw new RuntimeException($error);
        }

        $this->logMail($pdo, $mailLeadId, $testRecipient, '', '', $subject, $bodyRaw, $attachmentNames, 'test_sent', '', $fromEmail, $m365Sender);
        Audit::log('lead.mail.customer.test_sent', current_user_id(), 'lead', (string)$mailLeadId, ['to' => $testRecipient, 'attachments' => $attachmentNames, 'from' => $fromEmail]);
    }

    private function deliveryContext(PDO $pdo,int $leadId,int $mailbox,array $user,bool $archive): array
    {
        $access=\App\Tenancy\LeadRequestContext::access($pdo);
        if(!$access)return [...M365SenderService::context($pdo,(int)current_user_id(),$mailbox,$user),null];
        return (new LeadTenantMailTransport($pdo,$access,$leadId,$mailbox,$user,$archive,$this->tenantTransportFactory))->context();
    }

    private function restoreDraftAfterSendFailure(PDO $pdo, int $mailLeadId, string $error): void
    {
        LeadMailWriteScope::update($pdo,'UPDATE leads SET status_code="open",result_text=:result_text,updated_by=:updated_by,updated_at=NOW() WHERE id=:lead_id AND source="weconnect_mail_draft" AND status_code="planned"', [
            ':result_text' => 'Versand fehlgeschlagen: '.$error,
            ':updated_by' => current_user_id() ?: null,
            ':lead_id' => $mailLeadId,
        ]);
    }

    private function applyPersonalSignature(string $html, PDO $pdo, int $userId, ?int $tenant=null): string
    {
        if (stripos($html, 'w-user-mail-signature') !== false) {
            return $html;
        }
        $signature = $this->personalSignatureHtml($pdo, $userId, $tenant);
        return $signature !== '' ? rtrim($html).$signature : $html;
    }

    private function infoMailBody(string $bodyRaw, array $mailContext, array $user, PDO $pdo, int $userId): string
    {
        $content = \App\Services\LeadMailTemplateService::contentHtml($bodyRaw, $mailContext, $user, '');
        $tenant=TenantMailTemplateStore::relatedTenant($pdo,$mailContext);
        $content = $this->applyPersonalSignature($content, $pdo, $userId, $tenant);
        $content = \App\Services\MailBadgeService::withoutBadge($content);

        $footer = MailFooterService::resolve('lead_mail_external', $tenant, $pdo);
        // Grundmandant GM-3a (decision GM3-1, 26.11.2026): a further tenant's mail width comes from its own newsletter
        // settings (default 640), not from the legacy owner's value in offer_settings; legacy owner unchanged.
        $mailWidth = null;
        if ($tenant !== null && $tenant > 0 && $tenant !== \App\Tenancy\TenantLegacyOwner::id($pdo)) {
            $mailWidth = 640;
            if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'tenant_newsletter_settings')) {
                $q = $pdo->prepare("SELECT setting_value FROM tenant_newsletter_settings WHERE tenant_id=? AND setting_key='newsletter_mail_width'");
                $q->execute([$tenant]);$stored = $q->fetchColumn();
                if ($stored !== false && is_numeric($stored)) $mailWidth = (int)$stored;
            }
        }
        return NewsletterService::infoMailFrameHtml($content, '', $mailWidth, $footer['html'] ?? '');
    }

    public function personalSignatureHtml(PDO $pdo, int $userId, ?int $tenant=null): string
    {
        if ($userId < 1) {
            return '';
        }
        $tenant=\App\Tenancy\LeadTenantMode::enabled()?($tenant??TenantMailTemplateStore::explicitTenant($pdo)):null;
        if($tenant){
            $signature=new LeadTenantSignature($pdo,$tenant);
            $html=trim($signature->html($signature->user($userId)));
        }else{
            \App\Services\UserSignatureSchemaService::ensure($pdo);
            $values=\App\Services\UserSignatureService::effectiveValues($pdo,$userId);
            $html=trim((string)\App\Services\SignatureTemplateService::renderHtml($pdo,$values));
        }
        if ($html === '') {
            return '';
        }

        $html = preg_replace_callback('/\b(src|href)=("|\')(.*?)\2/isu', function (array $match): string {
            $url = trim(html_entity_decode((string)$match[3], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if (str_starts_with($url, '/')) {
                $url = $this->absoluteSignatureUrl($url);
            }
            return (string)$match[1].'='.$match[2].htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').$match[2];
        }, $html) ?? $html;
        $html = preg_replace_callback('/<img\b([^>]*)>/isu', static function (array $match): string {
            $attributes = (string)$match[1];
            if (preg_match('/\sstyle=("|\')(.*?)\1/isu', $attributes, $styleMatch) === 1) {
                $style = rtrim(trim((string)$styleMatch[2]), ';').';margin:0;padding:0;';
                $attributes = str_replace((string)$styleMatch[0], ' style='.$styleMatch[1].$style.$styleMatch[1], $attributes);
            } else {
                $attributes .= ' style="display:block;margin:0;padding:0;border:0"';
            }
            return '<img'.$attributes.'>';
        }, $html) ?? $html;

        return '<div class="w-user-mail-signature" style="'.\App\Services\MailStyleService::signature().'">'.$html.'</div>';
    }

    private function absoluteSignatureUrl(string $path): string
    {
        $path = \App\Http\SystemUrl::canonical($path);
        if (str_starts_with($path, '/system/asset')) {
            $query = [];
            parse_str((string)(parse_url($path, PHP_URL_QUERY) ?? ''), $query);
            $fallback = trim((string)($query['fallback'] ?? ''));
            if (str_starts_with($fallback, '/asset/')) {
                $path = $fallback;
            } else {
                $path = (string)($query['key'] ?? '') === 'main_logo_dark' ? '/asset/public-logo-dark' : '/asset/public-logo';
            }
        }
        if (in_array((string)(parse_url($path, PHP_URL_PATH) ?? ''), ['/asset/public-logo', '/asset/public-logo-dark'], true)) {
            $path = '/assets/branding/wenzel-logo-mail-v2.png';
        }
        $baseUrl = rtrim(trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'app_base_url', 'https://weconnect.wenzel-logistics.com')), '/');
        if (filter_var($baseUrl, FILTER_VALIDATE_URL) && str_starts_with(strtolower($baseUrl), 'https://')) {
            return $baseUrl.'/'.ltrim($path, '/');
        }
        return \App\Services\ApplicationUrlService::absoluteAdmin($_SERVER, '/'.ltrim($path, '/'));
    }

    /** @return array{customer_id:int,customer_name:string,contact_id:int,contact_name:string,email:string} */
    private function resolveRecipient(PDO $pdo, int $customerId, int $contactId): array
    {
        $statement = $pdo->prepare('SELECT c.id customer_id,c.name customer_name,cc.id contact_id,cc.title,cc.first_name,cc.last_name,cc.email FROM customers c INNER JOIN customer_contacts cc ON cc.customer_id=c.id WHERE c.id=:customer_id AND cc.id=:contact_id LIMIT 1');
        $statement->execute([':customer_id' => $customerId, ':contact_id' => $contactId]);
        $row = $statement->fetch();
        if (!$row) {
            throw new RuntimeException('Der Ansprechpartner gehört nicht zum ausgewählten Unternehmen.');
        }
        $email = \App\Services\MailAddressService::validOrEmpty((string)($row['email'] ?? ''));
        if ($email === '') {
            throw new RuntimeException('Beim ausgewählten Ansprechpartner ist keine gültige E-Mail-Adresse hinterlegt.');
        }
        $contactName = trim(implode(' ', array_filter([trim((string)($row['title'] ?? '')), trim((string)($row['first_name'] ?? '')), trim((string)($row['last_name'] ?? ''))], static fn(string $value): bool => $value !== '')));
        return ['customer_id' => (int)$row['customer_id'], 'customer_name' => (string)$row['customer_name'], 'contact_id' => (int)$row['contact_id'], 'contact_name' => $contactName !== '' ? $contactName : $email, 'email' => $email];
    }

    private function recipientList(string $value, string $label): string
    {
        $normalized = [];
        foreach (preg_split('/[,;\r\n]+/', $value) ?: [] as $candidate) {
            $candidate = trim($candidate);
            if ($candidate === '') {
                continue;
            }
            $email = \App\Services\MailAddressService::validOrEmpty($candidate);
            if ($email === '') {
                throw new RuntimeException($label.' enthält eine ungültige E-Mail-Adresse: '.$candidate);
            }
            $normalized[strtolower($email)] = $email;
        }
        return implode(', ', array_values($normalized));
    }

    /** @param list<array<string,mixed>> $documents @return array{0:list<array{name:string,mime:string,content:string}>,1:list<string>} */
    private function storedAttachments(array $documents): array
    {
        $root = realpath(\App\Services\LeadDocumentStorageService::root());
        if ($documents && $root === false) {
            throw new RuntimeException('Lead-Dokumentenordner ist nicht verfügbar.');
        }
        $attachments = [];
        $names = [];
        foreach ($documents as $document) {
            $relativePath = ltrim(str_replace('\\', '/', (string)($document['storage_path'] ?? '')), '/');
            $file = $root !== false ? realpath($root.'/'.$relativePath) : false;
            if ($root === false || $file === false || !str_starts_with($file, $root.DIRECTORY_SEPARATOR) || !is_file($file) || !is_readable($file)) {
                throw new RuntimeException('Anhang „'.(string)($document['original_name'] ?? 'Dokument').'“ ist nicht verfügbar.');
            }
            $content = file_get_contents($file);
            if ($content === false) {
                throw new RuntimeException('Anhang „'.(string)($document['original_name'] ?? 'Dokument').'“ konnte nicht gelesen werden.');
            }
            $name = (string)($document['original_name'] ?? 'Dokument');
            $attachments[] = ['name' => $name, 'mime' => (string)($document['mime_type'] ?? 'application/octet-stream'), 'content' => $content];
            $names[] = $name;
        }
        return [$attachments, $names];
    }

    private function logMail(PDO $pdo, int $leadId, string $to, string $cc, string $bcc, string $subject, string $bodyRaw, array $names, string $status, string $error, ?string $fromEmail, ?array $m365Sender): void
    {
        try {
            $hasBcc = \App\Core\DatabaseSchema::hasColumn($pdo, 'lead_mail_log', 'bcc_email');
            $params = ['lead_id' => $leadId, 'sent_by' => current_user_id() ?: null, 'to_email' => $to, 'cc_email' => $cc, 'subject' => $subject, 'body' => $bodyRaw, 'attachment_names' => implode(', ', $names), 'status' => $status, 'error_message' => $error, 'sender_connection_id' => (int)($m365Sender['connection_id'] ?? 0) ?: null, 'sender_mailbox_id' => (int)($m365Sender['id'] ?? 0) ?: null, 'from_email' => $fromEmail];
            if ($hasBcc) {
                $params['bcc_email'] = $bcc;
            }
            if(LeadMailWriteScope::append($pdo,'lead_mail_log',$params)->rowCount()!==1)throw new RuntimeException('Kein Schreibrecht für das Lead-Mailprotokoll.');
        } catch (Throwable $exception) {
            Audit::log('lead.mail.customer.log_failed', current_user_id(), 'lead', (string)$leadId, ['status' => $status, 'error' => $exception->getMessage()]);
        }
    }

    /** @return array<string,mixed> */
    private function metadata(mixed $value): array
    {
        $decoded = json_decode((string)$value, true);
        return is_array($decoded) ? $decoded : [];
    }

    /** @return array{0:string,1:string} */
    private function selectionLabels(PDO $pdo, int $customerId, int $contactId): array
    {
        $customerLabel = '';
        $contactLabel = '';
        if ($customerId > 0) {
            $statement = $pdo->prepare('SELECT name FROM customers WHERE id=:id LIMIT 1');
            $statement->execute([':id' => $customerId]);
            $customerLabel = trim((string)($statement->fetchColumn() ?: ''));
        }
        if ($contactId > 0) {
            $statement = $pdo->prepare('SELECT title,first_name,last_name,email FROM customer_contacts WHERE id=:id AND customer_id=:customer_id LIMIT 1');
            $statement->execute([':id' => $contactId, ':customer_id' => $customerId]);
            $row = $statement->fetch();
            if ($row) {
                $name = trim(implode(' ', array_filter([(string)($row['title'] ?? ''), (string)($row['first_name'] ?? ''), (string)($row['last_name'] ?? '')], static fn(string $value): bool => trim($value) !== '')));
                $contactLabel = $name.($name !== '' && !empty($row['email']) ? ' · ' : '').trim((string)($row['email'] ?? ''));
            }
        }
        return [$customerLabel, $contactLabel];
    }
}
