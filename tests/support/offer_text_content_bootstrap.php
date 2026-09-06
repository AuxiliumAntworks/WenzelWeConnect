<?php
declare(strict_types=1);
require_once __DIR__.'/offer_signature_bootstrap.php';

require_once __DIR__.'/offer_customer_terms_bootstrap.php';
$contactPdo->exec('CREATE TABLE global_text_variables (variable_key TEXT PRIMARY KEY, variable_value TEXT, is_active INTEGER, sort_order INTEGER)');

// PDF segmentation uses the real generation service; mPDF is replaced only in boundary tests.

function textTestGlobal(string $key,string $value,int $active = 1): void {
    $stmt = App\Core\Database::pdo()->prepare('INSERT OR REPLACE INTO global_text_variables VALUES (?,?,?,10)');
    $stmt->execute([$key,$value,$active]);
}
function textTestOffer(int $id = 10): array {
    return ['id'=>$id,'customer_id'=>10,'customer_name'=>'Muster & Partner','contact_salutation'=>'frau','contact_title'=>'Dr.','contact_first_name'=>'Ada','contact_last_name'=>'Alpha','contact_email'=>'ada@example.test','offer_number'=>'W-2026-123','title'=>'Logistik','project_name'=>'Project','offer_date'=>'2026-09-05','valid_until'=>'2026-09-30','version_label'=>'V2'];
}
