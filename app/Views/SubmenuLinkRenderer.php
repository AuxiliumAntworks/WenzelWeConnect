<?php
declare(strict_types=1);
namespace App\Views;

final class SubmenuLinkRenderer
{
    public static function item(string $href, string $label, string $icon, bool $active = false, string $badge = ''): string
    {
        $scopeBadge = in_array($badge, ['M', 'G'], true);
        return '<li class="w-submenu-item'.($active ? ' uk-active' : '').'">'
            .'<a class="w-submenu-link" href="'.e($href).'"><span uk-icon="'.e($icon).'" aria-hidden="true"></span><span'.($scopeBadge ? ' class="w-submenu-label--scope"' : '').'>'.e($label).($scopeBadge ? SettingsScopeBadge::render($badge) : ($badge !== '' ? ' <span>'.\App\Admin\Ui::badge($badge).'</span>' : '')).'</span></a>'
            .'<a class="w-submenu-new-tab" href="'.e($href).'" target="_blank" rel="noopener" title="In neuem Tab öffnen" aria-label="'.e($label).' – In neuem Tab öffnen"><span uk-icon="push" aria-hidden="true"></span></a></li>';
    }
}
