<?php
declare(strict_types=1);

$legacy = file_get_contents(dirname(__DIR__) . '/public/index.php');
if (!is_string($legacy)) {
    throw new RuntimeException('public/index.php unavailable');
}

foreach ([
    '/system/customers',
    '/system/customer-contacts/search',
    '/system/customer-contacts',
    '/system/customer-contact/edit',
    '/system/customer-addresses',
    '/system/customer-addresses/search',
] as $path) {
    if (str_contains($legacy, "if (\$path === '".$path."')")) {
        throw new RuntimeException('duplicate customer legacy block remains: '.$path);
    }
}

echo "customer legacy copies removed test passed\n";
