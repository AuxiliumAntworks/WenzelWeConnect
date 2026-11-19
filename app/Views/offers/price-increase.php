<?php declare(strict_types=1);
// Nutzerauftrag 11.11.2026: Preiserhöhung je Angebot. Seitenkopf mit Rücksprung, Prozentsätze, Vorschau, Verlauf.
use App\Services\OfferPriceIncreasePlan as Plan;

$offerId = (int)($offerId ?? 0);
page_back_action('/system/offers/show?id='.$offerId, 'Zurück zum Angebot');
if (!empty($notReady)) {
    page_start('Preise erhöhen', 'Angebot');
    echo '<div class="uk-alert-warning" role="alert">Die Preiserhöhung ist noch nicht eingerichtet (Migration 501 ausstehend).</div>';
    page_end();
    return;
}
page_start('Preise erhöhen', 'Angebot '.(trim((string)($offer['offer_number'] ?? '')) ?: 'ohne Angebotsnummer'));
// Nutzerauftrag 16.11.2026: Erhöhung in einer Kopie; Meldung auf der Seite der Kopie.
if (!empty($applied)) echo '<div class="uk-alert-success" role="status">'.(!empty($appliedCopy) ? 'Kopie '.e(trim((string)($offer['offer_number'] ?? '')) ?: 'ohne Angebotsnummer').' angelegt, Preiserhöhung übernommen.' : 'Die Preiserhöhung wurde übernommen.').'</div>';
if (!empty($undone)) echo '<div class="uk-alert-success" role="status">Die Preiserhöhung wurde rückgängig gemacht.</div>';
if (!empty($error)) echo '<div class="uk-alert-danger" role="alert" data-price-increase-error>'.e($error).'</div>';
$money = static fn(?string $v): string => $v === null ? '' : e($v);
?>
<div class="wc-stack wc-stack--vertical">
<?php if ($locked): ?>
    <div class="uk-alert-warning" role="alert" data-price-increase-locked>Das Angebot ist durch Versand, Status oder Freigabe gesperrt. Rückgängig ist hier nicht möglich.</div>
<?php endif; ?>
    <section class="wc-section" id="price-increase-percents">
        <header class="wc-section__header"><div class="wc-section__heading"><h3 class="wc-section__title">Prozentsätze</h3></div></header>
        <div class="wc-section__body">
        <?php if (!$arts): ?>
            <p class="w-muted">In diesem Angebot sind keine erhöhbaren Preise gespeichert.</p>
        <?php else: ?>
            <form method="get" action="/system/offers/price-increase" data-price-increase-form>
                <input type="hidden" name="id" value="<?= $offerId ?>">
                <div class="wc-form-grid">
                <?php foreach ($arts as $art): ?>
                    <div class="wc-field">
                        <label for="percent-<?= e($art) ?>"><?= e(Plan::ARTS[$art]) ?> (%)</label>
                        <input class="uk-input" id="percent-<?= e($art) ?>" name="percent[<?= e($art) ?>]" inputmode="decimal" maxlength="6" autocomplete="off" placeholder="0" value="<?= e((string)($percentInput[$art] ?? '')) ?>">
                    </div>
                <?php endforeach; ?>
                </div>
                <input type="hidden" name="extend_validity" value="0">
                <label class="uk-margin-top uk-display-block"><input class="uk-checkbox" type="checkbox" name="extend_validity" value="1"<?= !empty($extendValidity) ? ' checked' : '' ?> data-price-increase-validity> Gültigkeit um 1 Jahr verlängern</label>
                <?php // Nutzerauftrag 18.11.2026: Kopie wählbar, standardmäßig aus; gesetzt deutlich gelb hervorgehoben; gesperrt nur mit Kopie. ?>
                <?php if ($locked): ?>
                <input type="hidden" name="copy" value="1">
                <label class="uk-margin-small-top uk-display-block"><input class="uk-checkbox" type="checkbox" checked disabled data-price-increase-copy> Vorher Kopie anlegen (neues Angebot)</label>
                <div class="wc-field__help">Gesperrte Angebote können nur in einer Kopie erhöht werden.</div>
                <?php else: ?>
                <label class="uk-margin-small-top uk-display-block"><input class="uk-checkbox" type="checkbox" name="copy" value="1"<?= !empty($copy) ? ' checked' : '' ?> data-price-increase-copy onchange="priceIncreaseCopy(this.checked)"> Vorher Kopie anlegen (neues Angebot)</label>
                <?php endif; ?>
                <div class="uk-alert-warning uk-margin-small-top" role="status" data-price-increase-copy-warning<?= empty($copy) ? ' hidden' : '' ?>>Es wird eine <strong>Kopie</strong> mit neuer Angebotsnummer angelegt. Die Erhöhung wird nur in der Kopie gespeichert, dieses Angebot bleibt unverändert.</div>
                <div class="w-actions uk-margin-top"><button class="uk-button uk-button-default" type="submit"><span uk-icon="search" aria-hidden="true"></span> Vorschau berechnen</button></div>
            </form>
        <?php endif; ?>
        </div>
    </section>

