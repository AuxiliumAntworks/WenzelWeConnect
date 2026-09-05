<?php
declare(strict_types=1);
require_once __DIR__.'/offer_signature_bootstrap.php';

require_once __DIR__.'/offer_customer_terms_bootstrap.php';
$contactPdo->exec('CREATE TABLE global_text_variables (variable_key TEXT PRIMARY KEY, variable_value TEXT, is_active INTEGER, sort_order INTEGER)');

// Only the external PDF writer boundary remains in the front controller.
(static function(): void {
    $source = (string)file_get_contents(__DIR__.'/../../public/index.php');
    foreach (['offer_mpdf_write_html_segmented'] as $name) {
        if (!preg_match('/^function '.preg_quote($name,'/').'\([^\n]*\n.*?^}\n/ms',$source,$match)) {
            throw new RuntimeException('Remaining text dependency missing: '.$name);
        }
        // Match the front controller's Database import in this isolated scope.
        eval(str_replace('Database::','\\App\\Core\\Database::',$match[0]));
    }
})();
function offer_pdf_unordered_list_icon_src(): ?string { return null; }
function offer_pdf_unordered_list_icon_size_mm(): float { return 3.0; }
function offer_pdf_debug_log(string $message): void {}

function textTestGlobal(string $key,string $value,int $active = 1): void {
    $stmt = App\Core\Database::pdo()->prepare('INSERT OR REPLACE INTO global_text_variables VALUES (?,?,?,10)');
    $stmt->execute([$key,$value,$active]);
}
function textTestOffer(int $id = 10): array {
    return ['id'=>$id,'customer_id'=>10,'customer_name'=>'Muster & Partner','contact_salutation'=>'frau','contact_title'=>'Dr.','contact_first_name'=>'Ada','contact_last_name'=>'Alpha','contact_email'=>'ada@example.test','offer_number'=>'W-2026-123','title'=>'Logistik','project_name'=>'Project','offer_date'=>'2026-09-05','valid_until'=>'2026-09-30','version_label'=>'V2'];
}
