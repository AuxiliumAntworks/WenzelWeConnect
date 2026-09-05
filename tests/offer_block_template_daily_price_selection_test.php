<?php
declare(strict_types=1);

$source = file_get_contents(dirname(__DIR__).'/app/Services/OfferBlockActionService.php');
if ($source === false) {
    throw new RuntimeException('OfferBlockActionService source missing');
}

foreach ([
    'OfferContactRoleService::dailyPriceLibraryId()',
    '$dailyPriceSelected',
    'SET is_enabled=0',
    "'daily_price_removed'=>\$removedDailyPrice",
] as $needle) {
    if (!str_contains($source, $needle)) {
        throw new RuntimeException('Daily price template selection rule missing: '.$needle);
    }
}

echo "offer block template daily price selection test passed\n";
