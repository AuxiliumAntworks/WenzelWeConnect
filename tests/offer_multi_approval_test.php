<?php
declare(strict_types=1);

$root=dirname(__DIR__);
$controller=file_get_contents($root.'/app/Http/Controller/OfferController.php');
$service=file_get_contents($root.'/app/Services/OfferApprovalPageService.php');
$view=file_get_contents($root.'/app/Views/offers/approval.php');
$lifecycle=file_get_contents($root.'/app/Services/OfferStatusTransitionService.php');
$legacy=file_get_contents($root.'/public/index.php');
$action=file_get_contents($root.'/app/Services/OfferApprovalActionService.php');
$schema=file_get_contents($root.'/app/Services/OfferApprovalSchemaService.php');
$migration=file_get_contents($root.'/_database/migrations/255_offer_multi_approval.sql');
foreach([$controller,$service,$view,$lifecycle,$legacy,$migration] as $source){
    if(!is_string($source)){throw new RuntimeException('multi approval source unavailable');}
}

foreach(['CREATE TABLE IF NOT EXISTS offer_approvals',"approval_mode ENUM('all','any')",'uq_offer_approver'] as $needle){
    if(!str_contains($migration,$needle)){throw new RuntimeException('multi approval migration incomplete: '.$needle);}
}
foreach(["(array)(\$input['approver_contact_ids'] ?? [])","['all','any']",'DELETE FROM offer_approvals WHERE offer_id=:offer_id','INSERT INTO offer_approvals','FOR UPDATE',"\$mode==='any' && \$action==='approve'","\$mode==='all' && \$action==='reject'",'status="not_required"'] as $needle){
    if(!str_contains($action,$needle)){throw new RuntimeException('multi approval workflow incomplete: '.$needle);}
}
if(!str_contains($controller,'EXISTS (SELECT 1 FROM offer_approvals oa')||!str_contains($controller,'oa.status="pending"')){
    throw new RuntimeException('my approvals list is not filtered by pending multi approvals');
}
foreach(['CREATE TABLE IF NOT EXISTS offer_approvals','approval_mode'] as $needle){
    if(!str_contains($schema,$needle)){throw new RuntimeException('runtime schema/helper incomplete: '.$needle);}
}
foreach(['name="approver_contact_ids[]"','data-approval-search','data-approval-select-visible','data-approval-clear','data-approval-count','name="approval_mode"','$currentApproval'] as $needle){
    if(!str_contains($view,$needle) && !str_contains($service,$needle)){throw new RuntimeException('multi approval UI incomplete: '.$needle);}
}
foreach(['$isSuperadmin',"\$superadminOverride=\$action==='approve'",'superadmin_override'] as $needle){
    if(!str_contains($action,$needle)){throw new RuntimeException('superadmin approval override missing: '.$needle);}
}
foreach(['bool $currentUserIsSuperadmin','$currentUserCanDecide'] as $needle){
    if(!str_contains($service,$needle)){throw new RuntimeException('superadmin approval page state missing: '.$needle);}
}
if(!str_contains($view,'Superadmin-Freigabe')||!str_contains($view,'Als Superadmin freigeben')){
    throw new RuntimeException('superadmin approval action is not visible');
}
if(!str_contains($lifecycle,"'approval_mode'=>\"'all'\"")||!str_contains($lifecycle,'DELETE FROM offer_approvals')){
    throw new RuntimeException('approval reset on offer unlock incomplete');
}

echo "offer multi approval test passed\n";