<?php if ($preview !== null): ?>
    <section class="wc-section" id="price-increase-preview" data-price-increase-preview>
        <header class="wc-section__header"><div class="wc-section__heading"><h3 class="wc-section__title">Vorschau</h3></div></header>
        <div class="wc-section__body wc-stack wc-stack--vertical">
        <?php if (!empty($preview['validity'])): $preview['changes'] = ['validity' => $preview['validity']] + $preview['changes']; $percents['validity'] = 0; $preview['counts']['validity'] = count($preview['validity']); endif; ?>
        <?php foreach ($preview['changes'] as $art => $rows): if (!$rows || !isset($percents[$art])) continue; ?>
            <details class="wc-accordion" open>
                <summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="tag" aria-hidden="true"></span><span class="wc-accordion__heading"><span class="wc-accordion__title"><?= $art === 'validity' ? 'Gültigkeit +1 Jahr' : e(Plan::ARTS[$art]).' +'.e(Plan::percentLabel($percents[$art])) ?></span><span class="wc-accordion__subtitle"><?= (int)$preview['counts'][$art] ?> <?= $art === 'validity' ? 'Datumsangaben werden verschoben' : 'Preis(e) werden erhöht' ?></span></span><span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span></summary>
                <?php if ($art === 'freight' && !empty($preview['freight_matrices'])): ?>
                <div class="wc-accordion__body wc-stack wc-stack--vertical">
                <?php foreach ($preview['freight_matrices'] as $matrix): ?>
                    <div data-price-increase-matrix>
                        <h4 class="uk-margin-small-bottom"><?= e($matrix['block']) ?></h4>
                        <div class="wc-table-wrap"><table class="wc-table">
                            <thead><tr><th><span class="uk-hidden-visually">Preiszeile</span></th><?php foreach ($matrix['columns'] as $column): ?><th class="uk-text-right"><?= e($column) ?></th><?php endforeach; ?></tr></thead>
                            <tbody>
                            <?php foreach ($matrix['rows'] as $matrixRow): ?>
                                <tr><th scope="row"><?= e($matrixRow['label']) ?></th>
                                <?php foreach (array_keys($matrix['columns']) as $colKey): $cell = $matrixRow['cells'][$colKey] ?? null; ?>
                                    <td class="uk-text-right uk-text-nowrap"<?= $cell && $cell['new'] !== null ? ' data-price-increase-changed' : '' ?>><?php if ($cell): ?><span class="w-muted">Bisher <?= e($cell['old']) ?></span><br><?= $cell['new'] === null ? '<span class="w-muted">unverändert</span>' : 'Neu <strong class="wc-text--changed">'.e($cell['new']).'</strong>' ?><?php endif; ?></td>
                                <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table></div>
                    </div>
                <?php endforeach; ?>
                </div>
                <?php else: ?>
                <div class="wc-accordion__body"><div class="wc-table-wrap"><table class="wc-table wc-table--responsive">
                    <thead><tr><th>Baustein</th><th>Position</th><th class="uk-text-right">Bisher</th><th class="uk-text-right">Neu</th></tr></thead>
                    <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr<?= $row['new'] === null ? ' class="w-muted"' : ' data-price-increase-changed' ?>>
                            <td data-label="Baustein"><?= e($row['block']) ?></td>
                            <td data-label="Position"><?= e($row['position']) ?><?= $row['note'] !== '' ? '<div class="wc-field__help">'.e($row['note']).'</div>' : '' ?></td>
                            <td data-label="Bisher" class="uk-text-right"><?= e($row['old']) ?></td>
                            <td data-label="Neu" class="uk-text-right"><?php if ($row['new'] === null): ?>unverändert<?php elseif (isset($row['segments'])): foreach ($row['segments'] as $segment): echo $segment['changed'] ? '<strong class="wc-text--changed">'.e($segment['text']).'</strong>' : e($segment['text']); endforeach; else: ?><strong class="wc-text--changed"><?= $money($row['new']) ?></strong><?php endif; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div></div>
                <?php endif; ?>
            </details>
        <?php endforeach; ?>
        <?php if (!$preview['targets']): ?>
            <p class="w-muted">Mit diesen Prozentsätzen ändert sich kein Preis.</p>
        <?php else: ?>
            <div class="uk-alert-warning" role="status" data-price-increase-copy-preview<?= empty($copy) ? ' hidden' : '' ?>>Die Erhöhung wird in einer <strong>Kopie</strong> mit neuer Angebotsnummer gespeichert. Dieses Angebot bleibt unverändert.</div>
            <form method="post" action="/system/offers/price-increase?id=<?= $offerId ?>" data-price-increase-apply-form
                data-confirm-copy="Wirklich eine KOPIE dieses Angebots anlegen (neue Angebotsnummer) und die Erhöhung dort übernehmen? Dieses Angebot bleibt unverändert."
                data-confirm-direct="Erhöhung direkt in diesem Angebot übernehmen? Es wird keine Kopie angelegt."
                onsubmit="return confirm(this.elements.copy.value === '1' ? this.dataset.confirmCopy : this.dataset.confirmDirect);">
                <?= csrf_field() ?>
                <input type="hidden" name="offer_id" value="<?= $offerId ?>">
                <input type="hidden" name="action" value="apply">
                <input type="hidden" name="preview_token" value="<?= e($preview['token']) ?>">
                <?php foreach ($percents as $art => $bp): if ($art === 'validity') continue; ?><input type="hidden" name="percent[<?= e($art) ?>]" value="<?= e((string)($percentInput[$art] ?? '')) ?>"><?php endforeach; ?>
                <input type="hidden" name="extend_validity" value="<?= !empty($extendValidity) ? '1' : '0' ?>">
                <input type="hidden" name="copy" value="<?= !empty($copy) ? '1' : '0' ?>">
                <div class="w-actions"><button class="uk-button w-primary" type="submit" data-price-increase-apply><span uk-icon="check" aria-hidden="true"></span> <span data-price-increase-label-copy<?= empty($copy) ? ' hidden' : '' ?>>Kopie anlegen und Erhöhung übernehmen</span><span data-price-increase-label-direct<?= !empty($copy) ? ' hidden' : '' ?>>Erhöhung übernehmen</span></button></div>
            </form>
        <?php endif; ?>
        </div>
    </section>
