<?php
use App\Services\FreightMatrixPdfSpacingTiers as MatrixTiers;

$tierRaw = $offerValue(MatrixTiers::KEY, '');
$tierSubmitted = $spacingSubmitted[MatrixTiers::KEY] ?? null;
if (\App\Tenancy\TenantDesignParameterContext::active()) {
    $tierSubmitted = \App\Tenancy\TenantDesignParameterContext::panel()['submitted'][MatrixTiers::KEY] ?? null;
}
if (is_string($tierSubmitted)) $tierRaw = $tierSubmitted;
else $tierRaw = MatrixTiers::initial($tierRaw, $offerValue('pdf_freight_matrix_large_row_padding_mm', '0.5'), $offerValue('pdf_freight_matrix_row_padding_mm', '2'));
try { $tierRows = MatrixTiers::decode($tierRaw); } catch (\InvalidArgumentException) { $tierRows = []; }
$tierErrors = is_string($tierSubmitted) ? MatrixTiers::errors($tierRows) : [];
?>
<div class="wc-design-field wc-stack wc-stack--vertical" data-matrix-spacing>
    <h4 class="wc-card__title" id="matrix-spacing-title">Zeilenabstand nach Zeilenanzahl</h4>
    <small>Jahres- und Tagespreisofferten: Maßgeblich ist die Anzahl der Datenzeilen je Frachtmatrix, ohne Tabellenköpfe. Ab der jeweiligen Grenze gilt der zugeordnete Abstand oben und unten für alle Datenzeilen. Unterhalb der ersten Grenze und für Tabellenköpfe gilt der allgemeine Matrixabstand.</small>
    <input type="hidden" name="<?= e(MatrixTiers::KEY) ?>" value="<?= e($tierRaw) ?>" data-design-compound aria-labelledby="matrix-spacing-title">
    <div class="wc-stack wc-stack--vertical" data-matrix-spacing-rows>
        <?php foreach ($tierRows as $tierIndex => $tierRow): ?>
        <div class="wc-stack wc-stack--vertical" data-matrix-spacing-row>
            <div class="wc-form-grid">
                <?php foreach (['from_rows' => 'Ab Datenzeilen', 'padding_mm' => 'Zeilenabstand (mm)'] as $tierField => $tierLabel):
                    $tierId = 'matrix-spacing-'.$tierIndex.'-'.$tierField;
                    $tierError = $tierErrors[$tierIndex][$tierField] ?? '';
                    $tierValue = is_array($tierRow) && is_scalar($tierRow[$tierField] ?? null) ? (string)$tierRow[$tierField] : '';
                ?>
                <label class="wc-field" for="<?= e($tierId) ?>"><span class="wc-field__label" id="<?= e($tierId) ?>-label"><?= e($tierLabel) ?></span><input class="wc-input" id="<?= e($tierId) ?>" type="text" inputmode="<?= $tierField === 'from_rows' ? 'numeric' : 'decimal' ?>" data-tier-field="<?= e($tierField) ?>" value="<?= e($tierValue) ?>" required aria-labelledby="<?= e($tierId) ?>-label" aria-describedby="<?= e($tierId) ?>-error" <?= $tierError !== '' ? 'aria-invalid="true"' : '' ?>><span class="wc-field__error" id="<?= e($tierId) ?>-error" <?= $tierError === '' ? 'hidden' : '' ?>><?= e($tierError) ?></span></label>
                <?php endforeach; ?>
            </div>
            <div class="wc-actions"><button class="wc-button wc-button--secondary" type="button" data-matrix-spacing-remove aria-label="Staffel <?= $tierIndex + 1 ?> entfernen">Staffel entfernen</button></div>
        </div>
        <?php endforeach; ?>
    </div>
    <p class="wc-field__help" data-matrix-spacing-empty <?= $tierRows ? 'hidden' : '' ?>>Keine Staffeln: Der allgemeine Matrixabstand gilt für alle Datenzeilen.</p>
    <div class="wc-actions"><button class="wc-button wc-button--secondary" type="button" data-matrix-spacing-add>Staffel hinzufügen</button></div>
    <div data-design-source-container></div>
</div>
