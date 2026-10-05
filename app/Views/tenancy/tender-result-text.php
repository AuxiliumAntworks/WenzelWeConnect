<?php
use App\Admin\Ui;
if(empty($embedded)){page_back_action('/system/tenders/show?'.http_build_query(['id'=>$id,'tenant'=>$tenant,'step'=>5]),'Zu den Ergebnissen');page_start('Ergebnistext',(string)$row['title']);}
?>
<section class="wc-section" id="tender-result-text">
<header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Ergebnistext</h2></div></header>
<div class="wc-section__body wc-stack wc-stack--vertical">
<p>Wenn keine Ergebnisdokumente vorliegen, erfassen Sie hier das Ergebnis der Ausschreibung. Ein gespeicherter Text genügt für den nächsten Schritt zur Freigabe.</p>
<?php if(isset($_GET['result_text_saved'])): ?><p role="status">Ergebnistext gespeichert.</p><?php endif; ?>
<?php if($error!==''): ?><div class="uk-alert-danger" role="alert"><?= e($error) ?> Ihre Eingabe bleibt im Editor erhalten.<?php if(!empty($resultText['resolved_body'])): ?><p>Aktuell gespeicherter Stand:</p><?= editorjs_html($resultText['resolved_body']) ?><?php endif; ?></div><?php endif; ?>
<?php if($canEdit): ?>
<form method="post" action="/system/tenders/result-text?<?= e(http_build_query(['id'=>$id,'tenant'=>$tenant])) ?>" class="wc-stack wc-stack--vertical">
<?= csrf_field() ?><?php foreach($fields as $name=>$value): ?><input type="hidden" name="<?= e($name) ?>" value="<?= e($value) ?>"><?php endforeach; ?>
<div class="wc-form-grid"><div class="wc-field wc-form-grid__full"><label class="wc-field__label" for="tender-result-text-body">Ergebnis der Ausschreibung</label>
<textarea id="tender-result-text-body" class="wc-textarea w-mail-editor-textarea js-mail-rich-editor" name="body" rows="8" maxlength="100000" data-editorjs="on" data-editor-type="mail"<?= \App\Services\EditorVariableCatalogService::attributes(\App\Services\TenderResultTextContent::variables()) ?>><?= e($body) ?></textarea>
<p class="wc-field__help">Variablen werden beim Speichern mit den aktuellen Ausschreibungsdaten eingesetzt. Das Speichern versendet keine E-Mail. Ein leer gespeicherter Text zählt nicht als Ergebnis.</p></div></div>
<div class="wc-actions"><?= Ui::button('Ergebnistext speichern','','primary','check',['type'=>'submit']) ?></div>
</form>
<?php elseif(!empty($resultText['resolved_body'])): ?>
<div class="wc-field"><span class="wc-field__label">Ergebnis der Ausschreibung</span><div class="wc-field__value"><div><?= editorjs_html($resultText['resolved_body']) ?></div></div></div>
<p class="wc-field__help">Der Ergebnistext kann mit den aktuellen Rechten oder in diesem Ausschreibungsstatus nicht geändert werden.</p>
<?php else: ?><p>Noch kein Ergebnistext erfasst.</p><?php endif; ?>
<?php if($resultText): ?><p class="wc-field__help">Gespeichert am <?= e(date('d.m.Y H:i',strtotime($resultText['created_at']))) ?>. Frühere Textstände bleiben erhalten.</p><?php endif; ?>
</div></section>
<?php if(empty($embedded))page_end(); ?>
