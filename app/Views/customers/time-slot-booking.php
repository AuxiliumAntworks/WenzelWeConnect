<?php
$bookingRows=json_decode((string)($customer['time_slot_booking_links_json']??''),true)?:[];
$bookingRows=is_array($bookingRows)?array_slice(array_values($bookingRows),0,20):[];
if (!$bookingRows) $bookingRows=[['label'=>'','url'=>'']];
$bookingRow=static function(array $row,int|string $index,bool $installed): void { ?>
<div class="wc-form-grid uk-margin-small-bottom" data-booking-row>
    <div class="wc-field"><label for="booking-label-<?= e((string)$index) ?>">Bezeichnung</label><input class="uk-input" id="booking-label-<?= e((string)$index) ?>" name="booking_links[<?= e((string)$index) ?>][label]" value="<?= e(is_string($row['label']??null)?$row['label']:'') ?>" maxlength="120" data-booking-label<?= $installed?'':' disabled' ?>><div class="wc-field__help"><span data-booking-error hidden class="uk-text-danger"></span></div></div>
    <div class="wc-field"><label for="booking-url-<?= e((string)$index) ?>">Link zur Zeitfensterbuchung</label><input class="uk-input" id="booking-url-<?= e((string)$index) ?>" name="booking_links[<?= e((string)$index) ?>][url]" type="url" value="<?= e(is_string($row['url']??null)?$row['url']:'') ?>" maxlength="2048" placeholder="https://…" data-booking-url<?= $installed?'':' disabled' ?>><div class="wc-field__help"><span data-booking-error hidden class="uk-text-danger"></span><button type="button" class="uk-button uk-button-text" data-booking-remove<?= $installed?'':' disabled' ?>>Buchungslink entfernen</button></div></div>
</div>
<?php }; ?>
<div class="uk-width-1-1" id="customerBookingLinks">
    <h3>Zeitfensterbuchungslinks</h3>
    <p class="w-small w-muted">Benannte Links für die Formulareinstellungen des Dokument-Bestellzugangs. Ein Link kann für den gesamten Transportauftrag festgelegt werden.</p>
    <?php if (!empty($bookingLinkInstalled)): ?><input type="hidden" name="booking_links_present" value="1"><?php endif ?>
    <div id="customerBookingRows"><?php foreach ($bookingRows as $index=>$row) $bookingRow(is_array($row)?$row:[], $index,!empty($bookingLinkInstalled)); ?></div>
    <div id="customer-booking-link-error" class="w-small uk-text-danger"<?= empty($bookingLinkError)?' hidden':'' ?>><?= e($bookingLinkError??'') ?></div>
    <?php if (!empty($bookingLinkInstalled)): ?>
    <button class="uk-button uk-button-default" type="button" id="addCustomerBookingLink"><span uk-icon="plus"></span> Buchungslink hinzufügen</button>
    <template id="customerBookingRowTemplate"><?php $bookingRow(['label'=>'','url'=>''],'__INDEX__',true); ?></template>
    <?php else: ?><p class="w-small w-muted">Die Buchungslinks stehen nach der Datenbankaktualisierung zur Verfügung.</p><?php endif ?>
</div>
