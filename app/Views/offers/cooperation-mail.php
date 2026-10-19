<?php declare(strict_types=1);
// Accept the first deployed controller contract during the file transition.
$mailContext ??= $data['data'] ?? [];
page_back_action('/system/offers/show?id='.$offerId,'Zurück zum Angebot');
page_start('Kooperationsvereinbarung senden',(string)$mailContext['agreement']['agreement_number'].' · '.(string)$mailContext['offer']['customer_name']);
$value=static fn(string $key):string=>e((string)($values[$key]??''));
?>
<?php if($error!==''): ?><div class="uk-alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php if(!$ready): ?><div class="uk-alert-warning" role="alert">Der Kooperationsversand ist noch nicht eingerichtet. Bitte die Administration kontaktieren.</div><?php endif; ?>
<?php if($result==='sent'): ?><div class="uk-alert-success" role="status">Die Kooperationsvereinbarung wurde an den Maildienst übergeben.</div>
<?php elseif(in_array($result,['sending','uncertain'],true)): ?><div class="uk-alert-warning" role="alert">Der Versand ist noch nicht eindeutig bestätigt. Bitte zuerst den Versand im Postfach prüfen und nicht ungeprüft erneut senden.</div>
<?php elseif($result==='failed'): ?><div class="uk-alert-danger" role="alert">Der Versand wurde vor der Übergabe an den Maildienst abgebrochen.</div><?php endif; ?>
<form method="post" class="w-form-panel">
<?= csrf_field() ?>
<input type="hidden" name="offer_id" value="<?= $offerId ?>"><input type="hidden" name="agreement_id" value="<?= $agreementId ?>">
<input type="hidden" name="context" value="<?= e($fields['context']) ?>"><input type="hidden" name="signature" value="<?= e($fields['signature']) ?>">
<section class="w-form-section"><h2 class="w-section-title">E-Mail</h2>
<div class="wc-form-grid">
<div class="wc-field"><label for="cooperationSender">Absender / Microsoft-Postfach</label><select class="uk-select" name="sender_mailbox_id" id="cooperationSender">
<option value="0"<?= (int)($values['sender_mailbox_id']??0)===0?' selected':'' ?>>Systemabsender des Mandanten</option>
<?php foreach($senderOptions as $option): ?><option value="<?= (int)$option['id'] ?>"<?= (int)($values['sender_mailbox_id']??0)===(int)$option['id']?' selected':'' ?>><?= e(($option['display_name']??'').' <'.$option['mailbox_address'].'>') ?></option><?php endforeach; ?></select></div>
<div class="wc-field"><label for="cooperationTo">Empfänger *</label><input class="uk-input" id="cooperationTo" name="to_email" type="email" required value="<?= $value('to_email') ?>"></div>
<div class="wc-field"><label for="cooperationCc">CC</label><input class="uk-input" id="cooperationCc" name="cc_email" value="<?= $value('cc_email') ?>"></div>
<div class="wc-field"><label for="cooperationBcc">Manuelles BCC</label><input class="uk-input" id="cooperationBcc" name="bcc_email" value="<?= $value('bcc_email') ?>"><div class="w-small w-muted">Die konfigurierte Archivadresse wird zusätzlich berücksichtigt.</div></div>
<div class="wc-field"><label for="cooperationReply">Reply-To / Antwortadresse</label><input class="uk-input" id="cooperationReply" type="email" name="reply_to_email" value="<?= $value('reply_to_email') ?>"></div>
<div class="wc-field"><label for="cooperationSubject">Betreff *</label><input class="uk-input" id="cooperationSubject" name="subject" required value="<?= $value('subject') ?>"></div>
<div class="wc-field wc-form-grid__full"><label for="cooperationBody">Nachricht *</label><textarea id="cooperationBody" class="uk-textarea w-mail-editor-textarea js-mail-rich-editor" name="body" rows="12" data-editorjs="on" data-editor-type="mail"<?= \App\Services\EditorVariableCatalogService::attributes('cooperation-mail') ?>><?= $value('body') ?></textarea></div>
</div></section>
<section class="w-form-section"><h2 class="w-section-title">Anhang</h2><p><a class="uk-button uk-button-default" href="/system/offers/cooperation-pdf?id=<?= $agreementId ?>" target="_blank" rel="noopener noreferrer"><span uk-icon="file-pdf"></span> <?= e($mailContext['agreement']['agreement_number']) ?> · PDF öffnen</a></p><p class="w-small w-muted">Die Kooperationsvereinbarung wird als PDF angehängt. Der Angebotsstatus bleibt erhalten.</p></section>
<div class="w-actions"><button class="uk-button w-primary" type="submit"<?= (!$ready||$blocked)?' disabled':'' ?>><span uk-icon="mail"></span> Kooperationsvereinbarung senden</button><?php if($blocked): ?><a class="uk-button uk-button-default" href="?offer_id=<?= $offerId ?>&amp;agreement_id=<?= $agreementId ?>">Neue Nachricht öffnen</a><?php endif; ?></div>
</form>
<?php if($history): ?><section class="w-form-section"><h2 class="w-section-title">Versandverlauf</h2><div class="uk-overflow-auto"><table class="uk-table uk-table-divider"><thead><tr><th>Zeitpunkt</th><th>Empfänger / Betreff</th><th>Absender</th><th>Status</th></tr></thead><tbody><?php foreach($history as $row): ?><tr><td><?= e($row['created_at']) ?></td><td><?= e($row['to_email']) ?><div class="w-small"><?= e($row['subject']) ?></div></td><td><?= e($row['from_email']) ?></td><td><?= e(['sent'=>'Übergeben','failed'=>'Abgebrochen','sending'=>'Wird gesendet / ungeklärt','uncertain'=>'Ungeklärt'][$row['status']]??'Ungeklärt') ?></td></tr><?php endforeach; ?></tbody></table></div></section><?php endif; ?>
<?php page_end(); ?>
