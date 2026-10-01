<?php
use App\Admin\Ui;
use App\Tenancy\TenantTenderRequests;
$url='/system/tenders/show?'.http_build_query(['id'=>$id,'tenant'=>$tenant,'step'=>2]);
if(empty($embedded)){
    page_back_action($url,'Zu Originalen');
    page_start((string)$row['title'],'Originaldokumente fehlen');
}
?>
<?= Ui::alert(TenantTenderRequests::ORIGINALS_REQUIRED,'warning') ?>
<?php if(empty($embedded))page_end(); ?>