<?php endif; ?>

    <section class="wc-section" id="price-increase-history">
        <header class="wc-section__header"><div class="wc-section__heading"><h3 class="wc-section__title">Bisherige Erhöhungen</h3></div></header>
        <div class="wc-section__body">
        <?php if (!$history): ?>
            <p class="w-muted">Für dieses Angebot wurden noch keine Preise erhöht.</p>
        <?php else: ?>
            <div class="wc-table-wrap"><table class="wc-table wc-table--responsive">
                <thead><tr><th>Datum</th><th>Erhöhung</th><th>Status</th><th><span class="uk-hidden-visually">Aktion</span></th></tr></thead>
                <tbody>
                <?php foreach ($history as $run):
                    $runPercents = json_decode((string)$run['percents_json'], true) ?: [];
                    $parts = [];
                    foreach ($runPercents as $art => $bp) { if (isset(Plan::ARTS[$art])) $parts[] = Plan::ARTS[$art].' +'.Plan::percentLabel((int)$bp); }
                    if (!empty((json_decode((string)($run['summary_json'] ?? ''), true) ?: [])['validity'])) $parts[] = 'Gültigkeit +1 Jahr';
                ?>
                    <tr data-price-increase-run="<?= (int)$run['id'] ?>">
                        <td data-label="Datum"><?= e(date('d.m.Y H:i', strtotime((string)$run['created_at']))) ?><div class="wc-field__help"><?= e((string)($run['created_by_name'] ?? '')) ?></div></td>
                        <td data-label="Erhöhung"><?= e(implode(', ', $parts)) ?></td>
                        <td data-label="Status"><?= $run['status'] === 'undone'
                            ? 'Rückgängig gemacht'.($run['undone_at'] ? '<div class="wc-field__help">'.e(date('d.m.Y H:i', strtotime((string)$run['undone_at']))).' '.e((string)($run['undone_by_name'] ?? '')).'</div>' : '')
                            : 'Wirksam' ?></td>
                        <td data-label="Aktion">
                        <?php if (!empty($run['undoable']) && !$locked): ?>
                            <form method="post" action="/system/offers/price-increase?id=<?= $offerId ?>" onsubmit="return confirm(&quot;Diese Erhöhung rückgängig machen? Die Preise werden auf den Stand davor zurückgesetzt.&quot;);">
                                <?= csrf_field() ?><input type="hidden" name="offer_id" value="<?= $offerId ?>"><input type="hidden" name="action" value="undo"><input type="hidden" name="run_id" value="<?= (int)$run['id'] ?>">
                                <button class="uk-button uk-button-default" type="submit" data-price-increase-undo><span uk-icon="history" aria-hidden="true"></span> Rückgängig</button>
                            </form>
                        <?php elseif (!empty($run['undo_blocked'])): ?>
                            <span class="w-muted"><?= e((string)$run['undo_blocked']) ?></span>
                        <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
        </div>
    </section>
</div>
<script>
// Nutzerauftrag 18.11.2026: Häkchen „Kopie“ steuert Hinweise, Buttontext, Rückfrage und gesendeten Wert gemeinsam.
function priceIncreaseCopy(on) {
    document.querySelectorAll('[data-price-increase-copy-warning],[data-price-increase-copy-preview],[data-price-increase-label-copy]').forEach(function (el) { el.hidden = !on; });
    document.querySelectorAll('[data-price-increase-label-direct]').forEach(function (el) { el.hidden = on; });
    var form = document.querySelector('[data-price-increase-apply-form]');
    if (form) form.elements.copy.value = on ? '1' : '0';
}
</script>
<?php page_end(); ?>
