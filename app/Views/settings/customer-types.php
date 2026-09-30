<?php
declare(strict_types=1);
// Der gemeinsame Einstellungsheader ergänzt den Rücksprung automatisch.
\page_start('Kundenarten', 'Gemeinsame Auswahlwerte für die Kundenstammdaten');
$disabled = !$installed || !$canEdit;
$activeCount = count(array_filter($rows, static fn(array $row): bool => (int)$row['is_active'] === 1));
$newRow = ['name'=>'', 'sort_order'=>100, 'is_active'=>1];
if ($input && ($input['code'] ?? '') === '') {
    foreach ($newRow as $field => $default) {
        $newRow[$field] = is_scalar($input[$field] ?? null) ? $input[$field] : ($field === 'is_active' ? 0 : '');
    }
}
?>
<div class="wc-stack uk-margin-bottom">
    <?php if (!$disabled): ?><a class="uk-button w-primary" href="#new-customer-type">Neue Kundenart</a><?php endif; ?>
</div>
<?php if (!$installed): ?><div class="uk-alert uk-alert-warning" role="alert">Zum Verwalten bitte zuerst Datenbankmigration 363 ausführen.</div><?php endif; ?>
<?php if ($error !== ''): ?><div class="uk-alert uk-alert-danger" role="alert"><?= \e($error) ?></div><?php elseif (isset($_GET['saved'])): ?><div class="uk-alert uk-alert-success" role="status">Kundenart gespeichert.</div><?php endif; ?>
<div class="wc-stack wc-stack--vertical">
<section class="wc-card" aria-labelledby="customer-type-list-title">
    <div class="wc-card__header">
        <h2 class="wc-card__title" id="customer-type-list-title">Kundenarten</h2>
        <div class="wc-stack"><span class="wc-badge wc-badge--neutral"><?= $activeCount ?> aktiv</span><span class="wc-badge wc-badge--neutral"><?= count($rows) - $activeCount ?> inaktiv</span></div>
    </div>
    <p class="wc-card__subtitle">Bezeichnungen und Reihenfolge gelten auch für bestehende Kundenstammdaten. Niedrigere Sortierwerte erscheinen zuerst.</p>
    <?php if (!$rows): ?>
        <p class="uk-margin-top">Noch keine Kundenarten vorhanden.</p>
    <?php else: ?>
    <div class="wc-table-wrap uk-margin-top">
    <table class="wc-table wc-table--responsive">
        <caption class="uk-hidden-visually">Kundenarten bearbeiten</caption>
        <thead><tr><th scope="col" class="uk-width-1-2">Bezeichnung</th><th scope="col">Sortierung</th><th scope="col">Status</th><th scope="col">Aktion</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $row):
            $code = $row['code'];
            $savedName = (string)$row['name'];
            if ($input && ($input['code'] ?? '') === $code) {
                foreach (['name', 'sort_order', 'is_active'] as $field) {
                    $row[$field] = is_scalar($input[$field] ?? null) ? $input[$field] : ($field === 'is_active' ? 0 : '');
                }
            }
            $formId = 'customer-type-form-' . $code;
        ?>
        <tr>
            <td data-label="Bezeichnung">
                <form id="<?= \e($formId) ?>" method="post" action="/system/settings/customer-types">
                    <?= \csrf_field() ?><input type="hidden" name="code" value="<?= \e($code) ?>">
                    <input class="wc-input" aria-label="Bezeichnung: <?= \e($savedName) ?>" name="name" value="<?= \e((string)$row['name']) ?>" maxlength="160" required<?= $disabled ? ' disabled' : '' ?>>
                </form>
            </td>
            <td data-label="Sortierung"><input class="wc-input" form="<?= \e($formId) ?>" aria-label="Sortierung: <?= \e($savedName) ?>" name="sort_order" type="number" min="0" max="10000" value="<?= \e((string)$row['sort_order']) ?>" required<?= $disabled ? ' disabled' : '' ?>></td>
            <td data-label="Status"><label><input class="uk-checkbox" form="<?= \e($formId) ?>" type="checkbox" name="is_active" value="1" aria-label="Aktiv: <?= \e($savedName) ?>"<?= (int)$row['is_active'] === 1 ? ' checked' : '' ?><?= $disabled ? ' disabled' : '' ?>> Aktiv</label></td>
            <td data-label="Aktion"><button class="uk-button uk-button-default" form="<?= \e($formId) ?>" type="submit" aria-label="Speichern: <?= \e($savedName) ?>"<?= $disabled ? ' disabled' : '' ?>>Speichern</button></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
    <p class="wc-field__help uk-margin-top">Inaktive Kundenarten bleiben bei bestehenden Zuordnungen erhalten. Für neue Zuordnungen stehen sie nicht zur Auswahl.</p>
</section>
<section class="wc-card" id="new-customer-type" aria-labelledby="new-customer-type-title">
    <div class="wc-card__header"><h2 class="wc-card__title" id="new-customer-type-title">Neue Kundenart</h2></div>
    <form method="post" action="/system/settings/customer-types">
        <?= \csrf_field() ?><input type="hidden" name="code" value="">
        <fieldset class="uk-fieldset"<?= $disabled ? ' disabled' : '' ?>>
            <div class="wc-form-grid">
                <div class="wc-field wc-form-grid__wide"><label for="customer-type-name-new">Bezeichnung</label><input class="wc-input" id="customer-type-name-new" name="name" value="<?= \e((string)$newRow['name']) ?>" maxlength="160" required></div>
                <div class="wc-field wc-form-grid__third"><label for="customer-type-sort-new">Sortierung</label><input class="wc-input" id="customer-type-sort-new" name="sort_order" type="number" min="0" max="10000" value="<?= \e((string)$newRow['sort_order']) ?>" required></div>
            </div>
            <div class="wc-stack uk-margin-top">
                <label><input class="uk-checkbox" type="checkbox" name="is_active" value="1"<?= (int)$newRow['is_active'] === 1 ? ' checked' : '' ?>> Aktiv</label>
                <button class="uk-button w-primary" type="submit">Kundenart anlegen</button>
            </div>
        </fieldset>
    </form>
</section>
</div>
<?php \page_end(); ?>
