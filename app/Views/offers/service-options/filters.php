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
                <select class="uk-select" data-service-filter="freight-type" disabled>
                    <option value="<?= $escape($freightType) ?>" selected><?= $escape($freightType === 'general' ? 'Alle Frachtarten' : \App\Services\OfferLogisticsContextService::freightTypeLabel($freightType)) ?></option>
                </select>
            </label></div>
            <div class="uk-width-1-3@m"><label>Typkategorie
                <select class="uk-select" data-service-filter="service-type" disabled>
                    <option value="<?= $escape($serviceType) ?>" selected><?= $escape(\App\Services\OfferServiceCatalogService::typeOptions()[$serviceType]) ?></option>
                </select>
            </label></div>
        </div>
        <div class="w-small w-muted uk-margin-small-top">Automatisch aus der zugehörigen Logistik-Gruppe, den Destinationen und Frachtkosten ermittelt. Die Typkategorie muss in den zentralen Leistungen zum Baustein passen.</div>
    </div>
</div>
