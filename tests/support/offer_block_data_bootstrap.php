<?php
declare(strict_types=1);

require_once __DIR__.'/offer_service_options_bootstrap.php';

// Data, editor detection, templates and text parsing use the real classes.
// Only the remaining loading-type helpers come from the front controller;
// settings and persistence use isolated test boundaries.
(static function(): void {
    $source = (string)file_get_contents(__DIR__.'/../../public/index.php');
    foreach ([
        'wenzel_ftl_loading_type_normalize', 'wenzel_ftl_loading_type_label',
    ] as $name) {
        if (!preg_match('/^function '.preg_quote($name, '/').'\([^\n]*\n.*?^}\n/ms', $source, $match)) {
            throw new RuntimeException('Shared block-data dependency missing: '.$name);
        }
        eval($match[0]);
    }
})();
