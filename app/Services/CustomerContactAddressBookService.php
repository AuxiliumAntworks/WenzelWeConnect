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
    private const QUEUE_LOCK_NAME = 'customer_contact_address_book_queue';
    private const QUEUE_MAX_ATTEMPTS = 5;

    /** @return array<string,mixed> */
    public function status(int $contactId, int $userId): array
    {
        $pdo = Database::pdo();
        $eligible = $this->isEligible($pdo, $contactId, $userId);

        $mapping = null;
        if ($contactId > 0 && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'customer_contact_address_book_sync')) {
            $stmt = $pdo->prepare('SELECT * FROM customer_contact_address_book_sync WHERE customer_contact_id=:contact_id AND user_id=:user_id ORDER BY synced_at DESC, id DESC LIMIT 1');
            $stmt->execute([':contact_id' => $contactId, ':user_id' => $userId]);
            $mapping = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        $queue = null;
        if ($contactId > 0 && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'customer_contact_address_book_queue')) {
            $stmt = $pdo->prepare('SELECT * FROM customer_contact_address_book_queue WHERE customer_contact_id=:contact_id AND user_id=:user_id LIMIT 1');
            $stmt->execute([':contact_id' => $contactId, ':user_id' => $userId]);
            $queue = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        $connections = \App\Services\M365ProfileService::connections($pdo, $userId);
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
                && \App\Services\M365ScopeService::has((string)($connection['granted_scopes'] ?? ''), 'Contacts.ReadWrite')
            ) {
                $capable = $connection;
                break;
            }
        }
        if ($capable === null) {
            foreach ($connections as $connection) {
                if (
                    (string)($connection['connection_status'] ?? '') === 'connected'
                    && \App\Services\M365ScopeService::has((string)($connection['granted_scopes'] ?? ''), 'Contacts.ReadWrite')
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
        } elseif (in_array((string)($queue['status'] ?? ''), ['queued', 'running'], true)) {
            $syncState = 'queued';
        } elseif ($mapping !== null && (int)($mapping['connection_id'] ?? 0) !== (int)($capable['id'] ?? 0)) {
            $syncState = 'not_synced';
        } elseif (($mapping['last_status'] ?? '') === 'error' || ($queue['status'] ?? '') === 'failed') {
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
            'queue' => $queue,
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
            throw new RuntimeException('Der Ansprechpartner ist diesem Kundenbetreuer-Benutzer nicht zugeordnet.');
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
            $accessToken = \App\Services\M365ConnectionTokenService::accessToken($pdo, $userId, $connectionId);
            if ($graphContactId !== '') {
                try {
                    \App\Services\GraphClient::request(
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
                $createdContact = \App\Services\GraphClient::request(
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

    /** @return array{assigned:int,queued:int,skipped:int} */
    public function syncAssignedUsers(int $contactId): array
    {
        $pdo = Database::pdo();
        $this->ensureQueueSchema($pdo);
        $userIds = $this->assignedFieldSalesUserIds($pdo, $contactId);
        $result = ['assigned' => count($userIds), 'queued' => 0, 'skipped' => 0];
        foreach ($userIds as $userId) {
            try {
                if (!empty($this->status($contactId, $userId)['available'])) {
                    $this->enqueueJob($pdo, $contactId, $userId);
                    $result['queued']++;
                } else {
                    $result['skipped']++;
                }
            } catch (Throwable $e) {
                $result['skipped']++;
                error_log('Assigned field sales address book queueing failed for contact '.$contactId.' and user '.$userId.': '.$e->getMessage());
            }
        }
        if ($result['queued'] > 0) {
            // Keep the durable queue and its lock/retry semantics for the immediate attempt.
            $this->processQueue(min(100, $result['queued']), $contactId);
        }
        return $result;
    }

    /** @return array{queued:bool} */
    public function enqueue(int $contactId, int $userId): array
    {
        $pdo = Database::pdo();
        $this->ensureQueueSchema($pdo);
        $status = $this->status($contactId, $userId);
        if (empty($status['eligible'])) {
            throw new RuntimeException('Der Ansprechpartner ist diesem Kundenbetreuer-Benutzer nicht zugeordnet.');
        }
        if (empty($status['available'])) {
            throw new RuntimeException(
                !empty($status['connected'])
                    ? 'Die Microsoft-Berechtigung Contacts.ReadWrite fehlt.'
                    : 'Es ist noch kein Microsoft-Konto verbunden.'
            );
        }
        $this->enqueueJob($pdo, $contactId, $userId);
        return ['queued' => true];
    }

    /** @return array{total:int,queued:int,failed:int} */
    public function syncAllForUser(int $userId): array
    {
        $pdo = Database::pdo();
        $this->ensureSchema($pdo);
        $this->ensureQueueSchema($pdo);
        if (!$this->isFieldSalesUser($pdo, $userId)) {
            throw new RuntimeException('Die Sammelsynchronisierung ist nur für Kundenbetreuer-Benutzer verfügbar.');
        }

        $context = $this->listContext([], $userId);
        if (empty($context['available'])) {
            throw new RuntimeException(
                !empty($context['connected'])
                    ? 'Die Microsoft-Berechtigung Contacts.ReadWrite fehlt.'
                    : 'Es ist noch kein Microsoft-Konto verbunden.'
            );
        }
        if (!\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'customers', 'default_sales_contact_id')) {
            return ['total' => 0, 'queued' => 0, 'failed' => 0];
        }
        $fieldSalesContactId = $this->fieldSalesContactId($pdo, $userId);
        if ($fieldSalesContactId <= 0) {
            return ['total' => 0, 'queued' => 0, 'failed' => 0];
        }

        $statusFilter = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'customer_contacts', 'status')
            ? ' AND cc.status="active"'
            : '';
        $stmt = $pdo->prepare('SELECT DISTINCT cc.id
            FROM customer_contacts cc
            INNER JOIN customers c ON c.id=cc.customer_id
            WHERE c.default_sales_contact_id=:sales_contact_id'.$statusFilter.'
            ORDER BY cc.id');
        $stmt->execute([':sales_contact_id' => $fieldSalesContactId]);
        $contactIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
        $result = ['total' => count($contactIds), 'queued' => 0, 'failed' => 0];

        foreach ($contactIds as $contactId) {
            try {
                $this->enqueueJob($pdo, $contactId, $userId);
                $result['queued']++;
            } catch (Throwable $e) {
                $result['failed']++;
                error_log('Bulk address book queueing failed for contact '.$contactId.' and user '.$userId.': '.$e->getMessage());
            }
        }

        try {
            Audit::log('customer_contact.address_book_bulk_queued', $userId, 'user', (string)$userId, $result);
        } catch (Throwable $e) {
            error_log('Bulk address book queue audit failed for user '.$userId.': '.$e->getMessage());
        }
        return $result;
    }

    /** @return array{ok:bool,status:string,processed:int,synced:int,retried:int,failed:int,skipped:int,pending:int} */
    public function processQueue(int $limit = 25, ?int $onlyContactId = null): array
    {
        $pdo = Database::pdo();
        $this->ensureQueueSchema($pdo);
        if ($onlyContactId !== null && $onlyContactId <= 0) {
            throw new RuntimeException('Ansprechpartner ist ungültig.');
        }
        $contactFilter = $onlyContactId === null ? '' : ' AND customer_contact_id='.(int)$onlyContactId;
        $limit = max(1, min(100, $limit));
        $lock = $pdo->query("SELECT GET_LOCK('".self::QUEUE_LOCK_NAME."',0)");
        if (!$lock || (int)$lock->fetchColumn() !== 1) {
            return [
                'ok' => true,
                'status' => 'busy',
                'processed' => 0,
                'synced' => 0,
                'retried' => 0,
                'failed' => 0,
                'skipped' => 0,
                'pending' => $this->queuePendingCount($pdo),
            ];
        }

        $result = [
            'ok' => true,
            'status' => 'idle',
            'processed' => 0,
            'synced' => 0,
            'retried' => 0,
            'failed' => 0,
            'skipped' => 0,
            'pending' => 0,
        ];
        try {
            $pdo->exec("UPDATE customer_contact_address_book_queue
                SET status='queued',available_at=NOW(),locked_at=NULL,updated_at=NOW()
                WHERE status='running' AND locked_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE)");

            while ($result['processed'] < $limit) {
                $pdo->beginTransaction();
                $stmt = $pdo->query("SELECT *
                    FROM customer_contact_address_book_queue
                    WHERE status='queued' AND available_at<=NOW()".$contactFilter."
                    ORDER BY available_at,id
                    LIMIT 1
                    FOR UPDATE");
                $job = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : false;
                if (!$job) {
                    $pdo->commit();
                    break;
                }

                $jobId = (int)$job['id'];
                $revision = (int)$job['revision'];
                $attempt = (int)$job['attempts'] + 1;
                $claim = $pdo->prepare("UPDATE customer_contact_address_book_queue
                    SET status='running',attempts=:attempt,locked_at=NOW(),updated_at=NOW()
                    WHERE id=:id AND revision=:revision AND status='queued'");
                $claim->execute([
                    ':attempt' => $attempt,
                    ':id' => $jobId,
                    ':revision' => $revision,
                ]);
                $pdo->commit();
                if ($claim->rowCount() !== 1) {
                    continue;
                }

                $result['processed']++;
                $result['status'] = 'processed';
                $contactId = (int)$job['customer_contact_id'];
                $userId = (int)$job['user_id'];
                try {
                    if (!$this->isEligible($pdo, $contactId, $userId)) {
                        $this->finishQueueJob($pdo, $jobId, $revision, 'skipped', 'Nicht mehr zugeordnet; übersprungen.');
                        $result['skipped']++;
                        continue;
                    }
                    $this->sync($contactId, $userId);
                    $this->finishQueueJob($pdo, $jobId, $revision, 'completed');
                    $result['synced']++;
                } catch (Throwable $e) {
                    $message = mb_substr(trim($e->getMessage()), 0, 2000, 'UTF-8');
                    if ($attempt < self::QUEUE_MAX_ATTEMPTS) {
                        $delayMinutes = [1 => 1, 2 => 5, 3 => 15, 4 => 60][$attempt] ?? 60;
                        $availableAt = date('Y-m-d H:i:s', time() + ($delayMinutes * 60));
                        $retry = $pdo->prepare("UPDATE customer_contact_address_book_queue
                            SET status='queued',available_at=:available_at,locked_at=NULL,last_error=:last_error,updated_at=NOW()
                            WHERE id=:id AND revision=:revision");
                        $retry->execute([
                            ':available_at' => $availableAt,
                            ':last_error' => $message,
                            ':id' => $jobId,
                            ':revision' => $revision,
                        ]);
                        $result['retried']++;
                    } else {
                        $this->finishQueueJob($pdo, $jobId, $revision, 'failed', $message);
                        $result['failed']++;
                    }
                    error_log('Customer contact address book queue job '.$jobId.' failed on attempt '.$attempt.': '.$message);
                }
            }
            $result['pending'] = $this->queuePendingCount($pdo);
            return $result;
        } finally {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            try {
                $pdo->query("SELECT RELEASE_LOCK('".self::QUEUE_LOCK_NAME."')");
            } catch (Throwable) {
            }
        }
    }

    /** @return array{contacts:int,assignments:int,queued:int,current:int,pending:int,skipped:int,failed:int,has_more:bool,next_contact_id:int} */
    public function reconcileAssignedContacts(int $limit = 250, int $afterContactId = 0): array
    {
        $pdo = Database::pdo();
        $this->ensureSchema($pdo);
        $this->ensureQueueSchema($pdo);
        $limit = max(1, min(1000, $limit));
        $afterContactId = max(0, $afterContactId);
        $result = [
            'contacts' => 0,
            'assignments' => 0,
            'queued' => 0,
            'current' => 0,
            'pending' => 0,
            'skipped' => 0,
            'failed' => 0,
            'has_more' => false,
            'next_contact_id' => 0,
        ];
        if (!\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'customers', 'default_sales_contact_id')) {
            return $result;
        }

        $conditions = ['cc.id>:after_contact_id'];
        if (\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'customer_contacts', 'status')) {
            $conditions[] = 'cc.status="active"';
        }
        $stmt = $pdo->prepare('SELECT cc.id
            FROM customer_contacts cc
            INNER JOIN customers c ON c.id=cc.customer_id AND c.default_sales_contact_id IS NOT NULL
            WHERE '.implode(' AND ', $conditions).'
            ORDER BY cc.id
            LIMIT '.($limit + 1));
        $stmt->execute([':after_contact_id' => $afterContactId]);
        $contactIds = array_map('intval', $stmt ? ($stmt->fetchAll(PDO::FETCH_COLUMN) ?: []) : []);
        $result['has_more'] = count($contactIds) > $limit;
        if ($result['has_more']) {
            $contactIds = array_slice($contactIds, 0, $limit);
        }
        $result['contacts'] = count($contactIds);
        $result['next_contact_id'] = $result['has_more'] && $contactIds !== [] ? (int)end($contactIds) : 0;

        foreach ($contactIds as $contactId) {
            foreach ($this->assignedFieldSalesUserIds($pdo, $contactId) as $userId) {
                $result['assignments']++;
                try {
                    $status = $this->status($contactId, $userId);
                    if (empty($status['available'])) {
                        $result['skipped']++;
                        continue;
                    }
                    $state = (string)($status['sync_state'] ?? 'not_synced');
                    if (in_array($state, ['not_synced', 'changed'], true)) {
                        $this->enqueueJob($pdo, $contactId, $userId);
                        $result['queued']++;
                    } elseif ($state === 'queued') {
                        $result['pending']++;
                    } elseif ($state === 'error') {
                        $result['failed']++;
                    } else {
                        $result['current']++;
                    }
                } catch (Throwable $e) {
                    $result['failed']++;
                    error_log('Address book reconciliation failed for contact '.$contactId.' and user '.$userId.': '.$e->getMessage());
                }
            }
        }

        return $result;
    }

    /** @return array<string,mixed> */
    public function queueOverview(int $limit = 50): array
    {
        $pdo = Database::pdo();
        $this->ensureQueueSchema($pdo);
        $limit = max(1, min(200, $limit));
        $summary = ['queued' => 0, 'running' => 0, 'completed' => 0, 'skipped' => 0, 'failed' => 0];
        $stmt = $pdo->query("SELECT status,COUNT(*) AS amount
            FROM customer_contact_address_book_queue
            GROUP BY status");
        foreach ($stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [] as $row) {
            $status = (string)($row['status'] ?? '');
            if (array_key_exists($status, $summary)) {
                $summary[$status] = (int)($row['amount'] ?? 0);
            }
        }

        $recent = $pdo->query('SELECT q.*,
                CONCAT_WS(" ",cc.first_name,cc.last_name) AS contact_name,
                cc.email AS contact_email,
                c.name AS customer_name,
                u.email AS user_email
            FROM customer_contact_address_book_queue q
            LEFT JOIN customer_contacts cc ON cc.id=q.customer_contact_id
            LEFT JOIN customers c ON c.id=cc.customer_id
            LEFT JOIN users u ON u.id=q.user_id
            ORDER BY q.updated_at DESC,q.id DESC
            LIMIT '.(int)$limit);

        $lastSync = null;
        if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'customer_contact_address_book_sync')) {
            $lastSyncStmt = $pdo->query('SELECT s.synced_at,
                    CONCAT_WS(" ",cc.first_name,cc.last_name) AS contact_name,
                    c.name AS customer_name,
                    u.email AS user_email
                FROM customer_contact_address_book_sync s
                LEFT JOIN customer_contacts cc ON cc.id=s.customer_contact_id
                LEFT JOIN customers c ON c.id=cc.customer_id
                LEFT JOIN users u ON u.id=s.user_id
                WHERE s.synced_at IS NOT NULL
                ORDER BY s.synced_at DESC,s.id DESC
                LIMIT 1');
            $lastSync = $lastSyncStmt ? ($lastSyncStmt->fetch(PDO::FETCH_ASSOC) ?: null) : null;
        }
        return [
            'summary' => $summary,
            'recent' => $recent ? ($recent->fetchAll(PDO::FETCH_ASSOC) ?: []) : [],
            'last_sync' => $lastSync,
        ];
    }

    /** @param list<int> $contactIds @return array<string,mixed> */
    public function listContext(array $contactIds, int $userId): array
    {
        $pdo = Database::pdo();
        $isFieldSales = $this->isFieldSalesUser($pdo, $userId);
        $eligibleCustomerIds = [];
        if (
            $isFieldSales
            && \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'customers', 'default_sales_contact_id')
        ) {
            $fieldSalesContactId = $this->fieldSalesContactId($pdo, $userId);
            $stmt = $pdo->prepare('SELECT c.id
                FROM customers c
                WHERE c.default_sales_contact_id=:sales_contact_id');
            $stmt->execute([':sales_contact_id' => $fieldSalesContactId]);
            $eligibleCustomerIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
        }

        $connections = \App\Services\M365ProfileService::connections($pdo, $userId);
        $connected = null;
        $capable = null;
        foreach ($connections as $connection) {
            if ((string)($connection['connection_status'] ?? '') !== 'connected') {
                continue;
            }
            $connected ??= $connection;
            if (\App\Services\M365ScopeService::has((string)($connection['granted_scopes'] ?? ''), 'Contacts.ReadWrite')) {
                $capable = $connection;
                break;
            }
        }

        $statuses = [];
        $contactIds = array_values(array_unique(array_filter(array_map('intval', $contactIds), static fn(int $id): bool => $id > 0)));
        if ($contactIds && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'customer_contact_address_book_sync')) {
            $placeholders = implode(',', array_fill(0, count($contactIds), '?'));
            $stmt = $pdo->prepare('SELECT customer_contact_id,last_status,synced_at,last_attempt_at FROM customer_contact_address_book_sync WHERE user_id=? AND customer_contact_id IN ('.$placeholders.') ORDER BY id');
            $stmt->execute(array_merge([$userId], $contactIds));
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $statuses[(int)$row['customer_contact_id']] = $row;
            }
        }
        if ($contactIds && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'customer_contact_address_book_queue')) {
            $placeholders = implode(',', array_fill(0, count($contactIds), '?'));
            $stmt = $pdo->prepare('SELECT customer_contact_id,status AS queue_status,attempts,last_error AS queue_error,updated_at AS queue_updated_at
                FROM customer_contact_address_book_queue
                WHERE user_id=? AND customer_contact_id IN ('.$placeholders.')');
            $stmt->execute(array_merge([$userId], $contactIds));
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $contactId = (int)$row['customer_contact_id'];
                $statuses[$contactId] = array_merge($statuses[$contactId] ?? [], $row);
            }
        }

        $queueSummary = ['pending' => 0, 'failed' => 0];
        if ($userId > 0 && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'customer_contact_address_book_queue')) {
            $stmt = $pdo->prepare("SELECT
                    SUM(CASE WHEN status IN ('queued','running') THEN 1 ELSE 0 END) AS pending,
                    SUM(CASE WHEN status='failed' THEN 1 ELSE 0 END) AS failed
                FROM customer_contact_address_book_queue
                WHERE user_id=:user_id");
            $stmt->execute([':user_id' => $userId]);
            $summary = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $queueSummary = [
                'pending' => (int)($summary['pending'] ?? 0),
                'failed' => (int)($summary['failed'] ?? 0),
            ];
        }

        return [
            'is_field_sales' => $isFieldSales,
            'eligible_customer_ids' => $eligibleCustomerIds,
            'available' => $isFieldSales && $capable !== null,
            'connected' => $connected !== null,
            'connection' => $capable ?? $connected,
            'statuses' => $statuses,
            'queue_summary' => $queueSummary,
        ];
    }

    private function ensureQueueSchema(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS customer_contact_address_book_queue (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            customer_contact_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'queued',
            revision BIGINT UNSIGNED NOT NULL DEFAULT 1,
            attempts INT UNSIGNED NOT NULL DEFAULT 0,
            available_at DATETIME NOT NULL,
            locked_at DATETIME NULL,
            last_error TEXT NULL,
            finished_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_contact_address_book_queue_target (customer_contact_id,user_id),
            KEY idx_contact_address_book_queue_due (status,available_at),
            KEY idx_contact_address_book_queue_user (user_id,status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    private function enqueueJob(PDO $pdo, int $contactId, int $userId): void
    {
        if ($contactId <= 0 || $userId <= 0) {
            throw new RuntimeException('Ansprechpartner oder Benutzer ist ungültig.');
        }
        $stmt = $pdo->prepare("INSERT INTO customer_contact_address_book_queue
                (customer_contact_id,user_id,status,revision,attempts,available_at,locked_at,last_error,finished_at,created_at,updated_at)
            VALUES (:contact_id,:user_id,'queued',1,0,NOW(),NULL,NULL,NULL,NOW(),NOW())
            ON DUPLICATE KEY UPDATE
                status='queued',
                revision=revision+1,
                attempts=0,
                available_at=NOW(),
                locked_at=NULL,
                last_error=NULL,
                finished_at=NULL,
                updated_at=NOW()");
        $stmt->execute([
            ':contact_id' => $contactId,
            ':user_id' => $userId,
        ]);
    }

    private function finishQueueJob(PDO $pdo, int $jobId, int $revision, string $status, ?string $message = null): void
    {
        $stmt = $pdo->prepare('UPDATE customer_contact_address_book_queue
            SET status=:status,locked_at=NULL,last_error=:last_error,finished_at=NOW(),updated_at=NOW()
            WHERE id=:id AND revision=:revision');
        $stmt->execute([
            ':status' => $status,
            ':last_error' => $message,
            ':id' => $jobId,
            ':revision' => $revision,
        ]);
    }

    private function queuePendingCount(PDO $pdo): int
    {
        return (int)($pdo->query("SELECT COUNT(*) FROM customer_contact_address_book_queue WHERE status IN ('queued','running')")->fetchColumn() ?: 0);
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
        $columns = \App\Core\DatabaseSchema::cachedColumns($pdo, 'customer_contact_address_book_sync', true);
        foreach ([
            'payload_hash' => "CHAR(64) NOT NULL DEFAULT ''",
            'last_status' => "VARCHAR(30) NOT NULL DEFAULT 'never'",
            'last_error' => 'TEXT NULL',
            'last_attempt_at' => 'DATETIME NULL',
            'synced_at' => 'DATETIME NULL',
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
        if (!\App\Core\DatabaseSchema::hasColumn($pdo, 'customers', 'default_sales_contact_id')) {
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
                    || in_array($viewRoleName, ['außendienst', 'aussendienst', 'kundenbetreuer'], true)
                ) {
                    return true;
                }
            } catch (Throwable) {
            }
        }
        if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'user_roles') && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'roles')) {
            $stmt = $pdo->prepare('SELECT 1
                FROM user_roles ur
                INNER JOIN roles r ON r.id=ur.role_id
                WHERE ur.user_id=:user_id
                    AND (
                        LOWER(TRIM(r.code)) IN ("sales_external","sales")
                        OR LOWER(TRIM(r.name)) IN ("außendienst","aussendienst","kundenbetreuer")
                    )
                LIMIT 1');
            $stmt->execute([':user_id' => $userId]);
            if ($stmt->fetchColumn()) {
                return true;
            }
        }
        $fieldSalesContactId = $this->fieldSalesContactId($pdo, $userId);
        if ($fieldSalesContactId > 0 && \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'is_sales')) {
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
        if ($userId <= 0 || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'users') || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contacts')) {
            return 0;
        }
        if (\App\Core\DatabaseSchema::hasColumn($pdo, 'users', 'wenzel_contact_id')) {
            $stmt = $pdo->prepare('SELECT wenzel_contact_id FROM users WHERE id=:user_id LIMIT 1');
            $stmt->execute([':user_id' => $userId]);
            $linkedContactId = (int)($stmt->fetchColumn() ?: 0);
            if ($linkedContactId > 0) {
                return $linkedContactId;
            }
        }
        if (!\App\Core\DatabaseSchema::hasColumn($pdo, 'users', 'email') || !\App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'email')) {
            return 0;
        }

        $contactOrder = \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'is_sales') ? 'wc.is_sales DESC, ' : '';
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
        if ($contactId <= 0 || !\App\Core\DatabaseSchema::hasColumn($pdo, 'customers', 'default_sales_contact_id')) {
            return [];
        }
        $userLinks = [];
        if (\App\Core\DatabaseSchema::hasColumn($pdo, 'users', 'wenzel_contact_id')) {
            $userLinks[] = 'u.wenzel_contact_id=c.default_sales_contact_id';
        }
        if (
            \App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contacts')
            && \App\Core\DatabaseSchema::hasColumn($pdo, 'users', 'email')
            && \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'email')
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
        if (\App\Core\DatabaseSchema::hasColumn($pdo, 'customers', 'website')) {
            $optionalCustomerFields[] = 'c.website AS customer_website';
        }
        if (\App\Core\DatabaseSchema::hasColumn($pdo, 'customers', 'region_id')) {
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
        $contact['customer_region_name'] = \App\Services\CountryRegionService::name(
            $pdo,
            (int)($contact['customer_region_id'] ?? 0)
        );

        return $contact;
    }

    /** @return array<string,mixed> */
    private function contactsConnection(PDO $pdo, int $userId, int $contactId): array
    {
        $connections = \App\Services\M365ProfileService::connections($pdo, $userId);
        $mapped = $pdo->prepare('SELECT connection_id FROM customer_contact_address_book_sync WHERE customer_contact_id=:contact_id AND user_id=:user_id ORDER BY synced_at DESC, id DESC LIMIT 1');
        $mapped->execute([':contact_id' => $contactId, ':user_id' => $userId]);
        $mappedConnectionId = (int)($mapped->fetchColumn() ?: 0);
        foreach ($connections as $connection) {
            if (
                (int)($connection['id'] ?? 0) === $mappedConnectionId
                && (string)($connection['connection_status'] ?? '') === 'connected'
                && \App\Services\M365ScopeService::has((string)($connection['granted_scopes'] ?? ''), 'Contacts.ReadWrite')
            ) {
                return $connection;
            }
        }
        foreach ($connections as $connection) {
            if (
                (string)($connection['connection_status'] ?? '') === 'connected'
                && \App\Services\M365ScopeService::has((string)($connection['granted_scopes'] ?? ''), 'Contacts.ReadWrite')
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
        // Telefon 2 (Nutzerauftrag 19.11.2026) nur ergänzen, wenn gepflegt: unveränderte Kontakte behalten ihren Payload-Hash.
        $phone2 = trim((string)($contact['phone_2'] ?? ''));
        if ($phone2 !== '' && $phone2 !== $phone) {
            $businessPhones[] = $phone2;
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
        $personalNotes = $this->plainContactNote($contact['note'] ?? '');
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

        $email2 = trim((string)($contact['email_2'] ?? ''));
        if ($email2 !== '' && filter_var($email2, FILTER_VALIDATE_EMAIL) && strcasecmp($email2, trim((string)($contact['email'] ?? ''))) !== 0) {
            $payload['emailAddresses'][] = ['address' => $email2, 'name' => $payload['emailAddresses'][0]['name']];
        }
        $phonePrivate = trim((string)($contact['phone_private'] ?? ''));
        if ($phonePrivate !== '') {
            $payload['homePhones'] = [$phonePrivate];
        }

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

    private function plainContactNote(mixed $value): string
    {
        $note = trim((string)$value);
        if ($note === '' || !function_exists('editorjs_is_json') || !\editorjs_is_json($note)) {
            return $note;
        }

        if (
            function_exists('editorjs_has_visible_content')
            && !\editorjs_has_visible_content($note)
        ) {
            return '';
        }

        return function_exists('editorjs_plain_text')
            ? trim(\editorjs_plain_text($note))
            : $note;
    }

    private function companyUrl(int $customerId): string
    {
        if ($customerId <= 0) {
            return '';
        }
        $base = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'app_url', ''));
        if ($base === '') {
            $host = trim((string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $base = $scheme.'://'.$host;
        }

        return rtrim($base, '/').'/system/customers/show?id='.$customerId;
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
