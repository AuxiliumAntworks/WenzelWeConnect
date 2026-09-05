<?php
declare(strict_types=1);

require_once __DIR__.'/../../app/bootstrap.php';

// Only the shared, still-global formatting dependencies are loaded from the
// frontcontroller. The Tagespreis implementation itself is always autoloaded.
(static function (): void {
    $source = (string)file_get_contents(__DIR__.'/../../public/index.php');
    foreach ([
        'wenzel_ftl_loading_type_normalize', 'wenzel_ftl_loading_type_label',
        'offer_pdf_pagebreak_token', 'offer_pdf_pagebreak_html',
        'offer_pdf_pagebreak_placeholders', 'offer_placeholder_map_with_brace_aliases',
        'offer_mark_pdf_pagebreak_placeholders', 'offer_remove_pdf_pagebreak_tokens_from_plain',
    ] as $name) {
        if (!preg_match('/^function '.preg_quote($name, '/').'\([^\n]*\n.*?^}\n/ms', $source, $match)) {
            throw new RuntimeException('Shared formatting dependency missing: '.$name);
        }
        eval($match[0]);
    }
})();

// Isolate the country/catalog lookup from the production database.
function country_name_for_code(?string $code): string {
    return ['AT' => 'Österreich', 'DE' => 'Deutschland'][(string)$code] ?? (string)$code;
}
