<?php

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use PDO;
use Throwable;

final class TenderController extends AbstractController
{
    public function index(): string
    {
        [$pdo] = $this->adminContext();
        if (isset($_GET['send_reminders'])) {
            $result = \wenzel_tender_send_due_reminders($pdo);
            $this->redirect('/admin/tenders?reminders_sent='.(int)$result['sent'].'&reminders_failed='.(int)$result['failed']);
        }

        $query = trim((string)($_GET['q'] ?? ''));
        $status = trim((string)($_GET['status'] ?? ''));
        $where = [];
        $params = [];
        if ($query !== '') {
            $where[] = '(t.title LIKE :q OR c.name LIKE :q OR c.main_customer_number LIKE :q)';
            $params[':q'] = '%'.$query.'%';
        }
        if ($status !== '' && isset(\wenzel_tender_statuses()[$status])) {
            $where[] = 't.status_code=:status';
            $params[':status'] = $status;
        }
        $sql = 'SELECT t.*, c.name AS customer_name, pc.name AS processor_name,
                    (SELECT COUNT(*) FROM tender_documents d WHERE d.tender_id=t.id) AS doc_count,
                    (SELECT COUNT(*) FROM tender_price_requests r WHERE r.tender_id=t.id) AS request_count,
                    (SELECT COUNT(*) FROM tender_price_requests r WHERE r.tender_id=t.id AND r.status_code NOT IN ("accepted","done","not_usable")) AS open_request_count
                FROM tenders t
                JOIN customers c ON c.id=t.customer_id
                LEFT JOIN wenzel_contacts pc ON pc.id=t.processor_contact_id'
                .($where ? ' WHERE '.implode(' AND ', $where) : '')
                .' ORDER BY COALESCE(t.submission_deadline,"2999-12-31") ASC,t.updated_at DESC LIMIT 200';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return $this->render('tenders/index', [
            'rows' => $stmt->fetchAll() ?: [],
            'query' => $query,
            'status' => $status,
            'statuses' => \wenzel_tender_statuses(),
            'isSuperadmin' => \current_user_is_superadmin(),
        ]);
    }

    public function show(): void
    {
        [$pdo] = $this->adminContext();
        try {
            \wenzel_tender_render_detail($pdo, (int)($_GET['id'] ?? 0));
        } catch (Throwable $e) {
            $ref = $this->errorReference('TENDER-SHOW', $e);
            \page_start('Ausschreibung Fehler', 'Die Ausschreibung konnte nicht geladen werden.');
            echo '<div class="uk-alert-danger" uk-alert><h3>Ausschreibung konnte nicht geladen werden</h3><p>Fehlerreferenz: <strong>'.\e($ref).'</strong></p><p>'.\e($e->getMessage()).'</p></div>';
            echo '<p><a class="uk-button uk-button-default" href="/admin/tenders"><span uk-icon="list"></span> Zur Übersicht</a> <a class="uk-button uk-button-default" href="/admin/tenders/show?id='.(int)($_GET['id'] ?? 0).'&debug=1"><span uk-icon="warning"></span> erneut prüfen</a></p>';
            \page_end();
        }
    }

