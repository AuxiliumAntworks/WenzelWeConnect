<?php declare(strict_types=1); ?>
<tr class="js-ltl-position">
    <td data-label="Anzahl"><input class="uk-input" aria-label="Anzahl" name="<?= e($prefix) ?>[quantity]" value="<?= e((string)($pos['quantity'] ?? '1')) ?>"></td>
    <td data-label="Lademittel">
        <?= $loadingUnitSelect($prefix.'[loading_unit_code]', (string)($pos['loading_unit_code'] ?? '')) ?>
        <label class="w-small uk-display-block uk-margin-small-top js-ltl-custom-name"<?= \App\Services\OfferFreightSpotService::isCustomLoadingUnit($pos) ? '' : ' hidden' ?>>
            Eigene Bezeichnung
            <input class="uk-input" type="text" name="<?= e($prefix) ?>[loading_unit_custom_name]" maxlength="180" value="<?= e(\App\Services\OfferFreightSpotService::customLoadingName($pos)) ?>"<?= \App\Services\OfferFreightSpotService::isCustomLoadingUnit($pos) ? '' : ' disabled' ?>>
        </label>
        <label class="w-small uk-margin-small-top w-ltl-price-option"><input class="uk-checkbox js-ltl-price-up-to" type="checkbox" name="<?= e($prefix) ?>[price_up_to_quantity]" value="1"<?= \App\Services\OfferFreightSpotService::priceUpToQuantity($pos) ? ' checked' : '' ?>><span>Preis bis x Lademittel</span></label>
    </td>
    <td data-label="Abmessungen"><input class="uk-input" aria-label="Abmessungen" name="<?= e($prefix) ?>[dimensions]" value="<?= e((string)($pos['dimensions'] ?? '')) ?>"></td>
    <td data-label="Höhe (cm)"><input class="uk-input uk-text-right" type="number" step="0.01" min="0" aria-label="Höhe (cm)" name="<?= e($prefix) ?>[height_cm]" value="<?= e((string)($pos['pallet_height_cm'] ?? '')) ?>" placeholder="cm"></td>
    <td data-label="Gewicht (kg)"><input class="uk-input uk-text-right" type="number" step="0.01" min="0" aria-label="Gewicht (kg)" name="<?= e($prefix) ?>[weight_kg]" value="<?= e((string)($pos['weight_kg'] ?? '')) ?>" placeholder="kg"></td>
    <td data-label="Beschreibung"><input class="uk-input" aria-label="Beschreibung" name="<?= e($prefix) ?>[description]" value="<?= e((string)($pos['description'] ?? '')) ?>" placeholder="Hinweis"></td>
    <td data-label="Preis">
        <input class="uk-input uk-text-right js-spot-unit-price" aria-label="Preis" name="<?= e($prefix) ?>[price]" value="<?= e($price) ?>" placeholder="0,00">
        <span class="w-small w-muted uk-display-block js-ltl-price-basis"><?= \App\Services\OfferFreightSpotService::priceUpToQuantity($pos) ? 'Pauschalpreis bis zur angegebenen Menge.' : 'Preis je Lademittel.' ?></span>
    </td>
    <td data-label=""><button type="button" class="uk-button uk-button-default uk-button-small js-remove-ltl-position" aria-label="Position entfernen">×</button></td>
</tr>
