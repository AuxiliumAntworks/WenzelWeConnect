<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Core\Audit;
use App\Core\Database;
use App\Services\CustomerDocumentService;
use App\Services\CustomerDocumentContactService;
use App\Services\OfferCompanyService;
use App\Views\ViewRenderer;
use PDO;
use RuntimeException;
use Throwable;

final class CustomerDocumentController extends AbstractController
{
    public function index(): void
    {
        $pdo = Database::pdo();
        $ready = CustomerDocumentService::ready($pdo);
        if($ready)CustomerDocumentService::ensureCompanySchema($pdo);
        $rows = [];
        $customerId = (int)($_GET['customer_id'] ?? 0);
        $offerCompanyId = (int)($_GET['offer_company_id'] ?? 0);
        if ($ready) {
            $q = trim((string)($_GET['q'] ?? ''));
            $status = trim((string)($_GET['status'] ?? ''));
            $where = ['1=1'];
            $params = [];
            if ($q !== '') {
                $where[] = '(d.document_number LIKE :q_number OR d.title LIKE :q_title OR d.subject LIKE :q_subject OR c.name LIKE :q_customer OR oc.name LIKE :q_company)';
                foreach ([':q_number', ':q_title', ':q_subject', ':q_customer', ':q_company'] as $placeholder) {
                    $params[$placeholder] = '%'.$q.'%';
                }
            }
            if ($status !== '') {
                $where[] = 'd.status=:status';
                $params[':status'] = $status;
            }
            if ($customerId > 0) {
                $where[] = 'd.customer_id=:customer_id';
                $params[':customer_id'] = $customerId;
            }
            if ($offerCompanyId > 0) {
                $where[] = 'd.offer_company_id=:offer_company_id';
                $params[':offer_company_id'] = $offerCompanyId;
            }
            $stmt = $pdo->prepare('SELECT d.*,c.name customer_name,cc.first_name contact_first_name,cc.last_name contact_last_name,u.name created_by_name,oc.name offer_company_name,
                (SELECT COUNT(*) FROM customer_document_access_log l WHERE l.document_id=d.id) download_count
                FROM customer_documents d
                JOIN customers c ON c.id=d.customer_id
                LEFT JOIN customer_contacts cc ON cc.id=d.customer_contact_id
                LEFT JOIN users u ON u.id=d.created_by
                LEFT JOIN offer_companies oc ON oc.id=d.offer_company_id
                WHERE '.implode(' AND ', $where).' ORDER BY d.created_at DESC,d.id DESC LIMIT 500');
            $stmt->execute($params);
            $rows = $stmt->fetchAll() ?: [];
        }
        $selectedCustomer = null;
        if ($ready && $customerId > 0) {
            $stmt = $pdo->prepare('SELECT id,name,main_customer_number,zip,city FROM customers WHERE id=:id LIMIT 1');
            $stmt->execute([':id'=>$customerId]);
            $selectedCustomer = $stmt->fetch() ?: null;
        }
        $offerCompanies = $ready ? OfferCompanyService::all($pdo, false) : [];
        extract(\App\Tenancy\TenantCustomerDocumentTransitionForms::prepare($pdo,'upload'), EXTR_SKIP);
        echo $this->render('documents/index', get_defined_vars());
    }

    public function offerSearch(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $pdo = Database::pdo();
            $customerId = max(0, (int)($_GET['customer_id'] ?? 0));
            $query = trim((string)($_GET['q'] ?? ''));
            if ($customerId < 1) {
                echo json_encode(['ok'=>true, 'items'=>[]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                return;
            }
            $where = ['customer_id=:customer_id'];
            $params = [':customer_id'=>$customerId];
            foreach (preg_split('/\s+/u', $query, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $index => $term) {
                $where[] = '(offer_number LIKE :offer_number_'.$index.' OR title LIKE :offer_title_'.$index.' OR project_name LIKE :offer_project_'.$index.')';
                $params[':offer_number_'.$index] = '%'.$term.'%';
                $params[':offer_title_'.$index] = '%'.$term.'%';
                $params[':offer_project_'.$index] = '%'.$term.'%';
            }
            $stmt = $pdo->prepare('SELECT id,customer_id,offer_company_id,offer_number,title,project_name,status,offer_date
                FROM offers WHERE '.implode(' AND ', $where).' ORDER BY COALESCE(offer_date,created_at) DESC,id DESC LIMIT 30');
            $stmt->execute($params);
            $items = [];
            foreach ($stmt->fetchAll() ?: [] as $offer) {
                $number = trim((string)($offer['offer_number'] ?? ''));
                $title = trim((string)($offer['title'] ?? ''));
                $project = trim((string)($offer['project_name'] ?? ''));
                $items[] = [
                    'id'=>(int)$offer['id'],
                    'customer_id'=>(int)$offer['customer_id'],
                    'offer_company_id'=>(int)($offer['offer_company_id']??0),
                    'name'=>implode(' · ', array_filter([$number, $title])),
                    'number'=>$number,
                    'title'=>$title,
                    'project'=>$project,
                    'status'=>(string)($offer['status'] ?? ''),
                    'date'=>(string)($offer['offer_date'] ?? ''),
                ];
            }
            echo json_encode(['ok'=>true, 'items'=>$items], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable $exception) {
            \App\Core\ServerErrorMonitor::capture($exception);http_response_code(500);
            echo json_encode(['ok'=>false, 'items'=>[], 'error'=>'offer_search_failed'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
    }

    public function edit(): void
    {
        $pdo = Database::pdo();
        CustomerDocumentService::requireReady($pdo);
        $offerCompanies=OfferCompanyService::all($pdo,true);
        $documentVersionsReady = \App\Core\DatabaseSchema::cachedTableExists($pdo, 'customer_document_versions');
        $documentDateReady = \App\Core\DatabaseSchema::cachedHasColumn($pdo, 'customer_documents', 'document_date');
        $id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
        $initialCustomerId = max(0, (int)($_GET['customer_id'] ?? 0));
        $initialContactId = max(0, (int)($_GET['customer_contact_id'] ?? 0));
        if ($id < 1 && $initialContactId > 0) {
            $stmt = $pdo->prepare('SELECT customer_id FROM customer_contacts WHERE id=:id LIMIT 1');
            $stmt->execute([':id'=>$initialContactId]);
            $contactCustomerId = (int)$stmt->fetchColumn();
            if ($contactCustomerId < 1 || ($initialCustomerId > 0 && $initialCustomerId !== $contactCustomerId)) {
                $initialContactId = 0;
            } else {
                $initialCustomerId = $contactCustomerId;
            }
        }
        $document = $id > 0 ? CustomerDocumentService::document($pdo, $id) : [
            'id'=>0,'customer_id'=>$initialCustomerId,'customer_contact_id'=>$initialContactId,'offer_id'=>0,'offer_company_id'=>OfferCompanyService::defaultId($pdo),
            'document_type'=>'letter','title'=>'','subject'=>'','body_html'=>'<p>{customer_briefanrede}</p><p><br></p>',
            'document_date'=>date('Y-m-d'),'status'=>'draft','document_number'=>'',
        ];
        if ($id > 0 && empty($document['document_date'])) {
            $document['document_date'] = date('Y-m-d', strtotime((string)$document['created_at']));
        }
        $documentResponsibleReady = CustomerDocumentContactService::ready($pdo);
        $responsibleOriginal = (string)($document['responsible_user_id'] ?? '');
        $storedResponsibleId = (int)($document['responsible_user_id'] ?? 0) ?: null;
        $selectedOfferCompanyId=(int)($document['offer_company_id']??0);
        if($selectedOfferCompanyId>0&&!array_filter($offerCompanies,static fn(array $company):bool=>(int)$company['id']===$selectedOfferCompanyId)){
            $inactiveCompany=OfferCompanyService::find($pdo,$selectedOfferCompanyId);if($inactiveCompany)$offerCompanies[]=$inactiveCompany;
        }
        if ($id > 0 && (string)$document['document_type'] !== 'letter') {
            redirect('/system/documents/show?id='.$id);
        }
        $errors = [];
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            csrf_check();
            $saveAction = in_array((string)($_POST['save_action'] ?? 'save'), ['save_close', 'save_internal'], true) ? (string)$_POST['save_action'] : 'save';
            $customerId = (int)($_POST['customer_id'] ?? 0);
            $contactId = (int)($_POST['customer_contact_id'] ?? 0);
            $offerId = (int)($_POST['offer_id'] ?? 0);
            $offerCompanyId=$id>0?(int)($document['offer_company_id']??0):(int)($_POST['offer_company_id']??0);
            $offerCompany=OfferCompanyService::find($pdo,$offerCompanyId,$id<=0);
            if(!$offerCompany)$errors[]='Bitte ein aktives absendendes Unternehmen auswählen.';
            $title = trim((string)($_POST['title'] ?? ''));
            $subject = trim((string)($_POST['subject'] ?? ''));
            $documentDate = trim((string)($_POST['document_date'] ?? ''));
            if ($title === '' && $subject !== '') {
                $title = $subject;
            }
            $bodyHtml = CustomerDocumentService::sanitizeBodyHtml((string)($_POST['body_html'] ?? ''));
            if (!$documentDateReady) {
                $errors[] = 'Die Datenbankmigration 243_customer_document_date.sql wurde noch nicht ausgeführt. Das Dokumentdatum kann deshalb nicht gespeichert werden.';
            }
            if (!$documentVersionsReady) {
                $errors[] = 'Die Datenbankmigration 246_customer_document_versions.sql wurde noch nicht ausgeführt. Das Dokument kann ohne Versionssicherung nicht gespeichert werden.';
            }
            if ($customerId < 1) { $errors[] = 'Bitte einen Kunden auswählen.'; }
            if ($contactId > 0) {
                $contact = $pdo->prepare('SELECT id FROM customer_contacts WHERE id=:id AND customer_id=:customer_id LIMIT 1');
                $contact->execute([':id'=>$contactId, ':customer_id'=>$customerId]);
                if (!$contact->fetchColumn()) { $errors[] = 'Der Ansprechpartner gehört nicht zum ausgewählten Kunden.'; }
            }
            if ($offerId > 0) {
                $offer = $pdo->prepare('SELECT id,offer_company_id FROM offers WHERE id=:id AND customer_id=:customer_id LIMIT 1');
                $offer->execute([':id'=>$offerId, ':customer_id'=>$customerId]);
                $linkedOffer=$offer->fetch();
                if (!$linkedOffer) { $errors[] = 'Das ausgewählte Angebot gehört nicht zum ausgewählten Kunden.'; }
                elseif((int)($linkedOffer['offer_company_id']??0)!==$offerCompanyId){$errors[]='Das absendende Unternehmen muss mit dem verknüpften Angebot übereinstimmen.';}
            }
            if ($title === '') { $errors[] = 'Titel ist ein Pflichtfeld.'; }
            if ($subject === '') { $errors[] = 'Betreff ist ein Pflichtfeld.'; }
            if (
                preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $documentDate, $dateParts) !== 1
                || !checkdate((int)($dateParts[2] ?? 0), (int)($dateParts[3] ?? 0), (int)($dateParts[1] ?? 0))
            ) {
                $errors[] = 'Bitte ein gültiges Dokumentdatum eingeben.';
            }
            if (trim(strip_tags($bodyHtml)) === '') { $errors[] = 'Der Brieftext darf nicht leer sein.'; }
            if (!$errors) {
                $pdo->beginTransaction();
                try {
                    CustomerDocumentContactService::assertWriter($pdo);
                    if ($id > 0) {
                        $lockDocument = $pdo->prepare('SELECT id FROM customer_documents WHERE id=:id AND document_type="letter" FOR UPDATE');
                        $lockDocument->execute([':id'=>$id]);
                        if (!$lockDocument->fetchColumn()) { throw new RuntimeException('Das Anschreiben wurde nicht gefunden.'); }
                        $versionCount = $pdo->prepare('SELECT COUNT(*) FROM customer_document_versions WHERE document_id=:id');
                        $versionCount->execute([':id'=>$id]);
                        if ((int)$versionCount->fetchColumn() === 0) {
                            CustomerDocumentService::createVersion($pdo, $id, (int)current_user_id(), 'baseline');
                        }
                        $stmt = $pdo->prepare('UPDATE customer_documents SET customer_id=:customer_id,customer_contact_id=:contact_id,offer_id=:offer_id,title=:title,subject=:subject,body_html=:body_html,document_date=:document_date,
                            status="draft",public_enabled=0,updated_by=:updated_by,updated_at=NOW() WHERE id=:id AND document_type="letter"');
                        $stmt->execute([':customer_id'=>$customerId,':contact_id'=>$contactId ?: null,':offer_id'=>$offerId ?: null,':title'=>$title,':subject'=>$subject,':body_html'=>$bodyHtml,':document_date'=>$documentDate,':updated_by'=>current_user_id(),':id'=>$id]);
                        $pdo->prepare('DELETE FROM customer_document_approvals WHERE document_id=:id')->execute([':id'=>$id]);
                        CustomerDocumentService::event($pdo, $id, 'updated', current_user_id());
                    } else {
                        $creationToken = bin2hex(random_bytes(32));
                        $stmt = $pdo->prepare('INSERT INTO customer_documents
                            (customer_id,customer_contact_id,offer_id,offer_company_id,document_type,title,subject,body_html,document_date,status,public_token,created_by,updated_by,created_at,updated_at)
                            VALUES (:customer_id,:contact_id,:offer_id,:offer_company_id,"letter",:title,:subject,:body_html,:document_date,"draft",:public_token,:created_by,:updated_by,NOW(),NOW())');
                        $stmt->execute([':customer_id'=>$customerId,':contact_id'=>$contactId ?: null,':offer_id'=>$offerId ?: null,':offer_company_id'=>$offerCompanyId,':title'=>$title,':subject'=>$subject,':body_html'=>$bodyHtml,':document_date'=>$documentDate,':public_token'=>$creationToken,':created_by'=>current_user_id(),':updated_by'=>current_user_id()]);
                        $id = CustomerDocumentService::documentIdByToken($pdo, $creationToken);
                        CustomerDocumentService::reserveDocumentNumber($pdo, $customerId, $id);
                        CustomerDocumentService::event($pdo, $id, 'created', current_user_id());
                    }
                    $pdo->prepare('DELETE FROM customer_document_attachments WHERE document_id=:id')->execute([':id'=>$id]);
                    $attachmentIds = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['attachment_ids'] ?? [])))));
                    $insertAttachment = $pdo->prepare('INSERT INTO customer_document_attachments (document_id,attachment_document_id,sort_order,created_at)
                        SELECT :document_id,id,:sort_order,NOW() FROM customer_documents WHERE id=:attachment_id AND customer_id=:customer_id AND document_type="upload"');
                    foreach ($attachmentIds as $sort => $attachmentId) {
                        $insertAttachment->execute([':document_id'=>$id,':attachment_id'=>$attachmentId,':customer_id'=>$customerId,':sort_order'=>($sort + 1) * 10]);
                    }
                    CustomerDocumentContactService::save($pdo, $id, $_POST, (int)current_user_id());
                    CustomerDocumentService::createVersion($pdo, $id, (int)current_user_id());
                    $pdo->commit();
                    if ($saveAction === 'save_close') {
                        redirect('/system/documents?saved=1');
                    }
                    if ($saveAction === 'save_internal' && (int)($_POST['id'] ?? 0) > 0) {
                        redirect('/system/documents/show?id='.$id.'&saved=1#document-send-internal');
                    }
                    redirect('/system/documents/edit?id='.$id.'&saved=1');
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) { $pdo->rollBack(); }
                    $errors[] = $e->getMessage();
                }
            }
            $document = array_merge($document, ['id'=>$id,'customer_id'=>$customerId,'customer_contact_id'=>$contactId,'offer_id'=>$offerId,'offer_company_id'=>$offerCompanyId,'title'=>$title,'subject'=>$subject,'body_html'=>$bodyHtml,'document_date'=>$documentDate]);
        }
        if (isset($_POST['responsible_user_id']) && is_scalar($_POST['responsible_user_id'])) {
            $document['responsible_user_id'] = (int)$_POST['responsible_user_id'] ?: null;
        }
        $responsibleUsers = $documentResponsibleReady ? CustomerDocumentContactService::choices($pdo, $storedResponsibleId) : [];
        $selectedCustomer = null;
        $selectedContact = null;
        $selectedOffer = null;
        if ((int)$document['customer_id'] > 0) {
            $stmt = $pdo->prepare('SELECT id,name,main_customer_number,zip,city FROM customers WHERE id=:id LIMIT 1');
            $stmt->execute([':id'=>(int)$document['customer_id']]);
            $selectedCustomer = $stmt->fetch() ?: null;
        }
        if ((int)$document['customer_contact_id'] > 0) {
            $stmt = $pdo->prepare('SELECT cc.id,cc.customer_id,cc.salutation,cc.title,cc.first_name,cc.last_name,cc.position,cc.email,cc.phone,cc.mobile,c.name customer_name
                FROM customer_contacts cc LEFT JOIN customers c ON c.id=cc.customer_id WHERE cc.id=:id LIMIT 1');
            $stmt->execute([':id'=>(int)$document['customer_contact_id']]);
            $selectedContact = $stmt->fetch() ?: null;
        }
        if ((int)($document['offer_id'] ?? 0) > 0) {
            $stmt = $pdo->prepare('SELECT id,customer_id,offer_company_id,offer_number,title,project_name,status,offer_date FROM offers WHERE id=:id LIMIT 1');
            $stmt->execute([':id'=>(int)$document['offer_id']]);
            $selectedOffer = $stmt->fetch() ?: null;
        }
        $uploads = [];
        $selectedAttachmentIds = [];
        if ((int)$document['customer_id'] > 0) {
            $stmt = $pdo->prepare('SELECT * FROM customer_documents WHERE customer_id=:customer_id AND document_type="upload" ORDER BY created_at DESC');
            $stmt->execute([':customer_id'=>(int)$document['customer_id']]);
            $uploads = $stmt->fetchAll() ?: [];
        }
        if ($id > 0) {
            $selectedAttachmentIds = array_map(static fn(array $row): int => (int)$row['id'], CustomerDocumentService::attachmentRows($pdo, $id));
        }
        $versions = $id > 0 && $documentVersionsReady ? CustomerDocumentService::versionRows($pdo, $id) : [];
        extract(\App\Tenancy\TenantCustomerDocumentTransitionForms::prepare($pdo,'edit',(int)$document['id'],$document,$selectedAttachmentIds,null,$uploads), EXTR_SKIP);
        echo $this->render('documents/edit', get_defined_vars());
    }

    public function show(): void
    {
        $pdo = Database::pdo();
        $id = (int)($_GET['id'] ?? 0);
        $document = CustomerDocumentService::document($pdo, $id);
        $approvals = CustomerDocumentService::approvalRows($pdo, $id);
        $attachments = CustomerDocumentService::attachmentRows($pdo, $id);
        $events = CustomerDocumentService::eventRows($pdo, $id);
        $users = $pdo->query('SELECT id,name,email,'.\App\Services\PersonNameQueryService::columns($pdo,'users').' FROM users WHERE status="active" ORDER BY name')->fetchAll() ?: [];
        $documentFeatureWarnings = [];
        if (!\App\Core\DatabaseSchema::cachedHasColumn($pdo, 'customer_documents', 'approval_mode')) {
            $documentFeatureWarnings[] = 'Migration 245 für die wählbare Freigaberegel fehlt.';
        }
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'customer_document_versions')) {
            $documentFeatureWarnings[] = 'Migration 246 für Dokumentversionen und Undo fehlt.';
        }
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'customer_document_pdf_password_history')) {
            $documentFeatureWarnings[] = 'Migration 247 für PDF-Schutzkennwort und Passworthistorie fehlt.';
        }
        $downloads = [];
        $stmt = $pdo->prepare('SELECT * FROM customer_document_access_log WHERE document_id=:id ORDER BY created_at DESC,id DESC LIMIT 100');
        $stmt->execute([':id'=>$id]);
        $downloads = $stmt->fetchAll() ?: [];
        extract(\App\Tenancy\TenantCustomerDocumentTransitionForms::prepare($pdo,'show',(int)$document['id'],$document,array_column($attachments,'id'),$approvals,$attachments), EXTR_SKIP);
        echo $this->render('documents/show', get_defined_vars());
    }

