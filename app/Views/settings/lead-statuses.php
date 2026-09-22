<?php

use App\Admin\Ui;

/** @var list<array<string,mixed>> $rows */
/** @var bool $schemaReady */
/** @var string $error */

$activeCount = count(array_filter($rows, static fn (array $row): bool => !empty($row['is_active'])));
$closedCount = count(array_filter($rows, static fn (array $row): bool => !empty($row['is_closed'])));
$displayRows = $rows;
for ($newIndex = 0; $newIndex < 3; $newIndex++) {
    $displayRows[] = [
        'sort_order' => 100 + ($newIndex * 10),
        'code' => '',
        'name' => '',
        'is_active' => 1,
        'is_closed' => 0,
        '_new' => true,
    ];
}

\page_start('Leadstati', 'Statuswerte für Leads zentral verwalten.');
\alert_saved();
?>

<div class="wc-stack wc-stack--vertical">
    <?php if ($error !== ''): ?>
        <?= Ui::alert($error, 'danger', 'Speichern nicht möglich') ?>
    <?php endif; ?>

    <?php if (!$schemaReady): ?>
        <?= Ui::alert('Die Datenbankstruktur für Leads ist nicht vollständig verfügbar. Bitte die Lead-Migrationen prüfen.', 'warning', 'Funktion noch nicht bereit') ?>
    <?php endif; ?>

    <div class="wc-actionbar">
        <div>
            <h2 class="wc-card__title">Leadstati verwalten</h2>
            <p class="wc-card__subtitle">Zentrale Statuslogik für Lead-Liste, Kalender, Leadformular und Statuswechsel.</p>
        </div>
        <div class="wc-actions">
            <?= Ui::button('Einstellungen', '/system/settings/offers', 'secondary', 'settings') ?>
            <?= Ui::button('Leads öffnen', '/system/leads', 'secondary', 'list') ?>
            <?= Ui::button('Änderungen speichern', '', 'primary', 'check', [
                'type' => 'submit',
                'form' => 'lead-status-form',
                'disabled' => !$schemaReady,
            ]) ?>
        </div>
    </div>

    <div class="wc-lead-status-summary">
        <div class="wc-card wc-lead-status-summary__item">
            <span class="wc-field__help">Statuswerte gesamt</span>
            <strong><?= count($rows) ?></strong>
        </div>
        <div class="wc-card wc-lead-status-summary__item">
            <span class="wc-field__help">Aktiv auswählbar</span>
            <strong><?= $activeCount ?></strong>
        </div>
        <div class="wc-card wc-lead-status-summary__item">
            <span class="wc-field__help">Als abgeschlossen markiert</span>
            <strong><?= $closedCount ?></strong>
        </div>
    </div>

    <?= Ui::alert(
        '„Abgeschlossen“ kennzeichnet einen Lead als fachlich beendet. Deaktivierte Statuswerte bleiben bei bestehenden Leads weiterhin lesbar, können aber nicht mehr neu ausgewählt werden.',
        'info',
        'Wirkung der Statusdefinition'
    ) ?>

    <form method="post" action="/system/settings/lead-statuses" id="lead-status-form">
        <?= \csrf_field() ?>
        <section class="wc-section" aria-labelledby="lead-status-section-title">
            <header class="wc-section__header">
                <span class="wc-section__icon" aria-hidden="true" uk-icon="tag"></span>
                <div class="wc-section__heading">
                    <h3 class="wc-section__title" id="lead-status-section-title">Statusdefinitionen</h3>
                    <p class="wc-section__subtitle">Reihenfolge, technische Zuordnung und fachliche Wirkung der Leadstati bearbeiten.</p>
                </div>
            </header>
            <div class="wc-section__body">
                <div class="wc-table-wrap">
                    <table class="wc-table wc-lead-status-table">
                        <thead>
                            <tr>
                                <th>Sortierung</th>
                                <th>Technischer Schlüssel</th>
                                <th>Bezeichnung</th>
                                <th>Verfügbarkeit</th>
                                <th>Fachliche Wirkung</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($displayRows as $index => $row): ?>
                                <?php $isNew = !empty($row['_new']); ?>
                                <tr class="<?= $isNew ? 'wc-lead-status-table__new' : '' ?>">
                                    <td class="wc-lead-status-table__sort">
                                        <label class="uk-hidden" for="lead-status-sort-<?= $index ?>">Sortierung <?= $index + 1 ?></label>
                                        <input class="wc-input" id="lead-status-sort-<?= $index ?>" type="number" min="0" step="1" name="sort_order[]" value="<?= e((string)($row['sort_order'] ?? 100)) ?>">
                                    </td>
                                    <td>
                                        <label class="uk-hidden" for="lead-status-code-<?= $index ?>">Technischer Schlüssel <?= $index + 1 ?></label>
                                        <input class="wc-input" id="lead-status-code-<?= $index ?>" name="code[]" value="<?= e((string)($row['code'] ?? '')) ?>" placeholder="z. B. waiting_customer" autocomplete="off">
                                        <?php if ($isNew): ?><div class="wc-field__help">Wird aus der Bezeichnung erzeugt, wenn das Feld leer bleibt.</div><?php endif; ?>
                                    </td>
                                    <td>
                                        <label class="uk-hidden" for="lead-status-name-<?= $index ?>">Bezeichnung <?= $index + 1 ?></label>
                                        <input class="wc-input" id="lead-status-name-<?= $index ?>" name="name[]" value="<?= e((string)($row['name'] ?? '')) ?>" placeholder="z. B. Warte auf Kunde">
                                        <?php if ($isNew): ?><div class="uk-margin-small-top"><?= Ui::badge('Neuer Status', 'neutral', 'plus') ?></div><?php endif; ?>
                                    </td>
                                    <td>
                                        <?= Ui::checkbox(
                                            'is_active['.$index.']',
                                            'Aktiv',
                                            !empty($row['is_active']),
                                            '1',
                                            'Im Leadformular auswählbar.',
                                            ['id' => 'lead-status-active-'.$index]
                                        ) ?>
                                    </td>
                                    <td>
                                        <?= Ui::checkbox(
                                            'is_closed['.$index.']',
                                            'Abgeschlossen',
                                            !empty($row['is_closed']),
                                            '1',
                                            'Lead gilt als fachlich beendet.',
                                            ['id' => 'lead-status-closed-'.$index]
                                        ) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </form>

    <?= Ui::alert(
        'Den technischen Schlüssel nach dem ersten Einsatz nicht mehr umbenennen. Bestehende Leads speichern ihn dauerhaft in leads.status_code.',
        'warning',
        'Technischer Schlüssel'
    ) ?>
</div>

<?php \page_end(); ?>
