<?php
/** @var array $settingsSections @var bool $mobile @var callable $isActive */
foreach ($settingsSections as $sectionLabel => $sectionItems) {
    if ($mobile) {
        echo '<li class="w-offcanvas-section-label">'.e($sectionLabel).'</li>';
    } else {
        echo '<div class="w-settings-dropdown-section"><div class="w-settings-dropdown-title">'.e($sectionLabel).'</div><ul class="uk-nav uk-navbar-dropdown-nav">';
    }
    foreach ($sectionItems as [$href, $label, $icon]) {
        echo \App\Views\SubmenuLinkRenderer::item($href, $label, $icon, $isActive($href), \App\Admin\SettingsNavigationCatalog::scopeCode($href));
    }
    if (!$mobile) echo '</ul></div>';
}
