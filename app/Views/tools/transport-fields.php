<?php
/** Shared presentation only: $vehicleFields and $vehiclePrefix supplied by parent view. */
$dimensionFields = [
    'length_cm'=>['Innenlänge (cm)',20,2000], 'width_cm'=>['Innenbreite (cm)',20,400],
    'height_cm'=>['Innenhöhe (cm)',20,500], 'payload_kg'=>['Verfügbare Nutzlast (kg)',0,100000],
    'rear_height_cm'=>['Hecköffnung · lichte Höhe (cm)',0,500], 'rear_width_cm'=>['Hecköffnung · lichte Breite (cm)',0,400],
    'side_height_cm'=>['Seitenöffnung · lichte Höhe (cm)',0,500], 'side_width_cm'=>['Seitenöffnung · lichte Breite (cm)',0,2000],
];
?>
<div class="tl-grid tl-grid--four">
<?php foreach ($dimensionFields as $key => [$label,$min,$max]): ?>
    <label><?= e($label) ?><input class="uk-input" type="number" step="0.01" min="<?= $min ?>" max="<?= $max ?>" required data-vehicle-field="<?= e($key) ?>" name="<?= e($vehiclePrefix === '' ? $key : $vehiclePrefix.'['.$key.']') ?>" value="<?= e(is_scalar($vehicleFields[$key] ?? null) ? (string)$vehicleFields[$key] : '') ?>"></label>
<?php endforeach; ?>
</div>
<p class="w-small w-muted">Lichte Öffnungen am Fahrzeug prüfen, einschließlich störender Bauteile. 0 bei einer Öffnung bedeutet: Beladeweg nicht verfügbar. Nutzlast nach Abzug von Hilfsmitteln. Für die Lastverteilung alle zu transportierenden Einheiten einschließlich vorhandener Ladung erfassen.</p>
<?php require __DIR__.'/transport-securing-fields.php'; ?>