    public function upload(): void
    {
        $pdo = Database::pdo();
        csrf_check();
        $customerId = (int)($_POST['customer_id'] ?? 0);
        $offerId = (int)($_POST['offer_id'] ?? 0);
        $returnToCustomer = (string)($_POST['return_to_customer'] ?? '') === '1';
        $returnToOffer = (string)($_POST['return_to_offer'] ?? '') === '1';
        $uploadedIds = [];
        try {
            $files = $this->normalizeUploads($_FILES['documents'] ?? ($_FILES['document'] ?? []));
            if (!$files) {
                throw new RuntimeException('Bitte mindestens eine Datei auswählen.');
            }
            foreach ($files as $file) {
                $uploadedIds[] = CustomerDocumentService::storeUpload(
                    $pdo,
                    $customerId,
                    (int)($_POST['customer_contact_id'] ?? 0) ?: null,
                    $offerId ?: null,
                    $file,
                    current_user_id()
                );
            }
            if ($returnToCustomer) {
                redirect('/system/customers/show?id='.$customerId.'&documents_uploaded='.count($uploadedIds).'#customer-tab-documents');
            }
            if ($returnToOffer && $offerId > 0) {
                redirect('/system/offers/documents?id='.$offerId.'&documents_uploaded='.count($uploadedIds));
            }
            redirect('/system/documents/show?id='.(int)$uploadedIds[0].'&uploaded=1');
        } catch (Throwable $e) {
            if ($returnToCustomer && $customerId > 0) {
                $message = $uploadedIds
                    ? count($uploadedIds).' Datei(en) wurden hochgeladen. Eine weitere Datei ist fehlgeschlagen: '.$e->getMessage()
                    : $e->getMessage();
                redirect('/system/customers/show?id='.$customerId.'&document_upload_error='.rawurlencode($message).'#customer-tab-documents');
            }
            if ($returnToOffer && $offerId > 0) {
                $message = $uploadedIds
                    ? count($uploadedIds).' Datei(en) wurden hochgeladen. Eine weitere Datei ist fehlgeschlagen: '.$e->getMessage()
                    : $e->getMessage();
                redirect('/system/offers/documents?id='.$offerId.'&document_upload_error='.rawurlencode($message));
            }
            redirect('/system/documents?upload_error='.rawurlencode($e->getMessage()));
        }
    }

