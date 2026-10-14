<?php
use App\Admin\Ui;
$mail=$operation==='pdf.send';
page_start($mail?'Angebot als PDF versenden':'Angebotsfreigabe',$offer['offer_number']);
$unresolved=count(array_filter($deliveries,static fn($row)=>in_array($row['status'],['sending','uncertain'],true)))>0;
$labels=['approval.request'=>'Freigabe anfordern','approval.approve'=>'Freigeben','approval.reject'=>'Ablehnen','pdf.send'=>$deliveries?'PDF erneut versenden':'PDF versenden'];
$deliveryLabels=['sending'=>'Übertragung läuft','sent'=>'Versendet','uncertain'=>'Ausgang ungeklärt','failed'=>'Nicht versendet'];
$notificationLabels=['pending'=>'Ausstehend','sending'=>'Übertragung läuft','sent'=>'Versendet','uncertain'=>'Ausgang ungeklärt','failed'=>'Fehlgeschlagen','skipped'=>'Übersprungen','blocked'=>'Lokal gesperrt'];
?>
<?= Ui::button('Zum Angebot','/system/offers/show?'.http_build_query(['id'=>$id,'tenant'=>$tenant]),'secondary','arrow-left') ?>
<?php if(in_array($offer['approval_status']??'', ['requested','approved'],true)): ?>
<?= Ui::button('Freigabe-PDF prüfen','/system/offers/approval/pdf?'.http_build_query(['id'=>$id,'tenant'=>$tenant]),'secondary','file-text') ?>
<?php endif; ?>
<?php if($mail): ?>
<?= Ui::alert('Versendet wird ausschließlich der unveränderte freigegebene PDF-Stand. Bei ungeklärtem Versandstatus zuerst den tatsächlichen Versand prüfen.','info') ?>
<?php $shownDeliveryResult=$deliveryResult??(isset($_GET['result'])?(string)$_GET['result']:null); ?>
<?php if($shownDeliveryResult!==null): ?><?= Ui::alert(match($shownDeliveryResult){'sent'=>'Der Versand wurde als versendet bestätigt.','failed'=>'Der Versandversuch wurde als nicht versendet geklärt; ein neuer Versuch ist wieder möglich.','uncertain','sending'=>'Der Ausgang des Versandversuchs ist ungeklärt. Vor einem neuen Versuch muss er geprüft werden.',default=>'Der Vorgang wurde verarbeitet.'},in_array($shownDeliveryResult,['sent','failed'],true)?'success':'warning') ?><?php endif; ?>
<?php if(!empty($deliveryFeedback['mail_followup_error'])): ?>
<div class="uk-alert-warning" uk-alert>Die E-Mail wurde versendet. Ein nachgelagerter Verarbeitungsschritt konnte jedoch nicht abgeschlossen werden.</div>
<?php endif; ?>
<?php if(!empty($deliveryFeedback['pdf_archive_error'])): ?>
<div class="uk-alert-danger" uk-alert>Der Vorgang wurde ausgeführt, der PDF-Originalstand konnte jedoch nicht archiviert werden. Bitte Migration 174 und die Schreibrechte für <code>storage/offer_pdf_archive</code> prüfen.</div>
<?php endif; ?>
<?php if(isset($_GET['follow_up'])&&$_GET['follow_up']!=='none'): ?><?= Ui::alert(match((string)$_GET['follow_up']){'sent'=>'Die zugeordneten Kundenbetreuerbenutzer wurden über den Mandanten-Mailtransport informiert.','blocked'=>'Das Versandereignis wurde angelegt; externe Kundenbetreuerinformationen sind lokal gesperrt.','skipped'=>'Das Versandereignis wurde angelegt; die vorgesehenen Empfänger waren nicht mehr zustellbar oder berechtigt.','uncertain'=>'Das Versandereignis wurde angelegt; mindestens eine Kundenbetreuerinformation hat einen ungeklärten Ausgang. Nicht automatisch wiederholen.','failed','partial'=>'Das Versandereignis wurde angelegt; mindestens eine Kundenbetreuerinformation konnte nicht gesendet werden. Details stehen bei den Folgeaktionen.',default=>'Die Versandfolgeaktionen wurden verarbeitet.'},in_array((string)$_GET['follow_up'],['sent','skipped'],true)?'success':((string)$_GET['follow_up']==='blocked'?'info':'warning')) ?><?php endif; ?>
<?php endif; ?>
<?php if(!$mail&&isset($_GET['notification'])): ?>
<?= Ui::alert(match((string)$_GET['notification']){'sent'=>'Die vorgesehenen Freigabebenachrichtigungen wurden über den Mandanten-Mailtransport versendet.','blocked'=>'Die Freigabe wurde gespeichert; externer Mailversand ist in der lokalen Testinstallation gesperrt.','skipped','none'=>'Die Freigabe wurde gespeichert; es war keine zustellbare Benachrichtigung vorgesehen.','uncertain'=>'Die Freigabe wurde gespeichert; mindestens ein Benachrichtigungsversand hat einen ungeklärten Ausgang. Nicht automatisch wiederholen.','failed','partial'=>'Die Freigabe wurde gespeichert; mindestens eine Benachrichtigung konnte nicht gesendet werden. Details stehen im Verlauf.',default=>'Die Freigabe wurde verarbeitet.'},in_array((string)$_GET['notification'],['sent','skipped','none'],true)?'success':((string)$_GET['notification']==='blocked'?'info':'warning')) ?>
<?php endif; ?>
<?php foreach($forms as $action=>$fields):
$path=$action==='pdf.send'?'send-mail':'approval/'.substr($action,9);
$available=$action==='pdf.send'?!$unresolved&&($customerSendAllowed??in_array($offer['status'],['approved','sent'],true)):($action==='approval.request'?!in_array($offer['approval_status'],['requested','approved'],true):$offer['approval_status']==='requested');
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
<?php if(!$mail&&$approvalNotifications): ?><section class="wc-section" data-offer-approval-notifications><header class="wc-section__header"><h2 class="wc-section__title">Freigabebenachrichtigungen</h2></header><div class="wc-section__body wc-stack wc-stack--vertical">
<?php foreach($approvalNotifications as $notification): ?><article class="wc-card"><div class="wc-card__body"><p><strong><?= e($notificationLabels[$notification['status']]??$notification['status']) ?></strong> · <?= e($notification['event_type']==='requested'?'Freigabe angefordert':'Freigabe erteilt') ?></p><p><?= e(($notification['recipient_name']??'')?:$notification['recipient']) ?> · <?= e($notification['recipient']) ?><br><?= e($notification['subject']) ?> · <?= e(date('d.m.Y H:i',strtotime($notification['created_at']))) ?></p><?php if(!empty($notification['error_message'])): ?><p class="w-small w-muted"><?= e($notification['error_message']) ?></p><?php endif; ?></div></article><?php endforeach; ?>
</div></section><?php endif; ?>
<?php if($deliveries): ?><section class="wc-section" data-offer-delivery-history><header class="wc-section__header"><h2 class="wc-section__title">Versandverlauf</h2></header><div class="wc-section__body wc-stack wc-stack--vertical">
<?php foreach($deliveries as $delivery): ?><article class="wc-card" data-offer-delivery-attempt><div class="wc-card__body wc-stack wc-stack--vertical"><p><strong><?= e($deliveryLabels[$delivery['status']]??$delivery['status']) ?></strong> · <?= e($delivery['recipient']) ?> · <?= e(date('d.m.Y H:i',strtotime($delivery['created_at']))) ?></p><p><?= e($delivery['subject']) ?> · <?= e($delivery['actor_name']??'Nicht mehr verfügbar') ?></p>
<?php if(!empty($delivery['reconciliation'])): ?><p>Geklärt von <?= e($delivery['reconciled_by_name']??'Nicht mehr verfügbar') ?>: <?= nl2br(e($delivery['reconciliation_reason'])) ?></p><?php endif; ?>
<?php foreach(($reconcileForms[(int)$delivery['id']]??[]) as $resolution=>$fields): ?><form method="post" action="/system/offers/send-mail/reconcile?<?= e(http_build_query(['id'=>$id,'tenant'=>$tenant])) ?>" class="wc-stack wc-stack--vertical" data-offer-delivery-reconcile><?= csrf_field() ?><?php foreach($fields as $key=>$value): ?><input type="hidden" name="<?= e($key) ?>" value="<?= e($value) ?>"><?php endforeach; ?><label class="wc-field"><span class="wc-field__label">Begründung der Klärung</span><textarea class="wc-textarea" name="reconciliation_reason" maxlength="1000" required></textarea></label><?= Ui::button($resolution==='confirmed_sent'?'Als versendet bestätigen':'Als nicht versendet bestätigen','','secondary','check',['type'=>'submit']) ?></form><?php endforeach; ?>
</div></article><?php endforeach; ?></div></section><?php endif; ?>
<?php if($mail&&($sentLeadEvents||$sentNotifications)): ?><section class="wc-section" data-offer-sent-followups><header class="wc-section__header"><h2 class="wc-section__title">Versand-Folgeaktionen</h2></header><div class="wc-section__body wc-stack wc-stack--vertical">
<?php foreach($sentLeadEvents as $lead): ?><article class="wc-card"><div class="wc-card__body"><p><strong>Lead-Ereignis angelegt</strong> · <?= e($lead['subject']) ?></p><p><?= e($lead['description']) ?> · <?= e(date('d.m.Y H:i',strtotime($lead['completed_at']?:$lead['created_at']))) ?></p></div></article><?php endforeach; ?>
<?php foreach($sentNotifications as $notification): ?><article class="wc-card"><div class="wc-card__body"><p><strong><?= e($notificationLabels[$notification['status']]??$notification['status']) ?></strong> · Kundenbetreuerinformation</p><p><?= e(($notification['recipient_name']??'')?:$notification['recipient']) ?> · <?= e($notification['recipient']) ?><br><?= e($notification['subject']) ?> · <?= e(date('d.m.Y H:i',strtotime($notification['created_at']))) ?></p><?php if(!empty($notification['error_message'])): ?><p class="w-small w-muted"><?= e($notification['error_message']) ?></p><?php endif; ?></div></article><?php endforeach; ?>
</div></section><?php endif; ?>
<script src="/assets/admin/tenant-offer-approval.js" defer></script>
<?php page_end(); ?>
