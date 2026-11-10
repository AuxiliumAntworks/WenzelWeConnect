<?php declare(strict_types=1);
page_start('Ansprechpartner anlegen', 'Die Angebotsmaske bleibt im ursprünglichen Fenster geöffnet.');
$resultPanel = static function (string $status, string $title, string $message): void {
    $version = substr((string)hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/window-close.js'), 0, 16);
    echo '<div class="w-form-panel" data-window-close-scope>'.\App\Admin\Ui::alert($message, $status, $title)
        .'<div class="w-actions uk-margin-top"><button class="uk-button w-primary" type="button" data-window-close><span uk-icon="close"></span> Fenster schließen</button></div>'
        .'<p class="w-small w-muted uk-margin-small-top" data-window-close-hint role="status" hidden>Der Browser lässt das Schließen nicht zu. Bitte diesen Tab manuell schließen.</p></div>'
        .'<script src="/assets/admin/window-close.js?v='.e($version).'" defer></script>';
};
$failure = (string)($failure ?? '');
if ($failure !== '' || !$customer) {
    $resultPanel('danger', 'Ansprechpartner nicht angelegt', $failure !== '' ? $failure : 'Bitte zuerst in der Angebotsmaske ein Unternehmen auswählen.');
    page_end();
    return;
}
if ($contactId > 0) {
    $resultPanel('success', 'Ansprechpartner gespeichert', 'Der Ansprechpartner wurde bei „'.(string)$customer['name'].'“ angelegt. Wechseln Sie zurück zur geöffneten Angebotsmaske und wählen Sie ihn über die Livesuche aus.');
    page_end();
    return;
}
$value = static fn(string $key): string => is_scalar($input[$key] ?? '') ? (string)($input[$key] ?? '') : '';
?>
<?php if ($error !== ''): ?><div class="uk-alert-danger" uk-alert><?= e($error) ?></div><?php endif; ?>
<form method="post" class="w-form-panel">
    <?= csrf_field() ?>
    <input type="hidden" name="customer_id" value="<?= (int)$customer['id'] ?>">
    <h2><?= e($customer['name']) ?></h2>
    <div class="js-contact-signature-parser uk-margin-bottom">
        <label for="new-contact-signature">Signatur oder kopierten Text einfügen</label>
        <textarea class="uk-textarea" id="new-contact-signature" rows="5" data-signature-source data-editorjs="off" data-plain-text="1"></textarea>
        <button class="uk-button uk-button-default uk-button-small uk-margin-small-top" type="button" data-signature-parse>Kontaktdaten aus Signatur auslesen</button>
        <span class="w-small w-muted" data-signature-status role="status" aria-live="polite">Die Felder darunter können danach korrigiert werden.</span>
        <?php $signatureEndpoint = '/system/offers/customer-contact/signature-extract'; require __DIR__.'/../customer-contacts/signature-ai-controls.php'; ?>
    </div>
    <div class="uk-grid uk-grid-small" uk-grid>
        <div class="uk-width-1-2@m"><label for="new-contact-salutation">Anrede *</label><select class="uk-select" name="salutation" id="new-contact-salutation" required>
            <?php foreach ([''=>'Bitte auswählen','frau'=>'Frau','herr'=>'Herr','divers'=>'Divers'] as $key=>$label): ?><option value="<?= e($key) ?>"<?= $value('salutation')===$key?' selected':'' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select></div>
        <?php foreach (['title'=>'Titel','first_name'=>'Vorname','last_name'=>'Nachname','department'=>'Abteilung','position'=>'Position','email'=>'E-Mail','phone'=>'Telefon','mobile'=>'Mobil'] as $key=>$label): ?>
            <div class="uk-width-1-2@m"><label for="new-contact-<?= e($key) ?>"><?= e($label) ?><?= $key==='last_name'?' *':'' ?></label><input class="uk-input" type="<?= $key==='email'?'email':'text' ?>" name="<?= e($key) ?>" id="new-contact-<?= e($key) ?>" value="<?= e($value($key)) ?>"<?= $key==='last_name'?' required':'' ?>></div>
        <?php endforeach; ?>
        <div class="uk-width-1-2@m"><label for="new-contact-branch">Niederlassung</label><select class="uk-select" name="customer_address_id" id="new-contact-branch"><option value="0">Hauptadresse / keine feste Niederlassung</option>
            <?php foreach ($branches as $branch): ?><option value="<?= (int)$branch['id'] ?>"<?= (int)$value('customer_address_id')===(int)$branch['id']?' selected':'' ?>><?= e($branch['label'] ?: $branch['name'] ?: 'Niederlassung #'.$branch['id']) ?></option><?php endforeach; ?>
        </select></div>
    </div>
    <div class="uk-margin-top"><label><input class="uk-checkbox" type="checkbox" name="is_primary"<?= !empty($input['is_primary'])?' checked':'' ?>> Hauptansprechpartner</label></div>
    <button class="uk-button w-primary uk-margin-top" type="submit">Ansprechpartner speichern</button>
</form>
<script src="/assets/admin/offer-contact-signature-parser.js?v=a4d6098c1a73" defer></script>
<?php page_end(); ?>
