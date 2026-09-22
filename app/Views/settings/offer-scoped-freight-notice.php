<?php

use App\Admin\Ui;

\page_start(
    'Angebotsgebundene Frachtkosten',
    'Frachtkosten-Matrizen werden direkt im jeweiligen Angebot verwaltet.',
    null,
    'Angebote & Preise'
);
?>

<div class="wc-actionbar">
    <div>
        <h2 class="wc-card__title">Frachtkosten-Matrizen sind angebotsgebunden</h2>
        <p class="wc-card__subtitle">Die frühere zentrale Matrixpflege und der globale Frachtkosten-Import werden nicht mehr verwendet.</p>
    </div>
    <div class="wc-actions">
        <?= Ui::button('Zu den Angeboten', '/system/offers', 'primary', 'file-text') ?>
        <?= Ui::button('Globale Zonenmodelle', '/system/settings/zone-models', 'secondary', 'location') ?>
    </div>
</div>

<?= Ui::alert(
    'Frachtkosten, Preisstaffeln und Matrizen werden ausschließlich im jeweiligen Angebot gespeichert und bearbeitet. Global bleiben nur die Zonenmodelle einschließlich ihrer Zonen und PLZ-Zuordnungen erhalten.',
    'info',
    'Zentrale Funktion entfernt'
) ?>

<section class="wc-card uk-margin-top">
    <div class="wc-card__header">
        <div>
            <h3 class="wc-card__title">So geht es weiter</h3>
            <p class="wc-card__subtitle">Öffnen Sie ein Angebot und bearbeiten Sie die Frachtkosten im dort eingefügten Frachtkosten-Baustein.</p>
        </div>
        <?= Ui::badge('Angebotsgebunden', 'primary', 'lock') ?>
    </div>
    <div class="wc-actions">
        <?= Ui::button('Angebot auswählen', '/system/offers', 'primary', 'arrow-right') ?>
        <?= Ui::button('Lademittel verwalten', '/system/settings/package-sizes', 'ghost', 'grid') ?>
    </div>
</section>

<?php \page_end(); ?>
