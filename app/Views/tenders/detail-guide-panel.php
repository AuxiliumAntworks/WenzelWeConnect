<?php
use App\Admin\Ui;
$detailUrl=static fn(string $path,array $extra=[]):string=>'/system/tenders/'.$path.'?'.http_build_query(['id'=>$id,'tenant'=>$tenant]+$extra);
?>
<?php if(!$canDocuments): ?>
<?= Ui::alert('Kein Dokumentleserecht für diesen Bereich.','warning') ?>
<?php elseif($guideStep>=3&&!$guide['requestsAvailable']): ?>
<?= Ui::alert(\App\Tenancy\TenantTenderRequests::ORIGINALS_REQUIRED,'warning') ?>
<?= Ui::button('2. Originale öffnen',$guideUrl(2),'secondary','upload',['data-guide-step-link'=>true]) ?>
<?php elseif(in_array($guideStep,[2,4,5],true)): ?>
<?= $guidePanel ?>
<?php elseif($guideStep===3): ?>
<?= $guidePanel ?>
<?php require __DIR__.'/detail-tenant-requests.php'; ?>
<?php elseif(in_array($guideStep,[6,7],true)): ?>
<?= $guidePanel ?>
<?php if($guideStep===7): ?>
<div id="tender-guide-delivery"><?= $guideDelivery ?></div>
<div id="tender-guide-links"><?= $guideLinks ?></div>
<?php endif; ?>
<?php endif; ?>
<?php if($guideStep===6&&$canDocuments&&$guide['requestsAvailable'])require __DIR__.'/../tenancy/tender-workflow-summary.php'; ?>