    public function create(): void
    {
        [$pdo, $uid] = $this->adminContext();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            $customerId = (int)($_POST['customer_id'] ?? 0);
            $contactId = \wenzel_tender_customer_contact_for_post($pdo, $customerId, (int)($_POST['customer_contact_id'] ?? 0));
            $deadline = trim((string)($_POST['submission_deadline'] ?? ''));
            $stmt = $pdo->prepare('INSERT INTO tenders (customer_id,customer_contact_id,title,tender_link,status_code,priority_code,submission_deadline,reminder_days_before,owner_user_id,processor_contact_id,sales_contact_id,description,created_by,updated_by,created_at,updated_at) VALUES (:customer,:contact,:title,:link,:status,:priority,:deadline,:reminder,:owner,:processor,:sales,:description,:created_by,:updated_by,NOW(),NOW())');
            $stmt->execute([
                ':customer'=>$customerId, ':contact'=>$contactId, ':title'=>trim((string)($_POST['title'] ?? '')), ':link'=>trim((string)($_POST['tender_link'] ?? '')),
                ':status'=>(string)($_POST['status_code'] ?? 'draft'), ':priority'=>(string)($_POST['priority_code'] ?? 'normal'),
                ':deadline'=>$deadline !== '' ? str_replace('T', ' ', $deadline).':00' : null, ':reminder'=>max(0, (int)($_POST['reminder_days_before'] ?? 3)),
                ':owner'=>$uid, ':processor'=>(int)($_POST['processor_contact_id'] ?? 0) ?: null, ':sales'=>(int)($_POST['sales_contact_id'] ?? 0) ?: null,
                ':description'=>trim((string)($_POST['description'] ?? '')), ':created_by'=>$uid, ':updated_by'=>$uid,
            ]);
            $id = (int)$pdo->lastInsertId();
            \wenzel_tender_activity($pdo, $id, 'tender.created', 'Ausschreibung angelegt');
            $this->redirect('/admin/tenders/show?id='.$id.'&saved=1');
        }
        \page_start('Ausschreibung anlegen', 'Neuen Tender-Prozess mit Kunde, Frist und Zuständigkeit starten.');
        \wenzel_tender_render_form($pdo);
        \page_end();
    }

    public function edit(): void
    {
        [$pdo, $uid] = $this->adminContext();
        $id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
        $tender = \wenzel_tender_full($pdo, $id);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            $customerId = (int)($_POST['customer_id'] ?? 0);
            $contactId = \wenzel_tender_customer_contact_for_post($pdo, $customerId, (int)($_POST['customer_contact_id'] ?? 0));
            $deadline = trim((string)($_POST['submission_deadline'] ?? ''));
            $stmt = $pdo->prepare('UPDATE tenders SET customer_id=:customer,customer_contact_id=:contact,title=:title,tender_link=:link,status_code=:status,priority_code=:priority,submission_deadline=:deadline,reminder_days_before=:reminder,owner_user_id=:owner,processor_contact_id=:processor,sales_contact_id=:sales,description=:description,updated_by=:updated_by,updated_at=NOW() WHERE id=:id');
            $stmt->execute([
                ':customer'=>$customerId, ':contact'=>$contactId, ':title'=>trim((string)($_POST['title'] ?? '')), ':link'=>trim((string)($_POST['tender_link'] ?? '')),
                ':status'=>(string)($_POST['status_code'] ?? 'draft'), ':priority'=>(string)($_POST['priority_code'] ?? 'normal'),
                ':deadline'=>$deadline !== '' ? str_replace('T', ' ', $deadline).':00' : null, ':reminder'=>max(0, (int)($_POST['reminder_days_before'] ?? 3)),
                ':owner'=>(int)($tender['owner_user_id'] ?? 0) ?: $uid, ':processor'=>(int)($_POST['processor_contact_id'] ?? 0) ?: null,
                ':sales'=>(int)($_POST['sales_contact_id'] ?? 0) ?: null, ':description'=>trim((string)($_POST['description'] ?? '')), ':updated_by'=>$uid, ':id'=>$id,
            ]);
            \wenzel_tender_activity($pdo, $id, 'tender.updated', 'Ausschreibung aktualisiert');
            $this->redirect('/admin/tenders/show?id='.$id.'&saved=1');
        }
        \page_start('Ausschreibung bearbeiten', (string)$tender['title']);
        \wenzel_tender_render_form($pdo, $tender);
        \page_end();
    }

    public function delete(): void
    {
        [$pdo] = $this->adminContext();
        if (!\current_user_is_superadmin()) {
            http_response_code(403);
            \page_start('Zugriff verweigert', 'Nur Superadmins dürfen Ausschreibungen löschen.');
            echo '<div class="uk-alert-danger" uk-alert>Nur Superadmins dürfen Ausschreibungen löschen.</div><p><a class="uk-button uk-button-default" href="/admin/tenders">Zur Übersicht</a></p>';
            \page_end();
            return;
        }
        \csrf_check();
        $id = (int)($_POST['tender_id'] ?? 0);
        try {
            \wenzel_tender_delete($pdo, $id);
            $this->redirect('/admin/tenders?deleted=1&deleted_id='.$id);
        } catch (Throwable $e) {
            $ref = $this->errorReference('TENDER-DELETE', $e);
            \page_start('Ausschreibung löschen', 'Die Ausschreibung konnte nicht gelöscht werden.');
            echo '<div class="uk-alert-danger" uk-alert><h3>Ausschreibung konnte nicht gelöscht werden</h3><p>Fehlerreferenz: <strong>'.\e($ref).'</strong></p><p>'.\e($e->getMessage()).'</p></div><p><a class="uk-button uk-button-default" href="/admin/tenders/show?id='.$id.'">Zur Ausschreibung</a> <a class="uk-button uk-button-default" href="/admin/tenders">Zur Übersicht</a></p>';
            \page_end();
        }
    }

    public function approval(): void
    {
        [$pdo] = $this->adminContext();
        \wenzel_tender_render_approval_form($pdo, (int)($_GET['id'] ?? 0));
    }

    public function sendApproval(): never
    {
        [$pdo] = $this->adminContext();
        \csrf_check();
        $id = (int)($_POST['tender_id'] ?? 0);
        $result = \wenzel_tender_send_for_approval($pdo, $id, (array)($_POST['approval_recipients'] ?? []));
        $this->redirect((int)($result['sent'] ?? 0) === 1 ? '/admin/tenders/show?id='.$id.'&approval_sent=1' : '/admin/tenders/approval?id='.$id.'&approval_failed=1');
    }

    public function finalDocumentsMail(): string
    {
        [$pdo] = $this->adminContext();
        $id = (int)($_GET['id'] ?? 0);
        $tender = \wenzel_tender_full($pdo, $id);
        $documents = \wenzel_tender_final_documents($pdo, $id);
        $defaults = \wenzel_tender_final_documents_mail_defaults();
        $expiresAt = \wenzel_tender_final_document_link_expires_at();
        $downloadPageLink = \wenzel_tender_public_final_documents_page_link($id, $expiresAt);
        $user = Auth::user() ?: [];

        return $this->render('tenders/final-documents-mail', [
            'tender'=>$tender,
            'documents'=>$documents,
            'customerRecipients'=>\wenzel_tender_customer_mail_recipients($pdo, $tender),
            'internalRecipients'=>\wenzel_tender_final_documents_internal_recipients($pdo, $tender),
            'subjectDefault'=>\wenzel_tender_final_documents_template_text(\offer_setting_value('tender_final_documents_mail_subject', $defaults['subject']), $tender, $user, $downloadPageLink, $expiresAt, $documents),
            'bodyDefault'=>\wenzel_tender_final_documents_template_text(\offer_setting_value('tender_final_documents_mail_body', $defaults['body']), $tender, $user, $downloadPageLink, $expiresAt, $documents),
            'expiresAt'=>$expiresAt,
        ]);
    }

    public function sendFinalDocuments(): never
    {
        [$pdo] = $this->adminContext();
        \csrf_check();
        $id = (int)($_POST['tender_id'] ?? 0);
        if (empty($_POST['mail_form'])) {
            $this->redirect('/admin/tenders/final-documents-mail?id='.$id);
        }
        $result = \wenzel_tender_send_final_documents_to_customer(
            $pdo,
            $id,
            (array)($_POST['customer_recipients'] ?? []),
            (array)($_POST['internal_recipients'] ?? []),
            (string)($_POST['subject'] ?? ''),
            (string)($_POST['body'] ?? '')
        );
        if ((int)($result['sent'] ?? 0) === 1) {
            $this->redirect('/admin/tenders/show?id='.$id.'&final_documents_sent=1&documents='.(int)($result['documents'] ?? 0).'#tender-documents');
        }
        $reason = (string)($result['reason'] ?? 'bitte prüfen');
        $reason = ['no_customer_email'=>'keine gültige Kunden-E-Mail', 'no_documents'=>'keine Ergebnisdokumente vorhanden', 'documents_unreadable'=>'Ergebnisdokumente nicht lesbar'][$reason] ?? $reason;
        $this->redirect('/admin/tenders/show?id='.$id.'&final_documents_failed=1&reason='.rawurlencode($reason).'#tender-documents');
    }

    public function documentPortalUpload(): never
    {
        [$pdo] = $this->adminContext();
        \csrf_check();
        $id = (int)($_POST['tender_id'] ?? 0);
        \wenzel_tender_full($pdo, $id);
        $documents = \wenzel_tender_final_documents($pdo, $id);
        $pdo->prepare('UPDATE tenders SET status_code="submitted", updated_by=:uid, updated_at=NOW() WHERE id=:id')->execute([':uid'=>\current_user_id() ?: null, ':id'=>$id]);
        \wenzel_tender_activity($pdo, $id, 'tender.final_documents_portal_uploaded', 'Ergebnisdokumente im Kundenportal hochgeladen', ['documents'=>count($documents), 'document_ids'=>array_map(static fn($doc)=>(int)$doc['id'], $documents), 'uploaded_at'=>date('c')]);
        $this->redirect('/admin/tenders/show?id='.$id.'&portal_upload_documented=1&documents='.count($documents).'#tender-documents');
    }

    public function documentUpload(): never
    {
        [$pdo] = $this->adminContext();
        \csrf_check();
        $id = (int)($_POST['tender_id'] ?? 0);
        \wenzel_tender_full($pdo, $id);
        $result = \wenzel_tender_store_documents($pdo, $id, (string)($_POST['document_group'] ?? 'original'), $_FILES['tender_files'] ?? null, trim((string)($_POST['note'] ?? '')));
        $this->redirect('/admin/tenders/show?id='.$id.'&documents_uploaded='.(int)$result['count'].'#tender-documents');
    }

    public function requestCreate(): never
    {
        [$pdo, $uid] = $this->adminContext();
        \csrf_check();
        $id = (int)($_POST['tender_id'] ?? 0);
        \wenzel_tender_full($pdo, $id);
        $assignedContactId = (int)($_POST['assigned_contact_id'] ?? 0);
        $contactStmt = $pdo->prepare('SELECT id,email FROM wenzel_contacts WHERE id=:id LIMIT 1');
        $contactStmt->execute([':id'=>$assignedContactId]);
        $assignedContact = $contactStmt->fetch() ?: [];
        if ($assignedContactId < 1 || !filter_var(trim((string)($assignedContact['email'] ?? '')), FILTER_VALIDATE_EMAIL)) {
            $this->redirect('/admin/tenders/show?id='.$id.'&request_contact_email_missing=1#tender-chats');
        }
        $due = trim((string)($_POST['internal_due_at'] ?? ''));
        $token = bin2hex(random_bytes(24));
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('INSERT INTO tender_price_requests (tender_id,request_type,reference_text,assigned_contact_id,status_code,internal_due_at,description,access_token,created_by,created_at,updated_at) VALUES (:tender_id,:type,:ref,:contact,"open",:due,:description,:token,:created_by,NOW(),NOW())');
            $stmt->execute([':tender_id'=>$id, ':type'=>(string)($_POST['request_type'] ?? 'price_request'), ':ref'=>trim((string)($_POST['reference_text'] ?? '')), ':contact'=>$assignedContactId, ':due'=>$due !== '' ? str_replace('T', ' ', $due).':00' : null, ':description'=>trim((string)($_POST['description'] ?? '')), ':token'=>$token, ':created_by'=>$uid]);
            $requestId = (int)$pdo->lastInsertId();
            $docs = \wenzel_tender_attach_request_documents($pdo, $id, $requestId, (array)($_POST['document_ids'] ?? []), false);
            \wenzel_tender_activity($pdo, $id, 'price_request.created', 'Preisanfrage erstellt: '.trim((string)($_POST['reference_text'] ?? '')), ['request_id'=>$requestId, 'selected_documents'=>$docs['selected'], 'valid_documents'=>$docs['valid'], 'attached_documents'=>$docs['attached']]);
            if ($docs['valid'] > 0) { \wenzel_tender_activity($pdo, $id, 'price_request.documents_shared', $docs['valid'].' Dokument(e) für Preisanfrage freigegeben', ['request_id'=>$requestId, 'document_ids'=>$docs['ids']]); }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
        $mailSent = \wenzel_tender_send_price_request_mail($pdo, $requestId, false) ? 1 : 0;
        $this->redirect('/admin/tenders/show?id='.$id.'&request_sent=1&mail_sent='.$mailSent.'&docs_shared='.(int)$docs['valid'].'#request-'.$requestId);
    }

    public function requestUpdate(): never
    {
        [$pdo] = $this->adminContext();
        \csrf_check();
        $requestId = (int)($_POST['request_id'] ?? 0);
        $tenderId = $this->tenderIdForRequest($pdo, $requestId);
        if ($tenderId < 1) { $this->redirect('/admin/tenders'); }
        \wenzel_tender_full($pdo, $tenderId);
        $status = (string)($_POST['status_code'] ?? 'open');
        if (!isset(\wenzel_tender_request_statuses()[$status])) { $status = 'open'; }
        $type = (string)($_POST['request_type'] ?? 'price_request');
        if (!isset(\wenzel_tender_request_types()[$type])) { $type = 'price_request'; }
        $due = trim((string)($_POST['internal_due_at'] ?? ''));
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('UPDATE tender_price_requests SET request_type=:type, reference_text=:ref, assigned_contact_id=:contact, status_code=:status, internal_due_at=:due, description=:description, updated_at=NOW() WHERE id=:id AND tender_id=:tid');
            $stmt->execute([':type'=>$type, ':ref'=>trim((string)($_POST['reference_text'] ?? '')), ':contact'=>(int)($_POST['assigned_contact_id'] ?? 0) ?: null, ':status'=>$status, ':due'=>$due !== '' ? str_replace('T', ' ', $due).':00' : null, ':description'=>trim((string)($_POST['description'] ?? '')), ':id'=>$requestId, ':tid'=>$tenderId]);
            $docs = \wenzel_tender_attach_request_documents($pdo, $tenderId, $requestId, (array)($_POST['document_ids'] ?? []), true);
            \wenzel_tender_activity($pdo, $tenderId, 'price_request.updated', 'Preisanfrage aktualisiert: '.trim((string)($_POST['reference_text'] ?? '')), ['request_id'=>$requestId, 'documents'=>$docs]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
        $mailSent = !empty($_POST['notify_contact']) && \wenzel_tender_send_price_request_mail($pdo, $requestId, true) ? 1 : 0;
        $this->redirect('/admin/tenders/show?id='.$tenderId.'&request_updated=1&mail_sent='.$mailSent.'&docs_shared='.(int)($docs['valid'] ?? 0).'#request-'.$requestId);
    }

    public function requestDocumentsUpdate(): never
    {
        [$pdo] = $this->adminContext();
        \csrf_check();
        $requestId = (int)($_POST['request_id'] ?? 0);
        $tenderId = $this->tenderIdForRequest($pdo, $requestId);
        $result = ['valid'=>0, 'ids'=>[]];
        if ($tenderId > 0) {
            $result = \wenzel_tender_attach_request_documents($pdo, $tenderId, $requestId, (array)($_POST['document_ids'] ?? []), true);
            \wenzel_tender_activity($pdo, $tenderId, 'price_request.documents_updated', 'Dokumentfreigabe aktualisiert: '.$result['valid'].' Dokument(e)', ['request_id'=>$requestId, 'document_ids'=>$result['ids']]);
        }
        $this->redirect('/admin/tenders/show?id='.$tenderId.'&request_docs_updated=1&docs_shared='.(int)$result['valid'].'#request-'.$requestId);
    }

    public function requestMessage(): never
    {
        [$pdo, $uid] = $this->adminContext();
        \csrf_check();
        $requestId = (int)($_POST['request_id'] ?? 0);
        $text = trim((string)($_POST['message_text'] ?? ''));
        $hasFiles = \wenzel_tender_file_upload_has_files($_FILES['message_files'] ?? null);
        $tenderId = $this->tenderIdForRequest($pdo, $requestId);
        if ($tenderId > 0 && ($text !== '' || $hasFiles)) {
            $user = Auth::user() ?: [];
            $stmt = $pdo->prepare('INSERT INTO tender_price_request_messages (request_id,sender_user_id,sender_name,sender_email,message_text,is_result,created_at) VALUES (:rid,:uid,:name,:email,:text,0,NOW())');
            $stmt->execute([':rid'=>$requestId, ':uid'=>$uid, ':name'=>(string)($user['name'] ?? $user['username'] ?? 'User'), ':email'=>(string)($user['email'] ?? ''), ':text'=>$text !== '' ? $text : 'Dokument(e) hochgeladen.']);
            $messageId = (int)$pdo->lastInsertId();
            $upload = \wenzel_tender_store_message_attachments($pdo, $tenderId, $requestId, $messageId, $_FILES['message_files'] ?? null);
            \wenzel_tender_activity($pdo, $tenderId, 'price_request.message', 'Nachricht zur Preisanfrage gespeichert', ['request_id'=>$requestId, 'message_id'=>$messageId, 'attachments'=>(int)$upload['count']]);
            $this->redirect('/admin/tenders/show?id='.$tenderId.'&message_saved=1&attachments='.(int)$upload['count'].'#request-'.$requestId);
        }
        $this->redirect('/admin/tenders/show?id='.$tenderId.'&message_empty=1#request-'.$requestId);
    }

    public function requestResult(): never
    {
        [$pdo, $uid] = $this->adminContext();
        \csrf_check();
        $requestId = (int)($_POST['request_id'] ?? 0);
        $messageId = (int)($_POST['message_id'] ?? 0);
        $tenderId = $this->tenderIdForRequest($pdo, $requestId);
        if ($tenderId > 0 && $messageId > 0) {
            $pdo->prepare('UPDATE tender_price_request_messages SET is_result=CASE WHEN id=:mid THEN 1 ELSE 0 END WHERE request_id=:rid')->execute([':mid'=>$messageId, ':rid'=>$requestId]);
            $pdo->prepare('UPDATE tender_price_requests SET status_code="accepted",accepted_message_id=:mid,accepted_by=:uid,accepted_at=NOW(),updated_at=NOW() WHERE id=:rid')->execute([':mid'=>$messageId, ':uid'=>$uid, ':rid'=>$requestId]);
            \wenzel_tender_activity($pdo, $tenderId, 'price_request.result_accepted', 'Antwort als Ergebnis markiert', ['request_id'=>$requestId, 'message_id'=>$messageId]);
            \wenzel_tender_send_result_mail($pdo, $requestId, $messageId);
        }
        $this->redirect('/admin/tenders/show?id='.$tenderId.'&result_marked=1#request-'.$requestId);
    }

    public function reminderSave(): void
    {
        [$pdo, $uid] = $this->adminContext();
        try {
            \csrf_check();
            $tenderId = (int)($_POST['tender_id'] ?? 0);
            $reminderId = (int)($_POST['reminder_id'] ?? 0);
            \wenzel_tender_full($pdo, $tenderId);
            $kind = (string)($_POST['reminder_kind'] ?? 'deadline_before');
            if (!isset(\wenzel_tender_general_reminder_kinds()[$kind])) { $kind = 'deadline_before'; }
            $unit = (string)($_POST['offset_unit'] ?? 'days');
            if (!isset(\wenzel_tender_general_reminder_units()[$unit])) { $unit = 'days'; }
            $recipient = (string)($_POST['recipient_mode'] ?? 'processor');
            if ($recipient === 'owner') { $recipient = 'processor'; }
            if (!isset(\wenzel_tender_general_reminder_recipients()[$recipient])) { $recipient = 'processor'; }
            $status = in_array((string)($_POST['status_code'] ?? 'active'), ['active', 'inactive'], true) ? (string)$_POST['status_code'] : 'active';
            $offset = max(0, min(365, (int)($_POST['offset_value'] ?? 0)));
            $title = trim((string)($_POST['title'] ?? '')) ?: \wenzel_tender_general_reminder_kind_label($kind);
            if ($reminderId > 0) {
                $stmt = $pdo->prepare('UPDATE tender_general_reminders SET reminder_kind=:kind,title=:title,offset_value=:offset,offset_unit=:unit,recipient_mode=:recipient,status_code=:status,updated_by=:uid,updated_at=NOW() WHERE id=:id AND tender_id=:tid');
                $stmt->execute([':kind'=>$kind, ':title'=>$title, ':offset'=>$offset, ':unit'=>$unit, ':recipient'=>$recipient, ':status'=>$status, ':uid'=>$uid, ':id'=>$reminderId, ':tid'=>$tenderId]);
                \wenzel_tender_activity($pdo, $tenderId, 'tender.reminder.updated', 'Allgemeiner Reminder aktualisiert', ['reminder_id'=>$reminderId, 'kind'=>$kind, 'offset'=>$offset, 'unit'=>$unit]);
            } else {
                $stmt = $pdo->prepare('INSERT INTO tender_general_reminders (tender_id,reminder_kind,title,offset_value,offset_unit,recipient_mode,status_code,created_by,updated_by,created_at,updated_at) VALUES (:tid,:kind,:title,:offset,:unit,:recipient,:status,:created_by,:updated_by,NOW(),NOW())');
                $stmt->execute([':tid'=>$tenderId, ':kind'=>$kind, ':title'=>$title, ':offset'=>$offset, ':unit'=>$unit, ':recipient'=>$recipient, ':status'=>$status, ':created_by'=>$uid, ':updated_by'=>$uid]);
                $reminderId = (int)$pdo->lastInsertId();
                \wenzel_tender_activity($pdo, $tenderId, 'tender.reminder.created', 'Allgemeiner Reminder angelegt', ['reminder_id'=>$reminderId, 'kind'=>$kind, 'offset'=>$offset, 'unit'=>$unit]);
            }
            $this->redirect('/admin/tenders/show?id='.$tenderId.'&reminder_saved=1#tender-general-reminders');
        } catch (Throwable $e) {
            $ref = $this->errorReference('TENDER-REMINDER-SAVE', $e);
            http_response_code(500);
            \page_start('Reminder konnte nicht gespeichert werden', 'Ausschreibung');
            echo '<div class="uk-alert-danger" uk-alert><h3>Reminder konnte nicht gespeichert werden</h3><p>Fehlerreferenz: <strong>'.\e($ref).'</strong></p><p>'.\e($e->getMessage()).'</p></div><p><a class="uk-button uk-button-default" href="/admin/tenders/show?id='.(int)($_POST['tender_id'] ?? 0).'#tender-general-reminders">Zur Ausschreibung</a> <a class="uk-button uk-button-default" href="/admin/tenders">Zur Übersicht</a></p>';
            \page_end();
        }
    }

    public function reminderDelete(): never
    {
        [$pdo] = $this->adminContext();
        \csrf_check();
        $tenderId = (int)($_POST['tender_id'] ?? 0);
        $reminderId = (int)($_POST['reminder_id'] ?? 0);
        \wenzel_tender_full($pdo, $tenderId);
        if ($reminderId > 0) {
            $pdo->prepare('DELETE FROM tender_general_reminders WHERE id=:id AND tender_id=:tid')->execute([':id'=>$reminderId, ':tid'=>$tenderId]);
            \wenzel_tender_activity($pdo, $tenderId, 'tender.reminder.deleted', 'Allgemeiner Reminder gelöscht', ['reminder_id'=>$reminderId]);
        }
        $this->redirect('/admin/tenders/show?id='.$tenderId.'&reminder_deleted=1#tender-general-reminders');
    }

    public function documentDownload(): void
    {
        [$pdo] = $this->adminContext();
        $document = \wenzel_tender_document_full($pdo, (int)($_GET['document_id'] ?? 0), (int)($_GET['tender_id'] ?? 0));
        $this->streamTenderFile($document, \wenzel_tender_storage_root());
    }

    public function messageAttachmentDownload(): void
    {
        [$pdo] = $this->adminContext();
        $stmt = $pdo->prepare('SELECT a.* FROM tender_price_request_message_attachments a JOIN tender_price_requests r ON r.id=a.request_id WHERE a.id=:id LIMIT 1');
        $stmt->execute([':id'=>(int)($_GET['attachment_id'] ?? 0)]);
        $attachment = $stmt->fetch();
        if (!$attachment) { http_response_code(404); exit('Anhang nicht gefunden.'); }
        \wenzel_tender_full($pdo, (int)$attachment['tender_id']);
        \wenzel_tender_message_attachment_download($pdo, $attachment);
    }

    public function publicRequest(): void
    {
        \wenzel_tender_render_public_request(Database::pdo(), trim((string)($_GET['token'] ?? '')));
    }

    public function publicRequestDocument(): void
    {
        $pdo = Database::pdo();
        \wenzel_tender_schema_ensure($pdo);
        $stmt = $pdo->prepare('SELECT d.* FROM tender_documents d JOIN tender_price_request_documents rd ON rd.document_id=d.id JOIN tender_price_requests r ON r.id=rd.request_id WHERE r.access_token=:token AND d.id=:doc LIMIT 1');
        $stmt->execute([':token'=>trim((string)($_GET['token'] ?? '')), ':doc'=>(int)($_GET['document_id'] ?? 0)]);
        $document = $stmt->fetch();
        if (!$document) { http_response_code(404); exit('Dokument nicht gefunden.'); }
        $this->streamTenderFile($document, \wenzel_tender_storage_root());
    }

    public function publicRequestAttachment(): void
    {
        $pdo = Database::pdo();
        \wenzel_tender_schema_ensure($pdo);
        $stmt = $pdo->prepare('SELECT a.* FROM tender_price_request_message_attachments a JOIN tender_price_requests r ON r.id=a.request_id WHERE r.access_token=:token AND a.id=:id LIMIT 1');
        $stmt->execute([':token'=>trim((string)($_GET['token'] ?? '')), ':id'=>(int)($_GET['attachment_id'] ?? 0)]);
        $attachment = $stmt->fetch();
        if (!$attachment) { http_response_code(404); exit('Anhang nicht gefunden.'); }
        \wenzel_tender_message_attachment_download($pdo, $attachment);
    }

    public function publicFinalDocuments(): void
    {
        $pdo = Database::pdo();
        \wenzel_tender_schema_ensure($pdo);
        \wenzel_tender_render_public_final_documents($pdo, (int)($_GET['tender_id'] ?? 0), (int)($_GET['expires'] ?? 0), trim((string)($_GET['token'] ?? '')));
    }

    public function publicFinalDocument(): void
    {
        $pdo = Database::pdo();
        \wenzel_tender_schema_ensure($pdo);
        \wenzel_tender_public_final_document_download($pdo, (int)($_GET['document_id'] ?? 0), (int)($_GET['expires'] ?? 0), trim((string)($_GET['token'] ?? '')));
    }

    public function remindersCron(): string
    {
        header('Content-Type: application/json; charset=utf-8');
        return (string)json_encode(\wenzel_tender_send_due_reminders(Database::pdo()), JSON_UNESCAPED_UNICODE);
    }

    public function statusSettings(): string
    {
        \require_admin();
        Auth::requirePermission('offers.templates');
        \require_offers_ready();
        $pdo = Database::pdo();
        \wenzel_tender_schema_ensure($pdo);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            $codes = (array)($_POST['code'] ?? []);
            $names = (array)($_POST['name'] ?? []);
            $sorts = (array)($_POST['sort_order'] ?? []);
            $final = (array)($_POST['is_final'] ?? []);
            $active = (array)($_POST['is_active'] ?? []);
            $max = max(count($codes), count($names));
            $stmt = $pdo->prepare('INSERT INTO tender_statuses (code,name,sort_order,is_final,is_active,created_at,updated_at) VALUES (:code,:name,:sort_order,:is_final,:is_active,NOW(),NOW()) ON DUPLICATE KEY UPDATE name=VALUES(name), sort_order=VALUES(sort_order), is_final=VALUES(is_final), is_active=VALUES(is_active), updated_at=NOW()');
            for ($i = 0; $i < $max; $i++) {
                $name = trim((string)($names[$i] ?? ''));
                $code = \wenzel_tender_status_key((string)($codes[$i] ?? ''));
                if ($code === '' && $name !== '') { $code = \wenzel_tender_status_key($name); }
                if ($code === '' || $name === '') { continue; }
                $stmt->execute([':code'=>$code, ':name'=>$name, ':sort_order'=>max(0, (int)($sorts[$i] ?? (($i + 1) * 10))), ':is_final'=>isset($final[$i]) ? 1 : 0, ':is_active'=>isset($active[$i]) ? 1 : 0]);
            }
            Audit::log('tender_statuses.updated', \current_user_id(), 'settings', 'tender_statuses', ['rows'=>$max]);
            $this->redirect('/admin/settings/tender-statuses?saved=1');
        }
        return $this->render('settings/tender-statuses', [
            'rows'=>$pdo->query('SELECT * FROM tender_statuses ORDER BY sort_order,name')->fetchAll() ?: [],
            'protectedCodes'=>array_keys(\wenzel_tender_status_defaults()),
        ]);
    }

    /** @return array{0:PDO,1:int} */
    private function adminContext(): array
    {
        \require_admin();
        $pdo = Database::pdo();
        \wenzel_tender_schema_ensure($pdo);
        return [$pdo, (int)(\current_user_id() ?: 0)];
    }

    private function tenderIdForRequest(PDO $pdo, int $requestId): int
    {
        $stmt = $pdo->prepare('SELECT tender_id FROM tender_price_requests WHERE id=:id');
        $stmt->execute([':id'=>$requestId]);
        return (int)$stmt->fetchColumn();
    }

    private function streamTenderFile(array $file, string $root): void
    {
        $full = $root.'/'.ltrim((string)($file['storage_path'] ?? ''), '/');
        if (!is_file($full)) { http_response_code(404); exit('Datei nicht gefunden.'); }
        header('Content-Type: '.(($file['mime_type'] ?? '') ?: 'application/octet-stream'));
        header('Content-Length: '.filesize($full));
        header('Content-Disposition: attachment; filename="'.rawurlencode((string)$file['original_name']).'"; filename*=UTF-8\'\''.rawurlencode((string)$file['original_name']));
        header('X-Content-Type-Options: nosniff');
        readfile($full);
    }

    private function errorReference(string $prefix, Throwable $e): string
    {
        $ref = $prefix.'-'.date('Ymd-His').'-'.substr(sha1($e->getMessage().microtime(true)), 0, 8);
        error_log($ref.' '.$e->getMessage().' in '.$e->getFile().':'.$e->getLine());
        return $ref;
    }
}
