<?php

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use PDO;
use RuntimeException;
use Throwable;
use App\Services\CustomerContactAddressBookService;
use App\Services\CustomerContactIntroductionService;

final class CustomerContactController extends AbstractController
{
    public function introduction(): string
    {
        return (new CustomerContactIntroductionService())->handle();
    }

    public function addressBook(): string
    {
        \require_login();
        Auth::requirePermission('customers.view');

        $addressBook = [
            'is_field_sales' => false,
            'eligible_customer_ids' => [],
            'available' => false,
            'connected' => false,
            'connection' => null,
            'statuses' => [],
            'queue_summary' => ['pending' => 0, 'failed' => 0],
        ];
        $loadErrorReference = '';
        $adminQueue = null;
        try {
            $service = new CustomerContactAddressBookService();
            $addressBook = $service->listContext([], (int)\current_user_id());
            if (\current_user_is_superadmin()) {
                $adminQueue = $service->queueOverview(50);
                $adminQueue['cron'] = \App\Services\CronStatusService::read(\App\Core\Database::optionalPdo(), 'customer_contact_address_book_queue');
                $adminQueue['reconciliation_cron'] = \App\Services\CronStatusService::read(\App\Core\Database::optionalPdo(), 'customer_contact_address_book_reconciliation');
            }
        } catch (Throwable $e) {
            $loadErrorReference = $this->errorReference('CUSTOMER-CONTACT-ADDRESS-BOOK-STATUS');
            error_log('['.$loadErrorReference.'] Customer contact address book status failed: '.$e->getMessage());
        }

        return $this->render('customer-contacts/address-book', [
            'addressBook' => $addressBook,
            'adminQueue' => $adminQueue,
            'loadErrorReference' => $loadErrorReference,
        ]);
    }

    public function addressBookQueueCron(): never
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        $expected = \App\Services\CronAccessService::key(\App\Core\Database::pdo());
        $provided = \App\Services\CronAccessService::provided($_GET, $_SERVER);
        if ($expected === '') {
            http_response_code(503);
            echo $this->json(['ok' => false, 'error' => 'cron_key_not_configured'], 503);
            exit;
        }
        if ($provided === '' || !hash_equals($expected, $provided)) {
            http_response_code(403);
            echo $this->json(['ok' => false, 'error' => 'forbidden'], 403);
            exit;
        }

