<?php
declare(strict_types=1);

namespace App\Views;

final class CountrySelectRenderer
{
    public static function select(array $options, string $name, ?string $selected = 'AT', bool $required = false, bool $includeEmpty = false, string $emptyLabel = 'Alle Länder', string $extraAttrs = ''): string {
        $selected = \App\Services\VatNumberService::countryCodeNormalize((string)$selected);
        $attrs = trim($extraAttrs);
        $html = '<select class="uk-select js-country-select" data-country-select="1" name="'.e($name).'"'.($required ? ' required' : '').($attrs !== '' ? ' '.$attrs : '').'>';
        if ($includeEmpty) {
            $html .= '<option value=""'.selected($selected, '').'>'.e($emptyLabel).'</option>';
        }
        if ($selected !== '' && !isset($options[$selected])) {
            $options = [$selected => $selected] + $options;
        }
        foreach ($options as $code => $label) {
            $html .= '<option value="'.e((string)$code).'"'.selected($selected, (string)$code).'>'.e((string)$label).'</option>';
        }
        $html .= '</select>';
        return $html;
    }
}
