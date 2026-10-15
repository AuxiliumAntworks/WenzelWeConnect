<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';

$render = static function (array $offer): string {
    $o = $offer;
    $offerCustomerSendAllowed = \App\Services\OfferApprovalService::customerSendAllowed($o);
    $offerPortalReady = false;
    $offerPortalUrl = '';
    ob_start();
    require dirname(__DIR__).'/app/Views/offers/customer-delivery-actions.php';
    return (string)ob_get_clean();
};
$accepted = $render(['id'=>703,'status'=>'accepted','approval_status'=>'not_requested']);
if (!str_contains($accepted,'/system/offers/send-mail?id=703') || !str_contains($accepted,'/system/offers/send-link-mail?id=703')) {
    throw new RuntimeException('Accepted offer must show both customer delivery actions.');
}
$pending = $render(['id'=>703,'status'=>'accepted','approval_status'=>'requested']);
if (str_contains($pending,'/system/offers/send-mail?id=703') || str_contains($pending,'/system/offers/send-link-mail?id=703')) {
    throw new RuntimeException('Pending approval must keep customer delivery disabled.');
}
echo "Accepted offer delivery actions rendered; pending approval remains disabled.\n";
