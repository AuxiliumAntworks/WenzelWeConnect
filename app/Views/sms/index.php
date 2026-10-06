<?php
use App\Admin\Ui;
use App\Services\SmsService;
page_back_action('/system','Dashboard');
page_start('SMS', $rights['name'], kicker: 'Tools');
$initial=['contact'=>$selected,'company'=>$company];
?>
<div class="wc-stack wc-stack--vertical">
<?php if($error!==''): ?><?= Ui::alert($error,'warning','SMS nicht versendet') ?><?php endif; ?>
<?php if($rights['send']): ?>
<section class="wc-section">
<header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">SMS senden</h2></div></header>
<div class="wc-section__body">
<?php if(!(int)$settings['enabled']): ?><?= Ui::alert('Der SMS-Versand ist für diesen Mandanten noch nicht freigegeben.','info','Versand deaktiviert') ?>
<?php else: ?>
<?php if((int)$settings['test_mode']): ?><?= Ui::alert('Es werden keine SMS zugestellt.','info','Testmodus') ?><?php endif; ?>
<form method="post" action="/system/tools/sms?tenant=<?= $tenant ?>" id="sms-form" class="wc-stack wc-stack--vertical" data-tenant="<?= $tenant ?>" data-limit="<?= (int)$settings['max_segments'] ?>">
<?= csrf_field() ?>
<?php foreach($fields as $k=>$v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?>
<input type="hidden" name="recipient_context" id="sms-recipient-context" value="<?= e($selected['fields']['context']??'') ?>">
<input type="hidden" name="recipient_signature" id="sms-recipient-signature" value="<?= e($selected['fields']['signature']??'') ?>">
<div class="wc-form-grid">
<div class="wc-field"><label for="sms-company">Unternehmen</label><input id="sms-company" class="wc-input" type="search" value="<?= e($company['name']??'') ?>" required><input id="sms-company-id" type="hidden" value="<?= (int)($company['id']??0) ?>" data-company-picker-hint=""></div>
<div class="wc-field"><label for="sms-contact">Kunden-Ansprechpartner</label><input id="sms-contact" class="wc-input" type="search" value="<?= e($selected['name']??'') ?>" required><input id="sms-contact-id" type="hidden" value="<?= (int)($selected['id']??0) ?>" data-company-picker-hint=""></div>
<div class="wc-field"><label for="sms-mobile">Mobilnummer</label><input id="sms-mobile" class="uk-input" readonly value="<?= e($selected['mobile']??'') ?>"></div>
<div class="wc-field"><label>Absender</label><div class="wc-field__value"><?= e($settings['sender']) ?></div></div>
<div class="wc-field wc-form-grid__full"><label for="sms-body">Nachricht</label><textarea id="sms-body" name="body" class="uk-textarea" data-editorjs="off" rows="6" maxlength="2000" required><?= e($body) ?></textarea><div class="wc-field__help" id="sms-counter" aria-live="polite">Maximal <?= (int)$settings['max_segments'] ?> SMS-Segmente pro Nachricht.</div></div>
</div>
<div class="wc-stack"><?= Ui::button((int)$settings['test_mode']?'SMS simulieren':'SMS senden','','primary','forward',['type'=>'submit','id'=>'sms-send']) ?></div>
<noscript><p>Für die Kontaktsuche muss JavaScript aktiviert sein.</p></noscript>
</form>
<script type="application/json" id="sms-initial"><?= json_encode($initial,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR) ?></script>
<script src="/assets/admin/sms.js?v=<?= substr(hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/sms.js'),0,16) ?>" defer></script>
<?php endif; ?>
</div></section>
<?php endif; ?>
<section class="wc-section">
<header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title"><?= $rights['others']?'SMS-Verlauf des Mandanten':'Meine SMS' ?></h2></div></header>
<div class="wc-section__body">
<?php if(!$rows): ?><p>Noch keine SMS vorhanden.</p><?php else: ?>
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive"><thead><tr><th scope="col">Empfänger</th><th scope="col">Nachricht</th><th scope="col">Versand</th><th scope="col">Status</th></tr></thead><tbody>
<?php foreach($rows as $row): ?><tr id="sms-<?= (int)$row['id'] ?>">
<td data-label="Empfänger"><?= e($row['recipient_name']) ?><br><?= e($row['recipient_mobile']) ?></td>
<td data-label="Nachricht"><?= nl2br(e($row['body'])) ?></td>
<td data-label="Versand"><?= e($row['created_at']) ?><br><?= e($row['actor_name']??'') ?><br><span class="w-muted"><?= e($row['sender']) ?></span></td>
<td data-label="Status"><?= e(SmsService::LABELS[$row['status']]??'Unbekannt') ?>
<?php if((int)$row['test_mode']&&$row['status']!=='simulated'): ?><br>Testmodus<?php endif; ?>
<?php if($row['provider_code']): ?><br>Code <?= (int)$row['provider_code'] ?><?php endif; ?>
<?php if($row['transfer_id']): ?><br><span class="w-small"><?= e($row['transfer_id']) ?></span><?php endif; ?></td>
</tr><?php endforeach; ?></tbody></table></div>
<?php endif; ?></div></section>
<?php if($more||isset($_GET['before'])): ?><nav class="wc-pagination" aria-label="SMS-Verlauf"><div class="wc-pagination__links">
<?= Ui::button('Neueste SMS','/system/tools/sms?tenant='.$tenant,'secondary','refresh') ?>
<?php if($more): ?><?= Ui::button('Ältere SMS','/system/tools/sms?tenant='.$tenant.'&before='.(int)end($rows)['id'],'secondary','chevron-right') ?><?php endif; ?>
</div></nav><?php endif; ?>
</div>
<?php page_end(); ?>