    /**
     * @return list<array{name:mixed,type:mixed,tmp_name:mixed,error:mixed,size:mixed}>
     */
    private function normalizeUploads(array $files): array
    {
        if (!isset($files['name'])) {
            return [];
        }
        if (!is_array($files['name'])) {
            return [$files];
        }
        $normalized = [];
        foreach (array_keys($files['name']) as $index) {
            $normalized[] = [
                'name'=>$files['name'][$index] ?? '',
                'type'=>$files['type'][$index] ?? '',
                'tmp_name'=>$files['tmp_name'][$index] ?? '',
                'error'=>$files['error'][$index] ?? UPLOAD_ERR_NO_FILE,
                'size'=>$files['size'][$index] ?? 0,
            ];
        }
        return $normalized;
    }

    public function download(): void
    {
        $pdo = Database::pdo();
        $document = CustomerDocumentService::document($pdo, (int)($_GET['id'] ?? 0));
        if ((string)$document['document_type'] === 'letter') {
            [$filename, $binary, $mime] = CustomerDocumentService::pdfBinary($pdo, (int)$document['id']);
        } else {
            $filename = (string)($document['original_name'] ?: $document['title']);
            $binary = file_get_contents(CustomerDocumentService::absoluteStoredPath($document));
            $mime = (string)($document['mime_type'] ?: 'application/octet-stream');
            if (!is_string($binary)) { throw new RuntimeException('Datei konnte nicht gelesen werden.'); }
        }
        $inline = (string)($_GET['disposition'] ?? '') === 'inline';
        self::output($filename, $binary, $mime, $inline);
    }

