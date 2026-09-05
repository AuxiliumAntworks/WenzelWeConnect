<?php
declare(strict_types=1);

require_once __DIR__.'/../../app/bootstrap.php';

// Only the still-global loading-type helpers come from the front controller.
// Page breaks and brace aliases now use the real content/variable classes.
(static function (): void {
    $source = (string)file_get_contents(__DIR__.'/../../public/index.php');
    foreach ([
        'wenzel_ftl_loading_type_normalize', 'wenzel_ftl_loading_type_label',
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
