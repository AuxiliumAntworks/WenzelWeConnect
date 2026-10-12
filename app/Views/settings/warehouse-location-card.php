<?php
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
      <div class="wc-field"><label for="warehouse-location-email-<?= e((string)$index) ?>">Auftragsmail</label><input class="uk-input" type="email" id="warehouse-location-email-<?= e((string)$index) ?>" data-location-field="order_email" value="<?= e($locationEmail) ?>" maxlength="1000"></div>
      <div class="wc-field"><label for="warehouse-location-email-name-<?= e((string)$index) ?>">Anzeigename der Auftragsmail (optional)</label><input class="uk-input" id="warehouse-location-email-name-<?= e((string)$index) ?>" data-location-field="order_email_name" value="<?= e($locationEmailName) ?>" maxlength="1000"></div>
    </div>
    <h3 class="w-section-title">Anlieferzeiten</h3>
    <div class="wc-form-grid" data-delivery-days>
    <?php foreach (App\Services\WarehouseDeliveryHours::DAYS as $day => $label): $windows=$hours[$day] ?? null; ?>
      <div data-delivery-day="<?= e($day) ?>" class="wc-field">
          <label for="warehouse-<?= e((string)$index) ?>-<?= e($day) ?>"><?= e($label) ?></label><select class="uk-select" id="warehouse-<?= e((string)$index) ?>-<?= e($day) ?>" data-day-status>
            <option value="unknown" <?= $windows === null ? 'selected' : '' ?>>Noch nicht festgelegt</option>
            <option value="open" <?= is_array($windows) && $windows !== [] ? 'selected' : '' ?>>Anlieferung möglich</option>
            <option value="closed" <?= $windows === [] ? 'selected' : '' ?>>Geschlossen</option>
          </select>
        <div data-day-windows <?= !is_array($windows) || $windows === [] ? 'hidden' : '' ?>>
          <div data-window-list>
          <?php foreach (is_array($windows) ? $windows : [] as $window): ?>
            <div data-time-window class="uk-flex uk-flex-middle uk-flex-wrap uk-grid-small" uk-grid>
              <div><label>Von <input type="time" class="uk-input" data-time-from value="<?= e($window['from']) ?>" required></label></div>
              <div><label>Bis <input type="time" class="uk-input" data-time-to value="<?= e($window['to']) ?>" required></label></div>
              <div><button type="button" class="uk-button uk-button-default" data-remove-window aria-label="Zeitfenster entfernen">Entfernen</button></div>
            </div>
          <?php endforeach; ?>
          </div>
          <button type="button" class="uk-button uk-button-default uk-margin-small-top" data-add-window>Zeitfenster hinzufügen</button>
        </div>
      </div>
    <?php endforeach; ?>
    </div>
    <button type="button" class="uk-button uk-button-default uk-margin-small-top" data-remove-location>Standort entfernen</button>
  </div>
</details>
