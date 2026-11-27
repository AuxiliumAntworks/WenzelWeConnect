<?php

declare(strict_types=1);

use App\Services\TranslogicaImportService;

/**
 * Aktionsleiste oben in der Detailzeile (Paket C, Position freigegeben 19.11.2026): Freigeben, Ausschließen, Zuordnen
 * (Livesuche), Sofort importieren; Entscheidung je Mandant und TL-Nummer, gilt bis zur Aufhebung.
 *
 * @var array $row @var array $import @var ?array $liveDecision @var int $tenantId @var string $path @var callable $query @var array $result
 */
$tlNo = (string)$row['tl_customer_no'];
$decisionType = (string)($liveDecision['decision'] ?? '');
$returnUrl = $query(['page' => (int)($result['page'] ?? 1) > 1 ? (int)$result['page'] : null]);
$importable = TranslogicaImportService::classify($row, (array)($import['created'] ?? []), $liveDecision, true);
$hidden = csrf_field().'<input type="hidden" name="tenant" value="'.(int)$tenantId.'"><input type="hidden" name="tl_no" value="'.e($tlNo).'"><input type="hidden" name="return" value="'.e($returnUrl).'">';
$assignId = 'tlAssign'.preg_replace('/[^A-Za-z0-9]/', '', $tlNo);
?>
<div class="wc-tl-sync__actions" role="group" aria-label="Import-Aktionen für TL-Nr. <?= e($tlNo) ?>">
    <?php if ($decisionType !== 'release'): ?>
    <form method="post" action="<?= e($path) ?>" class="wc-inline-form"><?= $hidden ?><input type="hidden" name="action" value="decision"><input type="hidden" name="decision" value="release">
        <button type="submit" class="wc-button wc-button--secondary"><span uk-icon="check" aria-hidden="true"></span><span>Freigeben</span></button></form>
    <?php endif; ?>
    <?php if ($decisionType !== 'exclude'): ?>
    <form method="post" action="<?= e($path) ?>" class="wc-inline-form"><?= $hidden ?><input type="hidden" name="action" value="decision"><input type="hidden" name="decision" value="exclude">
        <button type="submit" class="wc-button wc-button--secondary"><span uk-icon="ban" aria-hidden="true"></span><span>Ausschließen</span></button></form>
    <?php endif; ?>
    <?php if ($decisionType !== ''): ?>
    <form method="post" action="<?= e($path) ?>" class="wc-inline-form"><?= $hidden ?><input type="hidden" name="action" value="decision_clear">
        <button type="submit" class="wc-button wc-button--ghost"><span uk-icon="close" aria-hidden="true"></span><span><?= e(TranslogicaImportService::DECISIONS[$decisionType] ?? '') ?> aufheben</span></button></form>
    <?php endif; ?>
    <?php if ($importable !== null): ?>
    <form method="post" action="<?= e($path) ?>" class="wc-inline-form"><?= $hidden ?><input type="hidden" name="action" value="import_single">
        <button type="submit" class="wc-button wc-button--primary" data-tl-confirm="TL-Nr. <?= e($tlNo) ?> jetzt importieren? Die Daten werden in WeConnect geschrieben (Zurücknehmen ist möglich)."><span uk-icon="play" aria-hidden="true"></span><span>Sofort importieren</span></button></form>
    <?php endif; ?>
    <form method="post" action="<?= e($path) ?>" class="wc-tl-sync__assign" data-tl-assign novalidate><?= $hidden ?><input type="hidden" name="action" value="decision"><input type="hidden" name="decision" value="assign">
        <div class="wc-field">
            <label class="wc-field__label" for="<?= e($assignId) ?>">Zuordnen zu Unternehmen</label>
            <input class="wc-input" id="<?= e($assignId) ?>" type="search" data-tl-assign-search>
            <input type="hidden" name="customer_id" value="" data-tl-assign-value data-company-picker-hint="Ordnet diese TL-Nummer dem gewählten Unternehmen zu (statt neu anzulegen).">
        </div>
        <div class="wc-tl-sync__assign-action"><span class="wc-company-picker__label wc-tl-sync__spacer" aria-hidden="true"><span>&nbsp;</span><span class="wc-company-picker__badge">Livesuche</span></span>
        <button type="submit" class="wc-button wc-button--secondary"><span uk-icon="link" aria-hidden="true"></span><span>Zuordnen</span></button></div>
    </form>
    <?php if ($importable === null && $decisionType !== 'exclude'): ?>
    <p class="w-small w-muted wc-tl-sync__actions-note"><?= ($row['category'] ?? '') === 'review' && $decisionType !== 'release' ? 'Prüffall: erst nach „Freigeben“ importierbar.' : 'Nicht importierbar (Kategorie „'.e(\App\Services\TranslogicaSyncComparison::CATEGORIES[(string)($row['category'] ?? '')] ?? '').'“).' ?></p>
    <?php endif; ?>
</div>
