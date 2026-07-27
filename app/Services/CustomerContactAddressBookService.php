<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use PDO;
use RuntimeException;
use Throwable;

final class CustomerContactAddressBookService
{
    /** @return array<string,mixed> */
    public function status(int $contactId, int $userId): array
    {
        $pdo = Database::pdo();
        $eligible = $this->isEligible($pdo, $contactId, $userId);

        $mapping = null;
        if ($contactId > 0 && \db_table_exists($pdo, 'customer_contact_address_book_sync')) {
            $stmt = $pdo->prepare('SELECT * FROM customer_contact_address_book_sync WHERE customer_contact_id=:contact_id AND user_id=:user_id ORDER BY synced_at DESC, id DESC LIMIT 1');
            $stmt->execute([':contact_id' => $contactId, ':user_id' => $userId]);
            $mapping = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        $connections = \wenzel_m365_profile_connections($pdo, $userId);
        $connected = null;
        $capable = null;
        $mappedConnectionId = (int)($mapping['connection_id'] ?? 0);
        foreach ($connections as $connection) {
            if ((string)($connection['connection_status'] ?? '') !== 'connected') {
                continue;
            }
            $connected ??= $connection;
            if (
                (int)($connection['id'] ?? 0) === $mappedConnectionId
                && \wenzel_m365_scope_has((string)($connection['granted_scopes'] ?? ''), 'Contacts.ReadWrite')
            ) {
                $capable = $connection;
                break;
            }
        }
        if ($capable === null) {
            foreach ($connections as $connection) {
                if (
                    (string)($connection['connection_status'] ?? '') === 'connected'
                    && \wenzel_m365_scope_has((string)($connection['granted_scopes'] ?? ''), 'Contacts.ReadWrite')
                ) {
                    $capable = $connection;
                    break;
                }
            }
        }

        $syncState = 'not_synced';
        if (!$eligible) {
            $syncState = 'not_eligible';
        } elseif ($connected === null) {
            $syncState = 'disconnected';
        } elseif ($capable === null) {
            $syncState = 'permission_missing';
        } elseif ($mapping !== null && (int)($mapping['connection_id'] ?? 0) !== (int)($capable['id'] ?? 0)) {
            $syncState = 'not_synced';
        } elseif (($mapping['last_status'] ?? '') === 'error') {
            $syncState = 'error';
        } elseif ($mapping !== null) {
            try {
                $currentHash = $this->payloadHash($this->graphPayload($this->loadContact($pdo, $contactId)));
                $syncState = hash_equals((string)($mapping['payload_hash'] ?? ''), $currentHash) ? 'current' : 'changed';
            } catch (Throwable) {
                $syncState = 'changed';
            }
        }

        return [
            'available' => $eligible && $capable !== null,
            'connected' => $connected !== null,
            'eligible' => $eligible,
            'connection' => $capable ?? $connected,
            'mapping' => $mapping,
            'synced_at' => (string)($mapping['synced_at'] ?? ''),
            'sync_state' => $syncState,
        ];
    }

    /** @return array{graph_contact_id:string,created:bool,connection_email:string} */
    public function sync(int $contactId, int $userId): array
    {
        if ($contactId <= 0 || $userId <= 0) {
            throw new RuntimeException('Ansprechpartner oder Benutzer ist ungültig.');
        }

        $pdo = Database::pdo();
        $this->ensureSchema($pdo);
        if (!$this->isEligible($pdo, $contactId, $userId)) {
            throw new RuntimeException('Der Ansprechpartner ist diesem Außendienst-Benutzer nicht zugeordnet.');
        }
        $contact = $this->loadContact($pdo, $contactId);
        $connection = $this->contactsConnection($pdo, $userId, $contactId);
        $connectionId = (int)$connection['id'];
        $payload = $this->graphPayload($contact);

        $mappingStmt = $pdo->prepare('SELECT * FROM customer_contact_address_book_sync WHERE customer_contact_id=:contact_id AND user_id=:user_id AND connection_id=:connection_id LIMIT 1');
        $mappingStmt->execute([
            ':contact_id' => $contactId,
            ':user_id' => $userId,
            ':connection_id' => $connectionId,
        ]);
        $mapping = $mappingStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        $graphContactId = trim((string)($mapping['graph_contact_id'] ?? ''));
        $created = $graphContactId === '';

        try {
            $accessToken = \wenzel_m365_mail_access_token($pdo, $userId, $connectionId);
            if ($graphContactId !== '') {
                try {
                    \wenzel_graph_request(
                        'PATCH',
                        'https://graph.microsoft.com/v1.0/me/contacts/'.rawurlencode($graphContactId),
                        $accessToken,
                        $payload
                    );
                } catch (Throwable $e) {
                    if (!$this->isMissingGraphContact($e)) {
                        throw $e;
                    }
                    $graphContactId = '';
                    $created = true;
                }
            }

            if ($graphContactId === '') {
                $createdContact = \wenzel_graph_request(
                    'POST',
                    'https://graph.microsoft.com/v1.0/me/contacts',
                    $accessToken,
                    $payload
                );
                $graphContactId = trim((string)($createdContact['id'] ?? ''));
                if ($graphContactId === '') {
                    throw new RuntimeException('Microsoft hat keine Kontakt-ID zurückgegeben.');
                }
            }
        } catch (Throwable $e) {
            $this->recordFailure($pdo, $contactId, $userId, $connectionId, $graphContactId, $e);
            throw $e;
        }

        $payloadHash = $this->payloadHash($payload);
        $save = $pdo->prepare('INSERT INTO customer_contact_address_book_sync (customer_contact_id,user_id,connection_id,graph_contact_id,payload_hash,last_status,last_error,last_attempt_at,synced_at,created_at,updated_at)
            VALUES (:contact_id,:user_id,:connection_id,:graph_contact_id,:payload_hash,"synced",NULL,NOW(),NOW(),NOW(),NOW())
            ON DUPLICATE KEY UPDATE graph_contact_id=VALUES(graph_contact_id),payload_hash=VALUES(payload_hash),last_status="synced",last_error=NULL,last_attempt_at=NOW(),synced_at=NOW(),updated_at=NOW()');
        $save->execute([
            ':contact_id' => $contactId,
            ':user_id' => $userId,
            ':connection_id' => $connectionId,
            ':graph_contact_id' => $graphContactId,
            ':payload_hash' => $payloadHash,
        ]);

        Audit::log('customer_contact.address_book_synced', $userId, 'customer_contact', (string)$contactId, [
            'connection_id' => $connectionId,
            'connection_email' => (string)($connection['microsoft_email'] ?? ''),
            'graph_contact_id' => $graphContactId,
            'created' => $created,
        ]);

        return [
            'graph_contact_id' => $graphContactId,
            'created' => $created,
            'connection_email' => (string)($connection['microsoft_email'] ?? ''),
        ];
    }

    public function syncIfAvailable(int $contactId, int $userId): bool
    {
        $status = $this->status($contactId, $userId);
        if (empty($status['available'])) {
            return false;
        }
        $this->sync($contactId, $userId);
        return true;
    }

    /** @return array{assigned:int,synced:int,failed:int} */
    public function syncAssignedUsers(int $contactId): array
    {
        $pdo = Database::pdo();
        $userIds = $this->assignedFieldSalesUserIds($pdo, $contactId);
        $result = ['assigned' => count($userIds), 'synced' => 0, 'failed' => 0];
        foreach ($userIds as $userId) {
            try {
                if ($this->syncIfAvailable($contactId, $userId)) {
                    $result['synced']++;
                }
            } catch (Throwable $e) {
                $result['failed']++;
                error_log('Assigned field sales address book sync failed for contact '.$contactId.' and user '.$userId.': '.$e->getMessage());
            }
        }
        return $result;
    }

    /** @return array{total:int,synced:int,failed:int} */
    public function syncAllForUser(int $userId): array
    {
        $pdo = Database::pdo();
        $this->ensureSchema($pdo);
        if (!$this->isFieldSalesUser($pdo, $userId)) {
            throw new RuntimeException('Die Sammelsynchronisierung ist nur für Außendienst-Benutzer verfügbar.');
        }

        $context = $this->listContext([], $userId);
        if (empty($context['available'])) {
            throw new RuntimeException(
                !empty($context['connected'])
                    ? 'Die Microsoft-Berechtigung Contacts.ReadWrite fehlt.'
                    : 'Es ist noch kein Microsoft-Konto verbunden.'
            );
        }
        if (!\db_column_exists('customers', 'default_sales_contact_id')) {
            return ['total' => 0, 'synced' => 0, 'failed' => 0];
        }
        $fieldSalesContactId = $this->fieldSalesContactId($pdo, $userId);
        if ($fieldSalesContactId <= 0) {
            return ['total' => 0, 'synced' => 0, 'failed' => 0];
        }

        $statusFilter = \db_column_exists('customer_contacts', 'status')
            ? ' AND cc.status="active"'
            : '';
        $stmt = $pdo->prepare('SELECT DISTINCT cc.id
            FROM customer_contacts cc
            INNER JOIN customers c ON c.id=cc.customer_id
            WHERE c.default_sales_contact_id=:sales_contact_id'.$statusFilter.'
            ORDER BY cc.id');
        $stmt->execute([':sales_contact_id' => $fieldSalesContactId]);
        $contactIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
        $result = ['total' => count($contactIds), 'synced' => 0, 'failed' => 0];

        foreach ($contactIds as $contactId) {
            try {
                $this->sync($contactId, $userId);
                $result['synced']++;
            } catch (Throwable $e) {
                $result['failed']++;
                error_log('Bulk address book sync failed for contact '.$contactId.' and user '.$userId.': '.$e->getMessage());
            }
        }

        Audit::log('customer_contact.address_book_bulk_synced', $userId, 'user', (string)$userId, $result);
        return $result;
    }

    /** @param list<int> $contactIds @return array<string,mixed> */
    public function listContext(array $contactIds, int $userId): array
    {
        $pdo = Database::pdo();
        $isFieldSales = $this->isFieldSalesUser($pdo, $userId);
        $eligibleCustomerIds = [];
        if (
            $isFieldSales
            && \db_column_exists('customers', 'default_sales_contact_id')
        ) {
            $fieldSalesContactId = $this->fieldSalesContactId($pdo, $userId);
            $stmt = $pdo->prepare('SELECT c.id
                FROM customers c
                WHERE c.default_sales_contact_id=:sales_contact_id');
            $stmt->execute([':sales_contact_id' => $fieldSalesContactId]);
            $eligibleCustomerIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
        }

        $connections = \wenzel_m365_profile_connections($pdo, $userId);
        $connected = null;
        $capable = null;
        foreach ($connections as $connection) {
            if ((string)($connection['connection_status'] ?? '') !== 'connected') {
                continue;
            }
            $connected ??= $connection;
            if (\wenzel_m365_scope_has((string)($connection['granted_scopes'] ?? ''), 'Contacts.ReadWrite')) {
                $capable = $connection;
                break;
            }
        }

        $statuses = [];
        $contactIds = array_values(array_unique(array_filter(array_map('intval', $contactIds), static fn(int $id): bool => $id > 0)));
        if ($contactIds && \db_table_exists($pdo, 'customer_contact_address_book_sync')) {
            $placeholders = implode(',', array_fill(0, count($contactIds), '?'));
            $stmt = $pdo->prepare('SELECT customer_contact_id,last_status,synced_at,last_attempt_at FROM customer_contact_address_book_sync WHERE user_id=? AND customer_contact_id IN ('.$placeholders.') ORDER BY id');
            $stmt->execute(array_merge([$userId], $contactIds));
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $statuses[(int)$row['customer_contact_id']] = $row;
            }
        }

        return [
            'is_field_sales' => $isFieldSales,
            'eligible_customer_ids' => $eligibleCustomerIds,
            'available' => $isFieldSales && $capable !== null,
            'connected' => $connected !== null,
            'connection' => $capable ?? $connected,
            'statuses' => $statuses,
        ];
    }

    private function ensureSchema(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS customer_contact_address_book_sync (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            customer_contact_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            connection_id BIGINT UNSIGNED NOT NULL,
            graph_contact_id VARCHAR(255) NOT NULL DEFAULT '',
            payload_hash CHAR(64) NOT NULL DEFAULT '',
            last_status VARCHAR(30) NOT NULL DEFAULT 'never',
            last_error TEXT NULL,
            last_attempt_at DATETIME NULL,
            synced_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_contact_address_book_target (customer_contact_id,user_id,connection_id),
            KEY idx_contact_address_book_user (user_id,synced_at),
            KEY idx_contact_address_book_connection (connection_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $columns = \db_table_columns($pdo, 'customer_contact_address_book_sync', true);
        foreach ([
            'last_status' => "VARCHAR(30) NOT NULL DEFAULT 'never' AFTER payload_hash",
            'last_error' => 'TEXT NULL AFTER last_status',
            'last_attempt_at' => 'DATETIME NULL AFTER last_error',
        ] as $column => $definition) {
            if (!isset($columns[$column])) {
                $pdo->exec('ALTER TABLE customer_contact_address_book_sync ADD COLUMN `'.$column.'` '.$definition);
            }
        }
    }

    private function recordFailure(PDO $pdo, int $contactId, int $userId, int $connectionId, string $graphContactId, Throwable $e): void
    {
        try {
            $save = $pdo->prepare('INSERT INTO customer_contact_address_book_sync (customer_contact_id,user_id,connection_id,graph_contact_id,payload_hash,last_status,last_error,last_attempt_at,created_at,updated_at)
                VALUES (:contact_id,:user_id,:connection_id,:graph_contact_id,"","error",:last_error,NOW(),NOW(),NOW())
                ON DUPLICATE KEY UPDATE graph_contact_id=IF(VALUES(graph_contact_id)<>"",VALUES(graph_contact_id),graph_contact_id),last_status="error",last_error=VALUES(last_error),last_attempt_at=NOW(),updated_at=NOW()');
            $save->execute([
                ':contact_id' => $contactId,
                ':user_id' => $userId,
                ':connection_id' => $connectionId,
                ':graph_contact_id' => $graphContactId,
                ':last_error' => mb_substr($e->getMessage(), 0, 2000),
            ]);
        } catch (Throwable $loggingError) {
            error_log('Customer contact address book failure status could not be stored: '.$loggingError->getMessage());
        }
    }

    private function isEligible(PDO $pdo, int $contactId, int $userId): bool
    {
        if ($contactId <= 0 || $userId <= 0 || !$this->isFieldSalesUser($pdo, $userId)) {
            return false;
        }
        if (!\db_column_exists('customers', 'default_sales_contact_id')) {
            return false;
        }
        $fieldSalesContactId = $this->fieldSalesContactId($pdo, $userId);
        if ($fieldSalesContactId <= 0) {
            return false;
        }
        $stmt = $pdo->prepare('SELECT 1
            FROM customer_contacts cc
            INNER JOIN customers c ON c.id=cc.customer_id
            WHERE cc.id=:contact_id AND c.default_sales_contact_id=:sales_contact_id
            LIMIT 1');
        $stmt->execute([':contact_id' => $contactId, ':sales_contact_id' => $fieldSalesContactId]);
        return (bool)$stmt->fetchColumn();
    }

    private function isFieldSalesUser(PDO $pdo, int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        if ($userId === (int)\current_user_id()) {
            try {
                $viewRole = Auth::viewAsRole();
                $viewRoleCode = mb_strtolower(trim((string)($viewRole['code'] ?? '')), 'UTF-8');
                $viewRoleName = mb_strtolower(trim((string)($viewRole['name'] ?? '')), 'UTF-8');
                if (
                    in_array($viewRoleCode, ['sales_external', 'sales'], true)
                    || in_array($viewRoleName, ['außendienst', 'aussendienst'], true)
                ) {
                    return true;
                }
            } catch (Throwable) {
            }
        }
        if (\db_table_exists($pdo, 'user_roles') && \db_table_exists($pdo, 'roles')) {
            $stmt = $pdo->prepare('SELECT 1
                FROM user_roles ur
                INNER JOIN roles r ON r.id=ur.role_id
                WHERE ur.user_id=:user_id
                    AND (
                        LOWER(TRIM(r.code)) IN ("sales_external","sales")
                        OR LOWER(TRIM(r.name)) IN ("außendienst","aussendienst")
                    )
                LIMIT 1');
            $stmt->execute([':user_id' => $userId]);
            if ($stmt->fetchColumn()) {
                return true;
            }
        }
        $fieldSalesContactId = $this->fieldSalesContactId($pdo, $userId);
        if ($fieldSalesContactId > 0 && \db_column_exists('wenzel_contacts', 'is_sales')) {
            $stmt = $pdo->prepare('SELECT 1 FROM wenzel_contacts WHERE id=:id AND is_sales=1 LIMIT 1');
            $stmt->execute([':id' => $fieldSalesContactId]);
            if ($stmt->fetchColumn()) {
                return true;
            }
        }

        return false;
    }

    private function fieldSalesContactId(PDO $pdo, int $userId): int
    {
        if ($userId <= 0 || !\db_table_exists($pdo, 'users') || !\db_table_exists($pdo, 'wenzel_contacts')) {
            return 0;
        }
        if (\db_column_exists('users', 'wenzel_contact_id')) {
            $stmt = $pdo->prepare('SELECT wenzel_contact_id FROM users WHERE id=:user_id LIMIT 1');
            $stmt->execute([':user_id' => $userId]);
            $linkedContactId = (int)($stmt->fetchColumn() ?: 0);
            if ($linkedContactId > 0) {
                return $linkedContactId;
            }
        }
        if (!\db_column_exists('users', 'email') || !\db_column_exists('wenzel_contacts', 'email')) {
            return 0;
        }

        $contactOrder = \db_column_exists('wenzel_contacts', 'is_sales') ? 'wc.is_sales DESC, ' : '';
        $stmt = $pdo->prepare('SELECT wc.id
            FROM users u
            INNER JOIN wenzel_contacts wc ON LOWER(TRIM(wc.email))=LOWER(TRIM(u.email))
            WHERE u.id=:user_id AND TRIM(COALESCE(u.email,""))<>""
            ORDER BY '.$contactOrder.'wc.id
            LIMIT 1');
        $stmt->execute([':user_id' => $userId]);
        return (int)($stmt->fetchColumn() ?: 0);
    }

    /** @return list<int> */
    private function assignedFieldSalesUserIds(PDO $pdo, int $contactId): array
    {
        if ($contactId <= 0 || !\db_column_exists('customers', 'default_sales_contact_id')) {
            return [];
        }
        $userLinks = [];
        if (\db_column_exists('users', 'wenzel_contact_id')) {
            $userLinks[] = 'u.wenzel_contact_id=c.default_sales_contact_id';
        }
        if (
            \db_table_exists($pdo, 'wenzel_contacts')
            && \db_column_exists('users', 'email')
            && \db_column_exists('wenzel_contacts', 'email')
        ) {
            $userLinks[] = 'EXISTS (
                SELECT 1 FROM wenzel_contacts wc
                WHERE wc.id=c.default_sales_contact_id
                    AND LOWER(TRIM(wc.email))=LOWER(TRIM(u.email))
                    AND TRIM(COALESCE(u.email,""))<>""
            )';
        }
        if ($userLinks === []) {
            return [];
        }
        $stmt = $pdo->prepare('SELECT DISTINCT u.id
            FROM customer_contacts cc
            INNER JOIN customers c ON c.id=cc.customer_id
            INNER JOIN users u ON ('.implode(' OR ', $userLinks).') AND u.status="active"
            WHERE cc.id=:contact_id
            ORDER BY u.id');
        $stmt->execute([':contact_id' => $contactId]);
        return array_values(array_filter(
            array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []),
            fn(int $userId): bool => $this->isFieldSalesUser($pdo, $userId)
        ));
    }

    /** @return array<string,mixed> */
    private function loadContact(PDO $pdo, int $contactId): array
    {
        $optionalCustomerFields = [];
        if (\db_column_exists('customers', 'website')) {
            $optionalCustomerFields[] = 'c.website AS customer_website';
        }
        if (\db_column_exists('customers', 'region_id')) {
            $optionalCustomerFields[] = 'c.region_id AS customer_region_id';
        }
        $optionalSelect = $optionalCustomerFields === [] ? '' : ', '.implode(', ', $optionalCustomerFields);

        $stmt = $pdo->prepare('SELECT cc.*, c.name AS customer_name, c.street AS customer_street, c.zip AS customer_zip,
                c.city AS customer_city, c.country_code AS customer_country_code'.$optionalSelect.'
            FROM customer_contacts cc
            INNER JOIN customers c ON c.id=cc.customer_id
            WHERE cc.id=:contact_id
            LIMIT 1');
        $stmt->execute([':contact_id' => $contactId]);
        $contact = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$contact) {
            throw new RuntimeException('Der Ansprechpartner wurde nicht gefunden.');
        }
        if (!filter_var((string)($contact['email'] ?? ''), FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Für die Synchronisierung ist eine gültige E-Mail-Adresse erforderlich.');
        }
        $contact['customer_region_name'] = \wenzel_region_name_by_id(
            $pdo,
            (int)($contact['customer_region_id'] ?? 0)
        );

        return $contact;
    }

    /** @return array<string,mixed> */
    private function contactsConnection(PDO $pdo, int $userId, int $contactId): array
    {
        $connections = \wenzel_m365_profile_connections($pdo, $userId);
        $mapped = $pdo->prepare('SELECT connection_id FROM customer_contact_address_book_sync WHERE customer_contact_id=:contact_id AND user_id=:user_id ORDER BY synced_at DESC, id DESC LIMIT 1');
        $mapped->execute([':contact_id' => $contactId, ':user_id' => $userId]);
        $mappedConnectionId = (int)($mapped->fetchColumn() ?: 0);
        foreach ($connections as $connection) {
            if (
                (int)($connection['id'] ?? 0) === $mappedConnectionId
                && (string)($connection['connection_status'] ?? '') === 'connected'
                && \wenzel_m365_scope_has((string)($connection['granted_scopes'] ?? ''), 'Contacts.ReadWrite')
            ) {
                return $connection;
            }
        }
        foreach ($connections as $connection) {
            if (
                (string)($connection['connection_status'] ?? '') === 'connected'
                && \wenzel_m365_scope_has((string)($connection['granted_scopes'] ?? ''), 'Contacts.ReadWrite')
            ) {
                return $connection;
            }
        }

        throw new RuntimeException('Die Microsoft-Berechtigung Contacts.ReadWrite fehlt.');
    }

    /** @param array<string,mixed> $contact @return array<string,mixed> */
    private function graphPayload(array $contact): array
    {
        $businessPhones = [];
        $phone = trim((string)($contact['phone'] ?? ''));
        if ($phone !== '') {
            $businessPhones[] = $phone;
        }

        $businessAddress = [
            'street' => trim((string)($contact['customer_street'] ?? '')),
            'postalCode' => trim((string)($contact['customer_zip'] ?? '')),
            'city' => trim((string)($contact['customer_city'] ?? '')),
            'countryOrRegion' => strtoupper(trim((string)($contact['customer_country_code'] ?? ''))),
        ];
        $region = trim((string)($contact['customer_region_name'] ?? ''));
        if ($region !== '') {
            $businessAddress['state'] = $region;
        }

        $companyUrl = $this->companyUrl((int)($contact['customer_id'] ?? 0));
        $personalNotes = trim((string)($contact['note'] ?? ''));
        if ($companyUrl !== '') {
            $personalNotes = trim($personalNotes."\n\nWeConnect Unternehmen: ".$companyUrl);
        }

        $payload = [
            'givenName' => trim((string)($contact['first_name'] ?? '')),
            'surname' => trim((string)($contact['last_name'] ?? '')),
            'title' => trim((string)($contact['title'] ?? '')),
            'companyName' => trim((string)($contact['customer_name'] ?? '')),
            'jobTitle' => trim((string)($contact['position'] ?? '')),
            'department' => trim((string)($contact['department'] ?? '')),
            'emailAddresses' => [[
                'address' => trim((string)($contact['email'] ?? '')),
                'name' => trim((string)($contact['first_name'] ?? '').' '.(string)($contact['last_name'] ?? '')),
            ]],
            'businessPhones' => $businessPhones,
            'mobilePhone' => trim((string)($contact['mobile'] ?? '')),
            'businessAddress' => $businessAddress,
            'categories' => ['WeConnect Kontakt'],
            'personalNotes' => $personalNotes,
        ];

        $website = trim((string)($contact['customer_website'] ?? ''));
        if ($website !== '') {
            $payload['businessHomePage'] = $website;
        }

        $birthday = $this->graphBirthday((string)($contact['birthday'] ?? $contact['birth_date'] ?? ''));
        if ($birthday !== '') {
            $payload['birthday'] = $birthday;
        }

        return $payload;
    }

    private function companyUrl(int $customerId): string
    {
        if ($customerId <= 0) {
            return '';
        }
        $base = trim((string)\offer_setting_value('app_url', ''));
        if ($base === '') {
            $host = trim((string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $base = $scheme.'://'.$host;
        }

        return rtrim($base, '/').'/admin/customers/show?id='.$customerId;
    }

    private function graphBirthday(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $value, $matches) !== 1) {
            return '';
        }
        $year = (int)$matches[1];
        $month = (int)$matches[2];
        $day = (int)$matches[3];
        if (!checkdate($month, $day, $year)) {
            return '';
        }

        return sprintf('%04d-%02d-%02dT00:00:00Z', $year, $month, $day);
    }

    /** @param array<string,mixed> $payload */
    private function payloadHash(array $payload): string
    {
        return hash('sha256', (string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function isMissingGraphContact(Throwable $e): bool
    {
        $message = mb_strtolower($e->getMessage(), 'UTF-8');
        return str_contains($message, 'erroritemnotfound')
            || str_contains($message, 'resource could not be discovered')
            || str_contains($message, 'was not found');
    }
}
