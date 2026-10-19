<?php
declare(strict_types=1);
namespace App\Tenancy;
use App\Core\DatabaseSchema;
use PDO;
use RuntimeException;

final class TenantCustomerDocumentReadiness
{
    public static function requireReady(PDO $pdo): void
    {
        if (!TenantCustomerDocumentMode::enabled() || !TenantWorkspace::enabled()) throw new RuntimeException('Mandanten-Dokumentbetrieb nicht freigegeben.',503);
        self::requireSchema($pdo);
    }

    /** Also used before activation; checking the schema must not turn the feature on. */
    public static function requireSchema(PDO $pdo): void
    {
        foreach (['customer_documents','customer_document_versions','customer_document_approvals','customer_document_events','customer_document_access_log','customer_document_attachments','tenant_document_review_notifications','tenant_document_request_leases','tenant_document_operations','tenant_document_deliveries','tenant_document_delivery_resolutions','tenant_document_legacy_binding','tenant_document_legacy_versions','audit_logs'] as $table) {
            if (!DatabaseSchema::cachedTableExists($pdo,$table)) throw new RuntimeException('Dokumentbereich benötigt das vollständige Datenbankpaket.',503);
        }
        foreach (['tenant_id','offer_id','offer_company_id','document_date','approval_mode','responsible_user_id'] as $column) if (!DatabaseSchema::cachedHasColumn($pdo,'customer_documents',$column)) throw new RuntimeException('Dokumentbereich benötigt das vollständige Datenbankpaket.',503);
    }
}
