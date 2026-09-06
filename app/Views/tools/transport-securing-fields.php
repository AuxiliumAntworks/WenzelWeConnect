<?php
$profileValue = static fn(string $key): string => is_scalar($vehicleFields[$key] ?? null) ? (string)$vehicleFields[$key] : '';
$profileName = static fn(string $key): string => $vehiclePrefix === '' ? $key : $vehiclePrefix.'['.$key.']';
?>
<details class="uk-margin-top">
    <summary>Lastverteilung &amp; Fahrzeugangaben (optional)</summary>
    <div class="tl-grid">
        <label>Aufbauklasse laut Nachweis<select class="uk-select" data-vehicle-field="body_code" name="<?= e($profileName('body_code')) ?>">
            <?php foreach (['unknown'=>'Nicht nachgewiesen','L'=>'EN 12642 Code L','XL'=>'EN 12642 Code XL'] as $code=>$label): ?><option value="<?= $code ?>" <?= $profileValue('body_code')===$code ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select></label>
        <label>Aufbaunachweis / Dokumentreferenz<input class="uk-input" maxlength="300" data-vehicle-field="body_certificate" name="<?= e($profileName('body_certificate')) ?>" value="<?= e($profileValue('body_certificate')) ?>"></label>
        <label>Quelle / Notiz zur Lastverteilung (optional)<input class="uk-input" maxlength="300" data-vehicle-field="load_plan_ref" name="<?= e($profileName('load_plan_ref')) ?>" value="<?= e($profileValue('load_plan_ref')) ?>"></label>
    </div>
    <label>Lastverteilungsbereiche als Richtwerte (optional)<textarea data-editorjs="off" class="uk-textarea" rows="3" maxlength="5000" data-vehicle-field="load_limits" name="<?= e($profileName('load_limits')) ?>" placeholder="kg von; kg bis; Schwerpunkt cm von; Schwerpunkt cm bis"><?= e($profileValue('load_limits')) ?></textarea></label>
    <p class="w-small w-muted">Optional: je Zeile einen Gewichtsbereich und den gewünschten Längsschwerpunktbereich ab Stirnwand eingeben. Die Werte dienen als Orientierung für die Ladeplanung; ein Fahrzeug-/Herstellernachweis ist für die Eingabe nicht erforderlich. Ohne Angaben wird kein Lastverteilungsbereich abgeglichen. Zahlen ohne Einheiten eingeben; Dezimalkomma und Tausendertrennzeichen sind möglich (z. B. 24.000,50 oder 24 000,50). Zwischen Bereichen wird nicht interpoliert.</p>
</details>
