<?php
use App\Admin\Ui;
if(empty($embedded))page_start('Ausschreibung bearbeiten','Ausschreibungen');
?>
<section class="wc-section"><header class="wc-section__header"><h2 class="wc-section__title">Ausschreibung</h2></header><div class="wc-section__body">
<form method="post" action="/system/tenders/status?<?= e(http_build_query(['tenant'=>$tenant,'id'=>$id])) ?>" class="wc-stack wc-stack--vertical" data-tender-status-form data-current-status="<?= e($row['status_code']) ?>">
<?= csrf_field() ?><?php foreach($fields as $key=>$value): ?><input type="hidden" name="<?= e($key) ?>" value="<?= e($value) ?>"><?php endforeach; ?>
<div class="wc-form-grid">
<div><label class="wc-field" for="tender-status_code"><span class="wc-field__label">Status</span><select class="wc-select" id="tender-status_code" name="status_code" required>
<?php foreach($statuses as $value=>$text): ?><option value="<?= e($value) ?>"<?= $row['status_code']===$value?' selected':'' ?>><?= e($text) ?></option><?php endforeach; ?></select></label></div>
<?php if($row['status_code']==='not_offered'): ?><div data-status-resume><label class="wc-field"><span class="wc-field__label">Begründung zur Wiederaufnahme</span><textarea class="wc-textarea" name="reason" maxlength="1000" rows="2"></textarea><span class="wc-field__help">Bei Wechsel auf Entwurf erforderlich. Geschlossene Anfragen, alte Freigaben und widerrufene Links bleiben geschlossen.</span></label></div><?php else: ?><input type="hidden" name="reason" value=""><?php endif; ?>
</div>
<p class="wc-field__help" data-status-stop>Bei „Nicht angeboten“ werden offene Preisanfragen und Freigaben beendet sowie aktive Kundenlinks widerrufen. Dokumente und Nachweise bleiben erhalten. Ein bereits gestarteter Versand kann nicht zurückgerufen werden.</p>
<div class="wc-actions"><?= Ui::button('Speichern','','primary','check',['type'=>'submit']) ?><?= Ui::button('Abbrechen','/system/tenders/show?id='.$id.'&tenant='.$tenant,'secondary') ?></div>
</form></div></section>
<script src="/assets/admin/tender-status.js?v=<?= e(substr(hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/tender-status.js'),0,16)) ?>" defer></script>
<?php if(empty($embedded))page_end(); ?>
