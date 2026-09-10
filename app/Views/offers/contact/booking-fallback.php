<?php
/** @var string $bookingFallbackText */
?>
<div class="uk-margin-small-top" id="offer-booking-fallback">
    <input type="hidden" name="booking_fallback_present" value="1">
    <label for="bookingFallbackText">PDF-Text bei fehlender Auftragsmail</label>
    <textarea class="uk-textarea" id="bookingFallbackText" name="booking_fallback_text" rows="3" maxlength="2000" data-editorjs="off"><?= e($bookingFallbackText) ?></textarea>
    <div class="w-small w-muted">Wird im Auftragskontakt angedruckt, wenn für die Abteilungen der gewählten Disponenten keine Auftragsmail hinterlegt ist. Leerlassen verwendet den Standardtext. Änderungen mit „Angebot speichern“ übernehmen.</div>
</div>