        try {
            $limit = max(1, min(100, (int)($_GET['limit'] ?? 25)));
            $service = new CustomerContactAddressBookService();
            $reconciliation = null;
            $lastReconciliation = \App\Services\CronStatusService::read(\App\Core\Database::optionalPdo(), 'customer_contact_address_book_reconciliation');
            $lastReconciliationAt = strtotime((string)($lastReconciliation['recorded_at'] ?? '')) ?: 0;
            $continueReconciliation = !empty($lastReconciliation['has_more']);
            if ($continueReconciliation || $lastReconciliationAt <= time() - 900) {
                try {
                    $afterContactId = $continueReconciliation ? (int)($lastReconciliation['next_contact_id'] ?? 0) : 0;
                    $reconciliation = $service->reconcileAssignedContacts(250, $afterContactId);
                    \App\Services\CronStatusService::record(\App\Core\Database::pdo(), 'customer_contact_address_book_reconciliation', ['status' => 'ok'] + $reconciliation);
                } catch (Throwable $e) {
                    \App\Services\CronStatusService::record(\App\Core\Database::pdo(), 'customer_contact_address_book_reconciliation', [
                        'status' => 'error',
                        'error' => mb_substr($e->getMessage(), 0, 500, 'UTF-8'),
                    ]);
                    error_log('Customer contact address book reconciliation failed: '.$e->getMessage());
                }
            }
            $result = $service->processQueue($limit);
            \App\Services\CronStatusService::record(\App\Core\Database::pdo(), 'customer_contact_address_book_queue', ['status' => 'ok'] + $result);
            echo $this->json(['ok' => true, 'result' => $result, 'reconciliation' => $reconciliation, 'time' => date('c')]);
        } catch (Throwable $e) {
            $reference = $this->errorReference('CUSTOMER-CONTACT-ADDRESS-BOOK-QUEUE');
            error_log('['.$reference.'] Customer contact address book queue failed: '.$e->getMessage());
            \App\Services\CronStatusService::record(\App\Core\Database::pdo(), 'customer_contact_address_book_queue', [
                'status' => 'error',
                'error' => mb_substr($e->getMessage(), 0, 500, 'UTF-8'),
                'reference' => $reference,
            ]);
            echo $this->json(['ok' => false, 'error' => 'queue_failed', 'reference' => $reference], 500);
        }
        exit;
    }

    public function index(): string
    {
        if($m=\App\Tenancy\CustomerTenantGuard::denied((($_SERVER['REQUEST_METHOD']??'GET')==='POST')?'action.customers.contacts.edit':'action.customers.view')){http_response_code(403);return \e($m);}
        \require_login();
        Auth::requirePermission('customers.view');
        $pdo = Database::pdo();
        \App\Services\CustomerContactSchemaService::ensure($pdo);

        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'customers') || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'customer_contacts')) {
            return $this->render('customer-contacts/index', $this->viewData([
                'tablesUnavailable' => true,
            ]));
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $this->create($pdo);
        }

        try {
            $contactColumns = \App\Core\DatabaseSchema::cachedColumns($pdo, 'customer_contacts', true);
            $customerColumns = \App\Core\DatabaseSchema::cachedColumns($pdo, 'customers');
            $contactTotal = (int)($pdo->query('SELECT COUNT(*) FROM customer_contacts')->fetchColumn() ?: 0);
            $pagination = \App\Services\PaginationService::state($_GET, $contactTotal, 25);

            $customerNumberSelect = isset($customerColumns['main_customer_number']) ? 'c.main_customer_number' : "''";
            $customerCitySelect = isset($customerColumns['city']) ? 'c.city' : "''";
            $orderParts = [];
            if (isset($contactColumns['last_name'], $contactColumns['function_label'])) { $orderParts[] = "COALESCE(NULLIF(cc.last_name, ''), cc.function_label)"; }
            elseif (isset($contactColumns['last_name'])) { $orderParts[] = 'cc.last_name'; }
            if (isset($contactColumns['first_name'])) { $orderParts[] = 'cc.first_name'; }
            $orderParts[] = 'c.name';
            $orderParts[] = 'cc.id';

            $sql = 'SELECT cc.*, c.name AS customer_name, '.$customerNumberSelect.' AS main_customer_number, '.$customerCitySelect.' AS customer_city'
                .' FROM customer_contacts cc LEFT JOIN customers c ON c.id = cc.customer_id'
                .' ORDER BY '.implode(', ', $orderParts)
                .' LIMIT '.(int)$pagination['per_page'].' OFFSET '.(int)$pagination['offset'];
            $contacts = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $addressBookContext = $this->viewData()['addressBookContext'];
            try {
                $addressBookContext = (new CustomerContactAddressBookService())->listContext(
                    array_map(static fn(array $row): int => (int)($row['id'] ?? 0), $contacts),
                    (int)\current_user_id()
                );
            } catch (Throwable $e) {
                error_log('Customer contact address book list context failed: '.$e->getMessage());
            }

            return $this->render('customer-contacts/index', $this->viewData([
                'contactTotal' => $contactTotal,
                'pagination' => $pagination,
                'contacts' => $contacts,
                'addressBookContext' => $addressBookContext,
            ]));
        } catch (Throwable $e) {
            $reference = $this->errorReference('CUSTOMER-CONTACTS');
            error_log('['.$reference.'] Customer contacts page failed: '.$e->getMessage());

            return $this->render('customer-contacts/index', $this->viewData([
                'loadErrorReference' => $reference,
            ]));
        }
    }

    public function createPage(): string
    {
        if($m=\App\Tenancy\CustomerTenantGuard::denied('action.customers.contacts.edit')){http_response_code(403);return \e($m);}
        \require_login();
        Auth::requirePermission('customers.edit');
        $pdo = Database::pdo();
        \App\Services\CustomerContactSchemaService::ensure($pdo);
        $tablesUnavailable = !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'customers')
            || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'customer_contacts');

        if (!$tablesUnavailable && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $this->create($pdo);
        }

        return $this->render('customer-contacts/create', [
            'tablesUnavailable' => $tablesUnavailable,
            'error' => (string)($_GET['error'] ?? ''),
            'contactColumns' => $tablesUnavailable ? [] : \App\Core\DatabaseSchema::cachedColumns($pdo, 'customer_contacts'),
        ]);
    }

    public function edit(): string
    {
        if($m=\App\Tenancy\CustomerTenantGuard::denied('action.customers.contacts.edit')){http_response_code(403);return \e($m);}
        \require_login();
        Auth::requirePermission('customers.edit');

        $pdo = Database::pdo();
        \App\Services\CustomerContactSchemaService::ensure($pdo);
        $customerId = (int)($_GET['customer_id'] ?? $_POST['customer_id'] ?? 0);
        $id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

        if ($customerId <= 0) {
            $this->redirect('/system/customers?contact_error=missing_customer');
        }

        $customerStmt = $pdo->prepare('SELECT id, name, main_customer_number FROM customers WHERE id=:id LIMIT 1');
        $customerStmt->execute([':id' => $customerId]);
        $customer = $customerStmt->fetch(PDO::FETCH_ASSOC);
        if (!$customer) {
            $this->redirect('/system/customers?contact_error=customer_not_found');
        }

        $contact = [
            'salutation' => '',
            'title' => '',
            'first_name' => '',
            'last_name' => '',
            'position' => '',
            'department' => '',
            'email' => '',
            'phone' => '',
            'mobile' => '',
            'birthday' => '',
            'is_primary' => 0,
            'is_offer_contact' => 0,
            'is_invoice_contact' => 0,
            'is_operations_contact' => 0,
            'note' => '',
            'cas_notes' => '',
            'status' => 'active',
        ] + \App\Services\CustomerContactAdditionalFields::defaults() + [
            \App\Services\CustomerContactFunctionMailbox::FLAG => 0,
            \App\Services\CustomerContactFunctionMailbox::LABEL => '',
        ];

        if ($id > 0) {
            $stmt = $pdo->prepare('SELECT * FROM customer_contacts WHERE id=:id AND customer_id=:customer_id LIMIT 1');
            $stmt->execute([':id' => $id, ':customer_id' => $customerId]);
            $storedContact = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$storedContact) {
                $this->redirect('/system/customers/show?id='.$customerId.'&contact_error=not_found#customer-tab-panel-contacts');
            }
            $contact = array_replace($contact, $storedContact);
        }

        // „Übernehmen“ aus den Systemansprechpartnern (Adresspool Paket 3, P3-2/P3-4): vorbefüllen, beim Speichern verknüpfen.
        $sourceLinks = new \App\Services\CustomerSourceLinks($pdo);
        $sourceContactId = (int)($_GET['source_contact'] ?? $_POST['source_contact'] ?? 0);
        $sourceContact = null;
        if ($sourceContactId > 0 && $sourceLinks->ready()) {
            $sourceContact = $sourceLinks->contact($sourceContactId, $customerId, $sourceLinks->visibleTenants((int)\current_user_id()));
            if ($sourceContact === null) {
                $this->redirect('/system/customers/show?id='.$customerId.'&contact_error=source_not_found#customer-tab-contacts');
            }
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
                $contact = $sourceLinks->prefillContact($contact, $sourceContact, $customerId, $id <= 0);
            }
        }
        $sourceContactId = $sourceContact !== null ? $sourceContactId : 0;

        $addressBook = [
            'available' => false,
            'connected' => false,
            'connection' => null,
            'mapping' => null,
            'queue' => null,
            'synced_at' => '',
            'sync_state' => 'not_synced',
            'eligible' => false,
        ];
        if ($id > 0) {
            try {
                $addressBook = (new CustomerContactAddressBookService())->status($id, (int)\current_user_id());
            } catch (Throwable $e) {
                error_log('Customer contact address book status failed: '.$e->getMessage());
            }
        }

        $errors = [];
        $saveErrorReference = '';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            $salutation = strtolower(trim((string)($_POST['salutation'] ?? '')));
            $status = strtolower(trim((string)($_POST['status'] ?? 'active')));
            $birthdayInput = trim((string)($_POST['birthday'] ?? ''));
            $birthday = $this->normalizeBirthday($birthdayInput);
            $contact = array_replace($contact, [
                'salutation' => in_array($salutation, ['frau', 'herr', 'divers', 'firma'], true) ? $salutation : '',
                'title' => trim((string)($_POST['title'] ?? '')),
                'first_name' => trim((string)($_POST['first_name'] ?? '')),
                'last_name' => trim((string)($_POST['last_name'] ?? '')),
                'position' => trim((string)($_POST['position'] ?? '')),
                'department' => trim((string)($_POST['department'] ?? '')),
                'email' => trim((string)($_POST['email'] ?? '')),
                'phone' => trim((string)($_POST['phone'] ?? '')),
                'mobile' => trim((string)($_POST['mobile'] ?? '')),
                'birthday' => $birthday ?? '',
                'is_primary' => isset($_POST['is_primary']) ? 1 : 0,
                'is_offer_contact' => isset($_POST['is_offer_contact']) ? 1 : 0,
                'is_invoice_contact' => isset($_POST['is_invoice_contact']) ? 1 : 0,
                'is_operations_contact' => isset($_POST['is_operations_contact']) ? 1 : 0,
                'note' => trim((string)($_POST['note'] ?? '')),
                'cas_notes' => \App\Services\CustomerProfileService::casNotes($_POST['cas_notes'] ?? ''),
                'status' => in_array($status, ['active', 'inactive', 'archived'], true) ? $status : 'active',
            ]);
            $additionalValues = \App\Services\CustomerContactAdditionalFields::fromPost($_POST);
            $contact = array_replace($contact, $additionalValues);
            // Funktionspostfach (Nutzerauftrag 19.11.2026, Migration 522): Bezeichnung statt Anrede/Name als Pflicht.
            $functionMailboxAvailable = \App\Services\CustomerContactFunctionMailbox::available($pdo);
            $functionValues = \App\Services\CustomerContactFunctionMailbox::fromPost($functionMailboxAvailable ? $_POST : []);
            $contact = array_replace($contact, $functionValues);

            if ((int)$functionValues[\App\Services\CustomerContactFunctionMailbox::FLAG] === 1) {
                if ($functionValues[\App\Services\CustomerContactFunctionMailbox::LABEL] === '') {
                    $errors[] = \App\Services\CustomerContactFunctionMailbox::LABEL_ERROR;
                }
            } elseif ($contact['salutation'] === '' || $contact['last_name'] === '') {
                $errors[] = 'Anrede und Nachname sind Pflichtfelder.';
            }
            if (!filter_var($contact['email'], FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Bitte eine gültige E-Mail-Adresse eintragen.';
            }
            if ($birthdayInput !== '' && $birthday === null) {
                $errors[] = 'Bitte ein gültiges Geburtsdatum eintragen.';
            }
            $errors = array_merge($errors, \App\Services\CustomerContactAdditionalFields::errors($pdo, $customerId, $additionalValues));

            if (!$errors) {
                $params = [
                    ':customer_id' => $customerId,
                    ':salutation' => $contact['salutation'],
                    ':title' => $contact['title'],
                    ':first_name' => $contact['first_name'],
                    ':last_name' => $contact['last_name'],
                    ':position' => $contact['position'],
                    ':department' => $contact['department'],
                    ':email' => $contact['email'],
                    ':phone' => $contact['phone'],
                    ':mobile' => $contact['mobile'],
                    ':birthday' => $birthday,
                    ':is_primary' => $contact['is_primary'],
                    ':is_offer_contact' => $contact['is_offer_contact'],
                    ':is_invoice_contact' => $contact['is_invoice_contact'],
                    ':is_operations_contact' => $contact['is_operations_contact'],
                    ':note' => $contact['note'],
                    ':cas_notes' => $contact['cas_notes'],
                    ':status' => $contact['status'],
                    ':updated_by' => \current_user_id(),
                ];
                $additionalSet = '';
                $additionalInsertColumns = '';
                $additionalInsertValues = '';
                foreach (\App\Services\CustomerContactAdditionalFields::storable($pdo, $additionalValues) + \App\Services\CustomerContactFunctionMailbox::storable($pdo, $functionValues) as $column => $value) {
                    $params[':add_'.$column] = $value;
                    $additionalSet .= ', `'.$column.'`=:add_'.$column;
                    $additionalInsertColumns .= ', `'.$column.'`';
                    $additionalInsertValues .= ', :add_'.$column;
                }

                try {
                    $contactBefore = $id > 0 ? \App\Services\CustomerMasterAudit::snapshot($pdo, 'contact', $id) : null;
                    if ($id > 0) {
                        $params[':id'] = $id;
                        $stmt = $pdo->prepare('UPDATE customer_contacts SET salutation=:salutation, title=:title, first_name=:first_name, last_name=:last_name, position=:position, department=:department, email=:email, phone=:phone, mobile=:mobile, birthday=:birthday, is_primary=:is_primary, is_offer_contact=:is_offer_contact, is_invoice_contact=:is_invoice_contact, is_operations_contact=:is_operations_contact, note=:note, cas_notes=:cas_notes, status=:status'.$additionalSet.', updated_by=:updated_by, updated_at=NOW() WHERE id=:id AND customer_id=:customer_id');
                    } else {
                        $params[':created_by'] = \current_user_id();
                        $stmt = $pdo->prepare('INSERT INTO customer_contacts (customer_id, salutation, title, first_name, last_name, position, department, email, phone, mobile, birthday, is_primary, is_offer_contact, is_invoice_contact, is_operations_contact, note, cas_notes, status'.$additionalInsertColumns.', created_by, updated_by, created_at, updated_at) VALUES (:customer_id, :salutation, :title, :first_name, :last_name, :position, :department, :email, :phone, :mobile, :birthday, :is_primary, :is_offer_contact, :is_invoice_contact, :is_operations_contact, :note, :cas_notes, :status'.$additionalInsertValues.', :created_by, :updated_by, NOW(), NOW())');
                    }
                    $stmt->execute($params);
                    $savedContactId = $id > 0 ? $id : $this->customerContactInsertId($pdo);
                    if ($sourceContactId > 0) $sourceLinks->linkContact($sourceContactId, $customerId, $savedContactId, (int)\current_user_id());
                    if ($id > 0) \App\Services\CustomerMasterAudit::updated($pdo, 'contact', $id, (int)$customerId, \current_user_id(), $contactBefore);
                    else \App\Services\CustomerMasterAudit::created($pdo, 'contact', $savedContactId, (int)$customerId, \current_user_id());
                    $this->syncAddressBookAutomatically($savedContactId);
                    $this->redirect('/system/customers/show?id='.$customerId.'&saved=1#customer-tab-panel-contacts');
                } catch (Throwable $e) {
                    $saveErrorReference = $this->errorReference('CUSTOMER-CONTACT-EDIT');
                    error_log('['.$saveErrorReference.'] Customer contact save failed: '.$e->getMessage());
                }
            }
        }

        // Abweichungen aus Translogica (Nutzerentscheidung 20.11.2026): offene, noch bestehende Abweichungen der sichtbaren Mandanten.
        $tlDifferences = [];
        if ($id > 0) {
            try {
                $tlService = new \App\Services\TranslogicaContactDifferences($pdo);
                if ($tlService->available()) {
                    $stored = $pdo->prepare('SELECT * FROM customer_contacts WHERE id=:id AND customer_id=:customer_id LIMIT 1');
                    $stored->execute([':id' => $id, ':customer_id' => $customerId]);
                    $tlDifferences = $tlService->open($stored->fetch(PDO::FETCH_ASSOC) ?: [], $tlService->visibleTenants((int)\current_user_id()));
                }
            } catch (Throwable $e) {
                error_log('Translogica contact differences failed for contact '.$id.': '.$e->getMessage());
            }
        }
        return $this->render('customer-contacts/edit', [
            'tlDifferences' => $tlDifferences,
            'sourceContactId' => $sourceContactId,
            'customer' => $customer,
            'customerId' => $customerId,
            'contactId' => $id,
            'contact' => $contact,
            'errors' => $errors,
            'saveErrorReference' => $saveErrorReference,
            'addressBook' => $addressBook,
            'branchOptions' => \App\Services\CustomerContactAdditionalFields::branchOptions($pdo, $customerId, isset($contact['customer_address_id']) ? (int)$contact['customer_address_id'] : null),
            'contactColumns' => \App\Core\DatabaseSchema::cachedColumns($pdo, 'customer_contacts'),
        ]);
    }

    /**
     * „Übernehmen / Ablehnen“ einer Abweichung aus Translogica (Nutzerentscheidung 20.11.2026). Gleiche Berechtigung wie die
     * Bearbeitung des Ansprechpartners; Rücksprung auf die Bearbeiten-Seite.
     */
    public function tlDifference(): never
    {
        if($m=\App\Tenancy\CustomerTenantGuard::denied('action.customers.contacts.edit')){http_response_code(403);exit(\e($m));}
        \require_login();
        Auth::requirePermission('customers.edit');
        \csrf_check();
        $customerId = (int)($_POST['customer_id'] ?? 0);
        $contactId = (int)($_POST['id'] ?? 0);
        [$decision, $differenceId] = array_pad(explode(':', (string)($_POST['tl_difference'] ?? ''), 2), 2, '');
        $returnUrl = '/system/customer-contact/edit?customer_id='.$customerId.'&id='.$contactId;
        if ($customerId <= 0 || $contactId <= 0 || (int)$differenceId <= 0) {
            $this->redirect('/system/customers?contact_error=missing_customer');
        }
        $pdo = Database::pdo();
        $service = new \App\Services\TranslogicaContactDifferences($pdo);
        $actor = (int)\current_user_id();
        try {
            $result = $service->decide((int)$differenceId, $contactId, $customerId, $decision, $actor, $service->visibleTenants($actor));
        } catch (RuntimeException $e) {
            $_SESSION['contact_tl_difference_error'] = $e->getMessage();
            $this->redirect($returnUrl.'&tl_difference=error#contactTlDifferences');
        }
        if ($result['changed']) $this->syncAddressBookAutomatically($contactId);
        $this->redirect($returnUrl.'&tl_difference='.($decision === 'accept' ? 'accepted' : 'rejected').'#contactTlDifferences');
    }

    public function syncAddressBook(): never
    {
        \require_login();
        Auth::requirePermission('customers.view');
        \csrf_check();

        $contactId = (int)($_POST['id'] ?? 0);
        $customerId = (int)($_POST['customer_id'] ?? 0);
        $returnTo = (string)($_POST['return_to'] ?? 'edit');
        $returnUrl = $returnTo === 'list'
            ? '/system/customer-contacts'
            : '/system/customer-contact/edit?customer_id='.$customerId.'&id='.$contactId;
        if ($contactId <= 0 || $customerId <= 0) {
            $this->redirect('/system/customer-contacts?address_book_error=missing_contact');
        }

        try {
            (new CustomerContactAddressBookService())->enqueue($contactId, (int)\current_user_id());
            $this->redirect($returnUrl.(str_contains($returnUrl, '?') ? '&' : '?').'address_book_queued=1');
        } catch (Throwable $e) {
            $reference = $this->errorReference('CUSTOMER-CONTACT-ADDRESS-BOOK');
            error_log('['.$reference.'] Customer contact address book sync failed: '.$e->getMessage());
            $this->redirect($returnUrl.(str_contains($returnUrl, '?') ? '&' : '?').'address_book_error=1&ref='.rawurlencode($reference));
        }
    }

    public function syncAllAddressBook(): never
    {
        \require_login();
        Auth::requirePermission('customers.view');
        \csrf_check();

        $returnUrl = (string)($_POST['return_to'] ?? '') === 'address_book'
            ? '/system/address-book-sync'
            : '/system/customer-contacts';
        try {
            $result = (new CustomerContactAddressBookService())->syncAllForUser((int)\current_user_id());
            $this->redirect($returnUrl.'?address_book_bulk_queued=1'
                .'&total='.(int)$result['total']
                .'&queued='.(int)$result['queued']
                .'&failed='.(int)$result['failed']);
        } catch (Throwable $e) {
            $reference = $this->errorReference('CUSTOMER-CONTACT-ADDRESS-BOOK-BULK');
            error_log('['.$reference.'] Customer contact bulk address book sync failed: '.$e->getMessage());
            $reason = mb_substr(trim($e->getMessage()), 0, 500, 'UTF-8');
            $this->redirect($returnUrl.'?address_book_error=1&ref='.rawurlencode($reference).'&reason='.rawurlencode($reason));
        }
    }

    public function processAddressBookQueue(): never
    {
        \require_login();
        if (!\current_user_is_superadmin()) {
            http_response_code(403);
            exit('Die Queue-Verarbeitung ist ausschließlich für Superadmins verfügbar.');
        }
        \csrf_check();

        try {
            $result = (new CustomerContactAddressBookService())->processQueue(100);
            \App\Services\CronStatusService::record(\App\Core\Database::pdo(), 'customer_contact_address_book_queue', ['status' => 'manual'] + $result);
            $this->redirect('/system/address-book-sync?queue_processed=1'
                .'&processed='.(int)$result['processed']
                .'&synced='.(int)$result['synced']
                .'&failed='.(int)$result['failed']
                .'&pending='.(int)$result['pending']);
        } catch (Throwable $e) {
            $reference = $this->errorReference('CUSTOMER-CONTACT-ADDRESS-BOOK-MANUAL-QUEUE');
            error_log('['.$reference.'] Manual customer contact address book queue failed: '.$e->getMessage());
            $this->redirect('/system/address-book-sync?queue_process_error=1&ref='.rawurlencode($reference));
        }
    }

    public function delete(): never
    {
        \App\Tenancy\CustomerTenantGuard::require('action.customers.delete');
        \require_login();
        Auth::requirePermission('customers.edit');
        \csrf_check();

        $pdo = Database::pdo();
        \App\Services\CustomerContactSchemaService::ensure($pdo);
        $id = (int)($_POST['id'] ?? 0);
        $customerId = (int)($_POST['customer_id'] ?? 0);
        $returnTo = (string)($_POST['return_to'] ?? 'customer');

        if ($id <= 0 || $customerId <= 0) {
            $this->redirect('/system/customer-contacts?delete_error=missing_contact');
        }

        $columns = \App\Core\DatabaseSchema::cachedColumns($pdo, 'customer_contacts', true);
        $contactSelect = ['id', 'customer_id'];
        foreach (['title', 'first_name', 'last_name', 'status'] as $optionalColumn) {
            $contactSelect[] = isset($columns[$optionalColumn]) ? '`'.$optionalColumn.'`' : "'' AS `{$optionalColumn}`";
        }
        $stmt = $pdo->prepare('SELECT '.implode(', ', $contactSelect).' FROM customer_contacts WHERE id=:id AND customer_id=:customer_id LIMIT 1');
        $stmt->execute([':id' => $id, ':customer_id' => $customerId]);
        $contact = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$contact) {
            $this->redirect($returnTo === 'list'
                ? '/system/customer-contacts?delete_error=not_found'
                : '/system/customers/show?id='.$customerId.'&contact_error=not_found#customer-tab-panel-contacts');
        }

        if ((string)($contact['status'] ?? '') !== 'archived') {
            if (!isset($columns['status'])) {
                $this->redirect($returnTo === 'list'
                    ? '/system/customer-contacts?delete_error=unsupported'
                    : '/system/customers/show?id='.$customerId.'&contact_delete_error=unsupported#customer-tab-panel-contacts');
            }

            $set = ["status='archived'"];
            foreach (array_merge(['is_primary', 'is_offer_contact', 'is_invoice_contact', 'is_operations_contact'], array_keys(\App\Services\CustomerContactAdditionalFields::FLAGS)) as $roleColumn) {
                if (isset($columns[$roleColumn])) { $set[] = '`'.$roleColumn.'`=0'; }
            }
            $params = [':id' => $id, ':customer_id' => $customerId];
            if (isset($columns['updated_by'])) {
                $set[] = 'updated_by=:updated_by';
                $params[':updated_by'] = \current_user_id();
            }
            if (isset($columns['updated_at'])) { $set[] = 'updated_at=NOW()'; }

            $contactBefore = \App\Services\CustomerMasterAudit::snapshot($pdo, 'contact', $id);
            $update = $pdo->prepare('UPDATE customer_contacts SET '.implode(', ', $set).' WHERE id=:id AND customer_id=:customer_id');
            $update->execute($params);
            \App\Services\CustomerMasterAudit::updated($pdo, 'contact', $id, (int)$customerId, \current_user_id(), $contactBefore, 'delete');
            Audit::log('customer_contact.deleted', \current_user_id(), 'customer_contact', (string)$id, [
                'customer_id' => $customerId,
                'name' => trim((string)($contact['title'] ?? '').' '.(string)($contact['first_name'] ?? '').' '.(string)($contact['last_name'] ?? '')),
                'mode' => 'archive',
            ]);
        }

        $this->redirect($returnTo === 'list'
            ? '/system/customer-contacts?deleted=1'
            : '/system/customers/show?id='.$customerId.'&contact_deleted=1#customer-tab-panel-contacts');
    }

    /** Niederlassungen eines Unternehmens für die Auswahl beim globalen Anlegen (Nutzerauftrag 19.11.2026). */
    public function branches(): string
    {
        if($m=\App\Tenancy\CustomerTenantGuard::denied('action.customers.contacts.edit')){http_response_code(403);return \e($m);}
        \require_login();
        Auth::requirePermission('customers.edit');
        try {
            $items = \App\Services\CustomerContactAdditionalFields::branchOptions(Database::pdo(), max(0, (int)($_GET['customer_id'] ?? 0)));
            return $this->json(['ok' => true, 'items' => $items]);
        } catch (Throwable $e) {
            $reference = $this->errorReference('CUSTOMER-CONTACT-BRANCHES');
            error_log('['.$reference.'] Customer contact branch options failed: '.$e->getMessage());
            return $this->json(['ok' => false, 'items' => [], 'reference' => $reference], 500);
        }
    }

    public function search(): string
    {
        if($m=\App\Tenancy\CustomerTenantGuard::denied('action.customers.view')){http_response_code(403);return \e($m);}
        \require_login();
        Auth::requirePermission('customers.view');

        try {
            $pdo = Database::pdo();
            \App\Services\CustomerContactSchemaService::ensure($pdo);
            if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'customers') || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'customer_contacts')) {
                throw new RuntimeException('Die Kunden- oder Ansprechpartner-Tabelle ist nicht verfügbar.');
            }

            $contactColumns = \App\Core\DatabaseSchema::cachedColumns($pdo, 'customer_contacts', true);
            $customerColumns = \App\Core\DatabaseSchema::cachedColumns($pdo, 'customers', true);
            $q = trim((string)($_GET['q'] ?? ''));
            $status = strtolower(trim((string)($_GET['status'] ?? 'all')));
            if (!in_array($status, ['all', 'active', 'inactive', 'archived'], true)) { $status = 'all'; }

            $allowedPerPage = [25, 50, 100];
            $perPage = (int)($_GET['per_page'] ?? 25);
            if (!in_array($perPage, $allowedPerPage, true)) { $perPage = 25; }
            $page = max(1, (int)($_GET['page'] ?? 1));

            $searchFields = [];
            foreach (['title', 'first_name', 'last_name', 'function_label', 'position', 'department', 'email', 'email_2', 'phone', 'mobile', 'phone_2', 'phone_private', 'note'] as $column) {
                if (isset($contactColumns[$column])) { $searchFields[] = "COALESCE(cc.`{$column}`, '')"; }
            }
            foreach (['name', 'main_customer_number', 'city'] as $column) {
                if (isset($customerColumns[$column])) { $searchFields[] = "COALESCE(c.`{$column}`, '')"; }
            }
            if (!$searchFields) { $searchFields[] = "COALESCE(CAST(cc.id AS CHAR), '')"; }
            $searchExpression = "CONCAT_WS(' ', ".implode(', ', $searchFields).')';

            $where = [];
            $params = [];
            foreach (preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $index => $term) {
                $placeholder = ':contact_search_'.$index;
                $where[] = $searchExpression.' LIKE '.$placeholder;
                $params[$placeholder] = '%'.$term.'%';
            }
            if ($status !== 'all' && isset($contactColumns['status'])) {
                $where[] = 'cc.status = :contact_status';
                $params[':contact_status'] = $status;
            }
            $whereSql = $where ? ' WHERE '.implode(' AND ', $where) : '';

            $countStmt = $pdo->prepare('SELECT COUNT(*) FROM customer_contacts cc LEFT JOIN customers c ON c.id = cc.customer_id'.$whereSql);
            $countStmt->execute($params);
            $total = (int)($countStmt->fetchColumn() ?: 0);
            $pages = max(1, (int)ceil($total / max(1, $perPage)));
            if ($page > $pages) { $page = $pages; }
            $offset = ($page - 1) * $perPage;

            $customerNumberSelect = isset($customerColumns['main_customer_number']) ? 'c.main_customer_number' : "''";
            $customerCitySelect = isset($customerColumns['city']) ? 'c.city' : "''";
            $orderParts = [];
            if (isset($contactColumns['last_name'], $contactColumns['function_label'])) { $orderParts[] = "COALESCE(NULLIF(cc.last_name, ''), cc.function_label)"; }
            elseif (isset($contactColumns['last_name'])) { $orderParts[] = 'cc.last_name'; }
            if (isset($contactColumns['first_name'])) { $orderParts[] = 'cc.first_name'; }
            if (isset($customerColumns['name'])) { $orderParts[] = 'c.name'; }
            $orderParts[] = 'cc.id';

            $sql = 'SELECT cc.*, c.name AS customer_name, '.$customerNumberSelect.' AS main_customer_number, '.$customerCitySelect.' AS customer_city'
                .' FROM customer_contacts cc LEFT JOIN customers c ON c.id = cc.customer_id'
                .$whereSql
                .' ORDER BY '.implode(', ', $orderParts)
                .' LIMIT '.(int)$perPage.' OFFSET '.(int)$offset;
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);

            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $syncContext = [];
            try {
                $syncContext = (new CustomerContactAddressBookService())->listContext(
                    array_map(static fn(array $row): int => (int)$row['id'], $rows),
                    (int)\current_user_id()
                );
            } catch (Throwable $e) {
                error_log('Customer contact search sync status failed: '.$e->getMessage());
            }
            $items = [];
            foreach ($rows as $row) {
                $items[] = [
                    'id' => (int)($row['id'] ?? 0),
                    'customer_id' => (int)($row['customer_id'] ?? 0),
                    'outlook_sync' => \App\Services\CustomerContactSyncStatusService::forContact($row, $syncContext),
                    'customer_name' => (string)($row['customer_name'] ?? ''),
                    'main_customer_number' => (string)($row['main_customer_number'] ?? ''),
                    'customer_city' => (string)($row['customer_city'] ?? ''),
                    'title' => (string)($row['title'] ?? ''),
                    'first_name' => (string)($row['first_name'] ?? ''),
                    'last_name' => (string)($row['last_name'] ?? ''),
                    'is_function_mailbox' => (int)($row['is_function_mailbox'] ?? 0),
                    'function_label' => (string)($row['function_label'] ?? ''),
                    'position' => (string)($row['position'] ?? ''),
                    'department' => (string)($row['department'] ?? ''),
                    'email' => (string)($row['email'] ?? ''),
                    'phone' => (string)($row['phone'] ?? ''),
                    'mobile' => (string)($row['mobile'] ?? ''),
                    'email_2' => (string)($row['email_2'] ?? ''),
                    'phone_2' => (string)($row['phone_2'] ?? ''),
                    'phone_private' => (string)($row['phone_private'] ?? ''),
                    'status' => (string)($row['status'] ?? 'active'),
                    'is_primary' => (int)($row['is_primary'] ?? 0),
                    'is_offer_contact' => (int)($row['is_offer_contact'] ?? 0),
                    'is_invoice_contact' => (int)($row['is_invoice_contact'] ?? 0),
                    'is_operations_contact' => (int)($row['is_operations_contact'] ?? 0),
                    'is_dunning_contact' => (int)($row['is_dunning_contact'] ?? 0),
                    'is_cmr_contact' => (int)($row['is_cmr_contact'] ?? 0),
                    'is_payment_advice_contact' => (int)($row['is_payment_advice_contact'] ?? 0),
                ];
            }

            return $this->json([
                'ok' => true,
                'items' => $items,
                'pagination' => [
                    'total' => $total,
                    'page' => $page,
                    'pages' => $pages,
                    'per_page' => $perPage,
                    'from' => $total > 0 ? $offset + 1 : 0,
                    'to' => min($total, $offset + $perPage),
                    'allowed' => $allowedPerPage,
                ],
            ]);
        } catch (Throwable $e) {
            $reference = $this->errorReference('CUSTOMER-CONTACT-SEARCH');
            error_log('['.$reference.'] Global customer contact search failed: '.$e->getMessage());

            return $this->json(['ok' => false, 'items' => [], 'reference' => $reference], 500);
        }
    }

    private function create(PDO $pdo): never
    {
        Auth::requirePermission('customers.edit');
        \csrf_check();

        try {
            $customerId = (int)($_POST['customer_id'] ?? 0);
            $customerStmt = $pdo->prepare('SELECT id FROM customers WHERE id=:customer_id LIMIT 1');
            $customerStmt->execute([':customer_id' => $customerId]);
            if (!$customerStmt->fetchColumn()) {
                $this->redirect('/system/customer-contact/create?error=customer');
            }

            $contactColumns = \App\Core\DatabaseSchema::cachedColumns($pdo, 'customer_contacts', true);
            $salutation = (string)($_POST['salutation'] ?? '');
            $status = (string)($_POST['status'] ?? 'active');
            $birthdayInput = trim((string)($_POST['birthday'] ?? ''));
            $birthday = $this->normalizeBirthday($birthdayInput);
            $fieldValues = [
                'customer_id' => $customerId,
                'salutation' => in_array($salutation, ['', 'frau', 'herr', 'divers', 'firma'], true) ? $salutation : '',
                'title' => trim((string)($_POST['title'] ?? '')),
                'first_name' => trim((string)($_POST['first_name'] ?? '')),
                'last_name' => trim((string)($_POST['last_name'] ?? '')),
                'position' => trim((string)($_POST['position'] ?? '')),
                'department' => trim((string)($_POST['department'] ?? '')),
                'email' => trim((string)($_POST['email'] ?? '')),
                'phone' => trim((string)($_POST['phone'] ?? '')),
                'mobile' => trim((string)($_POST['mobile'] ?? '')),
                'birthday' => $birthday,
                'is_primary' => isset($_POST['is_primary']) ? 1 : 0,
                'is_offer_contact' => isset($_POST['is_offer_contact']) ? 1 : 0,
                'is_invoice_contact' => isset($_POST['is_invoice_contact']) ? 1 : 0,
                'is_operations_contact' => isset($_POST['is_operations_contact']) ? 1 : 0,
                'note' => trim((string)($_POST['note'] ?? '')),
                'cas_notes' => \App\Services\CustomerProfileService::casNotes($_POST['cas_notes'] ?? ''),
                'status' => in_array($status, ['active', 'inactive', 'archived'], true) ? $status : 'active',
                'created_by' => \current_user_id(),
                'updated_by' => \current_user_id(),
            ];
            $additionalValues = \App\Services\CustomerContactAdditionalFields::fromPost($_POST);
            if (\App\Services\CustomerContactAdditionalFields::errors($pdo, $customerId, $additionalValues) !== []) {
                $this->redirect('/system/customer-contact/create?error=additional');
            }
            $fieldValues += \App\Services\CustomerContactAdditionalFields::storable($pdo, $additionalValues);
            // Funktionspostfach (Nutzerauftrag 19.11.2026, Migration 522).
            $functionValues = \App\Services\CustomerContactFunctionMailbox::fromPost(\App\Services\CustomerContactFunctionMailbox::available($pdo) ? $_POST : []);
            $fieldValues += \App\Services\CustomerContactFunctionMailbox::storable($pdo, $functionValues);
            if (!filter_var($fieldValues['email'], FILTER_VALIDATE_EMAIL)) {
                $this->redirect('/system/customer-contact/create?error=email_required');
            }
            if ((int)$functionValues[\App\Services\CustomerContactFunctionMailbox::FLAG] === 1) {
                if ($functionValues[\App\Services\CustomerContactFunctionMailbox::LABEL] === '') {
                    $this->redirect('/system/customer-contact/create?error=function_label');
                }
            } elseif ($fieldValues['salutation'] === '' || $fieldValues['last_name'] === '') {
                $this->redirect('/system/customer-contact/create?error=required_fields');
            }
            if ($birthdayInput !== '' && $birthday === null) {
                $this->redirect('/system/customer-contact/create?error=birthday');
            }

            $insertColumns = [];
            $insertPlaceholders = [];
            $insertParams = [];
            foreach ($fieldValues as $column => $value) {
                if (!isset($contactColumns[$column])) { continue; }
                $insertColumns[] = '`'.$column.'`';
                $placeholder = ':contact_'.$column;
                $insertPlaceholders[] = $placeholder;
                $insertParams[$placeholder] = $value;
            }
            if (isset($contactColumns['created_at'])) {
                $insertColumns[] = '`created_at`';
                $insertPlaceholders[] = 'NOW()';
            }
            if (isset($contactColumns['updated_at'])) {
                $insertColumns[] = '`updated_at`';
                $insertPlaceholders[] = 'NOW()';
            }
            if (!in_array('`customer_id`', $insertColumns, true)) {
                throw new RuntimeException('Die Spalte customer_id fehlt in customer_contacts.');
            }

            $stmt = $pdo->prepare('INSERT INTO customer_contacts ('.implode(',', $insertColumns).') VALUES ('.implode(',', $insertPlaceholders).')');
            $stmt->execute($insertParams);
            $createdContactId = $this->customerContactInsertId($pdo);
            \App\Services\CustomerMasterAudit::created($pdo, 'contact', $createdContactId, (int)($insertParams[':customer_id'] ?? 0), \current_user_id());
            $this->syncAddressBookAutomatically($createdContactId);
            $this->redirect('/system/customer-contacts?saved=1');
        } catch (Throwable $e) {
            $reference = $this->errorReference('CUSTOMER-CONTACT');
            error_log('['.$reference.'] Customer contact create failed: '.$e->getMessage());
            $this->redirect('/system/customer-contact/create?error=save&ref='.rawurlencode($reference));
        }
    }

    /** @param array<string,mixed> $overrides @return array<string,mixed> */
    private function viewData(array $overrides = []): array
    {
        return array_replace([
            'contactTotal' => 0,
            'pagination' => \App\Services\PaginationService::state($_GET, 0, 25),
            'contacts' => [],
            'error' => (string)($_GET['error'] ?? ''),
            'tablesUnavailable' => false,
            'loadErrorReference' => '',
            'addressBookContext' => [
                'is_field_sales' => false,
                'eligible_customer_ids' => [],
                'available' => false,
                'connected' => false,
                'connection' => null,
                'statuses' => [],
            ],
        ], $overrides);
    }

    /** @param array<string,mixed> $payload */
    private function json(array $payload, int $status = 200): string
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

        return (string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function errorReference(string $prefix): string
    {
        return $prefix.'-'.date('Ymd-His').'-'.substr(bin2hex(random_bytes(4)), 0, 8);
    }

    private function syncAddressBookAutomatically(int $contactId): void
    {
        if ($contactId <= 0) {
            return;
        }
        try {
            $result = (new CustomerContactAddressBookService())->syncAssignedUsers($contactId);
            if ((int)$result['skipped'] > 0) {
                error_log('Automatic customer contact address book sync skipped '.$result['skipped'].' assignment(s) for contact '.$contactId.'.');
            }
            try {
                Audit::log('customer_contact.address_book_auto_queued', \current_user_id(), 'customer_contact', (string)$contactId, $result);
            } catch (Throwable $e) {
                error_log('Automatic customer contact address book audit failed for contact '.$contactId.': '.$e->getMessage());
            }
        } catch (Throwable $e) {
            error_log('Automatic customer contact address book sync failed for contact '.$contactId.': '.$e->getMessage());
        }
    }

    private function customerContactInsertId(PDO $pdo): int
    {
        $insertId = method_exists($pdo, 'lastInsertIdForTable')
            ? $pdo->lastInsertIdForTable('customer_contacts')
            : $pdo->lastInsertId();
        $contactId = (int)$insertId;
        if ($contactId <= 0) {
            throw new RuntimeException('Die ID des angelegten Ansprechpartners konnte nicht ermittelt werden.');
        }
        return $contactId;
    }

    private function normalizeBirthday(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $matches) !== 1) {
            return null;
        }

        return checkdate((int)$matches[2], (int)$matches[3], (int)$matches[1]) ? $value : null;
    }
}