    public function pdf(): void
    {
        $pdo = Database::pdo();
        [$filename, $binary, $mime] = CustomerDocumentService::pdfBinary($pdo, (int)($_GET['id'] ?? 0), true);
        self::output($filename, $binary, $mime, (string)($_GET['disposition'] ?? '') === 'inline');
    }

    public function action(): void
    {
        $pdo = Database::pdo();
        csrf_check();
        $id = (int)($_POST['id'] ?? 0);
        $action = trim((string)($_POST['document_action'] ?? ''));
        $document = CustomerDocumentService::document($pdo, $id);
        $uid = (int)current_user_id();
        $successRedirect = '/system/documents/show?id='.$id.'&action_done='.rawurlencode($action);
        $errorRedirect = '/system/documents/show?id='.$id;
        try {
            $textInput = \App\Services\CustomerDocumentActionText::input($_POST, $document);
            if ($action === 'request_review') {
                CustomerDocumentService::requireApprovalWorkflowReady($pdo);
                $approvers = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['approver_user_ids'] ?? [])))));
                if (!$approvers) { throw new RuntimeException('Mindestens ein interner Prüfer ist erforderlich.'); }
                $approvalMode = trim((string)($_POST['approval_mode'] ?? 'all'));
                if (!in_array($approvalMode, ['all', 'any'], true)) { throw new RuntimeException('Die gewählte Freigaberegel ist ungültig.'); }
                $userPlaceholders = implode(',', array_fill(0, count($approvers), '?'));
                $activeUsers = $pdo->prepare('SELECT COUNT(*) FROM users WHERE id IN ('.$userPlaceholders.') AND status="active"');
                $activeUsers->execute($approvers);
                if ((int)$activeUsers->fetchColumn() !== count($approvers)) {
                    throw new RuntimeException('Mindestens ein ausgewählter Prüfer ist nicht mehr aktiv.');
                }
                $pdo->beginTransaction();
                $lockedDocument = $pdo->prepare('SELECT status FROM customer_documents WHERE id=:id FOR UPDATE');
                $lockedDocument->execute([':id'=>$id]);
                $lockedStatus = (string)$lockedDocument->fetchColumn();
                if (!in_array($lockedStatus, ['draft', 'rejected'], true)) {
                    throw new RuntimeException('Die interne Freigabe kann in diesem Dokumentstatus nicht gestartet werden.');
                }
                $pdo->prepare('DELETE FROM customer_document_approvals WHERE document_id=:id')->execute([':id'=>$id]);
                $insert = $pdo->prepare('INSERT INTO customer_document_approvals (document_id,approver_user_id,status,created_at,updated_at) VALUES (:document_id,:user_id,"pending",NOW(),NOW())');
                foreach ($approvers as $approverId) { $insert->execute([':document_id'=>$id,':user_id'=>$approverId]); }
                $pdo->prepare('UPDATE customer_documents SET status="internal_review",approval_mode=:approval_mode,public_enabled=0,updated_by=:uid,updated_at=NOW() WHERE id=:id')->execute([':approval_mode'=>$approvalMode,':uid'=>$uid,':id'=>$id]);
                CustomerDocumentService::event($pdo, $id, 'review_requested', $uid, '', '', ['approver_user_ids'=>$approvers,'approval_mode'=>$approvalMode]);
                $pdo->commit();
                $document['approval_mode'] = $approvalMode;
                $this->notifyInternalUsers($pdo, $approvers, $document, 'Dokument zur internen Freigabe', 'Bitte prüfen und entscheiden Sie das Dokument.', true);
            } elseif ($action === 'approve' || $action === 'reject') {
                CustomerDocumentService::requireApprovalWorkflowReady($pdo);
                $comment = trim((string)($textInput['comment'] ?? ''));
                $decisionStatus = $action === 'approve' ? 'approved' : 'rejected';
                $pdo->beginTransaction();
                $lockedDocument = $pdo->prepare('SELECT status,approval_mode FROM customer_documents WHERE id=:id FOR UPDATE');
                $lockedDocument->execute([':id'=>$id]);
                $lockedDocumentRow = $lockedDocument->fetch();
                if (!$lockedDocumentRow || (string)$lockedDocumentRow['status'] !== 'internal_review') {
                    throw new RuntimeException('Dieser Freigabevorgang ist bereits abgeschlossen oder nicht mehr aktiv.');
                }
                $approvalMode = (string)$lockedDocumentRow['approval_mode'] === 'any' ? 'any' : 'all';
                $stmt = $pdo->prepare('UPDATE customer_document_approvals SET status=:status,comment=:comment,decided_at=NOW(),updated_at=NOW() WHERE document_id=:document_id AND approver_user_id=:user_id AND status="pending"');
                $stmt->execute([':status'=>$decisionStatus,':comment'=>$comment ?: null,':document_id'=>$id,':user_id'=>$uid]);
                if ($stmt->rowCount() < 1) { throw new RuntimeException('Sie sind nicht als offener Prüfer für dieses Dokument eingetragen.'); }

                $finalStatus = 'internal_review';
                if (($action === 'approve' && $approvalMode === 'any') || ($action === 'reject' && $approvalMode === 'all')) {
                    $finalStatus = $action === 'approve' ? 'approved' : 'rejected';
                } elseif ($action === 'approve') {
                    $pending = $pdo->prepare('SELECT COUNT(*) FROM customer_document_approvals WHERE document_id=:id AND status="pending"');
                    $pending->execute([':id'=>$id]);
                    if ((int)$pending->fetchColumn() === 0) { $finalStatus = 'approved'; }
                } else {
                    $pending = $pdo->prepare('SELECT COUNT(*) FROM customer_document_approvals WHERE document_id=:id AND status="pending"');
                    $pending->execute([':id'=>$id]);
                    if ((int)$pending->fetchColumn() === 0) { $finalStatus = 'rejected'; }
                }

                if ($finalStatus !== 'internal_review') {
                    $pdo->prepare('UPDATE customer_documents SET status=:status,public_enabled=0,updated_by=:uid,updated_at=NOW() WHERE id=:id')
                        ->execute([':status'=>$finalStatus,':uid'=>$uid,':id'=>$id]);
                    $pdo->prepare('UPDATE customer_document_approvals SET status="not_required",decided_at=NOW(),updated_at=NOW() WHERE document_id=:id AND status="pending"')
                        ->execute([':id'=>$id]);
                }
                CustomerDocumentService::event($pdo, $id, $action === 'approve' ? 'approved' : 'rejected', $uid, $comment, '', ['approval_mode'=>$approvalMode,'final_status'=>$finalStatus]);
                $pdo->commit();
            } elseif ($action === 'restore_version') {
                CustomerDocumentService::requireDocumentVersionsReady($pdo);
                $successRedirect = '/system/documents/edit?id='.$id.'&restored=1';
                $errorRedirect = '/system/documents/edit?id='.$id;
                $versionId = (int)($_POST['version_id'] ?? 0);
                if ($versionId < 1 || (string)$document['document_type'] !== 'letter') {
                    throw new RuntimeException('Die gewählte Dokumentversion ist ungültig.');
                }
                $pdo->beginTransaction();
                CustomerDocumentContactService::assertWriter($pdo);
                $lockedDocument = $pdo->prepare('SELECT id FROM customer_documents WHERE id=:id AND document_type="letter" FOR UPDATE');
                $lockedDocument->execute([':id'=>$id]);
                if (!$lockedDocument->fetchColumn()) { throw new RuntimeException('Das Anschreiben wurde nicht gefunden.'); }
                $versionStmt = $pdo->prepare('SELECT version_number,snapshot_json FROM customer_document_versions WHERE id=:version_id AND document_id=:document_id LIMIT 1');
                $versionStmt->execute([':version_id'=>$versionId,':document_id'=>$id]);
                $version = $versionStmt->fetch();
                if (!$version) { throw new RuntimeException('Die gewählte Dokumentversion wurde nicht gefunden.'); }
                $snapshot = json_decode((string)$version['snapshot_json'], true, 512, JSON_THROW_ON_ERROR);
                if (!is_array($snapshot)) { throw new RuntimeException('Die gespeicherte Dokumentversion ist beschädigt.'); }

                $customerId = (int)($snapshot['customer_id'] ?? 0);
                $customerStmt = $pdo->prepare('SELECT id FROM customers WHERE id=:id LIMIT 1');
                $customerStmt->execute([':id'=>$customerId]);
                if (!$customerStmt->fetchColumn()) { throw new RuntimeException('Der Kunde dieser Dokumentversion ist nicht mehr vorhanden.'); }
                $contactId = (int)($snapshot['customer_contact_id'] ?? 0);
                if ($contactId > 0) {
                    $contactStmt = $pdo->prepare('SELECT id FROM customer_contacts WHERE id=:id AND customer_id=:customer_id LIMIT 1');
                    $contactStmt->execute([':id'=>$contactId,':customer_id'=>$customerId]);
                    if (!$contactStmt->fetchColumn()) { $contactId = 0; }
                }
                $offerId = (int)($snapshot['offer_id'] ?? 0);
                $offerCompanyId=(int)($snapshot['offer_company_id']??$document['offer_company_id']??0);
                if(!OfferCompanyService::find($pdo,$offerCompanyId))$offerCompanyId=OfferCompanyService::defaultId($pdo);
                if ($offerId > 0) {
                    $offerStmt = $pdo->prepare('SELECT id,offer_company_id FROM offers WHERE id=:id AND customer_id=:customer_id LIMIT 1');
                    $offerStmt->execute([':id'=>$offerId,':customer_id'=>$customerId]);
                    $restoredOffer=$offerStmt->fetch();
                    if (!$restoredOffer) { $offerId = 0; }
                    else{$offerCompanyId=(int)($restoredOffer['offer_company_id']??$offerCompanyId);}
                }
                $title = trim((string)($snapshot['title'] ?? ''));
                $subject = trim((string)($snapshot['subject'] ?? ''));
                $bodyHtml = (string)($snapshot['body_html'] ?? '');
                $documentDate = trim((string)($snapshot['document_date'] ?? ''));
                if ($title === '' || $subject === '' || $bodyHtml === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $documentDate) !== 1) {
                    throw new RuntimeException('Die gespeicherte Dokumentversion enthält unvollständige Daten.');
                }
                $pdo->prepare('UPDATE customer_documents SET customer_id=:customer_id,customer_contact_id=:contact_id,offer_id=:offer_id,offer_company_id=:offer_company_id,title=:title,subject=:subject,body_html=:body_html,document_date=:document_date,
                    status="draft",public_enabled=0,updated_by=:updated_by,updated_at=NOW() WHERE id=:id')
                    ->execute([':customer_id'=>$customerId,':contact_id'=>$contactId ?: null,':offer_id'=>$offerId ?: null,':offer_company_id'=>$offerCompanyId,':title'=>$title,':subject'=>$subject,':body_html'=>$bodyHtml,':document_date'=>$documentDate,':updated_by'=>$uid,':id'=>$id]);
                $pdo->prepare('DELETE FROM customer_document_approvals WHERE document_id=:id')->execute([':id'=>$id]);
                $pdo->prepare('DELETE FROM customer_document_attachments WHERE document_id=:id')->execute([':id'=>$id]);
                $insertAttachment = $pdo->prepare('INSERT INTO customer_document_attachments (document_id,attachment_document_id,sort_order,created_at)
                    SELECT :document_id,id,:sort_order,NOW() FROM customer_documents WHERE id=:attachment_id AND customer_id=:customer_id AND document_type="upload"');
                foreach (array_values(array_unique(array_filter(array_map('intval', (array)($snapshot['attachment_ids'] ?? []))))) as $sort => $attachmentId) {
                    $insertAttachment->execute([':document_id'=>$id,':attachment_id'=>$attachmentId,':customer_id'=>$customerId,':sort_order'=>($sort + 1) * 10]);
                }
                if (CustomerDocumentContactService::ready($pdo)) {
                    CustomerDocumentContactService::save($pdo, $id, ['responsible_user_id'=>$snapshot['responsible_user_id'] ?? null], $uid, true);
                }
                $newVersionNumber = CustomerDocumentService::createVersion($pdo, $id, $uid, 'restore', (int)$version['version_number']);
                CustomerDocumentService::event($pdo, $id, 'version_restored', $uid, '', '', [
                    'source_version_number'=>(int)$version['version_number'],
                    'new_version_number'=>$newVersionNumber,
                ]);
                $pdo->commit();
            } elseif ($action === 'release') {
                if ((string)$document['status'] !== 'approved') { throw new RuntimeException('Das Dokument muss zuvor intern freigegeben werden.'); }
                $token = trim((string)$document['public_token']) ?: bin2hex(random_bytes(32));
                $pdo->prepare('UPDATE customer_documents SET status="released",public_token=:token,public_enabled=1,released_at=NOW(),released_by=:uid,updated_at=NOW() WHERE id=:id')->execute([':token'=>$token,':uid'=>$uid,':id'=>$id]);
                CustomerDocumentService::event($pdo, $id, 'released', $uid);
            } elseif ($action === 'release_and_send') {
                if ((string)$document['status'] !== 'approved') { throw new RuntimeException('Das Dokument muss zuvor intern freigegeben werden.'); }
                $token = trim((string)$document['public_token']) ?: bin2hex(random_bytes(32));
                $pdo->prepare('UPDATE customer_documents SET status="released",public_token=:token,public_enabled=1,released_at=NOW(),released_by=:uid,updated_at=NOW() WHERE id=:id')->execute([':token'=>$token,':uid'=>$uid,':id'=>$id]);
                CustomerDocumentService::event($pdo, $id, 'released', $uid, '', '', ['source'=>'document_send']);
                $document['status'] = 'released';
                $document['public_token'] = $token;
                $document['public_enabled'] = 1;
                $to = trim((string)($_POST['recipient_email'] ?? $document['contact_email'] ?? ''));
                try {
                    CustomerDocumentService::sendLinkMail($pdo, $document, $to, (string)($_POST['mail_subject'] ?? $document['subject']), (string)($textInput['mail_message'] ?? 'Ihr Dokument steht zum sicheren Abruf bereit.'), false);
                } catch (Throwable $sendError) {
                    throw new RuntimeException('Das Dokument wurde extern freigegeben, konnte aber nicht gesendet werden: '.$sendError->getMessage(), 0, $sendError);
                }
            } elseif ($action === 'revoke') {
                $pdo->prepare('UPDATE customer_documents SET status="revoked",public_enabled=0,updated_at=NOW() WHERE id=:id')->execute([':id'=>$id]);
                CustomerDocumentService::event($pdo, $id, 'revoked', $uid);
            } elseif ($action === 'send_contact') {
                if ((string)$document['status'] !== 'released' || empty($document['public_enabled'])) { throw new RuntimeException('Das Dokument muss extern freigegeben sein.'); }
                $to = trim((string)($_POST['recipient_email'] ?? $document['contact_email'] ?? ''));
                CustomerDocumentService::sendLinkMail($pdo, $document, $to, (string)($_POST['mail_subject'] ?? $document['subject']), (string)($textInput['mail_message'] ?? 'Ihr Dokument steht zum Abruf bereit.'), false);
            } elseif ($action === 'send_internal') {
                $userIds = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['internal_user_ids'] ?? [])))));
                if (!$userIds) { throw new RuntimeException('Mindestens ein interner Empfänger ist erforderlich.'); }
                $this->notifyInternalUsers($pdo, $userIds, $document, (string)($_POST['mail_subject'] ?? $document['subject']), (string)($textInput['mail_message'] ?? 'Dokument zur internen Information.'));
                CustomerDocumentService::event($pdo, $id, 'sent_internal', $uid, '', '', ['user_ids'=>$userIds]);
            } else {
                throw new RuntimeException('Unbekannte Dokumentaktion.');
            }
            Audit::log('customer_document.'.$action, $uid, 'customer_document', (string)$id);
            redirect($successRedirect);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            redirect($errorRedirect.'&action_error='.rawurlencode($e->getMessage()));
        }
    }

    public function publicPortal(): void
    {
        $pdo = Database::pdo();
        $document = $this->publicDocument($pdo);
        echo (new ViewRenderer())->render('documents/public', get_defined_vars());
    }

    public function publicDownload(): void
    {
        $pdo = Database::pdo();
        $document = $this->publicDocument($pdo);
        [$filename, $binary, $mime] = CustomerDocumentService::pdfBinary($pdo, (int)$document['id'], true);
        $stmt = $pdo->prepare('INSERT INTO customer_document_access_log
            (document_id,customer_id,customer_contact_id,client_ip,proxy_ip,user_agent,accept_language,referrer,filename,file_size,created_at)
            VALUES (:document_id,:customer_id,:contact_id,:client_ip,:proxy_ip,:user_agent,:accept_language,:referrer,:filename,:file_size,NOW())');
        $stmt->execute([
            ':document_id'=>(int)$document['id'],':customer_id'=>(int)$document['customer_id'],':contact_id'=>(int)$document['customer_contact_id'] ?: null,
            ':client_ip'=>substr((string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? ''),0,64) ?: null,
            ':proxy_ip'=>substr((string)($_SERVER['REMOTE_ADDR'] ?? ''),0,64) ?: null,
            ':user_agent'=>substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''),0,1000) ?: null,
            ':accept_language'=>substr((string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''),0,255) ?: null,
            ':referrer'=>$this->safeReferrer((string)($_SERVER['HTTP_REFERER'] ?? '')),
            ':filename'=>$filename,':file_size'=>strlen($binary),
        ]);
        CustomerDocumentService::event($pdo, (int)$document['id'], 'downloaded_public', null, '', '', ['filename'=>$filename]);
        self::output($filename, $binary, $mime, false);
    }

    private function publicDocument(PDO $pdo): array
    {
        CustomerDocumentService::requireReady($pdo);
        $token = trim((string)($_GET['token'] ?? ''));
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            http_response_code(404); exit('Dokumentlink nicht gültig.');
        }
        $stmt = $pdo->prepare('SELECT d.*,c.name customer_name,cc.first_name contact_first_name,cc.last_name contact_last_name
            FROM customer_documents d JOIN customers c ON c.id=d.customer_id LEFT JOIN customer_contacts cc ON cc.id=d.customer_contact_id
            WHERE d.public_token=:token AND d.public_enabled=1 AND d.status="released" LIMIT 1');
        $stmt->execute([':token'=>$token]);
        $document = $stmt->fetch();
        if (!$document) { http_response_code(404); exit('Dokumentlink nicht gültig oder widerrufen.'); }
        return $document;
    }

    private function notifyInternalUsers(PDO $pdo, array $userIds, array $document, string $subject, string $message, bool $includeApprovalDetails = false): void
    {
        $placeholders = implode(',', array_fill(0, count($userIds), '?'));
        $stmt = $pdo->prepare('SELECT id,name,email FROM users WHERE id IN ('.$placeholders.') AND status="active"');
        $stmt->execute($userIds);
        [$fromEmail, $fromName, $replyTo] = \App\Services\PublicRequestMailService::senderContext();
        $adminUrl = CustomerDocumentService::systemUrl('/system/documents/show?id='.(int)$document['id']);
        $approvalDetailsHtml = '';
        if ($includeApprovalDetails) {
            $contactName = trim(implode(' ', array_filter([
                trim((string)($document['contact_title'] ?? '')),
                trim((string)($document['contact_first_name'] ?? '')),
                trim((string)($document['contact_last_name'] ?? '')),
            ])));
            $offerReference = implode(' · ', array_filter([
                trim((string)($document['offer_number'] ?? '')),
                trim((string)($document['offer_title'] ?? '')),
            ]));
            $documentDate = trim((string)($document['document_date'] ?? ''));
            $documentDateLabel = $documentDate !== '' && strtotime($documentDate) !== false
                ? date('d.m.Y', strtotime($documentDate))
                : '—';
            $approvalDetails = [
                'Kundenname'=>(string)($document['customer_name'] ?? ''),
                'Ansprechpartner'=>$contactName,
                'Interner Titel'=>(string)($document['title'] ?? ''),
                'Betreff'=>(string)($document['subject'] ?? ''),
                'Bezug zu Angebot'=>$offerReference,
                'Datum'=>$documentDateLabel,
                'Freigaberegel'=>(string)($document['approval_mode'] ?? 'all') === 'any'
                    ? 'Eine Freigabe reicht (1 von X)'
                    : 'Alle müssen freigeben (X von X)',
            ];
            $approvalDetailsHtml = '<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;max-width:680px;border-collapse:collapse;margin:20px 0;border:1px solid #dfe5ec;border-radius:8px">';
            foreach ($approvalDetails as $label=>$value) {
                $displayValue = trim($value) !== '' ? $value : '—';
                $approvalDetailsHtml .= '<tr><th scope="row" style="width:180px;padding:9px 12px;text-align:left;vertical-align:top;border-bottom:1px solid #e8edf2;background:#f6f8fa;font-size:13px">'.e($label).'</th>'
                    .'<td style="padding:9px 12px;vertical-align:top;border-bottom:1px solid #e8edf2;font-size:13px">'.e($displayValue).'</td></tr>';
            }
            $approvalDetailsHtml .= '</table>';
        }
        foreach ($stmt->fetchAll() as $user) {
            $to = trim((string)$user['email']);
            if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { continue; }
            $html = '<div style="font-family:Montserrat,Arial,sans-serif"><p>'.nl2br(e($message)).'</p>'.$approvalDetailsHtml
                .'<p><a href="'.e($adminUrl).'">Dokument im System öffnen</a></p><p>'.e((string)$document['document_number']).'</p></div>';
            if (!\App\Services\MailDeliveryService::attachments($to, $subject, $html, $fromEmail, $fromName, $replyTo, [], '', '', true)) {
                throw new RuntimeException('Interne Nachricht an '.$to.' konnte nicht versendet werden.');
            }
        }
    }

    private function safeReferrer(string $referrer): ?string
    {
        $referrer = trim($referrer);
        if ($referrer === '') {
            return null;
        }
        $parts = parse_url($referrer);
        if (!is_array($parts)) {
            return null;
        }
        $safe = '';
        if (!empty($parts['scheme']) && !empty($parts['host'])) {
            $safe = $parts['scheme'].'://'.$parts['host'];
        }
        $safe .= (string)($parts['path'] ?? '');
        return substr($safe, 0, 1000) ?: null;
    }

    private static function output(string $filename, string $binary, string $mime, bool $inline): never
    {
        $safe = preg_replace('/[^A-Za-z0-9._-]+/', '_', $filename) ?: 'dokument';
        header('Content-Type: '.$mime);
        header('Content-Length: '.strlen($binary));
        header('Content-Disposition: '.($inline ? 'inline' : 'attachment').'; filename="'.$safe.'"; filename*=UTF-8\'\''.rawurlencode($filename));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, no-cache, must-revalidate');
        echo $binary;
        exit;
    }
}
