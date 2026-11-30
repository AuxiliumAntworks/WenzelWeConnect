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
            Auth::requirePermission('tenders.edit');
            $result = \App\Services\TenderReminderService::sendDueReminders($pdo);
            $this->redirect('/system/tenders?reminders_sent='.(int)$result['sent'].'&reminders_failed='.(int)$result['failed']);
        }

        $query = trim((string)($_GET['q'] ?? ''));
        $status = trim((string)($_GET['status'] ?? ''));
        $statusOptions = \App\Services\TenderCatalogService::statuses(false);
        if ($status !== '' && $status !== '_all' && !isset($statusOptions[$status])) {
            $status = '';
        }
        try {
            $categoryFilter = \App\Services\TenderCategoryService::filter($_GET['category_code'] ?? '');
            $signalFilter = \App\Services\TenderSignalFilterService::filter($_GET['signal'] ?? '');
        } catch (\InvalidArgumentException $error) {
            http_response_code(422);
            return $this->render('tenders/unavailable', ['title'=>'Ausschreibungen', 'message'=>$error->getMessage()]);
        }
        $category = $categoryFilter['value'];
        $signal = $signalFilter['value'];
        if ($signal === 'grey' && $status === '') { $status = '_all'; }
        $customerId = max(0, (int)($_GET['customer_id'] ?? 0));
        $sortOptions = [
            'created_desc' => 'Erstellt – neueste zuerst',
            'created_asc' => 'Erstellt – älteste zuerst',
            'deadline_asc' => 'Frist – früheste zuerst',
            'deadline_desc' => 'Frist – späteste zuerst',
            'customer_asc' => 'Kunde – A bis Z',
            'title_asc' => 'Titel – A bis Z',
        ];
        $sort = trim((string)($_GET['sort'] ?? 'created_desc'));
        if (!isset($sortOptions[$sort])) {
            $sort = 'created_desc';
        }
        $orderBy = match ($sort) {
            'created_asc' => 't.created_at ASC,t.id ASC',
            'deadline_asc' => 'CASE WHEN t.submission_deadline IS NULL THEN 1 ELSE 0 END,t.submission_deadline ASC,t.created_at DESC,t.id DESC',
            'deadline_desc' => 'CASE WHEN t.submission_deadline IS NULL THEN 1 ELSE 0 END,t.submission_deadline DESC,t.created_at DESC,t.id DESC',
            'customer_asc' => 'c.name ASC,t.created_at DESC,t.id DESC',
            'title_asc' => 't.title ASC,t.created_at DESC,t.id DESC',
            default => 't.created_at DESC,t.id DESC',
        };
        $where = [];
        $params = [];
        if ($query !== '') {
            $numberMatch = preg_match('/^#?\s*([0-9]{1,20})$/D', $query, $number) === 1;
            $numberSql = $numberMatch ? ' OR t.id=:q_tender_id' : '';
            if ($numberMatch) { $params[':q_tender_id'] = $number[1]; }
            $where[] = '(t.title LIKE :q_title OR c.name LIKE :q_customer OR c.main_customer_number LIKE :q_number'.$numberSql.')';
            $searchTerm = '%'.$query.'%';
            $params[':q_title'] = $searchTerm;
            $params[':q_customer'] = $searchTerm;
            $params[':q_number'] = $searchTerm;
        }
        if ($status !== '' && $status !== '_all') {
            $where[] = 't.status_code=:status';
            $params[':status'] = $status;
        } elseif ($status !== '_all') {
            $where[] = 't.status_code<>:hidden_won_status';
            $params[':hidden_won_status'] = 'won';
        }
        if ($customerId > 0) {
            $where[] = 't.customer_id=:customer_id';
            $params[':customer_id'] = $customerId;
        }
        if ($categoryFilter['sql'] !== '') { $where[] = $categoryFilter['sql']; $params += $categoryFilter['params']; }
        if ($signalFilter['sql'] !== '') { $where[] = $signalFilter['sql']; $params += $signalFilter['params']; }
        $whereSql = $where ? ' WHERE '.implode(' AND ', $where) : '';
        $countStmt = $pdo->prepare('SELECT COUNT(*) FROM tenders t JOIN customers c ON c.id=t.customer_id'.$whereSql);
        $countStmt->execute($params);
        $total = (int)($countStmt->fetchColumn() ?: 0);
        $pagination = \App\Services\PaginationService::state($_GET, $total, 25);
        $sql = 'SELECT t.*, c.name AS customer_name, u.name AS owner_name, pc.name AS processor_name, sc.name AS sales_name,
                    (SELECT COUNT(DISTINCT CASE WHEN d.document_group="request" THEN CONCAT("request|",LOWER(TRIM(d.original_name)),"|",d.size_bytes,"|",COALESCE(d.created_at,"")) ELSE CONCAT("document|",d.id) END) FROM tender_documents d WHERE d.tender_id=t.id) AS doc_count,
                    (SELECT COUNT(*) FROM tender_price_requests r WHERE r.tender_id=t.id) AS request_count,
                    (SELECT COUNT(*) FROM tender_price_requests r WHERE r.tender_id=t.id AND r.status_code NOT IN ("accepted","declined","done","not_usable")) AS open_request_count
                FROM tenders t
                JOIN customers c ON c.id=t.customer_id
                LEFT JOIN users u ON u.id=t.owner_user_id
                LEFT JOIN wenzel_contacts pc ON pc.id=t.processor_contact_id
                LEFT JOIN wenzel_contacts sc ON sc.id=t.sales_contact_id'
                .$whereSql
                .' ORDER BY '.$orderBy.' LIMIT '.(int)$pagination['per_page'].' OFFSET '.(int)$pagination['offset'];
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll() ?: [];

        return $this->render('tenders/index', [
            'rows' => $rows,
            'submittedAt' => \App\Services\TenderSubmittedDeadline::submittedAt($pdo, $rows),
            'canViewTenderSalesPotential' => \App\Services\TenderSalesPotentialService::canView() && \App\Services\TenderSalesPotentialService::ready($pdo),
            'query' => $query,
            'category' => $category,
            'signal' => $signal,
            'status' => $status,
            'customerId' => $customerId,
            'sort' => $sort,
            'sortOptions' => $sortOptions,
            'statuses' => $statusOptions,
            'isSuperadmin' => \current_user_is_superadmin(),
            'total' => $total,
            'pagination' => $pagination,
        ]);
    }

    public function show(): void
    {
        [$pdo] = $this->adminContext();
        try {
            \App\Views\TenderRenderer::renderDetail(\App\Services\TenderPageService::detail($pdo, (int)($_GET['id'] ?? 0)));
        } catch (Throwable $e) {
            $ref = $this->errorReference('TENDER-SHOW', $e);
            \page_start('Ausschreibung Fehler', 'Die Ausschreibung konnte nicht geladen werden.');
            echo '<div class="uk-alert-danger" uk-alert><h3>Ausschreibung konnte nicht geladen werden</h3><p>Fehlerreferenz: <strong>'.\e($ref).'</strong></p><p>'.\e($e->getMessage()).'</p></div>';
            echo '<p><a class="uk-button uk-button-default" href="/system/tenders"><span uk-icon="list"></span> Zur Übersicht</a> <a class="uk-button uk-button-default" href="/system/tenders/show?id='.(int)($_GET['id'] ?? 0).'&debug=1"><span uk-icon="warning"></span> erneut prüfen</a></p>';
            \page_end();
        }
    }

    public function create(): void
    {
        [$pdo, $uid] = $this->adminContext(true);
        \App\Services\TenderSchemaService::schemaEnsure($pdo);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            try {
                $id = \App\Services\TenderWriteService::create($pdo, $_POST, $uid);
            } catch (\InvalidArgumentException $error) {
                http_response_code(422);
                \page_start('Ausschreibung speichern', 'Bitte die Eingabe prüfen.');
                $form = \App\Services\TenderPageService::form($pdo, array_replace([], $_POST), \current_user_id());
                $form['error'] = $error->getMessage();
                \App\Views\TenderRenderer::renderForm($form);
                \page_end();
                return;
            }
            \App\Services\TenderRepository::activity($pdo, $id, 'tender.created', 'Ausschreibung angelegt');
            $this->redirect('/system/tenders/show?id='.$id.'&saved=1');
        }
        $tender = [];
        $customerId = max(0, (int)($_GET['customer_id'] ?? 0));
        if ($customerId > 0) {
            $customerStmt = $pdo->prepare('SELECT id,name,main_customer_number FROM customers WHERE id=:id LIMIT 1');
            $customerStmt->execute([':id'=>$customerId]);
            $customer = $customerStmt->fetch();
            if (is_array($customer)) {
                $tender = [
                    'customer_id'=>(int)$customer['id'],
                    'customer_name'=>(string)($customer['name'] ?? ''),
                    'main_customer_number'=>(string)($customer['main_customer_number'] ?? ''),
                ];
            }
        }
        \page_start('Ausschreibung anlegen', 'Neuen Tender-Prozess mit Kunde, Frist und Zuständigkeit starten.');
        \App\Views\TenderRenderer::renderForm(\App\Services\TenderPageService::form($pdo, $tender, \current_user_id()));
        \page_end();
    }

    public function edit(): void
    {
        \require_login();
        Auth::requirePermission('tenders.view');
        Auth::requirePermission('tenders.edit');
        $rawId = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? ($_POST['id'] ?? null) : ($_GET['id'] ?? null);
        $id = is_string($rawId) || is_int($rawId) ? filter_var($rawId, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) : false;
        if ($id === false || $id === null) {
            http_response_code(400);
            echo $this->render('tenders/unavailable', ['message'=>'Bitte zuerst eine Ausschreibung in der Übersicht zum Bearbeiten auswählen.']);
            return;
        }
        [$pdo, $uid] = $this->adminContext(true);
        try {
            $tender = \App\Services\TenderRepository::full($pdo, $id);
        } catch (\OutOfBoundsException $error) {
            http_response_code(404);
            echo $this->render('tenders/unavailable', ['message'=>'Diese Ausschreibung wurde nicht gefunden.']);
            return;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            try {
                \App\Services\TenderWriteService::update($pdo, $_POST, $uid, $tender);
            } catch (\InvalidArgumentException $error) {
                http_response_code(422);
                \page_start('Ausschreibung speichern', 'Bitte die Eingabe prüfen.');
                $form = \App\Services\TenderPageService::form($pdo, array_replace($tender, $_POST), \current_user_id());
                $form['error'] = $error->getMessage();
                \App\Views\TenderRenderer::renderForm($form);
                \page_end();
                return;
            }
            \App\Services\TenderRepository::activity($pdo, $id, 'tender.updated', 'Ausschreibung aktualisiert');
            $this->redirect('/system/tenders/show?id='.$id.'&saved=1');
        }
        \page_start('Ausschreibung bearbeiten', (string)$tender['title']);
        \App\Views\TenderRenderer::renderForm(\App\Services\TenderPageService::form($pdo, $tender, \current_user_id()));
        \page_end();
    }

    public function credentials(): never
    {
        [$pdo, $uid] = $this->adminContext();
        Auth::requirePermission('tenders.credentials.reveal');
        \App\Services\TenderSchemaService::schemaEnsure($pdo);
        \csrf_check();
        $id=(int)($_POST['id'] ?? 0);
        $stmt=$pdo->prepare('SELECT portal_password_encrypted FROM tenders WHERE id=:id LIMIT 1');
        $stmt->execute([':id'=>$id]);
        $encrypted=(string)($stmt->fetchColumn() ?: '');
        $password=$encrypted!=='' ? \App\Services\TenderCredentialService::portalPasswordDecrypt($encrypted, $pdo) : '';
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, private');
        header('Pragma: no-cache');
        if($id<1 || $encrypted==='' || $password===''){
            http_response_code(404);
            echo json_encode(['ok'=>false,'error'=>'Passwort nicht gefunden oder nicht lesbar.'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
            exit;
        }
        $credentialAction=(string)($_POST['action'] ?? 'reveal');
        if(!in_array($credentialAction,['reveal','copy'],true)){ $credentialAction='reveal'; }
        Audit::log('tender.credentials.viewed',$uid,'tender',(string)$id,['source'=>'basisdaten','action'=>$credentialAction]);
        echo json_encode(['ok'=>true,'password'=>$password],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        exit;
    }

    public function delete(): void
    {
        [$pdo] = $this->adminContext(true);
        if (!\current_user_is_superadmin()) {
            http_response_code(403);
            \page_start('Zugriff verweigert', 'Nur Superadmins dürfen Ausschreibungen löschen.');
            echo '<div class="uk-alert-danger" uk-alert>Nur Superadmins dürfen Ausschreibungen löschen.</div><p><a class="uk-button uk-button-default" href="/system/tenders">Zur Übersicht</a></p>';
            \page_end();
            return;
        }
        \csrf_check();
        $id = (int)($_POST['tender_id'] ?? 0);
        try {
            \App\Services\TenderRepository::delete($pdo, $id);
            $this->redirect('/system/tenders?deleted=1&deleted_id='.$id);
        } catch (Throwable $e) {
            $ref = $this->errorReference('TENDER-DELETE', $e);
            \page_start('Ausschreibung löschen', 'Die Ausschreibung konnte nicht gelöscht werden.');
            echo '<div class="uk-alert-danger" uk-alert><h3>Ausschreibung konnte nicht gelöscht werden</h3><p>Fehlerreferenz: <strong>'.\e($ref).'</strong></p><p>'.\e($e->getMessage()).'</p></div><p><a class="uk-button uk-button-default" href="/system/tenders/show?id='.$id.'">Zur Ausschreibung</a> <a class="uk-button uk-button-default" href="/system/tenders">Zur Übersicht</a></p>';
            \page_end();
        }
    }

    public function approval(): void
    {
        [$pdo] = $this->adminContext();
        \App\Views\TenderRenderer::renderApprovalForm(\App\Services\TenderPageService::approval($pdo, (int)($_GET['id'] ?? 0)));
    }

    public function sendApproval(): never
    {
        [$pdo] = $this->adminContext(true);
        \csrf_check();
        $id = (int)($_POST['tender_id'] ?? 0);
        $result = \App\Services\TenderMailService::sendForApproval($pdo, $id, (array)($_POST['approval_recipients'] ?? []));
        $this->redirect((int)($result['sent'] ?? 0) === 1 ? '/system/tenders/show?id='.$id.'&approval_sent=1' : '/system/tenders/approval?id='.$id.'&approval_failed=1');
    }

    public function finalDocumentsMail(): string
    {
        [$pdo] = $this->adminContext();
        $id = (int)($_GET['id'] ?? 0);
        $tender = \App\Services\TenderRepository::full($pdo, $id);
        $documents = \App\Services\TenderDocumentService::finalDocuments($pdo, $id);
        $defaults = \App\Services\TenderMailService::finalDocumentsMailDefaults();
        $expiresAt = \App\Services\TenderMailService::finalDocumentLinkExpiresAt();
        $downloadPageLink = \App\Services\TenderPublicService::publicFinalDocumentsPageLink($id, $expiresAt);
        $user = Auth::user() ?: [];

        return $this->render('tenders/final-documents-mail', [
            'tender'=>$tender,
            'documents'=>$documents,
            'customerRecipients'=>\App\Services\TenderMailService::customerMailRecipients($pdo, $tender),
            'internalRecipients'=>\App\Services\TenderMailService::finalDocumentsInternalRecipients($pdo, $tender),
            'subjectDefault'=>\App\Services\TenderMailService::finalDocumentsTemplateText(\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'tender_final_documents_mail_subject', $defaults['subject'], \App\Services\TenantMailTemplateStore::forRecord($pdo,$tender)), $tender, $user, $downloadPageLink, $expiresAt, $documents),
            'bodyDefault'=>\App\Services\TenderMailService::finalDocumentsTemplateText(\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'tender_final_documents_mail_body', $defaults['body'], \App\Services\TenantMailTemplateStore::forRecord($pdo,$tender)), $tender, $user, $downloadPageLink, $expiresAt, $documents),
            'expiresAt'=>$expiresAt,
        ]);
    }

    public function sendFinalDocuments(): never
    {
        [$pdo] = $this->adminContext(true);
        \csrf_check();
        $id = (int)($_POST['tender_id'] ?? 0);
        if (empty($_POST['mail_form'])) {
            $this->redirect('/system/tenders/final-documents-mail?id='.$id);
        }
        $result = \App\Services\TenderMailService::sendFinalDocumentsToCustomer(
            $pdo,
            $id,
            (array)($_POST['customer_recipients'] ?? []),
            (array)($_POST['internal_recipients'] ?? []),
            (string)($_POST['subject'] ?? ''),
            (string)($_POST['body'] ?? '')
        );
        if ((int)($result['sent'] ?? 0) === 1) {
            $this->redirect('/system/tenders/show?id='.$id.'&final_documents_sent=1&documents='.(int)($result['documents'] ?? 0).'#tender-documents');
        }
        $reason = (string)($result['reason'] ?? 'bitte prüfen');
        $reason = ['no_customer_email'=>'keine gültige Kunden-E-Mail', 'no_documents'=>'keine Ergebnisdokumente vorhanden', 'documents_unreadable'=>'Ergebnisdokumente nicht lesbar'][$reason] ?? $reason;
        $this->redirect('/system/tenders/show?id='.$id.'&final_documents_failed=1&reason='.rawurlencode($reason).'#tender-documents');
    }

    public function documentPortalUpload(): never
    {
        [$pdo] = $this->adminContext(true);
        \csrf_check();
        $id = (int)($_POST['tender_id'] ?? 0);
        \App\Services\TenderRepository::full($pdo, $id);
        $documents = \App\Services\TenderDocumentService::finalDocuments($pdo, $id);
        $pdo->prepare('UPDATE tenders SET status_code="submitted", updated_by=:uid, updated_at=NOW() WHERE id=:id')->execute([':uid'=>\current_user_id() ?: null, ':id'=>$id]);
        \App\Services\TenderRepository::activity($pdo, $id, 'tender.final_documents_portal_uploaded', 'Ergebnisdokumente im Kundenportal hochgeladen', ['documents'=>count($documents), 'document_ids'=>array_map(static fn($doc)=>(int)$doc['id'], $documents), 'uploaded_at'=>date('c')]);
        $this->redirect('/system/tenders/show?id='.$id.'&portal_upload_documented=1&documents='.count($documents).'#tender-documents');
    }

    public function documentUpload(): never
    {
        [$pdo] = $this->adminContext(true);
        \csrf_check();
        $id = (int)($_POST['tender_id'] ?? 0);
        \App\Services\TenderRepository::full($pdo, $id);
        $result = \App\Services\TenderDocumentService::storeDocuments($pdo, $id, (string)($_POST['document_group'] ?? 'original'), $_FILES['tender_files'] ?? null, trim((string)($_POST['note'] ?? '')));
        if($result['errors']){
            http_response_code(422);
            echo $this->render('tenders/unavailable', ['title'=>'Dokumente hochladen', 'message'=>(int)$result['count'].' Dokument(e) hochgeladen. '.implode(' ', $result['errors'])]);
            exit;
        }
        $this->redirect('/system/tenders/show?id='.$id.'&documents_uploaded='.(int)$result['count'].'#tender-documents');
    }

    public function noteEdit(): void
    {
        [$pdo] = $this->adminContext(true);
        \App\Views\TenderRenderer::renderNoteEdit(\App\Services\TenderPageService::note($pdo, (int)($_GET['id'] ?? 0)));
    }

    public function noteCreate(): never
    {
        [$pdo, $uid] = $this->adminContext(true);
        \csrf_check();
        $tenderId = (int)($_POST['tender_id'] ?? 0);
        \App\Services\TenderRepository::full($pdo, $tenderId);
        $status = (string)($_POST['status_code'] ?? 'note');
        if (!isset(\App\Services\TenderNoteService::noteStatuses()[$status])) { $status = 'note'; }
        $documentId = (int)($_POST['document_id'] ?? 0);
        if ($documentId > 0) {
            $document = $pdo->prepare('SELECT id FROM tender_documents WHERE id=:id AND tender_id=:tender_id LIMIT 1');
            $document->execute([':id'=>$documentId, ':tender_id'=>$tenderId]);
            if (!$document->fetchColumn()) { $documentId = 0; }
        }
        $requestedImageIds = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['image_ids'] ?? [])), static fn(int $id): bool=>$id>0)));
        $imageIds = [];
        if ($requestedImageIds) {
            $placeholders = implode(',', array_fill(0, count($requestedImageIds), '?'));
            $imageStmt = $pdo->prepare('SELECT id FROM tender_note_images WHERE tender_id=? AND uploaded_by=? AND note_id IS NULL AND id IN ('.$placeholders.')');
            $imageStmt->execute([$tenderId, $uid, ...$requestedImageIds]);
            $imageIds = array_map('intval', $imageStmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
        }
        $bodyHtml = \App\Services\TenderNoteService::noteSanitizeHtml((string)($_POST['body_html'] ?? ''), $imageIds);
        if (!\App\Services\TenderNoteService::noteHasContent($bodyHtml)) {
            $this->redirect('/system/tenders/show?id='.$tenderId.'&note_error='.rawurlencode('Bitte einen Notiztext oder ein Bild einfügen.').'&tab=notes#tender-notes');
        }
        $pdo->beginTransaction();
        try {
            $insert = $pdo->prepare('INSERT INTO tender_notes (tender_id,document_id,status_code,body_html,created_by,created_at) VALUES (:tender_id,:document_id,:status_code,:body_html,:created_by,NOW())');
            $insert->execute([
                ':tender_id'=>$tenderId,
                ':document_id'=>$documentId ?: null,
                ':status_code'=>$status,
                ':body_html'=>$bodyHtml,
                ':created_by'=>$uid ?: null,
            ]);
            $noteId = (int)$pdo->lastInsertIdForTable('tender_notes');
            if ($noteId < 1) { throw new \RuntimeException('Die Notiz konnte nicht wieder geladen werden.'); }
            if ($imageIds) {
                $placeholders = implode(',', array_fill(0, count($imageIds), '?'));
                $linkImages = $pdo->prepare('UPDATE tender_note_images SET note_id=? WHERE tender_id=? AND uploaded_by=? AND note_id IS NULL AND id IN ('.$placeholders.')');
                $linkImages->execute([$noteId, $tenderId, $uid, ...$imageIds]);
            }
            \App\Services\TenderRepository::activity($pdo, $tenderId, 'tender.note_created', 'Notiz hinzugefügt', [
                'note_id'=>$noteId,
                'status_code'=>$status,
                'document_id'=>$documentId ?: null,
                'image_ids'=>$imageIds,
            ]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $this->redirect('/system/tenders/show?id='.$tenderId.'&note_error='.rawurlencode($e->getMessage()).'&tab=notes#tender-notes');
        }
        $this->redirect('/system/tenders/show?id='.$tenderId.'&note_saved=1&tab=notes#tender-notes');
    }

    public function noteUpdate(): never
    {
        [$pdo, $uid] = $this->adminContext(true);
        \csrf_check();
        $noteId = (int)($_POST['note_id'] ?? 0);
        $tenderId = (int)($_POST['tender_id'] ?? 0);
        \App\Services\TenderRepository::full($pdo, $tenderId);

        $noteStmt = $pdo->prepare('SELECT id,tender_id FROM tender_notes WHERE id=:id AND tender_id=:tender_id LIMIT 1');
        $noteStmt->execute([':id'=>$noteId, ':tender_id'=>$tenderId]);
        if (!$noteStmt->fetch()) {
            $this->redirect('/system/tenders/show?id='.$tenderId.'&note_error='.rawurlencode('Notiz nicht gefunden.').'&tab=notes#tender-notes');
        }

        $status = (string)($_POST['status_code'] ?? 'note');
        if (!isset(\App\Services\TenderNoteService::noteStatuses()[$status])) { $status = 'note'; }
        $documentId = (int)($_POST['document_id'] ?? 0);
        if ($documentId > 0) {
            $document = $pdo->prepare('SELECT id FROM tender_documents WHERE id=:id AND tender_id=:tender_id LIMIT 1');
            $document->execute([':id'=>$documentId, ':tender_id'=>$tenderId]);
            if (!$document->fetchColumn()) { $documentId = 0; }
        }

        $existingStmt = $pdo->prepare('SELECT id,storage_path FROM tender_note_images WHERE note_id=:note_id AND tender_id=:tender_id');
        $existingStmt->execute([':note_id'=>$noteId, ':tender_id'=>$tenderId]);
        $existingRows = $existingStmt->fetchAll() ?: [];
        $existingIds = array_map(static fn(array $row): int=>(int)$row['id'], $existingRows);

        $requestedImageIds = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['image_ids'] ?? [])), static fn(int $id): bool=>$id>0)));
        $newRows = [];
        if ($requestedImageIds) {
            $placeholders = implode(',', array_fill(0, count($requestedImageIds), '?'));
            $newStmt = $pdo->prepare('SELECT id,storage_path FROM tender_note_images WHERE tender_id=? AND uploaded_by=? AND note_id IS NULL AND id IN ('.$placeholders.')');
            $newStmt->execute([$tenderId, $uid, ...$requestedImageIds]);
            $newRows = $newStmt->fetchAll() ?: [];
        }
        $newIds = array_map(static fn(array $row): int=>(int)$row['id'], $newRows);
        $allowedIds = array_values(array_unique([...$existingIds, ...$newIds]));
        $bodyHtml = \App\Services\TenderNoteService::noteSanitizeHtml((string)($_POST['body_html'] ?? ''), $allowedIds);
        if (!\App\Services\TenderNoteService::noteHasContent($bodyHtml)) {
            $this->redirect('/system/tenders/note-edit?id='.$noteId.'&error='.rawurlencode('Bitte einen Notiztext oder ein Bild einfügen.'));
        }

        preg_match_all('/data-tender-note-image-id="(\d+)"/', $bodyHtml, $imageMatches);
        $usedIds = array_values(array_unique(array_map('intval', $imageMatches[1] ?? [])));
        $linkIds = array_values(array_intersect($newIds, $usedIds));
        $deleteIds = array_values(array_diff([...$existingIds, ...$newIds], $usedIds));
        $rowsById = [];
        foreach ([...$existingRows, ...$newRows] as $row) { $rowsById[(int)$row['id']] = $row; }
        $pathsToDelete = [];
        foreach ($deleteIds as $deleteId) {
            $path = (string)($rowsById[$deleteId]['storage_path'] ?? '');
            if ($path !== '') { $pathsToDelete[] = $path; }
        }

        $pdo->beginTransaction();
        try {
            $update = $pdo->prepare('UPDATE tender_notes SET document_id=:document_id,status_code=:status_code,body_html=:body_html,updated_by=:updated_by,updated_at=NOW() WHERE id=:id AND tender_id=:tender_id');
            $update->execute([
                ':document_id'=>$documentId ?: null,
                ':status_code'=>$status,
                ':body_html'=>$bodyHtml,
                ':updated_by'=>$uid ?: null,
                ':id'=>$noteId,
                ':tender_id'=>$tenderId,
            ]);
            if ($linkIds) {
                $placeholders = implode(',', array_fill(0, count($linkIds), '?'));
                $link = $pdo->prepare('UPDATE tender_note_images SET note_id=? WHERE tender_id=? AND uploaded_by=? AND note_id IS NULL AND id IN ('.$placeholders.')');
                $link->execute([$noteId, $tenderId, $uid, ...$linkIds]);
            }
            if ($deleteIds) {
                $placeholders = implode(',', array_fill(0, count($deleteIds), '?'));
                $delete = $pdo->prepare('DELETE FROM tender_note_images WHERE tender_id=? AND id IN ('.$placeholders.')');
                $delete->execute([$tenderId, ...$deleteIds]);
            }
            \App\Services\TenderRepository::activity($pdo, $tenderId, 'tender.note_updated', 'Notiz bearbeitet', [
                'note_id'=>$noteId,
                'status_code'=>$status,
                'document_id'=>$documentId ?: null,
                'image_ids'=>$usedIds,
            ]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $this->redirect('/system/tenders/note-edit?id='.$noteId.'&error='.rawurlencode($e->getMessage()));
        }

        $root = realpath(\App\Services\TenderDocumentService::storageRoot());
        foreach ($pathsToDelete as $relativePath) {
            $path = $root ? realpath($root.'/'.ltrim($relativePath, '/')) : false;
            if ($root && $path && str_starts_with($path, $root.DIRECTORY_SEPARATOR) && is_file($path)) { @unlink($path); }
        }
        $this->redirect('/system/tenders/show?id='.$tenderId.'&note_updated=1&tab=notes#tender-notes');
    }

    public function noteDelete(): never
    {
        [$pdo] = $this->adminContext(true);
        \csrf_check();
        $noteId = (int)($_POST['note_id'] ?? 0);
        $tenderId = (int)($_POST['tender_id'] ?? 0);
        \App\Services\TenderRepository::full($pdo, $tenderId);

        $noteStmt = $pdo->prepare('SELECT id FROM tender_notes WHERE id=:id AND tender_id=:tender_id LIMIT 1');
        $noteStmt->execute([':id'=>$noteId, ':tender_id'=>$tenderId]);
        if (!$noteStmt->fetchColumn()) {
            $this->redirect('/system/tenders/show?id='.$tenderId.'&note_error='.rawurlencode('Notiz nicht gefunden.').'&tab=notes#tender-notes');
        }

        $imageStmt = $pdo->prepare('SELECT id,storage_path FROM tender_note_images WHERE note_id=:note_id AND tender_id=:tender_id');
        $imageStmt->execute([':note_id'=>$noteId, ':tender_id'=>$tenderId]);
        $imageRows = $imageStmt->fetchAll() ?: [];

        $pdo->beginTransaction();
        try {
            $pdo->prepare('DELETE FROM tender_note_images WHERE note_id=:note_id AND tender_id=:tender_id')
                ->execute([':note_id'=>$noteId, ':tender_id'=>$tenderId]);
            $delete = $pdo->prepare('DELETE FROM tender_notes WHERE id=:id AND tender_id=:tender_id LIMIT 1');
            $delete->execute([':id'=>$noteId, ':tender_id'=>$tenderId]);
            if ($delete->rowCount() < 1) { throw new \RuntimeException('Die Notiz konnte nicht gelöscht werden.'); }
            \App\Services\TenderRepository::activity($pdo, $tenderId, 'tender.note_deleted', 'Notiz gelöscht', [
                'note_id'=>$noteId,
                'deleted_images'=>count($imageRows),
            ]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $this->redirect('/system/tenders/show?id='.$tenderId.'&note_error='.rawurlencode($e->getMessage()).'&tab=notes#tender-notes');
        }

        $root = realpath(\App\Services\TenderDocumentService::storageRoot());
        foreach ($imageRows as $imageRow) {
            $path = $root ? realpath($root.'/'.ltrim((string)($imageRow['storage_path'] ?? ''), '/')) : false;
            if ($root && $path && str_starts_with($path, $root.DIRECTORY_SEPARATOR) && is_file($path)) { @unlink($path); }
        }
        $this->redirect('/system/tenders/show?id='.$tenderId.'&note_deleted=1&tab=notes#tender-notes');
    }

    public function noteImageUpload(): never
    {
        [$pdo, $uid] = $this->adminContext(true);
        \csrf_check();
        $tenderId = (int)($_POST['tender_id'] ?? 0);
        \App\Services\TenderRepository::full($pdo, $tenderId);
        $storedFile = '';
        $imageId = 0;
        try {
            $file = $_FILES['image'] ?? [];
            $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($error !== UPLOAD_ERR_OK) { throw new \RuntimeException('Bild-Uploadfehler '.$error.'.'); }
            $size = (int)($file['size'] ?? 0);
            if ($size < 1 || $size > 8 * 1024 * 1024) { throw new \RuntimeException('Das Bild darf maximal 8 MB groß sein.'); }
            $tmp = (string)($file['tmp_name'] ?? '');
            if ($tmp === '' || !is_uploaded_file($tmp)) { throw new \RuntimeException('Ungültige Bilddatei.'); }
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: '';
            $extensions = ['image/jpeg'=>'jpg', 'image/png'=>'png', 'image/webp'=>'webp'];
            if (!isset($extensions[$mime])) { throw new \RuntimeException('Erlaubt sind JPG, PNG und WEBP.'); }
            $dir = \App\Services\TenderDocumentService::storageRoot().'/'.$tenderId.'/note-images';
            if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
                throw new \RuntimeException('Der Bildordner konnte nicht angelegt werden.');
            }
            $storedName = bin2hex(random_bytes(18)).'.'.$extensions[$mime];
            $storedFile = $dir.'/'.$storedName;
            if (!move_uploaded_file($tmp, $storedFile)) {
                throw new \RuntimeException('Das Bild konnte nicht gespeichert werden.');
            }
            $storagePath = $tenderId.'/note-images/'.$storedName;
            $insert = $pdo->prepare('INSERT INTO tender_note_images (tender_id,note_id,original_name,storage_path,mime_type,size_bytes,uploaded_by,created_at) VALUES (:tender_id,NULL,:original_name,:storage_path,:mime_type,:size_bytes,:uploaded_by,NOW())');
            $insert->execute([
                ':tender_id'=>$tenderId,
                ':original_name'=>basename((string)($file['name'] ?? 'bild.'.$extensions[$mime])),
                ':storage_path'=>$storagePath,
                ':mime_type'=>$mime,
                ':size_bytes'=>$size,
                ':uploaded_by'=>$uid ?: null,
            ]);
            $imageId = (int)$pdo->lastInsertIdForTable('tender_note_images');
            if ($imageId < 1) { throw new \RuntimeException('Das Bild konnte nicht registriert werden.'); }
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok'=>true, 'id'=>$imageId, 'url'=>'/system/tenders/note-image?id='.$imageId], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        } catch (Throwable $e) {
            if ($imageId < 1 && $storedFile !== '' && is_file($storedFile)) { @unlink($storedFile); }
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(422);
            echo json_encode(['ok'=>false, 'error'=>$e->getMessage()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
    }

    public function noteImage(): never
    {
        [$pdo] = $this->adminContext();
        $imageId = (int)($_GET['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT * FROM tender_note_images WHERE id=:id LIMIT 1');
        $stmt->execute([':id'=>$imageId]);
        $image = $stmt->fetch();
        $root = realpath(\App\Services\TenderDocumentService::storageRoot());
        $path = $root ? realpath($root.'/'.ltrim((string)($image['storage_path'] ?? ''), '/')) : false;
        if (!$image || !$root || !$path || !str_starts_with($path, $root.DIRECTORY_SEPARATOR) || !is_file($path)) {
            http_response_code(404);
            exit('Bild nicht gefunden');
        }
        $mime = (string)$image['mime_type'];
        if (!in_array($mime, ['image/jpeg','image/png','image/webp'], true)) { $mime = 'application/octet-stream'; }
        header('Content-Type: '.$mime);
        header('Content-Length: '.filesize($path));
        header('Content-Disposition: inline; filename="tender-note-image-'.$imageId.'"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, no-cache, must-revalidate');
        readfile($path);
        exit;
    }

    public function documentDelete(): never
    {
        [$pdo] = $this->adminContext(true);
        \csrf_check();
        $tenderId = (int)($_POST['tender_id'] ?? 0);
        $documentId = (int)($_POST['document_id'] ?? 0);
        $document = \App\Services\TenderDocumentService::documentFull($pdo, $documentId, $tenderId);
        $documentsToDelete = [$document];
        if ((string)($document['document_group'] ?? '') === 'request') {
            $duplicates = $pdo->prepare('SELECT * FROM tender_documents WHERE tender_id=:tender_id AND document_group="request" AND original_name=:name AND size_bytes=:size AND created_at <=> :created_at ORDER BY id ASC');
            $duplicates->execute([':tender_id'=>$tenderId, ':name'=>(string)$document['original_name'], ':size'=>(int)$document['size_bytes'], ':created_at'=>$document['created_at'] ?? null]);
            $documentsToDelete = $duplicates->fetchAll() ?: [$document];
        }
        $documentIds = array_values(array_unique(array_map(static fn(array $row)=>(int)$row['id'], $documentsToDelete)));
        $sourceAttachmentIds = array_values(array_unique(array_filter(array_map(static fn(array $row)=>(int)($row['source_message_attachment_id'] ?? 0), $documentsToDelete))));
        $documentIdList = implode(',', $documentIds);
        $filesToDelete = array_values(array_unique(array_map(static fn(array $row)=>\App\Services\TenderDocumentService::storageRoot().'/'.ltrim((string)($row['storage_path'] ?? ''), '/'), $documentsToDelete)));
        $pdo->beginTransaction();
        try {
            $attachmentWhere='tender_document_id IN ('.$documentIdList.')';
            if($sourceAttachmentIds){ $attachmentWhere.=' OR id IN ('.implode(',',$sourceAttachmentIds).')'; }
            $pdo->exec('UPDATE tender_price_request_message_attachments SET tender_document_id=NULL,document_promotion_suppressed=1 WHERE '.$attachmentWhere);
            $pdo->exec('DELETE FROM tender_price_request_documents WHERE document_id IN ('.$documentIdList.')');
            $delete=$pdo->prepare('DELETE FROM tender_documents WHERE tender_id=:tender_id AND id IN ('.$documentIdList.')');
            $delete->execute([':tender_id'=>$tenderId]);
            \App\Services\TenderRepository::activity($pdo,$tenderId,'tender.document_deleted','Dokument gelöscht: '.(string)$document['original_name'],['document_id'=>$documentId,'deleted_document_ids'=>$documentIds,'duplicates_removed'=>max(0,count($documentIds)-1),'document_group'=>(string)$document['document_group']]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
        foreach($filesToDelete as $full){ if(is_file($full)){ @unlink($full); } }
        $this->redirect('/system/tenders/show?id='.$tenderId.'&document_deleted=1&tab=documents#tender-documents');
    }

    public function requestCreate(): never
    {
        [$pdo, $uid] = $this->adminContext(true);
        \csrf_check();
        $id = (int)($_POST['tender_id'] ?? 0);
        \App\Services\TenderRepository::full($pdo, $id);
        $selectedContactIds=array_values(array_unique(array_filter(array_map('intval',(array)($_POST['assigned_contact_ids'] ?? [])),static fn($contactId)=>$contactId>0)));
        $selectedInfoContactIds=array_values(array_unique(array_filter(array_map('intval',(array)($_POST['info_contact_ids'] ?? [])),static fn($contactId)=>$contactId>0)));
        $requestContacts=[];
        if($selectedContactIds){
            $in=implode(',',array_fill(0,count($selectedContactIds),'?'));
            $contactStmt=$pdo->prepare('SELECT id,name,email FROM wenzel_contacts WHERE id IN ('.$in.') ORDER BY name');
            $contactStmt->execute($selectedContactIds);
            foreach($contactStmt->fetchAll() ?: [] as $contact){ if(filter_var(trim((string)($contact['email'] ?? '')),FILTER_VALIDATE_EMAIL))$requestContacts[]=$contact; }
        }
        if (!$requestContacts) {
            $this->redirect('/system/tenders/show?id='.$id.'&request_contact_email_missing=1#tender-chats');
        }
        $requestContactIds=array_map(static fn($contact)=>(int)$contact['id'],$requestContacts);
        $infoContactIds=array_values(array_diff($selectedInfoContactIds,$requestContactIds));
        $due = trim((string)($_POST['internal_due_at'] ?? ''));
        $dueAt = $this->requiredLocalDateTime($due);
        if ($dueAt === null) {
            $this->redirect('/system/tenders/show?id='.$id.'&request_due_required=1&tab=chats#tender-chats');
        }
        $requestIds=[]; $firstRequestId=0; $docs=['selected'=>0,'valid'=>0,'attached'=>0,'ids'=>[]];
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('INSERT INTO tender_price_requests (tender_id,request_type,reference_text,assigned_contact_id,status_code,internal_due_at,description,access_token,created_by,created_at,updated_at) VALUES (:tender_id,:type,:ref,:contact,"open",:due,:description,:token,:created_by,NOW(),NOW())');
            $requestLookup = $pdo->prepare('SELECT id FROM tender_price_requests WHERE tender_id=:tender_id AND access_token=:token LIMIT 1');
            foreach($requestContacts as $contact){
                $token=bin2hex(random_bytes(24));
                $stmt->execute([':tender_id'=>$id, ':type'=>(string)($_POST['request_type'] ?? 'price_request'), ':ref'=>'', ':contact'=>(int)$contact['id'], ':due'=>$dueAt, ':description'=>trim((string)($_POST['description'] ?? '')), ':token'=>$token, ':created_by'=>$uid]);
                $requestLookup->execute([':tender_id'=>$id, ':token'=>$token]);
                $requestId=(int)$requestLookup->fetchColumn();
                if($requestId<1){ throw new \RuntimeException('Eine neu angelegte Preisanfrage konnte nicht wieder geladen werden.'); }
                $requestIds[]=$requestId; if($firstRequestId<1)$firstRequestId=$requestId;
                $docs=\App\Services\TenderDocumentService::attachRequestDocuments($pdo,$id,$requestId,(array)($_POST['document_ids'] ?? []),false);
                \App\Services\TenderRepository::activity($pdo,$id,'price_request.created','Preisanfrage für '.(string)$contact['name'].' erstellt',['request_id'=>$requestId,'contact_id'=>(int)$contact['id'],'selected_documents'=>$docs['selected'],'valid_documents'=>$docs['valid'],'attached_documents'=>$docs['attached']]);
            }
            \App\Services\TenderRepository::activity($pdo,$id,'price_request.batch_created',count($requestIds).' Preisanfrage(n) gleichzeitig erstellt',['request_ids'=>$requestIds,'request_contact_ids'=>$requestContactIds,'info_contact_ids'=>$infoContactIds]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
        $mailSent=0; $mailFailed=0; $mailErrors=[];
        foreach($requestIds as $requestId){
            $mailResult=\App\Services\TenderMailService::sendPriceRequestMail($pdo,$requestId,false);
            if(!empty($mailResult['ok']))$mailSent++;else{$mailFailed++;$error=trim((string)($mailResult['error'] ?? ''));if($error!=='')$mailErrors[]=$error;}
        }
        $infoResult=\App\Services\TenderMailService::sendPriceRequestInfoMails($pdo,$id,$firstRequestId,$infoContactIds);
        if(trim((string)$infoResult['error'])!=='')$mailErrors[]=(string)$infoResult['error'];
        $mailError=implode(' | ',array_values(array_unique($mailErrors)));
        $this->redirect('/system/tenders/show?id='.$id.'&request_sent=1&request_count='.count($requestIds).'&mail_sent='.$mailSent.'&mail_failed='.$mailFailed.'&info_sent='.(int)$infoResult['sent'].'&info_failed='.(int)$infoResult['failed'].'&docs_shared='.(int)$docs['valid'].($mailError!==''?'&mail_error='.rawurlencode(mb_substr($mailError,0,500)):'').'&tab=chats#request-'.$firstRequestId);
    }

    public function requestResend(): never
    {
        [$pdo] = $this->adminContext(true);
        \csrf_check();
        $requestId = (int)($_POST['request_id'] ?? 0);
        $tenderId = $this->tenderIdForRequest($pdo, $requestId);
        if ($tenderId < 1) { $this->redirect('/system/tenders'); }
        \App\Services\TenderRepository::full($pdo, $tenderId);

        $mailResult = \App\Services\TenderMailService::sendPriceRequestMail($pdo, $requestId, false);
        $mailSent = !empty($mailResult['ok']) ? 1 : 0;
        $mailError = trim((string)($mailResult['error'] ?? ''));
        $this->redirect('/system/tenders/show?id='.$tenderId.'&request_resent=1&mail_sent='.$mailSent.($mailError !== '' ? '&mail_error='.rawurlencode(mb_substr($mailError, 0, 500)) : '').'&tab=chats#request-'.$requestId);
    }

    public function requestDelete(): never
    {
        [$pdo] = $this->adminContext(true);
        if (!\current_user_is_superadmin()) {
            http_response_code(403);
            \page_start('Zugriff verweigert', 'Nur Superadmins dürfen Preisanfragen löschen.');
            echo '<div class="uk-alert-danger" uk-alert>Nur Superadmins dürfen Preisanfragen löschen.</div><p><a class="uk-button uk-button-default" href="/system/tenders">Zur Übersicht</a></p>';
            \page_end();
            exit;
        }
        \csrf_check();
        $requestId = (int)($_POST['request_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT id,tender_id FROM tender_price_requests WHERE id=:id LIMIT 1');
        $stmt->execute([':id'=>$requestId]);
        $request = $stmt->fetch() ?: [];
        $tenderId = (int)($request['tender_id'] ?? 0);
        if ($tenderId < 1) { $this->redirect('/system/tenders'); }
        \App\Services\TenderRepository::full($pdo, $tenderId);

        $attachmentStmt = $pdo->prepare('SELECT storage_path,tender_document_id FROM tender_price_request_message_attachments WHERE request_id=:request_id');
        $attachmentStmt->execute([':request_id'=>$requestId]);
        $attachmentRows = $attachmentStmt->fetchAll() ?: [];
        $attachmentPaths = array_values(array_filter(array_map(static fn($row) => trim((string)($row['storage_path'] ?? '')), $attachmentRows)));
        $tenderDocumentIds = array_values(array_unique(array_filter(array_map(static fn($row) => (int)($row['tender_document_id'] ?? 0), $attachmentRows))));
        $tenderDocumentPaths = [];
        if ($tenderDocumentIds) {
            $placeholders = implode(',', array_fill(0, count($tenderDocumentIds), '?'));
            $documentStmt = $pdo->prepare('SELECT storage_path FROM tender_documents WHERE tender_id=? AND id IN ('.$placeholders.')');
            $documentStmt->execute(array_merge([$tenderId], $tenderDocumentIds));
            $tenderDocumentPaths = array_values(array_filter(array_map(static fn($row) => trim((string)($row['storage_path'] ?? '')), $documentStmt->fetchAll() ?: [])));
        }

        $pdo->beginTransaction();
        try {
            $pdo->prepare('DELETE FROM tender_price_request_message_attachments WHERE request_id=:request_id')->execute([':request_id'=>$requestId]);
            $pdo->prepare('DELETE FROM tender_price_request_messages WHERE request_id=:request_id')->execute([':request_id'=>$requestId]);
            $pdo->prepare('DELETE FROM tender_price_request_documents WHERE request_id=:request_id')->execute([':request_id'=>$requestId]);
            $pdo->prepare('DELETE FROM tender_mail_log WHERE request_id=:request_id')->execute([':request_id'=>$requestId]);
            if ($tenderDocumentIds) {
                $placeholders = implode(',', array_fill(0, count($tenderDocumentIds), '?'));
                $pdo->prepare('DELETE FROM tender_documents WHERE tender_id=? AND id IN ('.$placeholders.')')->execute(array_merge([$tenderId], $tenderDocumentIds));
            }
            $delete = $pdo->prepare('DELETE FROM tender_price_requests WHERE id=:request_id AND tender_id=:tender_id LIMIT 1');
            $delete->execute([':request_id'=>$requestId, ':tender_id'=>$tenderId]);
            if ($delete->rowCount() < 1) { throw new \RuntimeException('Preisanfrage konnte nicht gelöscht werden.'); }
            \App\Services\TenderRepository::activity($pdo, $tenderId, 'price_request.deleted', 'Preisanfrage gelöscht', ['request_id'=>$requestId]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }

        $root = \App\Services\TenderDocumentService::messageAttachmentStorageRoot();
        $rootReal = realpath($root) ?: $root;
        foreach ($attachmentPaths as $relativePath) {
            $full = realpath($root.'/'.ltrim($relativePath, '/'));
            if ($full && str_starts_with($full, $rootReal.DIRECTORY_SEPARATOR) && is_file($full)) { @unlink($full); }
        }
        $requestDirectory = $root.'/'.$tenderId.'/'.$requestId;
        if (is_dir($requestDirectory)) { @rmdir($requestDirectory); }
        $documentRoot = \App\Services\TenderDocumentService::storageRoot();
        $documentRootReal = realpath($documentRoot) ?: $documentRoot;
        foreach ($tenderDocumentPaths as $relativePath) {
            $full = realpath($documentRoot.'/'.ltrim($relativePath, '/'));
            if ($full && str_starts_with($full, $documentRootReal.DIRECTORY_SEPARATOR) && is_file($full)) { @unlink($full); }
        }
        try { Audit::log('tender.price_request.deleted', \current_user_id(), 'tender', (string)$tenderId, ['request_id'=>$requestId]); }
        catch (Throwable $e) { error_log('Tender price request delete audit failed: '.$e->getMessage()); }

        $this->redirect('/system/tenders/show?id='.$tenderId.'&request_deleted=1&tab=chats#tender-chats');
    }

    public function requestUpdate(): never
    {
        [$pdo] = $this->adminContext(true);
        \csrf_check();
        $requestId = (int)($_POST['request_id'] ?? 0);
        $tenderId = $this->tenderIdForRequest($pdo, $requestId);
        if ($tenderId < 1) { $this->redirect('/system/tenders'); }
        \App\Services\TenderRepository::full($pdo, $tenderId);
        $status = (string)($_POST['status_code'] ?? 'open');
        if (!isset(\App\Services\TenderCatalogService::requestStatuses()[$status])) { $status = 'open'; }
        $type = (string)($_POST['request_type'] ?? 'price_request');
        if (!isset(\App\Services\TenderCatalogService::requestTypes()[$type])) { $type = 'price_request'; }
        $due = trim((string)($_POST['internal_due_at'] ?? ''));
        $dueAt = $this->requiredLocalDateTime($due);
        if ($dueAt === null) {
            $this->redirect('/system/tenders/show?id='.$tenderId.'&request_due_required=1&tab=chats#request-'.$requestId);
        }
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('UPDATE tender_price_requests SET request_type=:type, reference_text="", assigned_contact_id=:contact, status_code=:status, internal_due_at=:due, description=:description, updated_at=NOW() WHERE id=:id AND tender_id=:tid');
            $stmt->execute([':type'=>$type, ':contact'=>(int)($_POST['assigned_contact_id'] ?? 0) ?: null, ':status'=>$status, ':due'=>$dueAt, ':description'=>trim((string)($_POST['description'] ?? '')), ':id'=>$requestId, ':tid'=>$tenderId]);
            $docs = \App\Services\TenderDocumentService::attachRequestDocuments($pdo, $tenderId, $requestId, (array)($_POST['document_ids'] ?? []), true);
            \App\Services\TenderRepository::activity($pdo, $tenderId, 'price_request.updated', 'Preisanfrage aktualisiert', ['request_id'=>$requestId, 'documents'=>$docs]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
        $mailSent = 0;
        $mailError = '';
        if (!empty($_POST['notify_contact'])) {
            $mailResult = \App\Services\TenderMailService::sendPriceRequestMail($pdo, $requestId, true);
            $mailSent = !empty($mailResult['ok']) ? 1 : 0;
            $mailError = trim((string)($mailResult['error'] ?? ''));
        }
        $this->redirect('/system/tenders/show?id='.$tenderId.'&request_updated=1&mail_sent='.$mailSent.'&docs_shared='.(int)($docs['valid'] ?? 0).($mailError !== '' ? '&mail_error='.rawurlencode(mb_substr($mailError, 0, 500)) : '').'&tab=chats#request-'.$requestId);
    }

    public function requestDocumentsUpdate(): never
    {
        [$pdo] = $this->adminContext(true);
        \csrf_check();
        $requestId = (int)($_POST['request_id'] ?? 0);
        $tenderId = $this->tenderIdForRequest($pdo, $requestId);
        $result = ['valid'=>0, 'ids'=>[]];
        if ($tenderId > 0) {
            $result = \App\Services\TenderDocumentService::attachRequestDocuments($pdo, $tenderId, $requestId, (array)($_POST['document_ids'] ?? []), true);
            \App\Services\TenderRepository::activity($pdo, $tenderId, 'price_request.documents_updated', 'Dokumentfreigabe aktualisiert: '.$result['valid'].' Dokument(e)', ['request_id'=>$requestId, 'document_ids'=>$result['ids']]);
        }
        $this->redirect('/system/tenders/show?id='.$tenderId.'&request_docs_updated=1&docs_shared='.(int)$result['valid'].'&tab=chats#request-'.$requestId);
    }

    public function requestMessage(): never
    {
        [$pdo, $uid] = $this->adminContext(true);
        \csrf_check();
        $requestId = (int)($_POST['request_id'] ?? 0);
        $text = trim((string)($_POST['message_text'] ?? ''));
        $hasFiles = \App\Services\TenderDocumentService::fileUploadHasFiles($_FILES['message_files'] ?? null);
        $tenderId = $this->tenderIdForRequest($pdo, $requestId);
        if ($tenderId > 0 && ($text !== '' || $hasFiles)) {
            $user = Auth::user() ?: [];
            $stmt = $pdo->prepare('INSERT INTO tender_price_request_messages (request_id,sender_user_id,sender_name,sender_email,message_text,is_result,created_at) VALUES (:rid,:uid,:name,:email,:text,0,NOW())');
            $stmt->execute([':rid'=>$requestId, ':uid'=>$uid, ':name'=>(string)($user['name'] ?? $user['username'] ?? 'User'), ':email'=>(string)($user['email'] ?? ''), ':text'=>$text !== '' ? $text : 'Dokument(e) hochgeladen.']);
            $messageId = (int)$pdo->lastInsertIdForTable('tender_price_request_messages');
            $upload = \App\Services\TenderDocumentService::storeMessageAttachments($pdo, $tenderId, $requestId, $messageId, $_FILES['message_files'] ?? null);
            \App\Services\TenderRepository::activity($pdo, $tenderId, 'price_request.message', 'Nachricht zur Preisanfrage gespeichert', ['request_id'=>$requestId, 'message_id'=>$messageId, 'attachments'=>(int)$upload['count']]);
            $this->redirect('/system/tenders/show?id='.$tenderId.'&message_saved=1&attachments='.(int)$upload['count'].'&tab=chats#request-'.$requestId);
        }
        $this->redirect('/system/tenders/show?id='.$tenderId.'&message_empty=1&tab=chats#request-'.$requestId);
    }

    public function requestResult(): never
    {
        [$pdo, $uid] = $this->adminContext(true);
        \csrf_check();
        $requestId = (int)($_POST['request_id'] ?? 0);
        $messageId = (int)($_POST['message_id'] ?? 0);
        $tenderId = $this->tenderIdForRequest($pdo, $requestId);
        if ($tenderId > 0 && $messageId > 0) {
            $pdo->prepare('UPDATE tender_price_request_messages SET is_result=CASE WHEN id=:mid THEN 1 ELSE 0 END WHERE request_id=:rid')->execute([':mid'=>$messageId, ':rid'=>$requestId]);
            $pdo->prepare('UPDATE tender_price_requests SET status_code="accepted",accepted_message_id=:mid,accepted_by=:uid,accepted_at=NOW(),updated_at=NOW() WHERE id=:rid')->execute([':mid'=>$messageId, ':uid'=>$uid, ':rid'=>$requestId]);
            \App\Services\TenderRepository::activity($pdo, $tenderId, 'price_request.result_accepted', 'Antwort als Ergebnis markiert', ['request_id'=>$requestId, 'message_id'=>$messageId]);
            \App\Services\TenderMailService::sendResultMail($pdo, $requestId, $messageId);
        }
        $this->redirect('/system/tenders/show?id='.$tenderId.'&result_marked=1&tab=chats#request-'.$requestId);
    }

    public function reminderSave(): void
    {
        [$pdo, $uid] = $this->adminContext(true);
        try {
            \csrf_check();
            $tenderId = (int)($_POST['tender_id'] ?? 0);
            $reminderId = (int)($_POST['reminder_id'] ?? 0);
            \App\Services\TenderRepository::full($pdo, $tenderId);
            $kind = (string)($_POST['reminder_kind'] ?? 'deadline_before');
            if (!isset(\App\Services\TenderReminderService::generalReminderKinds()[$kind])) { $kind = 'deadline_before'; }
            $unit = (string)($_POST['offset_unit'] ?? 'days');
            if (!isset(\App\Services\TenderReminderService::generalReminderUnits()[$unit])) { $unit = 'days'; }
            $recipient = (string)($_POST['recipient_mode'] ?? 'processor');
            if ($recipient === 'owner') { $recipient = 'processor'; }
            if (!isset(\App\Services\TenderReminderService::generalReminderRecipients()[$recipient])) { $recipient = 'processor'; }
            $status = in_array((string)($_POST['status_code'] ?? 'active'), ['active', 'inactive'], true) ? (string)$_POST['status_code'] : 'active';
            $offset = max(0, min(365, (int)($_POST['offset_value'] ?? 0)));
            $title = trim((string)($_POST['title'] ?? '')) ?: \App\Services\TenderReminderService::generalReminderKindLabel($kind);
            if ($reminderId > 0) {
                $stmt = $pdo->prepare('UPDATE tender_general_reminders SET reminder_kind=:kind,title=:title,offset_value=:offset,offset_unit=:unit,recipient_mode=:recipient,status_code=:status,updated_by=:uid,updated_at=NOW() WHERE id=:id AND tender_id=:tid');
                $stmt->execute([':kind'=>$kind, ':title'=>$title, ':offset'=>$offset, ':unit'=>$unit, ':recipient'=>$recipient, ':status'=>$status, ':uid'=>$uid, ':id'=>$reminderId, ':tid'=>$tenderId]);
                \App\Services\TenderRepository::activity($pdo, $tenderId, 'tender.reminder.updated', 'Allgemeiner Reminder aktualisiert', ['reminder_id'=>$reminderId, 'kind'=>$kind, 'offset'=>$offset, 'unit'=>$unit]);
            } else {
                $stmt = $pdo->prepare('INSERT INTO tender_general_reminders (tender_id,reminder_kind,title,offset_value,offset_unit,recipient_mode,status_code,created_by,updated_by,created_at,updated_at) VALUES (:tid,:kind,:title,:offset,:unit,:recipient,:status,:created_by,:updated_by,NOW(),NOW())');
                $stmt->execute([':tid'=>$tenderId, ':kind'=>$kind, ':title'=>$title, ':offset'=>$offset, ':unit'=>$unit, ':recipient'=>$recipient, ':status'=>$status, ':created_by'=>$uid, ':updated_by'=>$uid]);
                $reminderId = (int)$pdo->lastInsertIdForTable('tender_general_reminders');
                \App\Services\TenderRepository::activity($pdo, $tenderId, 'tender.reminder.created', 'Allgemeiner Reminder angelegt', ['reminder_id'=>$reminderId, 'kind'=>$kind, 'offset'=>$offset, 'unit'=>$unit]);
            }
            $this->redirect('/system/tenders/show?id='.$tenderId.'&reminder_saved=1#tender-general-reminders');
        } catch (Throwable $e) {
            $ref = $this->errorReference('TENDER-REMINDER-SAVE', $e);
            \App\Core\ServerErrorMonitor::capture($e);
            http_response_code(500);
            \page_start('Reminder konnte nicht gespeichert werden', 'Ausschreibung');
            echo '<div class="uk-alert-danger" uk-alert><h3>Reminder konnte nicht gespeichert werden</h3><p>Fehlerreferenz: <strong>'.\e($ref).'</strong></p><p>'.\e($e->getMessage()).'</p></div><p><a class="uk-button uk-button-default" href="/system/tenders/show?id='.(int)($_POST['tender_id'] ?? 0).'#tender-general-reminders">Zur Ausschreibung</a> <a class="uk-button uk-button-default" href="/system/tenders">Zur Übersicht</a></p>';
            \page_end();
        }
    }

    public function reminderDelete(): never
    {
        [$pdo] = $this->adminContext(true);
        \csrf_check();
        $tenderId = (int)($_POST['tender_id'] ?? 0);
        $reminderId = (int)($_POST['reminder_id'] ?? 0);
        \App\Services\TenderRepository::full($pdo, $tenderId);
        if ($reminderId > 0) {
            $pdo->prepare('DELETE FROM tender_general_reminders WHERE id=:id AND tender_id=:tid')->execute([':id'=>$reminderId, ':tid'=>$tenderId]);
            \App\Services\TenderRepository::activity($pdo, $tenderId, 'tender.reminder.deleted', 'Allgemeiner Reminder gelöscht', ['reminder_id'=>$reminderId]);
        }
        $this->redirect('/system/tenders/show?id='.$tenderId.'&reminder_deleted=1#tender-general-reminders');
    }

    public function documentDownload(): void
    {
        [$pdo] = $this->adminContext();
        $document = \App\Services\TenderDocumentService::documentFull($pdo, (int)($_GET['document_id'] ?? 0), (int)($_GET['tender_id'] ?? 0));
        $this->streamTenderFile($document, \App\Services\TenderDocumentService::storageRoot());
    }

    public function documentGroupDownload(): void
    {
        [$pdo] = $this->adminContext();
        $tenderId = (int)($_GET['tender_id'] ?? 0);
        $group = trim((string)($_GET['group'] ?? 'request'));
        $groupLabels = ['original'=>'Originaldokumente', 'request'=>'Preisanfrage-Dokumente', 'final'=>'Ergebnisdokumente'];
        if (!isset($groupLabels[$group])) { http_response_code(404); exit('Dokumentenbereich nicht gefunden.'); }
        \App\Services\TenderRepository::full($pdo, $tenderId);
        \App\Services\TenderDocumentService::syncResponseDocuments($pdo, $tenderId);
        $stmt = $pdo->prepare('SELECT * FROM tender_documents WHERE tender_id=:tender_id AND document_group=:document_group ORDER BY created_at ASC,id ASC');
        $stmt->execute([':tender_id'=>$tenderId, ':document_group'=>$group]);
        $documents = $stmt->fetchAll() ?: [];
        if (!$documents) { http_response_code(404); exit('Keine Dokumente in diesem Bereich vorhanden.'); }
        if (!class_exists('ZipArchive')) { http_response_code(500); exit('ZIP-Download ist auf diesem System nicht verfügbar.'); }

        $tmp = tempnam(sys_get_temp_dir(), 'wz_tender_docs_');
        $zip = new \ZipArchive();
        if ($tmp === false || $zip->open($tmp, \ZipArchive::OVERWRITE) !== true) {
            if (is_string($tmp)) { @unlink($tmp); }
            throw new \RuntimeException('ZIP-Datei konnte nicht erzeugt werden.');
        }
        $usedNames = [];
        $seenDocuments = [];
        $added = 0;
        foreach ($documents as $document) {
            if ($group === 'request') {
                $documentKey = mb_strtolower(trim((string)($document['original_name'] ?? ''))).'|'.(int)($document['size_bytes'] ?? 0).'|'.(string)($document['created_at'] ?? '');
                if (isset($seenDocuments[$documentKey])) { continue; }
                $seenDocuments[$documentKey] = true;
            }
            $full = \App\Services\TenderDocumentService::storageRoot().'/'.ltrim((string)($document['storage_path'] ?? ''), '/');
            if (!is_file($full)) { continue; }
            $name = trim((string)($document['original_name'] ?? '')) ?: 'Dokument-'.(int)$document['id'];
            $name = str_replace(['/', '\\'], '-', basename($name));
            $extension = pathinfo($name, PATHINFO_EXTENSION);
            $base = pathinfo($name, PATHINFO_FILENAME) ?: 'Dokument-'.(int)$document['id'];
            $candidate = $name;
            $suffix = 2;
            while (isset($usedNames[mb_strtolower($candidate)])) {
                $candidate = $base.' ('.$suffix.')'.($extension !== '' ? '.'.$extension : '');
                $suffix++;
            }
            $usedNames[mb_strtolower($candidate)] = true;
            if ($zip->addFile($full, $candidate)) { $added++; }
        }
        $zip->close();
        if ($added < 1) { @unlink($tmp); http_response_code(404); exit('Keine verfügbaren Dokumente in diesem Bereich gefunden.'); }

        $filename = $groupLabels[$group].'-'.$tenderId.'.zip';
        header('Content-Type: application/zip');
        header('Content-Length: '.filesize($tmp));
        header('Content-Disposition: attachment; filename="'.$filename.'"; filename*=UTF-8\'\''.rawurlencode($filename));
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        readfile($tmp);
        @unlink($tmp);
        exit;
    }

    public function messageAttachmentDownload(): void
    {
        [$pdo] = $this->adminContext();
        $stmt = $pdo->prepare('SELECT a.* FROM tender_price_request_message_attachments a JOIN tender_price_requests r ON r.id=a.request_id WHERE a.id=:id LIMIT 1');
        $stmt->execute([':id'=>(int)($_GET['attachment_id'] ?? 0)]);
        $attachment = $stmt->fetch();
        if (!$attachment) { http_response_code(404); exit('Anhang nicht gefunden.'); }
        \App\Services\TenderRepository::full($pdo, (int)$attachment['tender_id']);
        \App\Services\TenderDocumentService::messageAttachmentDownload($pdo, $attachment);
    }

    public function publicRequest(): void
    {
        $pdo = Database::pdo();
        $token = trim((string)($_GET['token'] ?? ''));
        $record = \App\Services\TenderPageService::publicRequestRecord($pdo, $token);
        if (!$record) { http_response_code(404); echo $this->render('tenders/public-missing', ['title'=>'Anfrage nicht gefunden','message'=>'Anfrage nicht gefunden oder Link ungültig.']); return; }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            $this->redirect(\App\Services\TenderPublicRequestActionService::apply($pdo, $record, $token, $_POST, $_FILES['message_files'] ?? null));
        }
        \App\Views\TenderRenderer::renderPublicRequest(\App\Services\TenderPageService::publicRequest($pdo, $record, $token));
    }

    public function publicRequestDocument(): void
    {
        $pdo = Database::pdo();
        \App\Services\TenderSchemaService::schemaEnsure($pdo);
        $stmt = $pdo->prepare('SELECT d.* FROM tender_documents d JOIN tender_price_request_documents rd ON rd.document_id=d.id JOIN tender_price_requests r ON r.id=rd.request_id WHERE r.access_token=:token AND d.id=:doc LIMIT 1');
        $stmt->execute([':token'=>trim((string)($_GET['token'] ?? '')), ':doc'=>(int)($_GET['document_id'] ?? 0)]);
        $document = $stmt->fetch();
        if (!$document) { http_response_code(404); exit('Dokument nicht gefunden.'); }
        $this->streamTenderFile($document, \App\Services\TenderDocumentService::storageRoot());
    }

    public function publicInfoDocument(): void
    {
        $pdo = Database::pdo();
        \App\Services\TenderSchemaService::schemaEnsure($pdo);
        \App\Services\TenderPublicService::publicInfoDocumentDownload(
            $pdo,
            (int)($_GET['request_id'] ?? 0),
            (int)($_GET['contact_id'] ?? 0),
            (int)($_GET['document_id'] ?? 0),
            (int)($_GET['expires'] ?? 0),
            trim((string)($_GET['token'] ?? ''))
        );
    }

    public function publicRequestAttachment(): void
    {
        $pdo = Database::pdo();
        \App\Services\TenderSchemaService::schemaEnsure($pdo);
        $stmt = $pdo->prepare('SELECT a.* FROM tender_price_request_message_attachments a JOIN tender_price_requests r ON r.id=a.request_id WHERE r.access_token=:token AND a.id=:id LIMIT 1');
        $stmt->execute([':token'=>trim((string)($_GET['token'] ?? '')), ':id'=>(int)($_GET['attachment_id'] ?? 0)]);
        $attachment = $stmt->fetch();
        if (!$attachment) { http_response_code(404); exit('Anhang nicht gefunden.'); }
        \App\Services\TenderDocumentService::messageAttachmentDownload($pdo, $attachment);
    }

    public function publicFinalDocuments(): void
    {
        $pdo = Database::pdo();
        \App\Services\TenderSchemaService::schemaEnsure($pdo);
        $data = \App\Services\TenderPageService::finalDocuments($pdo, (int)($_GET['tender_id'] ?? 0), (int)($_GET['expires'] ?? 0), trim((string)($_GET['token'] ?? '')));
        if (!$data) { http_response_code(404); echo $this->render('tenders/public-missing', ['title'=>'Download nicht gefunden','message'=>'Downloadseite nicht gefunden, Link ungültig oder abgelaufen.']); return; }
        \App\Views\TenderRenderer::renderPublicFinalDocuments($data);
    }

    public function publicFinalDocument(): void
    {
        $pdo = Database::pdo();
        \App\Services\TenderSchemaService::schemaEnsure($pdo);
        \App\Services\TenderPublicService::publicFinalDocumentDownload($pdo, (int)($_GET['document_id'] ?? 0), (int)($_GET['expires'] ?? 0), trim((string)($_GET['token'] ?? '')));
    }

    public function remindersCron(): string
    {
        header('Content-Type: application/json; charset=utf-8');
        return (string)json_encode(\App\Services\TenderReminderService::sendDueReminders(Database::pdo()), JSON_UNESCAPED_UNICODE);
    }

    public function statusSettings(): string
    {
        \require_login();
        Auth::requirePermission('tenders.view');
        Auth::requirePermission('offers.templates');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') { Auth::requirePermission('tenders.edit'); }
        \App\Http\OfferModuleAccess::requireReady();
        $pdo = Database::pdo();
        \App\Services\TenderSchemaService::schemaEnsure($pdo);
        $reasonError='';$reasonInput=[];
        $reasonActor=(int)\current_user_id();
        $canManageReasons=\App\Services\TenderRoundReasonService::allowed($pdo,$reasonActor)
            && !Auth::isViewAsActive() && !Auth::isImpersonating();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action']??'')==='save_round_reasons') {
            \csrf_check();
            if(!$canManageReasons){http_response_code(403);return 'Zugriff verweigert.';}
            try {
                \App\Services\TenderRoundReasonService::save($pdo,$reasonActor,$_POST);
                Audit::log('tender_round_reasons.updated',$reasonActor,'settings','tender_customer_round_reasons');
                $this->redirect('/system/settings/tender-statuses?saved=1#customer-round-reasons');
            } catch (\InvalidArgumentException|\DomainException|\App\Tenancy\PermissionConflict $error) {
                http_response_code($error instanceof \App\Tenancy\PermissionConflict?409:($error instanceof \DomainException?403:422));
                $reasonError=$error->getMessage();$reasonInput=$_POST;
            }
        } elseif (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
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
                $code = \App\Services\TenderCatalogService::statusKey((string)($codes[$i] ?? ''));
                if ($code === '' && $name !== '') { $code = \App\Services\TenderCatalogService::statusKey($name); }
                if ($code === '' || $name === '') { continue; }
                $stmt->execute([':code'=>$code, ':name'=>$name, ':sort_order'=>max(0, (int)($sorts[$i] ?? (($i + 1) * 10))), ':is_final'=>isset($final[$i]) ? 1 : 0, ':is_active'=>isset($active[$i]) ? 1 : 0]);
            }
            Audit::log('tender_statuses.updated', \current_user_id(), 'settings', 'tender_statuses', ['rows'=>$max]);
            $this->redirect('/system/settings/tender-statuses?saved=1');
        }
        return $this->render('settings/tender-statuses', [
            'reasonRows'=>\App\Services\TenderRoundReasonService::rows($pdo),
            'reasonError'=>$reasonError,'reasonInput'=>$reasonInput,
            'canEditReasons'=>$canManageReasons && Auth::can('tenders.edit'),
            'rows'=>$pdo->query('SELECT * FROM tender_statuses ORDER BY sort_order,name')->fetchAll() ?: [],
            'protectedCodes'=>array_keys(\App\Services\TenderCatalogService::statusDefaults()),
        ]);
    }

    /** @return array{0:PDO,1:int} */
    private function adminContext(bool $write = false): array
    {
        \require_login();
        Auth::requirePermission('tenders.view');
        if ($write) { Auth::requirePermission('tenders.edit'); }
        $pdo = Database::pdo();
        \App\Services\TenderSchemaService::schemaEnsure($pdo);
        return [$pdo, (int)(\current_user_id() ?: 0)];
    }

    private function tenderIdForRequest(PDO $pdo, int $requestId): int
    {
        $stmt = $pdo->prepare('SELECT tender_id FROM tender_price_requests WHERE id=:id');
        $stmt->execute([':id'=>$requestId]);
        return (int)$stmt->fetchColumn();
    }

    private function requiredLocalDateTime(string $value): ?string
    {
        foreach (['Y-m-d\\TH:i', 'Y-m-d\\TH:i:s'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!'.$format, $value);
            if ($date && $date->format($format) === $value) { return $date->format('Y-m-d H:i:s'); }
        }
        return null;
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
