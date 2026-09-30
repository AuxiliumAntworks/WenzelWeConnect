<?php declare(strict_types=1); ?>
<div class="uk-width-1-1">
    <label for="spot-request-price-mode">Gewünschte Preisart *</label>
    <select class="uk-select" name="spot_request_price_mode" id="spot-request-price-mode" required>
        <option value="">Bitte wählen</option>
        <option value="positions"<?= selected($requestedPriceMode ?? '', 'positions') ?>>Positionspreise</option>
        <option value="total"<?= selected($requestedPriceMode ?? '', 'total') ?>>Gesamtpreis</option>
    </select>
    <div class="w-small w-muted uk-margin-small-top">Welche Preisantwort wird benötigt? Auch ein Gesamtpreis kann aus Einzelpreisen je Position berechnet werden.</div>
</div>
