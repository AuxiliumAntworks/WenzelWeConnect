<?php
declare(strict_types=1);
$testBookingLinks=true;
require __DIR__.'/transport_order_mariadb_test.php';
echo "PASS booking: repeatable migrations, customer-configured link, forged client choice ignored, transaction recheck, immutable snapshot, escaped detail and plain summary.\n";
