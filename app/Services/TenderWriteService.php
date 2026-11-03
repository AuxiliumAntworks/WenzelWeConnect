<?php
declare(strict_types=1);
namespace App\Services;

use PDO;

final class TenderWriteService
{
    public static function create(PDO $pdo, array $input, ?int $uid): int
    {
        \App\Tenancy\LegacyTenderAccess::requireLegacy();
        return self::withPortal($pdo, static fn(): int => self::createRecord($pdo, $input, $uid), $uid);
    }

    public static function update(PDO $pdo, array $input, ?int $uid, array $tender): void
    {
        \App\Tenancy\LegacyTenderAccess::requireLegacy();
        self::withPortal($pdo, static function() use ($pdo, $input, $uid, $tender): int {
            self::updateRecord($pdo, $input, $uid, $tender);
            return (int)$tender['id'];
        }, $uid);
    }

    private static function withPortal(PDO $pdo, callable $write, ?int $uid): int
    {
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) { $pdo->beginTransaction(); }
        try {
            $id = $write();
            $stmt = $pdo->prepare('SELECT * FROM tenders WHERE id=:id');
            $stmt->execute([':id'=>$id]);
            (new TenderPortalService())->registerTender($pdo, $stmt->fetch(PDO::FETCH_ASSOC), (int)$uid);
            if ($ownsTransaction) { $pdo->commit(); }
            return $id;
        } catch (\Throwable $error) {
            if ($ownsTransaction && $pdo->inTransaction()) { $pdo->rollBack(); }
            if ($error instanceof \DomainException) { throw new \InvalidArgumentException($error->getMessage(), 0, $error); }
            throw $error;
        }
    }

    private static function createRecord(PDO $pdo, array $input, ?int $uid): int
    {
        $salesPotential = TenderSalesPotentialService::fromPost($pdo, $input);
        $category = TenderCategoryService::assignment($input['category_code'] ?? '', null, $pdo);
        TenderCategoryService::requireSchema($pdo);
        $customerId = (int)($input['customer_id'] ?? 0);
        $contactId = \App\Services\TenderRepository::customerContactForPost($pdo, $customerId, (int)($input['customer_contact_id'] ?? 0));
        $statusOptions = \App\Services\TenderCatalogService::statuses(false);
        $status = trim((string)($input['status_code'] ?? ''));
        if (!isset($statusOptions[$status])) {
            $status = isset($statusOptions['draft']) ? 'draft' : (string)(array_key_first($statusOptions) ?? '');
        }
        $deadline = trim((string)($input['submission_deadline'] ?? ''));
        $portalPassword=(string)($input['portal_password'] ?? '');
        $portalPasswordEncrypted=$portalPassword!=='' ? \App\Services\TenderCredentialService::portalPasswordEncrypt($portalPassword, $pdo) : null;
        $stmt = $pdo->prepare('INSERT INTO tenders (customer_id,customer_contact_id,title,tender_link,portal_username,portal_password_encrypted,price_request_mail_text,category_code,status_code,priority_code,submission_deadline,reminder_days_before,owner_user_id,processor_contact_id,sales_contact_id,description,created_by,updated_by,created_at,updated_at) VALUES (:customer,:contact,:title,:link,:portal_username,:portal_password,:price_request_mail_text,:category,:status,:priority,:deadline,:reminder,:owner,:processor,:sales,:description,:created_by,:updated_by,NOW(),NOW())');
        $stmt->execute([
            ':customer'=>$customerId, ':contact'=>$contactId, ':title'=>trim((string)($input['title'] ?? '')), ':link'=>trim((string)($input['tender_link'] ?? '')),
            ':portal_username'=>trim((string)($input['portal_username'] ?? '')) ?: null, ':portal_password'=>$portalPasswordEncrypted,
            ':price_request_mail_text'=>trim((string)($input['price_request_mail_text'] ?? '')) ?: null,
            ':category'=>$category, ':status'=>$status, ':priority'=>(string)($input['priority_code'] ?? 'normal'),
            ':deadline'=>$deadline !== '' ? str_replace('T', ' ', $deadline).':00' : null, ':reminder'=>max(0, (int)($input['reminder_days_before'] ?? 3)),
            ':owner'=>$uid, ':processor'=>(int)($input['processor_contact_id'] ?? 0) ?: null, ':sales'=>(int)($input['sales_contact_id'] ?? 0) ?: null,
            ':description'=>trim((string)($input['description'] ?? '')), ':created_by'=>$uid, ':updated_by'=>$uid,
        ]);
        $id = (int)$pdo->lastInsertIdForTable('tenders');
        // The legacy path only serves the legacy owner; never leave a tender without tenant (finding 2026-11-02).
        if (\App\Core\DatabaseSchema::hasColumn($pdo, 'tenders', 'tenant_id') && \App\Core\DatabaseSchema::tableExists($pdo, 'tenant_operation_primary')) {
            $pdo->prepare('UPDATE tenders SET tenant_id=(SELECT tenant_id FROM tenant_operation_primary WHERE id=1) WHERE id=? AND tenant_id IS NULL')->execute([$id]);
        }
        TenderSalesPotentialService::write($pdo, $id, $salesPotential);
        return $id;
    }

    private static function updateRecord(PDO $pdo, array $input, ?int $uid, array $tender): void
    {
        $salesPotential = TenderSalesPotentialService::fromPost($pdo, $input);
        $category = TenderCategoryService::assignment($input['category_code'] ?? ($tender['category_code'] ?? ''), $tender['category_code'] ?? null, $pdo);
        $id = (int)$tender['id'];
        TenderCategoryService::requireSchema($pdo);
        $customerId = (int)($input['customer_id'] ?? 0);
        $contactId = \App\Services\TenderRepository::customerContactForPost($pdo, $customerId, (int)($input['customer_contact_id'] ?? 0));
        $statusOptions = \App\Services\TenderCatalogService::statuses(false);
        $currentStatus = trim((string)($tender['status_code'] ?? ''));
        $status = trim((string)($input['status_code'] ?? ''));
        if (!isset($statusOptions[$status]) && $status !== $currentStatus) {
            $status = isset($statusOptions[$currentStatus]) ? $currentStatus : (isset($statusOptions['draft']) ? 'draft' : (string)(array_key_first($statusOptions) ?? ''));
        }
        $deadline = trim((string)($input['submission_deadline'] ?? ''));
        $portalPasswordEncrypted=(string)($tender['portal_password_encrypted'] ?? '');
        if(!empty($input['clear_portal_password'])){ $portalPasswordEncrypted=''; }
        elseif((string)($input['portal_password'] ?? '')!==''){ $portalPasswordEncrypted=\App\Services\TenderCredentialService::portalPasswordEncrypt((string)$input['portal_password'], $pdo); }
        $stmt = $pdo->prepare('UPDATE tenders SET customer_id=:customer,customer_contact_id=:contact,title=:title,tender_link=:link,portal_username=:portal_username,portal_password_encrypted=:portal_password,price_request_mail_text=:price_request_mail_text,category_code=:category,status_code=:status,priority_code=:priority,submission_deadline=:deadline,reminder_days_before=:reminder,owner_user_id=:owner,processor_contact_id=:processor,sales_contact_id=:sales,description=:description,updated_by=:updated_by,updated_at=NOW() WHERE id=:id');
        $stmt->execute([
            ':customer'=>$customerId, ':contact'=>$contactId, ':title'=>trim((string)($input['title'] ?? '')), ':link'=>trim((string)($input['tender_link'] ?? '')),
            ':portal_username'=>trim((string)($input['portal_username'] ?? '')) ?: null, ':portal_password'=>$portalPasswordEncrypted!==''?$portalPasswordEncrypted:null,
            ':price_request_mail_text'=>trim((string)($input['price_request_mail_text'] ?? '')) ?: null,
            ':category'=>$category, ':status'=>$status, ':priority'=>(string)($input['priority_code'] ?? 'normal'),
            ':deadline'=>$deadline !== '' ? str_replace('T', ' ', $deadline).':00' : null, ':reminder'=>max(0, (int)($input['reminder_days_before'] ?? 3)),
            ':owner'=>(int)($tender['owner_user_id'] ?? 0) ?: $uid, ':processor'=>(int)($input['processor_contact_id'] ?? 0) ?: null,
            ':sales'=>(int)($input['sales_contact_id'] ?? 0) ?: null, ':description'=>trim((string)($input['description'] ?? '')), ':updated_by'=>$uid, ':id'=>$id,
        ]);
        TenderSalesPotentialService::write($pdo, $id, $salesPotential);
    }
}
