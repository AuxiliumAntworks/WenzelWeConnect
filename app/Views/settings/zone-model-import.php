<?php

use App\Admin\Ui;

/** @var string $raw */
/** @var string $country */
/** @var array<string,mixed>|null $preview */
/** @var list<array<string,mixed>> $countries */
/** @var list<array<string,mixed>> $models */

\page_start(
    'Zonenmodell importieren',
    'Globale Zonen und PLZ-Bereiche aus Excel- oder CSV-Daten übernehmen.',
    null,
    'Angebote & Preise'
);

$countryOptions = ['' => 'Bitte wählen'];
foreach ($countries as $item) {
    $code = (string)($item['country_code'] ?? '');
    $countryOptions[$code] = (string)($item['name'] ?? '').' · '.$code;
}
$modelOptions = ['0' => 'Nur für Ergänzen oder Ersetzen auswählen'];
foreach ($models as $model) {
    $modelOptions[(string)(int)($model['id'] ?? 0)] = (string)($model['country_code'] ?? '').' · '.(string)($model['name'] ?? '');
}
?>

<div class="wc-actionbar">
    <div>
        <h2 class="wc-card__title">Zonenmodell importieren</h2>
        <p class="wc-card__subtitle">PLZ-Bereiche und ihre Zonenzuordnung aus einer kopierten Tabelle prüfen und übernehmen.</p>
    </div>
    <div class="wc-actions">
        <?= Ui::button('Zonenmodelle', '/system/settings/zone-models', 'primary', 'location') ?>
        <?= Ui::button('Lademittel', '/system/settings/package-sizes', 'secondary', 'grid') ?>
    </div>
</div>

<?= Ui::alert(
    'Dieser Import enthält ausschließlich Zonenmodelle. Frachtpreise und Matrizen werden nicht global importiert.',
    'info',
    'Fachliche Abgrenzung'
) ?>

<?php if ($preview): ?>
    <?php foreach ((array)($preview['errors'] ?? []) as $message): ?>
        <?= Ui::alert((string)$message, 'danger', 'Import kann nicht ausgeführt werden') ?>
    <?php endforeach; ?>
    <?php foreach ((array)($preview['warnings'] ?? []) as $message): ?>
        <?= Ui::alert((string)$message, 'warning', 'Prüfhinweis') ?>
    <?php endforeach; ?>
<?php endif; ?>

<form method="post" class="wc-card uk-margin-bottom">
    <?= \csrf_field() ?>
    <input type="hidden" name="action" value="preview">
    <div class="wc-card__header">
        <div>
            <h3 class="wc-card__title">Importdaten prüfen</h3>
            <p class="wc-card__subtitle">Land auswählen und Daten direkt aus Excel oder einer CSV-Datei einfügen.</p>
        </div>
        <?= Ui::badge('Schritt 1', 'primary', 'search') ?>
    </div>

    <div class="uk-grid-small" uk-grid>
        <div class="uk-width-1-3@m wc-field">
            <label class="wc-field__label" for="zone-import-country">Land <span class="wc-field__required" aria-hidden="true">*</span></label>
            <?= Ui::dropdown('country_code', $countryOptions, $country, 'zone-import-country', ['required' => true]) ?>
        </div>
        <div class="uk-width-1-1 wc-field">
            <label class="wc-field__label" for="zone-import-data">Excel-/CSV-Daten <span class="wc-field__required" aria-hidden="true">*</span></label>
            <textarea class="wc-textarea" id="zone-import-data" rows="12" name="clipboard_data" data-editorjs="off" required placeholder="PLZ von&#9;PLZ bis&#9;Zone&#10;1000&#9;1999&#9;1"><?= e($raw) ?></textarea>
            <div class="wc-field__help">Unterstützt werden „PLZ von / PLZ bis / Zone“ sowie „PLZ / Zone“. Trennzeichen: Tabulator, Semikolon oder Komma.</div>
        </div>
    </div>
    <div class="wc-actions uk-margin-top">
        <?= Ui::button('Import prüfen', '', 'primary', 'search', ['type' => 'submit']) ?>
    </div>
