<?php

use App\Admin\Ui;

/** @var list<array<string,mixed>> $types */
/** @var array<string,mixed>|null $fuelBlock */

\page_start(
    'Zuschlagsarten',
    'Zentrale Definitionen für Mehrkosten, Maut, Zusatzleistungen, SVS und Gefahrgut.',
    null,
    'Angebote & Preise'
);
?>

<div class="wc-actionbar">
    <div>
        <h2 class="wc-card__title">Zuschlagsarten</h2>
        <p class="wc-card__subtitle">Diese Liste bildet die fachlichen Zuschlagsarten für Bausteine und Angebotsprüfung ab.</p>
    </div>
    <div class="wc-actions">
        <?= Ui::button('SVS-Staffel', '/system/offers/svs-insurance', 'secondary', 'shield') ?>
        <?= Ui::button('Bausteine', '/system/offers/blocks', 'primary', 'grid') ?>
    </div>
</div>

<?= Ui::alert(
    'Die globale Treibstoffzuschlagstabelle wurde entfernt. Treibstoffstaffeln werden direkt im Baustein „Treibstoffzuschläge“ gepflegt und beim Einfügen in das Angebot übernommen.',
    'info',
    'Treibstoffzuschlag läuft über den Baustein'
) ?>

<div class="wc-actions uk-margin">
    <?php if ($fuelBlock): ?>
        <?= Ui::button(
            'Baustein „Treibstoffzuschläge“ bearbeiten',
            '/system/offers/blocks?edit='.(int)($fuelBlock['id'] ?? 0),
            'primary',
            'pencil'
        ) ?>
        <?= Ui::badge(!empty($fuelBlock['is_active']) ? 'Baustein aktiv' : 'Baustein inaktiv', !empty($fuelBlock['is_active']) ? 'success' : 'warning') ?>
    <?php else: ?>
        <?= Ui::button('Treibstoff-Baustein anlegen', '/system/offers/blocks', 'primary', 'plus') ?>
    <?php endif; ?>
</div>

<section class="wc-card">
    <div class="wc-card__header">
        <div>
            <h3 class="wc-card__title">Verfügbare Zuschlagsarten</h3>
            <p class="wc-card__subtitle">Technische und fachliche Definitionen der Zuschlagsbausteine.</p>
        </div>
        <?= Ui::badge(count($types).' Einträge', 'primary', 'list') ?>
    </div>

    <div class="wc-table-wrap">
        <table class="wc-table">
            <thead><tr><th>Zuschlag</th><th>Typ</th><th>Einheit</th><th>Beschreibung</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($types as $type): ?>
                <tr>
                    <td><strong><?= e((string)($type['name'] ?? '')) ?></strong><div class="wc-field__help"><?= e((string)($type['code'] ?? '')) ?></div></td>
                    <td><?= e((string)($type['calculation_type'] ?? '')) ?></td>
                    <td><?= e((string)(($type['unit'] ?? '') ?: '—')) ?></td>
                    <td><?= e((string)($type['description'] ?? '')) ?></td>
                    <td><?= Ui::badge(!empty($type['is_active']) ? 'Aktiv' : 'Inaktiv', !empty($type['is_active']) ? 'success' : 'neutral') ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$types): ?>
                <tr><td colspan="5"><?= Ui::emptyState('Keine Zuschlagsarten vorhanden', 'Es wurden noch keine Zuschlagsarten angelegt.', 'bolt') ?></td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php \page_end(); ?>
