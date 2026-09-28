<?php
/** @var array $mainItems @var array $groups @var callable $isActive */
use App\Views\SubmenuLinkRenderer;
use App\Views\ViewRenderer;
?>
<?php foreach ($mainItems as [$href, $label, $icon]): ?>
<li class="wc-mobile-nav-group wc-mobile-nav<?= $isActive($href) ? ' is-current uk-active' : '' ?>">
    <a class="wc-mobile-nav__summary" href="<?= e($href) ?>"<?= $href === '/mail' ? ' target="wenzel-wemail"' : '' ?>>
        <span class="wc-mobile-nav__icon" uk-icon="<?= e($icon) ?>" aria-hidden="true"></span>
        <span class="wc-mobile-nav__title"><?= e($label) ?></span>
        <span class="wc-mobile-nav__chevron" uk-icon="arrow-right" aria-hidden="true"></span>
    </a>
</li>
<?php endforeach; ?>
<?php foreach ($groups as $key => $group): ?>
<li class="wc-mobile-nav-group">
    <details id="wc-mobile-nav-<?= e($key) ?>" class="wc-mobile-nav<?= $group['active'] ? ' is-current' : '' ?>" data-mobile-nav-group="<?= e($key) ?>"<?= $group['active'] ? ' open' : '' ?>>
        <summary class="wc-mobile-nav__summary">
            <span class="wc-mobile-nav__icon" uk-icon="<?= e($group['icon']) ?>" aria-hidden="true"></span>
            <span class="wc-mobile-nav__title"><?= e($group['title']) ?></span>
            <span class="wc-mobile-nav__chevron" uk-icon="chevron-down" aria-hidden="true"></span>
        </summary>
        <div class="wc-mobile-nav__body">
            <?php if ($key === 'user'): ?>
                <p class="w-small">Angemeldet als<br><strong><?= e($group['userName']) ?></strong></p>
            <?php endif; ?>
            <ul class="uk-nav uk-nav-default">
                <?php if ($key === 'settings'): ?>
                    <?= SubmenuLinkRenderer::item('/system/settings/offers', 'Einstellungen', 'settings', $group['active']) ?>
                    <?= (new ViewRenderer())->render('navigation/settings-sections', ['settingsSections'=>$group['sections'], 'mobile'=>true, 'isActive'=>$isActive]) ?>
                <?php else: ?>
                    <?php foreach ($group['sections'] as $sectionLabel => $sectionItems): ?>
                        <?php if ($sectionLabel !== ''): ?><li class="<?= $key === 'customers' ? 'uk-nav-header' : 'w-offcanvas-section-label' ?>"><?= e($sectionLabel) ?></li><?php endif; ?>
                        <?php foreach ($sectionItems as [$href, $label, $icon]): ?>
                            <?= SubmenuLinkRenderer::item($href, $label, $icon, $isActive($href)) ?>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                <?php endif; ?>
                <?php if ($key === 'user'): ?>
                    <li class="uk-nav-divider"></li>
                    <li><a class="w-user-logout" href="/system/logout"><span uk-icon="sign-out" aria-hidden="true"></span><span>Abmelden</span></a></li>
                <?php endif; ?>
            </ul>
        </div>
    </details>
</li>
<?php endforeach; ?>
