<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$controller=file_get_contents($root.'/app/Http/Controller/OfferController.php');
$routes=file_get_contents($root.'/app/Http/routes.php');
if(!is_string($controller)||!is_string($routes)){throw new RuntimeException('approval sources unavailable');}
foreach(['request'=>'approvalRequest','approve'=>'approvalApprove','reject'=>'approvalReject'] as $action=>$method){
    if(!str_contains($controller,"public function {$method}(): void { \$this->handleApprovalAction('{$action}'); }")){throw new RuntimeException("approval action not owned by controller: {$action}");}
    if(!str_contains($routes,"[OfferController::class, '{$method}'], 'offers.edit'")){throw new RuntimeException("approval permission missing: {$action}");}
}
foreach(['wenzel_offer_approval_request_mail','wenzel_offer_approval_granted_mail','wenzel_offer_approval_log','wenzel_offer_archive_pdf_snapshot'] as $operation){
    if(!str_contains($controller,$operation)){throw new RuntimeException("approval operation missing: {$operation}");}
}
if(str_contains($controller,'wenzel_offer_approval_action_dispatch')){throw new RuntimeException('controller still delegates approval mutations to legacy dispatcher');}
echo "offer approval controller test passed\n";
