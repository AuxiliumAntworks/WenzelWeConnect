<?php
$externalLocation = $externalLocation ?? false;
$locationName = (string)($location['name'] ?? '');
$locationEmail = (string)($location['order_email'] ?? '');
$locationEmailName = (string)($location['order_email_name'] ?? '');
$hours = $location['delivery_hours'] ?? App\Services\WarehouseDeliveryHours::normalize(null);
?>
<details class="wc-accordion" data-location-card <?= $index === 0 ? 'open' : '' ?>>
  <summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="location" aria-hidden="true"></span><span class="wc-accordion__heading"><span class="wc-accordion__title" data-location-title><?= e($locationName !== '' ? $locationName : 'Neuer Lagerstandort') ?></span><span class="w-small w-muted" data-location-summary></span></span><span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span></summary>
  <div class="wc-accordion__body">
    <div class="wc-form-grid">
      <div class="wc-field"><label for="warehouse-location-name-<?= e((string)$index) ?>">Lagerstandort</label><input class="uk-input" id="warehouse-location-name-<?= e((string)$index) ?>" data-location-field="name" value="<?= e($locationName) ?>" maxlength="1000" required></div>
      <?php if($externalLocation): ?>
      <div class="wc-field"><label for="warehouse-location-address-<?= e((string)$index) ?>">Adresse</label><input class="uk-input" id="warehouse-location-address-<?= e((string)$index) ?>" data-location-field="address" value="<?= e((string)($location['address']??'')) ?>" maxlength="2000" placeholder="Straße, Hausnummer, PLZ, Ort, Land"></div>
      <?php else: ?>
      <div class="wc-field"><label for="warehouse-location-email-<?= e((string)$index) ?>">Auftragsmail</label><input class="uk-input" type="email" id="warehouse-location-email-<?= e((string)$index) ?>" data-location-field="order_email" value="<?= e($locationEmail) ?>" maxlength="1000"></div>
      <div class="wc-field"><label for="warehouse-location-email-name-<?= e((string)$index) ?>">Anzeigename der Auftragsmail (optional)</label><input class="uk-input" id="warehouse-location-email-name-<?= e((string)$index) ?>" data-location-field="order_email_name" value="<?= e($locationEmailName) ?>" maxlength="1000"></div>
      <?php foreach (['street'=>'Straße', 'postal_code'=>'PLZ', 'city'=>'Ort'] as $addressField=>$addressLabel): ?>
      <div class="wc-field"><label for="warehouse-location-<?= e($addressField) ?>-<?= e((string)$index) ?>"><?= e($addressLabel) ?></label><input class="uk-input" id="warehouse-location-<?= e($addressField) ?>-<?= e((string)$index) ?>" data-location-field="<?= e($addressField) ?>" value="<?= e((string)($location[$addressField]??'')) ?>" maxlength="1000"></div>
      <?php endforeach; ?>
      <div class="wc-field"><label for="warehouse-location-country-<?= e((string)$index) ?>">Land</label>
        <?= App\Views\CountrySelectRenderer::select($countryOptions ?? [], 'warehouse_location_country['.(string)$index.']', (string)($location['country_code']??''), false, true, 'Land wählen', 'id="warehouse-location-country-'.e((string)$index).'" data-location-field="country_code"') ?>
      </div>
      <?php endif; ?>
    </div>
    <h3 class="w-section-title">Anlieferzeiten</h3>
    <ul class="uk-list uk-list-divider" data-delivery-days>
    <?php foreach (App\Services\WarehouseDeliveryHours::DAYS as $day => $label): $windows=$hours[$day] ?? null; ?>
      <li data-delivery-day="<?= e($day) ?>">
        <div class="uk-grid-small uk-flex-top" uk-grid>
          <div class="uk-width-1-3@m wc-field">
            <label for="warehouse-<?= e((string)$index) ?>-<?= e($day) ?>"><?= e($label) ?></label>
            <div class="uk-flex uk-flex-middle"><select class="uk-select" id="warehouse-<?= e((string)$index) ?>-<?= e($day) ?>" data-day-status>
              <option value="unknown" <?= $windows === null ? 'selected' : '' ?>>Noch nicht festgelegt</option>
              <option value="open" <?= is_array($windows) && $windows !== [] ? 'selected' : '' ?>>Anlieferung möglich</option>
              <option value="closed" <?= $windows === [] ? 'selected' : '' ?>>Geschlossen</option>
            </select><span data-add-window-control <?= !is_array($windows) || $windows === [] ? 'hidden' : '' ?>><button type="button" class="wc-button wc-button--secondary wc-button--icon uk-margin-small-left" data-add-window aria-label="Zeitfenster hinzufügen" title="Zeitfenster hinzufügen"><span uk-icon="plus" aria-hidden="true"></span></button></span></div>
          </div>
          <div class="uk-width-2-3@m wc-form-grid" data-day-windows <?= !is_array($windows) || $windows === [] ? 'hidden' : '' ?>>
            <div class="wc-form-grid__full" data-window-list>
              <?php foreach (is_array($windows) ? $windows : [] as $window): ?>
                <div data-time-window class="uk-grid-small uk-flex-bottom" uk-grid>
                  <div class="uk-width-expand"><label class="wc-field">Von <input type="time" class="uk-input" data-time-from value="<?= e($window['from']) ?>" required></label></div>
                  <div class="uk-width-expand uk-margin-small-left"><label class="wc-field">Bis <input type="time" class="uk-input" data-time-to value="<?= e($window['to']) ?>" required></label></div>
                  <div class="uk-width-1-1 uk-width-auto@s uk-flex uk-flex-right"><button type="button" class="wc-button wc-button--secondary wc-button--icon" data-remove-window aria-label="Zeitfenster entfernen" title="Zeitfenster entfernen"><span uk-icon="trash" aria-hidden="true"></span></button></div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
      </li>
    <?php endforeach; ?>
    </ul>
    <button type="button" class="uk-button uk-button-default uk-margin-small-top" data-remove-location>Standort entfernen</button>
  </div>
</details>
