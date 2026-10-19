<?php
use App\Admin\Ui;
use App\Services\{CustomerDocumentActionText,EditorVariableCatalogService};
use App\Tenancy\TenantCustomerDocumentForm;
$unclear=array_values(array_filter($documentDeliveryRows??[],static fn(array $row):bool=>(bool)$row['reconcilable']));
?>
<?php if ($unclear): ?>
<section class="wc-section uk-margin-bottom" id="document-delivery-reconciliation">
    <header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Versandklärung</h2></div></header>
    <div class="wc-section__body wc-stack wc-stack--vertical">
        <?php foreach ($documentReconciliationErrors??[] as $error): ?><?= Ui::alert($error,'danger') ?><?php endforeach; ?>
        <p class="wc-field__help">Versandstatus anhand eines Versandbelegs prüfen. Die Klärung versendet keine Nachricht erneut.</p>
        <?php foreach ($unclear as $delivery): $key=$delivery['kind'].'-'.(int)$delivery['id'];$posted=($documentReconciliationPosted['key']??null)===$key?($documentReconciliationPosted['input']??[]):[]; ?>
        <form method="post" action="/system/documents/action" class="wc-stack wc-stack--vertical">
            <?= csrf_field() ?><?= TenantCustomerDocumentForm::fields($delivery['form']) ?>
            <input type="hidden" name="document_action" value="reconcile"><input type="hidden" name="document_text_format" value="<?= e(CustomerDocumentActionText::FORMAT) ?>">
            <p><strong><?= e($delivery['kind']==='review'?'Prüferbenachrichtigung':'Dokumentversand') ?> #<?= (int)$delivery['id'] ?></strong><br><?= e($delivery['recipient']) ?> · <?= e($delivery['subject']) ?><br><span class="wc-field__help">Versuch vom <?= e((string)($delivery['started_at']??$delivery['created_at'])) ?></span></p>
            <div class="wc-form-grid">
                <div class="wc-field"><label class="wc-field__label" for="resolution-<?= e($key) ?>">Ergebnis *</label><select class="wc-select" name="resolution" id="resolution-<?= e($key) ?>" required><option value="">Bitte wählen</option><option value="confirmed_sent"<?= ($posted['resolution']??'')==='confirmed_sent'?' selected':'' ?>>Versand bestätigt</option><option value="confirmed_not_sent"<?= ($posted['resolution']??'')==='confirmed_not_sent'?' selected':'' ?>>Nicht versendet bestätigt</option></select></div>
                <div class="wc-field"><label class="wc-field__label" for="proof-<?= e($key) ?>">Versandbeleg *</label><input class="wc-input" name="proof" id="proof-<?= e($key) ?>" maxlength="1000" required value="<?= e(is_string($posted['proof']??null)?$posted['proof']:'') ?>"><span class="wc-field__help">Zum Beispiel eine Nachrichten- oder Protokollkennung.</span></div>
                <div class="wc-field wc-form-grid__full"><label class="wc-field__label" for="reason-<?= e($key) ?>">Begründung *</label><textarea class="wc-textarea" name="comment" id="reason-<?= e($key) ?>" rows="3" aria-required="true" data-editorjs="on" data-editor-type="mail" data-editor-preserve-lines="1"<?= EditorVariableCatalogService::attributes(CustomerDocumentActionText::catalog()) ?>></textarea></div>
            </div>
            <div class="wc-actions"><?= Ui::button('Versandklärung speichern','','secondary','check',['type'=>'submit']) ?></div>
        </form>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>
