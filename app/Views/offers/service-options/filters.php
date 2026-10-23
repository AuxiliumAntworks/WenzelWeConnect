<?php
declare(strict_types=1);
$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$country = (string)$serviceFilters['country'];
$freightType = (string)$serviceFilters['freight_type'];
$serviceType = (string)$serviceFilters['service_type'];
?>
<div class="uk-width-1-1 uk-margin-small-bottom" data-service-filters>
    <div class="w-soft uk-padding-small">
        <strong>Leistungen gefiltert nach</strong>
        <div class="uk-grid-small uk-margin-small-top" uk-grid>
            <div class="uk-width-1-3@m"><label>Empfängerland
                <select class="uk-select" data-country-select="1" data-service-filter="country" disabled>
                    <option value="<?= $escape($country) ?>" selected><?= $escape($country === '' ? 'Alle Länder (kein eindeutiges Empfängerland)' : (string)($countryOptions[$country] ?? $country)) ?></option>
                </select>
            </label></div>
            <div class="uk-width-1-3@m"><label>Frachtart
                <?php if (!empty($serviceFilters['freight_options'])): ?>
                <select class="uk-select" name="additional_services_freight_filter" data-service-filter="freight-type" aria-describedby="additional-service-freight-help">
                    <?php foreach ($serviceFilters['freight_options'] as $value => $label): ?>
                    <option value="<?= $escape($value) ?>"<?= selected($serviceFilters['freight_override'], $value) ?>><?= $escape($value === '' ? $label.' · '.($freightType === 'general' ? 'Alle Frachtarten' : \App\Services\OfferLogisticsContextService::freightTypeLabel($freightType)) : $label) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php else: ?>
                <select class="uk-select" data-service-filter="freight-type" disabled>
                    <option value="<?= $escape($freightType) ?>" selected><?= $escape($freightType === 'general' ? 'Alle Frachtarten' : \App\Services\OfferLogisticsContextService::freightTypeLabel($freightType)) ?></option>
                </select>
                <?php endif; ?>
            </label></div>
            <div class="uk-width-1-3@m"><label>Typkategorie
                <?php if (!empty($serviceFilters['type_options'])): ?>
                <select class="uk-select" name="additional_services_type_filter" data-service-filter="service-type" aria-describedby="additional-service-freight-help">
                    <?php foreach ($serviceFilters['type_options'] as $value => $label): ?>
                    <option value="<?= $escape($value) ?>"<?= selected($serviceFilters['type_override'], $value) ?>><?= $escape($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php else: ?>
                <select class="uk-select" data-service-filter="service-type" disabled>
                    <option value="<?= $escape($serviceType) ?>" selected><?= $escape($serviceType === 'additional_service' && empty($serviceFilters['fixed_type']) ? 'Zusatzleistung / Zuschläge' : \App\Services\OfferServiceCatalogService::typeOptions()[$serviceType]) ?></option>
                </select>
                <?php endif; ?>
            </label></div>
        </div>
        <div class="w-small w-muted uk-margin-small-top">Automatisch aus der zugehörigen Logistik-Gruppe, den Destinationen und Frachtkosten ermittelt. Die Typkategorie muss in den zentralen Leistungen zum Baustein passen.</div>
        <?php if (!empty($serviceFilters['freight_options'])): ?>
        <div class="w-small w-muted uk-margin-small-top" id="additional-service-freight-help"><?= !empty($serviceFilters['fixed_type']) ? 'Die Auswahl der Frachtart gilt nur für diesen Baustein.' : 'Die Auswahl von Frachtart und Typkategorie gilt nur für diesen Baustein.' ?> Mit „Baustein speichern“ anwenden. Ausgeblendete Angebotskopien bleiben erhalten. <?= !empty($serviceFilters['fixed_type']) ? 'Die Typkategorie ist durch diesen Baustein festgelegt.' : 'Weitere Laufzeiten werden unabhängig von der Typkategorie angezeigt.' ?></div>
        <?php endif; ?>
    </div>
</div>
