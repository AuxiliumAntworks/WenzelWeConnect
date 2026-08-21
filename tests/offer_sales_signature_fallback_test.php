<?php
declare(strict_types=1);

$root=dirname(__DIR__);
$source=file_get_contents($root.'/public/index.php');
$settings=file_get_contents($root.'/app/Views/settings/offer-numbering.php');
if (!is_string($source) || !is_string($settings)) { throw new RuntimeException('signature sources missing'); }

$start=strpos($source,'function offer_wenzel_contact_for_signature_variable');
$end=strpos($source,'function offer_wenzel_signature_for_role',$start!==false?$start:0);
if ($start===false || $end===false) { throw new RuntimeException('signature contact resolver missing'); }
$resolver=substr($source,$start,$end-$start);
if (!str_contains($resolver,"if (\$role === 'sales')")
    || !str_contains($resolver,"offer_wenzel_contact_for_signature_variable(\$offerId, 'processor')")) {
    throw new RuntimeException('sales signature does not fall back to processor');
}
if (strpos($resolver,"offer_wenzel_contact_assignment_by_role(\$offerId, \$role)")
    > strpos($resolver,"if (\$role === 'sales')")) {
    throw new RuntimeException('sales fallback must only run after explicit sales lookup');
}
if (!str_contains($settings,'ohne Außendienst wird der Innendienst verwendet')) {
    throw new RuntimeException('sales signature fallback is not documented in settings');
}

echo "offer sales signature fallback test passed\n";
