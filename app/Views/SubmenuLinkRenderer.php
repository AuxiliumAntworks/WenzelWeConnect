<?php
declare(strict_types=1);
namespace App\Views;

final class SubmenuLinkRenderer
{
    public static function item(string $href, string $label, string $icon, bool $active = false, string $badge = ''): string
    {
        return '<li class="w-submenu-item'.($active ? ' uk-active' : '').'">'
            .'<a class="w-submenu-link" href="'.e($href).'"><span uk-icon="'.e($icon).'" aria-hidden="true"></span><span>'.e($label).($badge !== '' ? ' <span>'.(in_array($badge, ['M','G'], true) ? SettingsScopeBadge::render($badge) : \App\Admin\Ui::badge($badge)).'</span>' : '').'</span></a>'
            .'<a class="w-submenu-new-tab" href="'.e($href).'" target="_blank" rel="noopener" title="In neuem Tab öffnen" aria-label="'.e($label).' – In neuem Tab öffnen"><span uk-icon="push" aria-hidden="true"></span></a></li>';
    }
}
