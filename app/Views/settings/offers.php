<?php
/** @var array<string,array<int,array{0:string,1:string,2:string,3:string}>> $settingsGroups */
page_start('Einstellungen', 'Zentrale Systemstruktur für Grundeinstellungen, Design, Kontaktdaten, Bausteine, Preise und Systemfunktionen.');
alert_saved();
?>
<div class="w-settings-offers-center">
    <div class="w-actionbar"><div><h2 class="w-card-title">Einstellungsmenü</h2><p class="w-card-subtitle">Fachlich nach Stammdaten, Design, Kontakten, Bausteinen, Preisen und System gegliedert.</p></div></div>
    <div class="w-settings-menu-board">
        <?php foreach ($settingsGroups as $groupTitle => $cards): ?>
            <section class="w-settings-menu-section">
                <div class="w-settings-menu-heading"><h3><?= e($groupTitle) ?></h3></div>
                <div class="uk-grid-small uk-child-width-1-1 uk-child-width-1-2@m uk-child-width-1-3@xl" uk-grid>
                    <?php foreach ($cards as [$href,$title,$text,$icon]): ?>
                        <div><a class="uk-card uk-card-default uk-card-body w-card w-settings-offer-card w-settings-menu-card uk-display-block uk-link-reset" <?= str_starts_with($href, '/system/settings/') ? 'data-settings-detail' : '' ?> href="<?= e($href) ?>"><div class="w-settings-card-title uk-margin-small-bottom"><span uk-icon="<?= e($icon) ?>"></span><strong><?= e($title) ?></strong></div><div class="w-small w-muted"><?= e($text) ?></div></a></div>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endforeach; ?>
    </div>
</div>
<?php page_end(); ?>
