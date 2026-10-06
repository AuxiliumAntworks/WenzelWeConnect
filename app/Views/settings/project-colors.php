<?php

use App\Admin\Ui;

/** @var array{accepted:string,change_requested:string,rejected:string} $colors */

$fields = [
    ['project_action_color_accept', 'Annehmen / positiv', 'Angebot annehmen', 'check', $colors['accepted'], '#ffffff'],
    ['project_action_color_change', 'Änderungen / prüfen', 'Änderungen anfordern', 'pencil', $colors['change_requested'], '#111429'],
    ['project_action_color_reject', 'Ablehnen / negativ', 'Angebot ablehnen', 'close', $colors['rejected'], '#ffffff'],
];

$parameterPreview = \App\Tenancy\TenantDesignParameterContext::active();
\page_start('Aktionsfarben', $parameterPreview ? 'Ampelfarben des ausgewählten Designprofils verwalten und prüfen.' : 'Globale Ampelfarben für Entscheidungen im gesamten Projekt.');
\alert_saved();
require __DIR__.'/../tenancy/design-parameter-toolbar.php';
?>

<form method="post" action="/system/settings/project-colors" class="w-form-panel">
    <?= \csrf_field() ?><?php require __DIR__.'/../tenancy/design-parameter-form.php'; ?>
    <div class="w-actionbar">
        <div>
            <h2 class="w-card-title">Globale Aktionsfarben · Ampelprinzip</h2>
            <p class="w-card-subtitle"><?= $parameterPreview ? 'Diese Farben gelten in den Vorschauen des ausgewählten Designprofils. Die laufenden Arbeitsseiten und öffentlichen Ausgaben verwenden weiterhin ihren bisherigen Stand.' : 'Diese Farben gelten projektweit und werden aktuell im Kundenportal verwendet. Weitere Bereiche können dieselben Definitionen übernehmen.' ?></p>
        </div>
        <div class="w-actions">
            <?= Ui::button('Design-Katalog', '/system/settings/design-system', 'secondary', 'thumbnails') ?>
            <?= Ui::button('Kundenportal', '/system/settings/customer-portal', 'secondary') ?>
            <button data-tenant-save class="uk-button w-primary" type="submit"><span uk-icon="check"></span> Speichern</button>
        </div>
    </div>

    <div class="uk-grid-small uk-child-width-1-3@m" uk-grid>
        <?php foreach ($fields as [$key, $title, $buttonText, $icon, $value, $textColor]): ?>
            <div>
                <div class="uk-card uk-card-default uk-card-body w-card">
                    <h3 class="w-section-title"><?= e($title) ?></h3>
                    <label for="<?= e($key) ?>">Globale Farbe</label>
                    <input class="uk-input" id="<?= e($key) ?>" type="color" name="<?= e($key) ?>" value="<?= e(strtolower($value)) ?>">
                    <div class="w-small w-muted uk-margin-small-top">Aktuell: <code><?= e(strtoupper($value)) ?></code></div>
                    <div class="uk-margin-top">
                        <span class="uk-button uk-button-small" style="background:<?= e($value) ?>;color:<?= e($textColor) ?>;border:0;font-weight:700"><span uk-icon="<?= e($icon) ?>"></span> <?= e($buttonText) ?></span>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="uk-alert-primary uk-margin-top" uk-alert><strong>Systemlogik:</strong> <?php if ($parameterPreview): ?>Eigene Werte werden für das gewählte Profil gespeichert. Ohne eigene Vorgabe wird der Grundwert verwendet; Kopieren erzeugt unabhängige Werte.<?php else: ?>Die Werte liegen als globale Projektfarben in <code>offer_settings</code> und ersetzen die früher rein kundenportalbezogenen Farbschlüssel. Bestehende alte Werte bleiben als Fallback lesbar.<?php endif; ?></div>
</form>

<?php \page_end(); ?>
