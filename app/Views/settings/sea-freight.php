<?php declare(strict_types=1);
page_start('Seefracht-Einstellungen', 'Carrier, Abgangs- und Zielarten, separate Kosten und Incoterm-Legende.');
alert_saved();
?>
<div class="w-card uk-margin-bottom">
    <div class="w-actionbar">
        <h2 class="w-card-title uk-margin-remove">Seefracht</h2>
        <a class="uk-button uk-button-default" href="/system/settings/blocks"><span uk-icon="arrow-left"></span> Zur Bausteinübersicht</a>
    </div>
    <?php if ($error !== ''): ?>
        <div class="uk-alert-danger" role="alert"><?= e($error) ?></div>
    <?php endif; ?>
    <?php if (!$blocks): ?>
        <p>Es ist noch kein Seefracht-Baustein vorhanden. Legen Sie ihn zuerst in der Bausteinübersicht an.</p>
    <?php else: ?>
        <form method="get" action="/system/settings/sea-freight" class="uk-padding-small uk-form-stacked">
            <label class="uk-form-label" for="sea-settings-block">Seefracht-Baustein</label>
            <div class="uk-grid-small uk-flex-bottom" uk-grid>
                <div class="uk-width-expand@s">
                    <select class="uk-select" id="sea-settings-block" name="block_id">
                        <?php foreach ($blocks as $block): ?>
                            <option value="<?= (int)$block['id'] ?>"<?= (int)($selectedBlock['id'] ?? 0) === (int)$block['id'] ? ' selected' : '' ?>><?= e($block['name'].(empty($block['is_active']) ? ' (inaktiv)' : '')) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="uk-width-auto@s"><button class="uk-button uk-button-default" type="submit">Anzeigen</button></div>
            </div>
        </form>
    <?php endif; ?>
</div>
<?php if ($selectedBlock): ?>
<form method="post" action="/system/settings/sea-freight" class="w-form-panel">
    <?= csrf_field() ?>
    <input type="hidden" name="block_id" value="<?= (int)$selectedBlock['id'] ?>">
    <input type="hidden" name="revision" value="<?= e($revision) ?>">
    <input type="hidden" name="sea_extra_definitions_present" value="1">
    <h2 class="w-section-title"><?= e($selectedBlock['name']) ?></h2>
    <div class="uk-grid-small" uk-grid>
        <?= \App\Services\SeaFreightRenderer::costSettingsHtml(
            $defaults['extra_definitions'] ?? null,
            !array_key_exists('show_incoterm_legend_pdf', $defaults) || !empty($defaults['show_incoterm_legend_pdf']),
            $defaults['carrier_options'] ?? null,
            $defaults['incoterm_definitions'] ?? null
        ) ?>
    </div>
    <div class="uk-margin-top"><button class="uk-button w-primary" type="submit"><span uk-icon="check"></span> Seefracht-Einstellungen speichern</button></div>
</form>
<?php endif; page_end(); ?>
