<?php

declare(strict_types=1);

namespace App\Services;

use App\Admin\Ui;
use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Core\Env;
use DateInterval;
use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;

final class TenderRepository
{
    public static function activity(PDO $pdo, int $tenderId, string $event, string $message = '', array $metadata = []): void {
        if ($tenderId < 1) { return; }
        try {
            $st=$pdo->prepare('INSERT INTO tender_activity_log (tender_id,actor_user_id,event_type,message,metadata_json,created_at) VALUES (:tender_id,:actor,:event,:message,:metadata,NOW())');
            $st->execute([':tender_id'=>$tenderId, ':actor'=>current_user_id(), ':event'=>$event, ':message'=>$message, ':metadata'=>$metadata?json_encode($metadata, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES):null]);
        } catch (Throwable $e) { error_log('Tender activity failed: '.$e->getMessage()); }
    }

    public static function full(PDO $pdo, int $id): array {
        \App\Tenancy\LegacyTenderAccess::requireLegacy();
        \App\Services\TenderSchemaService::schemaEnsure($pdo);
        if ($id < 1) { throw new RuntimeException('Ausschreibungs-ID fehlt.'); }
        $select = ['t.*'];
        $joins = [];
        if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'customers')) {
            $select[] = \App\Services\TenderSchemaService::columnExistsRaw($pdo,'customers','name') ? 'c.name AS customer_name' : 'CONCAT("Kunde #",t.customer_id) AS customer_name';
            $select[] = \App\Services\TenderSchemaService::columnExistsRaw($pdo,'customers','main_customer_number') ? 'c.main_customer_number AS main_customer_number' : 'NULL AS main_customer_number';
            $select[] = \App\Services\TenderSchemaService::columnExistsRaw($pdo,'customers','email') ? 'c.email AS customer_email' : 'NULL AS customer_email';
            $joins[] = 'LEFT JOIN customers c ON c.id=t.customer_id';
        } else {
            $select[] = 'CONCAT("Kunde #",t.customer_id) AS customer_name';
            $select[] = 'NULL AS main_customer_number';
            $select[] = 'NULL AS customer_email';
        }
        if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'customer_contacts')) {
            $first = \App\Services\TenderSchemaService::columnExistsRaw($pdo,'customer_contacts','first_name') ? 'cc.first_name' : 'NULL';
            $last  = \App\Services\TenderSchemaService::columnExistsRaw($pdo,'customer_contacts','last_name') ? 'cc.last_name' : 'NULL';
            $email = \App\Services\TenderSchemaService::columnExistsRaw($pdo,'customer_contacts','email') ? 'cc.email' : 'NULL';
            $title = \App\Services\TenderSchemaService::columnExistsRaw($pdo,'customer_contacts','title') ? 'cc.title' : 'NULL';
            $salutation = \App\Services\TenderSchemaService::columnExistsRaw($pdo,'customer_contacts','salutation') ? 'cc.salutation' : 'NULL';
            $select[] = 'TRIM(CONCAT_WS(" ",'.$title.','.$first.','.$last.')) AS customer_contact_name';
            $select[] = $salutation.' AS customer_contact_salutation';
            $select[] = $title.' AS customer_contact_title';
            $select[] = $first.' AS customer_contact_first_name';
            $select[] = $last.' AS customer_contact_last_name';
            $select[] = $email.' AS customer_contact_email';
            $joins[] = 'LEFT JOIN customer_contacts cc ON cc.id=t.customer_contact_id';
        } else {
            $select[] = 'NULL AS customer_contact_name';
            $select[] = 'NULL AS customer_contact_salutation';
            $select[] = 'NULL AS customer_contact_title';
            $select[] = 'NULL AS customer_contact_first_name';
            $select[] = 'NULL AS customer_contact_last_name';
            $select[] = 'NULL AS customer_contact_email';
        }
        if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'users')) {
            $select[] = \App\Services\TenderSchemaService::columnExistsRaw($pdo,'users','name') ? 'u.name AS owner_name' : 'CONCAT("User #",t.owner_user_id) AS owner_name';
            $select[] = \App\Services\TenderSchemaService::columnExistsRaw($pdo,'users','email') ? 'u.email AS owner_email' : 'NULL AS owner_email';
            $joins[] = 'LEFT JOIN users u ON u.id=t.owner_user_id';
        } else {
            $select[] = 'NULL AS owner_name';
            $select[] = 'NULL AS owner_email';
        }
        if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contacts')) {
            $contactName = \App\Services\TenderSchemaService::columnExistsRaw($pdo,'wenzel_contacts','name') ? 'name' : 'id';
            $contactEmail = \App\Services\TenderSchemaService::columnExistsRaw($pdo,'wenzel_contacts','email') ? 'email' : null;
            $select[] = 'pc.`'.$contactName.'` AS processor_name';
            $select[] = 'sc.`'.$contactName.'` AS sales_name';
            $select[] = $contactEmail ? 'pc.`'.$contactEmail.'` AS processor_email' : 'NULL AS processor_email';
            $select[] = $contactEmail ? 'sc.`'.$contactEmail.'` AS sales_email' : 'NULL AS sales_email';
            $joins[] = 'LEFT JOIN wenzel_contacts pc ON pc.id=t.processor_contact_id';
            $joins[] = 'LEFT JOIN wenzel_contacts sc ON sc.id=t.sales_contact_id';
        } else {
            $select[] = 'NULL AS processor_name';
            $select[] = 'NULL AS sales_name';
            $select[] = 'NULL AS processor_email';
            $select[] = 'NULL AS sales_email';
        }
        $sql = 'SELECT '.implode(', ', $select).' FROM tenders t '.implode(' ', $joins).' WHERE t.id=:id AND '.\App\Tenancy\TenantTenderTrash::activeSql($pdo).' LIMIT 1';
        $st=$pdo->prepare($sql);
        $st->execute([':id'=>$id]);
        $row=$st->fetch();
        if(!$row){ throw new \OutOfBoundsException('Ausschreibung nicht gefunden. ID: '.$id); }
        $row['customer_name'] = trim((string)($row['customer_name'] ?? '')) ?: ('Kunde #'.(int)($row['customer_id'] ?? 0));
        return $row;
    }

    public static function counts(PDO $pdo, int $tenderId): array {
        $counts=['docs'=>0,'requests'=>0,'open_requests'=>0,'accepted_requests'=>0,'messages'=>0];
        try { $st=$pdo->prepare('SELECT COUNT(DISTINCT CASE WHEN document_group="request" THEN CONCAT("request|",LOWER(TRIM(original_name)),"|",size_bytes,"|",COALESCE(created_at,"")) ELSE CONCAT("document|",id) END) FROM tender_documents WHERE tender_id=:id'); $st->execute([':id'=>$tenderId]); $counts['docs']=(int)$st->fetchColumn(); } catch (Throwable) {}
        try { $st=$pdo->prepare('SELECT COUNT(*) FROM tender_price_requests WHERE tender_id=:id'); $st->execute([':id'=>$tenderId]); $counts['requests']=(int)$st->fetchColumn(); } catch (Throwable) {}
        try { $st=$pdo->prepare('SELECT COUNT(*) FROM tender_price_requests WHERE tender_id=:id AND status_code NOT IN ("accepted","declined","done","not_usable")'); $st->execute([':id'=>$tenderId]); $counts['open_requests']=(int)$st->fetchColumn(); } catch (Throwable) {}
        try { $st=$pdo->prepare('SELECT COUNT(*) FROM tender_price_requests WHERE tender_id=:id AND status_code="accepted"'); $st->execute([':id'=>$tenderId]); $counts['accepted_requests']=(int)$st->fetchColumn(); } catch (Throwable) {}
        try { $st=$pdo->prepare('SELECT COUNT(*) FROM tender_price_request_messages m JOIN tender_price_requests r ON r.id=m.request_id WHERE r.tender_id=:id'); $st->execute([':id'=>$tenderId]); $counts['messages']=(int)$st->fetchColumn(); } catch (Throwable) {}
        return $counts;
    }

    public static function progress(array $tender, array $counts): int {
        if (in_array((string)($tender['status_code'] ?? ''), TenderCatalogService::finalStatuses(), true)) { return 100; }
        $p=0;
        if ((int)($tender['customer_id'] ?? 0)>0 && trim((string)($tender['title'] ?? ''))!=='' && !empty($tender['submission_deadline'])) { $p+=20; }
        if ($counts['docs']>0) { $p+=20; }
        if ($counts['requests']>0) { $p+=20; }
        if ($counts['requests']>0 && $counts['open_requests']<1) { $p+=20; }
        return min(100,$p);
    }

    public static function ampel(array $tender, array $counts): array {
        $status=(string)($tender['status_code'] ?? '');
        if (in_array($status, \App\Services\TenderCatalogService::finalStatuses(), true)) { return ['grey','Abgeschlossen']; }
        $deadline=(string)($tender['submission_deadline'] ?? '');
        $now=time(); $ts=$deadline!==''?strtotime($deadline):false;
        if ($ts && $ts < $now) { return ['red','Frist überschritten']; }
        if ($counts['open_requests']>0 && $ts && $ts <= $now + 2*86400) { return ['red','Offene Preisanfragen vor Frist']; }
        if ($ts && $ts <= $now + 5*86400) { return ['yellow','Frist nähert sich']; }
        if ($counts['open_requests']>0) { return ['yellow','Offene Preisanfragen']; }
        if ($status === 'draft') { return ['neutral','Entwurf']; }
        if (!$ts) { return ['neutral','Keine Abgabefrist']; }
        return ['green','Im Zeitplan'];
    }

    public static function delete(PDO $pdo, int $tenderId): array {
        \App\Services\TenderSchemaService::schemaEnsure($pdo);
        if ($tenderId < 1) { throw new RuntimeException('Ausschreibungs-ID fehlt.'); }
        $tender = \App\Services\TenderRepository::full($pdo, $tenderId);
    
        $documentRows = [];
        try {
            $st = $pdo->prepare('SELECT id, original_name, storage_path FROM tender_documents WHERE tender_id=:id');
            $st->execute([':id'=>$tenderId]);
            $documentRows = $st->fetchAll() ?: [];
        } catch (Throwable $e) {
            error_log('Tender delete document lookup failed: '.$e->getMessage());
        }
        $noteImageRows = [];
        try {
            $st = $pdo->prepare('SELECT id, storage_path FROM tender_note_images WHERE tender_id=:id');
            $st->execute([':id'=>$tenderId]);
            $noteImageRows = $st->fetchAll() ?: [];
        } catch (Throwable $e) {
            error_log('Tender delete note image lookup failed: '.$e->getMessage());
        }
    
        $root = dirname(__DIR__, 2) . '/storage/tender_documents';
        $rootReal = realpath($root) ?: $root;
        $pathsToDelete = [];
        foreach ($documentRows as $doc) {
            $rel = ltrim((string)($doc['storage_path'] ?? ''), '/');
            if ($rel === '') { continue; }
            $full = realpath($root . '/' . $rel);
            if ($full && str_starts_with($full, $rootReal) && is_file($full)) {
                $pathsToDelete[] = $full;
            }
        }
        foreach ($noteImageRows as $image) {
            $rel = ltrim((string)($image['storage_path'] ?? ''), '/');
            if ($rel === '') { continue; }
            $full = realpath($root . '/' . $rel);
            if ($full && str_starts_with($full, $rootReal) && is_file($full)) {
                $pathsToDelete[] = $full;
            }
        }
    
        $summary = [
            'id' => $tenderId,
            'title' => (string)($tender['title'] ?? ''),
            'customer_id' => (int)($tender['customer_id'] ?? 0),
            'customer_name' => (string)($tender['customer_name'] ?? ''),
            'documents' => count($documentRows),
            'notes' => 0,
            'note_images' => count($noteImageRows),
            'requests' => 0,
            'messages' => 0,
        ];
    
        try { $st = $pdo->prepare('SELECT COUNT(*) FROM tender_price_requests WHERE tender_id=:id'); $st->execute([':id'=>$tenderId]); $summary['requests'] = (int)$st->fetchColumn(); } catch (Throwable) {}
        try { $st = $pdo->prepare('SELECT COUNT(*) FROM tender_price_request_messages m JOIN tender_price_requests r ON r.id=m.request_id WHERE r.tender_id=:id'); $st->execute([':id'=>$tenderId]); $summary['messages'] = (int)$st->fetchColumn(); } catch (Throwable) {}
        try { $st = $pdo->prepare('SELECT COUNT(*) FROM tender_notes WHERE tender_id=:id'); $st->execute([':id'=>$tenderId]); $summary['notes'] = (int)$st->fetchColumn(); } catch (Throwable) {}
    
        $pdo->beginTransaction();
        try {
            $pdo->prepare('DELETE rd FROM tender_price_request_documents rd JOIN tender_price_requests r ON r.id=rd.request_id WHERE r.tender_id=:id')->execute([':id'=>$tenderId]);
            $pdo->prepare('DELETE a FROM tender_price_request_message_attachments a JOIN tender_price_requests r ON r.id=a.request_id WHERE r.tender_id=:id')->execute([':id'=>$tenderId]);
            $pdo->prepare('DELETE m FROM tender_price_request_messages m JOIN tender_price_requests r ON r.id=m.request_id WHERE r.tender_id=:id')->execute([':id'=>$tenderId]);
            $pdo->prepare('DELETE FROM tender_price_requests WHERE tender_id=:id')->execute([':id'=>$tenderId]);
            $pdo->prepare('DELETE FROM tender_reminders WHERE tender_id=:id')->execute([':id'=>$tenderId]);
            $pdo->prepare('DELETE FROM tender_mail_log WHERE tender_id=:id')->execute([':id'=>$tenderId]);
            $pdo->prepare('DELETE FROM tender_activity_log WHERE tender_id=:id')->execute([':id'=>$tenderId]);
            $pdo->prepare('DELETE FROM tender_note_images WHERE tender_id=:id')->execute([':id'=>$tenderId]);
            $pdo->prepare('DELETE FROM tender_notes WHERE tender_id=:id')->execute([':id'=>$tenderId]);
            $pdo->prepare('DELETE FROM tender_documents WHERE tender_id=:id')->execute([':id'=>$tenderId]);
            $del = $pdo->prepare('DELETE FROM tenders WHERE id=:id LIMIT 1');
            $del->execute([':id'=>$tenderId]);
            if ($del->rowCount() < 1) { throw new RuntimeException('Ausschreibung konnte nicht gelöscht werden.'); }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
    
        foreach ($pathsToDelete as $full) { @unlink($full); }
        $noteImageDir = $root . '/' . $tenderId . '/note-images';
        if (is_dir($noteImageDir)) { @rmdir($noteImageDir); }
        $dir = $root . '/' . $tenderId;
        if (is_dir($dir)) { @rmdir($dir); }
    
        try { Audit::log('tender.deleted', current_user_id(), 'tender', (string)$tenderId, $summary); }
        catch (Throwable $e) { error_log('Tender delete audit failed: '.$e->getMessage()); }
    
        return $summary;
    }

    public static function customerContactForPost(PDO $pdo, int $customerId, int $contactId): ?int {
        if ($customerId <= 0 || $contactId <= 0 || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'customer_contacts')) { return null; }
        try {
            $stmt = $pdo->prepare('SELECT id FROM customer_contacts WHERE id=:contact_id AND customer_id=:customer_id LIMIT 1');
            $stmt->execute([':contact_id'=>$contactId, ':customer_id'=>$customerId]);
            return $stmt->fetchColumn() ? $contactId : null;
        } catch (Throwable) {
            return null;
        }
    }

    public static function formSelects(PDO $pdo): array {
        $customers=[]; $customerContacts=[]; $wenzelContacts=[]; $users=[];
        try {
            if (\App\Core\DatabaseSchema::cachedTableExists($pdo,'customers')) {
                $cols=\App\Core\DatabaseSchema::cachedColumns($pdo,'customers');
                $name=isset($cols['name'])?'`name`':'CAST(`id` AS CHAR)';
                $num=isset($cols['main_customer_number'])?'`main_customer_number`':'NULL';
                $customers=$pdo->query('SELECT id, '.$name.' AS name, '.$num.' AS main_customer_number FROM customers ORDER BY '.(isset($cols['name'])?'name':'id').' LIMIT 2000')->fetchAll() ?: [];
            }
        } catch (Throwable $e) { error_log('Tender customers select failed: '.$e->getMessage()); }
        try {
            if (\App\Core\DatabaseSchema::cachedTableExists($pdo,'customer_contacts')) {
                $cols=\App\Core\DatabaseSchema::cachedColumns($pdo,'customer_contacts');
                $first=isset($cols['first_name'])?'first_name':'NULL'; $last=isset($cols['last_name'])?'last_name':'NULL'; $email=isset($cols['email'])?'email':'NULL'; $pos=isset($cols['position'])?'position':'NULL';
                $where=isset($cols['status'])?' WHERE status<>"archived"':''; $order=(isset($cols['last_name'])?'last_name,':'').(isset($cols['first_name'])?'first_name':'id');
                $customerContacts=$pdo->query('SELECT id,customer_id,TRIM(CONCAT_WS(" ",'.$first.','.$last.')) AS name,'.$first.' AS first_name,'.$last.' AS last_name,'.$email.' AS email,'.$pos.' AS position FROM customer_contacts'.$where.' ORDER BY '.$order.' LIMIT 2000')->fetchAll() ?: [];
            }
        } catch (Throwable $e) { error_log('Tender customer contacts select failed: '.$e->getMessage()); }
        try {
            if (\App\Core\DatabaseSchema::cachedTableExists($pdo,'wenzel_contacts')) {
                $cols=\App\Core\DatabaseSchema::cachedColumns($pdo,'wenzel_contacts');
                $name=isset($cols['name'])?'name':'id'; $first=isset($cols['first_name'])?'first_name':'NULL'; $last=isset($cols['last_name'])?'last_name':'NULL'; $role=isset($cols['role_title'])?'role_title':'NULL'; $email=isset($cols['email'])?'email':'NULL'; $where=isset($cols['is_active'])?' WHERE is_active=1':''; $order=(isset($cols['sort_order'])?'sort_order, ':'').(isset($cols['last_name'])?'last_name, ':'').(isset($cols['first_name'])?'first_name, ':'').(isset($cols['name'])?'name':'id');
                $wenzelContacts=$pdo->query('SELECT id,'.$name.' AS name,'.$first.' AS first_name,'.$last.' AS last_name,'.$role.' AS role_title,'.$email.' AS email FROM wenzel_contacts wc'.($where?:' WHERE 1=1').\App\Tenancy\TenantContactScope::optionPredicate($pdo).' ORDER BY '.$order.' LIMIT 1000')->fetchAll() ?: [];
            }
        } catch (Throwable $e) { error_log('Tender Wenzel contacts select failed: '.$e->getMessage()); }
        try {
            if (\App\Core\DatabaseSchema::cachedTableExists($pdo,'users')) {
                $cols=\App\Core\DatabaseSchema::cachedColumns($pdo,'users'); $name=isset($cols['name'])?'name':(isset($cols['username'])?'username':'id'); $email=isset($cols['email'])?'email':'NULL'; $where=isset($cols['status'])?' WHERE status="active"':''; $order=isset($cols['name'])?'name':'id';
                $users=$pdo->query('SELECT id,'.$name.' AS name,'.$email.' AS email,'.PersonNameQueryService::columns($pdo,'users').' FROM users'.$where.' ORDER BY '.$order.' LIMIT 1000')->fetchAll() ?: [];
            }
        } catch (Throwable $e) { error_log('Tender users select failed: '.$e->getMessage()); }
        return [$customers,$customerContacts,$wenzelContacts,$users];
    }
}
