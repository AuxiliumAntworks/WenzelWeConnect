<?php
declare(strict_types=1);
require __DIR__.'/../app/Tenancy/TenantOfferApprovalResult.php';
foreach(['requested'=>'approval_requested','partial'=>'approval_decision_saved','approved'=>'approval_approved','rejected'=>'approval_rejected'] as $outcome=>$flag){
    foreach(['sent','none','skipped','pending','sending','uncertain','failed','partial','blocked','unexpected'] as $mail){
        $url=App\Tenancy\TenantOfferApprovalResult::redirect(42,7,$outcome,$mail);
        parse_str((string)parse_url($url,PHP_URL_QUERY),$query);
        $page=in_array($outcome,['approved','rejected'],true)?'show':'approval';
        if(parse_url($url,PHP_URL_PATH)!=='/system/offers/'.$page || $query['id']!=='42' || $query['tenant']!=='7' || !isset($query[$flag]))throw new RuntimeException('Legacy destination/state not preserved');
        if(isset($query['pdf_archived'])!==($outcome==='approved'))throw new RuntimeException('Archive claim incorrect');
        $prefix=$outcome==='requested'?'approval_mail_':'approval_notice_';
        $mailExpected=in_array($outcome,['requested','approved'],true);
        if(isset($query[$prefix.'sent'])!==($mailExpected && $mail==='sent'))throw new RuntimeException('Unconfirmed mail success');
        if(isset($query[$prefix.'error'])!==($mailExpected && !in_array($mail,['sent','none','skipped'],true)))throw new RuntimeException('Unresolved mail result hidden');
    }
}
echo "PASS: 40 outcome/notification combinations, existing destinations/notices, tenant retention, confirmed-only mail and archive claims.\n";
foreach(['failed','none','unknown'] as $archive){
    parse_str((string)parse_url(App\Tenancy\TenantOfferApprovalResult::redirect(42,7,'approved','sent',$archive),PHP_URL_QUERY),$q);
    if(!isset($q['approval_approved'],$q['pdf_archive_error'],$q['approval_notice_sent'])||isset($q['pdf_archived']))throw new RuntimeException('Unconfirmed archive reported as success');
}
echo "PASS: committed historical approval keeps existing archive-error notice without a false archive-success flag.\n";
