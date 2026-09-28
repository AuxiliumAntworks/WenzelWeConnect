<?php page_start('Ablehnungsgründe', 'Gründe für abgelehnte Angebote verwalten.'); alert_saved(); ?>
<form method="post" class="w-form-panel">
    <?= csrf_field() ?>
    <div class="w-actionbar">
        <div><h2 class="w-card-title">Ablehnungsgründe</h2><p class="w-card-subtitle">Bezeichnung, Reihenfolge und Verfügbarkeit für die Angebotsablehnung pflegen.</p></div>
        <button class="uk-button w-primary" type="submit">Speichern</button>
    </div>
    <p>Neue Gründe in die leeren Zeilen eintragen. Kleinere Sortierwerte erscheinen zuerst. Zum Deaktivieren das Häkchen „Aktiv“ entfernen.</p>
    <p class="w-muted">Deaktivierte Gründe stehen für neue Ablehnungen nicht mehr zur Auswahl. Bereits gespeicherte Ablehnungsgründe an Angeboten bleiben unverändert.</p>
    <?php require __DIR__.'/offer-rejection-reason-fields.php'; ?>
</form>
<?php page_end(); ?>
