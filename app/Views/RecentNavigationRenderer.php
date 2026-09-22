<?php
declare(strict_types=1);
namespace App\Views;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\TenantCustomerRelation;

final class RecentNavigationRenderer
{
    public static function columns(): string
    {
        if (!Auth::can('customers.view')) return '';
        $attributes = self::attributes('data-recent-navigation');
        $html = '<div class="wc-nav-recent"'.$attributes.'>';
        foreach (['customer'=>'Unternehmen', 'contact'=>'Ansprechpartner'] as $type=>$label) {
            $html .= '<section class="wc-nav-recent__section"><h3>Zuletzt verwendete '.\e($label).'</h3><div data-recent-list="'.$type.'" aria-live="polite"><p class="wc-nav-recent__empty">'.($attributes !== '' ? 'Noch keine Aufrufe in dieser Sitzung.' : 'Letzte Aufrufe derzeit nicht verfügbar.').'</p></div></section>';
        }
        return $html.'</div>';
    }
    public static function leadColumn(): string
    {
        $attributes = Auth::can('customers.view') ? self::attributes('data-current-leads') : '';
        return '<div class="wc-nav-recent"'.$attributes.'><section class="wc-nav-recent__section"><h3>Aktuelle Leads</h3><div data-recent-list="lead" aria-live="polite"><p class="wc-nav-recent__empty">'.($attributes !== '' ? 'Wird beim Öffnen geladen …' : 'Aktuelle Leads derzeit nicht verfügbar.').'</p></div></section></div>';
    }

    private static function attributes(string $marker): string
    {
        $attributes = '';
        try {
            if (!Auth::isViewAsActive() && !Auth::isImpersonating()) {
                $context = TenantCustomerRelation::context(Database::pdo());
                $attributes = ' '.$marker.' data-workspace="'.\e($context['workspace'] ?? 'legacy').'" data-tenant="'.(int)($context['tenant'] ?? 0).'" data-csrf="'.\e(\csrf_token()).'"';
            }
        } catch (\Throwable) { /* Navigation remains usable when the optional history is unavailable. */ }
        return $attributes;
    }

}
