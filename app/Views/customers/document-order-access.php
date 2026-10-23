<?php declare(strict_types=1);
$documentAccess=$customerDocumentOrderAccess??null;
$documentCode=(string)($documentAccess['code']??'');
$documentVersion=(string)($documentAccess['version']??'');
$documentFormReady=!empty($documentFormSettingsInstalled);
$documentFormVersion=\App\Services\CustomerDocumentOrderFormSettings::version($customer);
$documentRecipients=(string)($customer['document_order_internal_to']??'');
$documentBookingId=(string)($customer['document_order_booking_link_id']??'');
$documentBookingLinks=[];
try {$documentBookingLinks=\App\Services\CustomerTimeSlotBookingLinks::normalize(json_decode((string)($customer['time_slot_booking_links_json']??''),true)?:[]);}catch(\Throwable){}
$documentFlash=$_SESSION['document_access_result']??null;
if (is_array($documentFlash) && (int)$documentFlash['customer']===$id) unset($_SESSION['document_access_result']); else $documentFlash=null;
if (is_string($documentFlash['recipient_input']??null)) $documentRecipients=$documentFlash['recipient_input'];
if (is_string($documentFlash['version_input']??null)) $documentFormVersion=$documentFlash['version_input'];
$documentRecipientError='';
try {\App\Services\PublicRequestSettingsService::validateDocumentRecipients($documentRecipients);}catch(\InvalidArgumentException $error){$documentRecipientError=$error->getMessage();}
?>
<section id="customer-document-order-access" class="uk-margin-top">
    <div class="wc-stack uk-flex-between"><div>
        <h2 class="w-card-title uk-margin-remove">Transportauftrag mit Dokumenten</h2>
        <p class="w-card-subtitle uk-margin-small-top">Eigener Bestelllink für mehrere Teilaufträge mit je CMR / Transportauftrag und Lieferschein. Lieferanten- und Lieferadresse werden je Teilauftrag erfasst und vom Kunden geprüft.</p>
    </div><?php if($documentAccess): ?><span class="uk-label <?= !empty($documentAccess['is_active'])?'uk-label-success':'w-badge-inactive' ?>"><?= !empty($documentAccess['is_active'])?'Aktiv':'Deaktiviert' ?></span><?php endif ?></div>
    <?php if($documentFlash): ?><div class="<?= $documentFlash['ok']?'uk-alert-success':'uk-alert-danger' ?> uk-margin-top" role="status"><?= e($documentFlash['message']) ?></div><?php endif ?>
    <div class="uk-margin-top">
        <h3 class="w-section-title">Formulareinstellungen</h3>
        <?php if($documentFormReady): ?>
        <form method="post" action="/system/customers/document-order-access" id="customerDocumentOrderSettingsForm">
            <?= csrf_field() ?><input type="hidden" name="customer_id" value="<?= (int)$id ?>"><input type="hidden" name="version" value="<?= e($documentFormVersion) ?>"><input type="hidden" name="action" value="configure">
            <div class="wc-form-grid">
                <div class="wc-field">
                    <label for="public_request_document_order_internal_to">Empfänger-Adressen für Dokumentbestellungen</label>
                    <input class="uk-input" type="email" multiple maxlength="16000" id="public_request_document_order_internal_to" name="document_order_internal_to" value="<?= e($documentRecipients) ?>" aria-describedby="document-recipient-hint document-recipient-error"<?= $documentRecipientError!==''?' aria-invalid="true"':'' ?>>
                    <div class="wc-field__help"><span id="document-recipient-error" class="uk-text-danger"<?= $documentRecipientError===''?' hidden':'' ?>><?= e($documentRecipientError) ?></span><span id="document-recipient-hint" class="w-small w-muted">Mehrere Adressen mit Komma trennen. Leer: bisherige allgemeine Empfänger für Dokumentbestellungen.</span></div>
                </div>
                <div class="wc-field">
                    <label for="document-order-booking-link">Zeitfenster-Buchungslink</label>
                    <select class="uk-select" id="document-order-booking-link" name="document_order_booking_link_id"><option value="">Keinen Link festlegen</option><?php foreach($documentBookingLinks as $link): ?><option value="<?= e($link['id']) ?>"<?= $documentBookingId===$link['id']?' selected':'' ?>><?= e($link['label']) ?></option><?php endforeach ?></select>
                    <div class="wc-field__help w-small w-muted">Die verfügbaren Links werden unter „Logistik“ beim Kunden gepflegt.</div>
                </div>
            </div>
            <div class="uk-margin-top"><button class="uk-button w-primary" type="submit"><span uk-icon="check"></span> Formulareinstellungen speichern</button></div>
        </form>
        <?php else: ?><p class="w-small w-muted">Formulareinstellungen stehen nach der Datenbankaktualisierung zur Verfügung.</p><?php endif ?>
    </div>
    <?php if(!$documentAccess): ?>
        <p class="w-muted">Noch kein Dokument-Bestellzugang angelegt. Feste Absender- und Empfängeradressen sind dafür nicht erforderlich.</p>
        <form method="post" action="/system/customers/document-order-access">
            <?= csrf_field() ?><input type="hidden" name="customer_id" value="<?= (int)$id ?>"><input type="hidden" name="action" value="create">
            <button class="uk-button w-primary" type="submit"><span uk-icon="plus-circle"></span> Dokument-Bestellcode generieren</button>
        </form>
    <?php else:
        $documentUrl=rtrim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(),'app_base_url','https://weconnect.wenzel-logistics.com'),'/').'/transportauftrag?code='.rawurlencode($documentCode);
    ?>
        <div class="wc-form-grid uk-margin-top">
            <div class="wc-field"><label for="customerDocumentOrderCode">Dokument-Bestellcode</label><div class="wc-stack"><input class="uk-input" id="customerDocumentOrderCode" value="<?= e($documentCode) ?>" readonly><button class="uk-button uk-button-default" type="button" data-copy-target="customerDocumentOrderCode" aria-label="Dokument-Bestellcode kopieren" title="Code kopieren"><span uk-icon="copy"></span></button></div></div>
            <div class="wc-field"><label for="customerDocumentAccessUrl">Direkter Link</label><div class="wc-stack"><input class="uk-input" id="customerDocumentAccessUrl" value="<?= e($documentUrl) ?>" readonly><button class="uk-button uk-button-default" type="button" data-copy-target="customerDocumentAccessUrl" aria-label="Dokument-Bestelllink kopieren" title="Link kopieren"><span uk-icon="copy"></span></button><a class="uk-button uk-button-default" href="<?= e($documentUrl) ?>" target="_blank" rel="noopener" aria-label="Transportauftrag öffnen" title="Transportauftrag öffnen"><span uk-icon="forward"></span></a></div></div>
        </div>
        <div class="wc-stack uk-margin-top">
            <form method="post" action="/system/customers/document-order-access">
                <?= csrf_field() ?><input type="hidden" name="customer_id" value="<?= (int)$id ?>"><input type="hidden" name="version" value="<?= e($documentVersion) ?>"><input type="hidden" name="action" value="<?= !empty($documentAccess['is_active'])?'deactivate':'activate' ?>">
                <button class="uk-button uk-button-default" type="submit"><?= !empty($documentAccess['is_active'])?'Dokumentzugang deaktivieren':'Dokumentzugang aktivieren' ?></button>
            </form>
            <form method="post" action="/system/customers/document-order-access" onsubmit="return confirm('Der bisherige Dokument-Bestellcode wird sofort ungültig. Neuen Code erzeugen?');">
                <?= csrf_field() ?><input type="hidden" name="customer_id" value="<?= (int)$id ?>"><input type="hidden" name="version" value="<?= e($documentVersion) ?>"><input type="hidden" name="action" value="rotate">
                <button class="uk-button uk-button-danger" type="submit"><span uk-icon="refresh"></span> Dokument-Bestellcode erneuern</button>
            </form>
        </div>
    <?php endif ?>
</section>
<?php if($documentFormReady): ?><script src="/assets/admin/document-order-recipients.js?v=<?= e(substr(hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/document-order-recipients.js'),0,16)) ?>" defer></script><?php endif ?>
