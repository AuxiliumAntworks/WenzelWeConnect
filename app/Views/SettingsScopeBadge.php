<?php
declare(strict_types=1);
namespace App\Views;

/** Uses existing badge colors; full meaning stays accessible beside the short code. */
final class SettingsScopeBadge
{
    public static function render(string $code): string
    {
        $scope = match ($code) {
            'M' => ['Mandantenfähig', 'info'],
            'G' => ['Globale Einstellung – verbindlich für alle Mandanten', 'warning'],
            default => null,
        };
        if ($scope === null) return '';
        return '<span class="wc-settings-scope-badge wc-badge wc-badge--'.$scope[1].'" role="img" aria-label="'.e($scope[0]).'" title="'.e($scope[0]).'">'.e($code).'</span>';
    }
}