</form>

<?php if ($preview && !empty($preview['rows'])): ?>
    <div class="uk-grid-small uk-child-width-1-3@m uk-margin" uk-grid>
        <?php foreach ([
            ['Land', (string)($preview['country'] ?? '—'), 'world'],
            ['Zonen', (string)count((array)($preview['zones'] ?? [])), 'location'],
            ['PLZ-Bereiche', (string)count((array)($preview['rows'] ?? [])), 'list'],
        ] as [$label, $value, $icon]): ?>
            <div><div class="wc-card"><div class="wc-card__header"><div><div class="wc-field__help"><?= e($label) ?></div><strong class="uk-text-large"><?= e($value) ?></strong></div><span aria-hidden="true" uk-icon="icon: <?= e($icon) ?>; ratio: 1.2"></span></div></div></div>
        <?php endforeach; ?>
    </div>

    <section class="wc-card uk-margin-bottom">
        <div class="wc-card__header">
            <div><h3 class="wc-card__title">Vorschau</h3><p class="wc-card__subtitle">Erkannte PLZ-Bereiche vor dem Import kontrollieren.</p></div>
            <?= Ui::badge(count((array)$preview['rows']).' Bereiche', 'primary', 'list') ?>
        </div>
        <div class="wc-table-wrap">
            <table class="wc-table">
                <thead><tr><th>Zone</th><th>PLZ von</th><th>PLZ bis</th></tr></thead>
                <tbody><?php foreach ((array)$preview['rows'] as $row): ?><tr><td><?= (int)($row['zone'] ?? 0) ?></td><td><?= e((string)($row['from'] ?? '')) ?></td><td><?= e((string)($row['to'] ?? '')) ?></td></tr><?php endforeach; ?></tbody>
            </table>
        </div>
    </section>

    <?php if (empty($preview['errors'])): ?>
        <form method="post" class="wc-card">
            <?= \csrf_field() ?>
            <input type="hidden" name="action" value="import">
            <input type="hidden" name="clipboard_data" value="<?= e($raw) ?>">
            <input type="hidden" name="country_code" value="<?= e((string)($preview['country'] ?? '')) ?>">
            <div class="wc-card__header">
                <div><h3 class="wc-card__title">Import ausführen</h3><p class="wc-card__subtitle">Zielmodell und Übernahmemodus festlegen.</p></div>
                <?= Ui::badge('Schritt 2', 'primary', 'check') ?>
            </div>
            <div class="uk-grid-small" uk-grid>
                <div class="uk-width-1-2@m"><?= Ui::textField('zone_model_name', 'Bezeichnung', 'Import '.(string)($preview['country'] ?? '').' '.date('Y-m-d'), ['required' => true, 'id' => 'zone-import-name']) ?></div>
                <div class="uk-width-1-2@m"><?= Ui::textField('sender_location_label', 'Absender-/Standortlogik', '', ['id' => 'zone-import-sender']) ?></div>
                <div class="uk-width-1-2@m wc-field"><label class="wc-field__label" for="zone-import-mode">Importmodus</label><?= Ui::dropdown('import_mode', ['new'=>'Neues Zonenmodell','merge'=>'Bestehendes Modell ergänzen','replace'=>'Bestehendes Modell ersetzen'], 'new', 'zone-import-mode') ?></div>
                <div class="uk-width-1-2@m wc-field"><label class="wc-field__label" for="zone-import-existing">Bestehendes Zonenmodell</label><?= Ui::dropdown('existing_zone_model_id', $modelOptions, '0', 'zone-import-existing') ?></div>
            </div>
            <div class="wc-actions uk-margin-top">
                <?= Ui::button('Zonenmodell importieren', '', 'primary', 'check', ['type' => 'submit', 'onclick' => "return confirm('Zonenmodell jetzt importieren?')"]) ?>
            </div>
        </form>
    <?php endif; ?>
<?php endif; ?>

<?php \page_end(); ?>
