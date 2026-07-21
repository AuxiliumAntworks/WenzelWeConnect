<?php
declare(strict_types=1);

$legacy = file_get_contents(dirname(__DIR__) . '/public/index.php');
if (!is_string($legacy)) {
    throw new RuntimeException('public/index.php unavailable');
}

foreach ([
    '/admin/customers',
    '/admin/customer-contacts/search',
    '/admin/customer-contacts',
    '/admin/customer-contact/edit',
    '/admin/customer-addresses',
    '/admin/customer-addresses/search',
] as $path) {
    if (str_contains($legacy, "if (\$path === '".$path."')")) {
        throw new RuntimeException('duplicate customer legacy block remains: '.$path);
    }
}

echo "customer legacy copies removed test passed\n";
