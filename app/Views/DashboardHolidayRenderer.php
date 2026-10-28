<?php
declare(strict_types=1);

namespace App\Views;

use App\Services\CountryDisplayService;

final class DashboardHolidayRenderer
{
    public static function render(array $rows, bool $ready): void {
        if (!$ready) { return; }
        echo '<section class="uk-card uk-card-default w-card w-table-card uk-margin-top uk-margin-bottom">';
        echo '<div class="uk-card-header"><div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap" style="gap:10px"><div><h3 class="w-card-title uk-margin-remove">Kommende europäische Feiertage</h3><div class="w-small w-muted">National gültige Feiertage der nächsten 14 Tage, nach Datum gruppiert.</div></div><a class="uk-button uk-button-default uk-button-small" href="/system/tools/european-holidays"><span uk-icon="calendar"></span> Alle Feiertage</a></div></div>';
        if (!$rows) {
            echo '<div class="w-empty">In den nächsten 14 Tagen sind keine europäischen Feiertage hinterlegt.</div></section>';
            return;
        }
        echo '<div class="w-table-wrap"><table class="uk-table uk-table-small uk-table-divider uk-table-middle w-dashboard-holidays"><thead><tr><th>Datum</th><th>Feiertag</th><th>Länder</th></tr></thead><tbody>';
        foreach ($rows as $row) {
            $dateLabel = date('d.m.Y', strtotime((string)$row['holiday_date']));
            $codes = trim((string)($row['country_codes'] ?? $row['country_code'] ?? ''));
            $countryNames = implode(', ', array_map(
                static fn(string $code): string => CountryDisplayService::name($code),
                preg_split('/\s*,\s*/', $codes, -1, PREG_SPLIT_NO_EMPTY) ?: []
            ));
            $tooltip = json_encode(['title' => e($countryNames), 'pos' => 'top'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            echo '<tr><td class="w-dashboard-holiday-date"><strong>'.e($dateLabel).'</strong></td><td class="w-dashboard-holiday-name">'.e((string)$row['holiday_name']);
            EuropeanHolidaySourcesRenderer::render($row['_sources'] ?? [], $row);
            echo '</td><td class="w-dashboard-holiday-countries"><span class="uk-label w-badge-inactive" tabindex="0" title="'.e($countryNames).'" aria-label="'.e($countryNames).'" uk-tooltip="'.e($tooltip).'">'.e($codes).'</span></td></tr>';
        }
        echo '</tbody></table></div></section>';
    }
}
