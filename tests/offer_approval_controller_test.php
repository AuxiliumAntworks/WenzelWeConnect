<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$controller=file_get_contents($root.'/app/Http/Controller/OfferController.php');
$routes=file_get_contents($root.'/app/Http/routes.php');
$legacy=file_get_contents($root.'/public/index.php');
if(!is_string($controller)||!is_string($routes)||!is_string($legacy)){throw new RuntimeException('approval sources unavailable');}
foreach(['request'=>'approvalRequest','approve'=>'approvalApprove','reject'=>'approvalReject'] as $action=>$method){
    if(!str_contains($controller,"public function {$method}(): void { \$this->handleApprovalAction('{$action}'); }")){throw new RuntimeException("approval action not owned by controller: {$action}");}
    if(!str_contains($routes,"[\\App\\Http\\Controller\\TenantOfferOperationController::class, '{$action}'], 'offers.edit', tenantReady: true")){throw new RuntimeException("tenant approval route or permission missing: {$action}");}
}
$service=file_get_contents($root.'/app/Services/OfferApprovalActionService.php');
foreach(['OfferApprovalNotificationService::request','OfferApprovalNotificationService::granted','OfferApprovalLogService::record','OfferPdfArchiveService::snapshot'] as $operation){
    if(!str_contains($service,$operation)){throw new RuntimeException("approval operation missing: {$operation}");}
}
if(str_contains($controller,'wenzel_offer_approval_action_dispatch')){throw new RuntimeException('controller still delegates approval mutations to legacy dispatcher');}
if(str_contains($legacy,"if (\$path === '/system/offers/approval/request')")){throw new RuntimeException('legacy approval request branch remains');}
if(str_contains($legacy,'function wenzel_offer_approval_action_dispatch')){throw new RuntimeException('legacy approval dispatcher remains');}
foreach(['/system/offers/approval/approve','/system/offers/approval/reject'] as $path){if(str_contains($legacy,$path)){throw new RuntimeException('legacy approval action remains: '.$path);}}
echo "offer approval controller test passed\n";
