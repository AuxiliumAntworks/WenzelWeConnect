<?php
use App\Services\TenderReminderService;
$prefix='timeline-reminder-'.$rid.'-';
?>
<form method="post" action="/system/tenders/reminder-save" data-timeline-reminder-form>
<?= csrf_field() ?><?= $reminderFields?$reminderFields($rule):'' ?>
<input type="hidden" name="tender_id" value="<?= $tenderId ?>">
<input type="hidden" name="reminder_id" value="<?= $rid ?>">
<input type="hidden" name="step" value="<?= $sidebarStep ?>">
<div class="wc-form-grid">
<div class="wc-field"><label class="wc-field__label" for="<?= $prefix ?>title">Titel</label><input class="wc-input" id="<?= $prefix ?>title" name="title" value="<?= e((string)($rule['title']??'')) ?>" placeholder="z. B. Abgabe vorbereiten"></div>
<div class="wc-field"><label class="wc-field__label" for="<?= $prefix ?>kind">Typ</label><select class="wc-select" id="<?= $prefix ?>kind" name="reminder_kind"><?= self::optionsHtml(TenderReminderService::generalReminderKinds(),(string)($rule['reminder_kind']??'deadline_before')) ?></select></div>
<div class="wc-field"><label class="wc-field__label" for="<?= $prefix ?>offset">x</label><input class="wc-input" type="number" min="0" max="365" id="<?= $prefix ?>offset" name="offset_value" value="<?= (int)($rule['offset_value']??3) ?>"></div>
<div class="wc-field"><label class="wc-field__label" for="<?= $prefix ?>unit">Einheit</label><select class="wc-select" id="<?= $prefix ?>unit" name="offset_unit"><?= self::optionsHtml(TenderReminderService::generalReminderUnits(),(string)($rule['offset_unit']??'days')) ?></select></div>
<div class="wc-field"><label class="wc-field__label" for="<?= $prefix ?>recipient">Empfänger</label><select class="wc-select" id="<?= $prefix ?>recipient" name="recipient_mode"><?= self::optionsHtml(TenderReminderService::generalReminderRecipients(),(string)($rule['recipient_mode']??'processor')) ?></select></div>
<div class="wc-field"><label class="wc-field__label" for="<?= $prefix ?>status">Status</label><select class="wc-select" id="<?= $prefix ?>status" name="status_code"><?= self::optionsHtml(['active'=>'Aktiv','inactive'=>'Inaktiv'],(string)($rule['status_code']??'active')) ?></select></div>
</div>
<div class="wc-actions uk-margin-top">
<button class="wc-button wc-button--primary" type="submit">Reminder speichern</button>
<?php if($rid): ?><button class="wc-button wc-button--danger" type="submit" formaction="/system/tenders/reminder-delete" onclick="return confirm(&quot;Reminder löschen?&quot;);">Löschen</button><?php endif; ?>
</div>
<p class="w-small w-muted">Folgejahr-Reminder werden nach der Abgabefrist berechnet, z. B. 10 Monate nach Abgabe.</p>
</form>
