<?php
declare(strict_types=1);

namespace App\Views;

final class CountryRegionRenderer
{
    public static function select(array $rows, string $name, string $countryCode, int $selectedId = 0, string $extraAttrs = ''): string {
        $countryCode = strtoupper(substr(trim($countryCode),0,2));
        $html = '<select class="uk-select js-region-select" data-region-select="1" data-country-field="country_code" name="'.e($name).'"'.($extraAttrs !== '' ? ' '.$extraAttrs : '').'>';
        $html .= '<option value="">Kein Bundesland / keine Region</option>';
        foreach ($rows as $row) {
            $cc = strtoupper((string)$row['country_code']);
            $label = trim((string)$row['name']);
            $code = trim((string)$row['region_code']);
            $html .= '<option value="'.(int)$row['id'].'" data-country="'.e($cc).'"'.selected($selectedId,(int)$row['id']).'>'.e($label.($code !== '' ? ' · '.$code : '')).'</option>';
        }
        $html .= '</select><div class="w-small w-muted uk-margin-small-top">Optional. Die Auswahl richtet sich nach dem gewählten Land.</div>';
        return $html;
    }

    public static function script(): string {
        return '<script src="/assets/admin/country-regions.js?v=1"></script>';
    }
}
