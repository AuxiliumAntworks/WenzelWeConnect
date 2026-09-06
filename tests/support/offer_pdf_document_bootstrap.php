<?php
declare(strict_types=1);
require_once __DIR__.'/offer_customer_terms_bootstrap.php';

// PDF settings, document selection and customer-contact reads use real classes.
// Only remaining shared global dependencies are loaded from the front controller.
(static function(): void {
    $source = (string)file_get_contents(__DIR__.'/../../public/index.php');
    foreach (['wenzel_offer_customer_contact_name'] as $name) {
        if (!preg_match('/^function '.preg_quote($name, '/').'\([^\n]*\n.*?^}\n/ms', $source, $match)) {
            throw new RuntimeException('Shared PDF dependency missing: '.$name);
        }
        eval($match[0]);
    }
})();
function country_name_for_code(?string $code): string {
    return ['AT'=>'Österreich (AT)', 'AX'=>'Åland (AX)', 'PL'=>'Polen (PL)', ''=>''][$code ?? ''] ?? (string)$code;
}

function pdfDocumentTestOffer(array $overrides = []): array {
    return $overrides + ['id'=>10, 'customer_id'=>10, 'customer_contact_id'=>301,
        'customer_name'=>'Müller & Söhne', 'customer_name_addition'=>'Niederlassung Süd',
        'contact_title'=>'Dr.', 'contact_first_name'=>'Ada', 'contact_last_name'=>'Alpha',
        'offer_number'=>'W-2026-123', 'offer_date'=>'2026-09-05'];
}

function pdfDocumentTestBlock(string $code, string $title, string $editor = 'free_text', array $data = [], array $overrides = []): array {
    return $overrides + ['block_code'=>$code, 'title'=>$title, 'display_number'=>'',
        'block_type'=>'text', 'group_code'=>'', 'config_json'=>['editor'=>$editor],
        'data_json'=>json_encode($data, JSON_THROW_ON_ERROR)];
}
