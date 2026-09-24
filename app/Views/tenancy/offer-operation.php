<?php
use App\Admin\Ui;
$mail=$operation==='pdf.send';
page_start($mail?'Angebot als PDF versenden':'Angebotsfreigabe',$offer['offer_number']);
$unresolved=count(array_filter($deliveries,static fn($row)=>$row['status']!=='sent'))>0;
$labels=['approval.request'=>'Freigabe anfordern','approval.approve'=>'Freigeben','approval.reject'=>'Ablehnen','pdf.send'=>$deliveries?'PDF erneut versenden':'PDF versenden'];
?>
<?= Ui::button('Zum Angebot','/system/offers/show?'.http_build_query(['id'=>$id,'tenant'=>$tenant]),'secondary','arrow-left') ?>
<?php if(in_array($offer['approval_status']??'', ['requested','approved'],true)): ?>
<?= Ui::button('Freigabe-PDF prüfen','/system/offers/approval/pdf?'.http_build_query(['id'=>$id,'tenant'=>$tenant]),'secondary','file-text') ?>
<?php endif; ?>
<?php if($mail): ?>
<?= Ui::alert('Versendet wird ausschließlich der unveränderte freigegebene PDF-Stand. Bei ungeklärtem Versandstatus zuerst den tatsächlichen Versand prüfen.','info') ?>
<?php endif; ?>
<?php foreach($forms as $action=>$fields):
$path=$action==='pdf.send'?'send-mail':'approval/'.substr($action,9);
$available=$action==='pdf.send'?!$unresolved&&in_array($offer['status'],['approved','sent'],true):($action==='approval.request'?!in_array($offer['approval_status'],['requested','approved'],true):$offer['approval_status']==='requested');
if(!$available)continue;
?>
<section class="wc-section"><header class="wc-section__header"><h2 class="wc-section__title"><?= e($labels[$action]) ?></h2></header><div class="wc-section__body">
<form method="post" action="/system/offers/<?= e($path) ?>?<?= e(http_build_query(['id'=>$id,'tenant'=>$tenant])) ?>" class="wc-stack wc-stack--vertical">
<?= csrf_field() ?>
<?php foreach($fields as $key=>$value): ?><input type="hidden" name="<?= e($key) ?>" value="<?= e($value) ?>"><?php endforeach; ?>
<?php if($action==='approval.request'): ?>
<div data-approval-people="<?= e(json_encode(array_values($approvers),JSON_THROW_ON_ERROR)) ?>">
<?= Ui::textField('approver_search','Freigabeperson suchen','',['autocomplete'=>'off']) ?>
<input type="hidden" data-approval-selected><div data-approval-selection class="wc-stack wc-stack--vertical"></div></div>
<label class="wc-field"><span class="wc-field__label">Freigabemodus</span><select name="approval_mode" class="wc-select"><option value="all">X von X – alle ausgewählten Prüfer</option><option value="any">1 von X – eine Zustimmung genügt</option></select></label>
<?php endif; ?>
<?php if($mail): ?>
<?= Ui::textField('to','Empfänger','',['type'=>'email','required'=>true,'maxlength'=>254]) ?>
<?= Ui::textField('subject','Betreff','Angebot '.$offer['offer_number'],['required'=>true,'maxlength'=>255]) ?>
<label class="wc-field"><span class="wc-field__label">Nachricht</span><textarea name="body" class="wc-textarea" rows="8" maxlength="100000"></textarea></label>
<?php else: ?>
<label class="wc-field"><span class="wc-field__label">Freigabenotiz</span><textarea name="approval_note" class="wc-textarea" rows="4" maxlength="16000"></textarea></label>
<?php endif; ?>
<?= Ui::button($labels[$action],'','primary','check',['type'=>'submit']) ?>
</form></div></section>
<?php endforeach; ?>
<?php if($rows): ?><p>Gespeicherte Freigaberegel: <strong><?= e(($offer['approval_mode']??'all')==='any'?'1 von X – eine Zustimmung genügt':'X von X – alle ausgewählten Prüfer') ?></strong></p><?php endif; ?>
<?php if($rows): ?><section class="wc-section"><header class="wc-section__header"><h2 class="wc-section__title">Freigabeverlauf</h2></header><div class="wc-section__body">
<?php foreach($rows as $row): ?><p><strong><?= e($row['name']) ?></strong>: <?= e(['pending'=>'Offen','approved'=>'Freigegeben','rejected'=>'Abgelehnt','not_required'=>'Nicht mehr erforderlich'][$row['status']]??$row['status']) ?><br><?= nl2br(e($row['comment']??'')) ?></p><?php endforeach; ?>
</div></section><?php endif; ?>
<?php foreach($deliveries as $delivery): ?>
<?= Ui::alert(($delivery['status']==='sent'?'Vom Mailtransport angenommen.':'Versandergebnis ungeklärt – nicht erneut absenden.').' Empfänger: '.$delivery['recipient'], $delivery['status']==='sent'?'success':'warning') ?>
<?php endforeach; ?>
<script src="/assets/admin/tenant-offer-approval.js" defer></script>
<?php page_end(); ?>
