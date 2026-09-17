<?php
declare(strict_types=1);
use App\Services\OfferTypeComparisonService as Comparison;
use App\Services\OfferTypeStatisticsService as TypeStatistics;
$comparisonNumber = static fn(int|float|null $value, bool $rate = false, bool $signed = false): string => $value === null ? '–' : ($signed && $value > 0 ? '+' : '').number_format($value, $rate ? 1 : 0, ',', '.');
$groups = ['overall'=>['label'=>'Gesamt (eindeutige Angebote)', 'current'=>$report['totals'], 'reference'=>$comparisonReport['totals']]];
foreach ($report['categories'] as $key=>$category) { $groups[$key] = ['label'=>$category['label'], 'current'=>$category, 'reference'=>$comparisonReport['categories'][$key]]; }
?>
<section class="uk-card uk-card-default uk-card-body w-card uk-margin-top ots-comparison" data-offer-comparison>
<h2 class="w-card-title">Zeitraumvergleich</h2>
<p><strong>A: <?= \e(TypeStatistics::periodLabel($selection)) ?></strong><br><strong>B: <?= \e(TypeStatistics::periodLabel($comparison['selection'])) ?></strong></p>
<p class="w-muted">Gleiche Sachbearbeiter- und Kundenfilter für beide Zeiträume. Veränderungen = A minus B; Quotenänderungen in Prozentpunkten (PP). „–“ bedeutet: nicht berechenbar. Verglichen wird der heutige Status der Angebote beider Zeiträume, keine historische Momentaufnahme. Unterschiedlich lange Zeiträume werden nicht auf Tageswerte umgerechnet.</p>
<div class="ots-table" role="region" aria-label="Zeitraumvergleich je Kategorie" tabindex="0">
<table class="uk-table uk-table-small uk-table-divider"><thead><tr><th>Kategorie</th><?php foreach (['Erstellt A','Erstellt B','Veränderung Anzahl','Erfolgsquote A','Erfolgsquote B','Veränderung PP'] as $label): ?><th scope="col"><span class="ots-column-label" tabindex="0" title="<?= \e($label) ?>" uk-tooltip="pos: top"><?= $label ?></span></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach ($groups as $key=>$group): $metrics = Comparison::metrics($group['current'], $group['reference']); ?>
<tr data-comparison-category="<?= \e($key) ?>"><th scope="row"><?= \e($group['label']) ?></th><td><?= $comparisonNumber($metrics['total']['current']) ?></td><td><?= $comparisonNumber($metrics['total']['reference']) ?></td><td><?= $comparisonNumber($metrics['total']['delta'], false, true) ?></td><td><?= $percent($metrics['success_rate']['current']) ?></td><td><?= $percent($metrics['success_rate']['reference']) ?></td><td><?= $comparisonNumber($metrics['success_rate']['delta'], true, true) ?></td></tr>
<?php endforeach; ?></tbody></table></div>
<p class="w-muted">Kategoriezuordnungen: A <?= $number($report['assignments']) ?> / B <?= $number($comparisonReport['assignments']) ?>. Angebote mit mehreren Typen: A <?= $number($report['multiple']) ?> / B <?= $number($comparisonReport['multiple']) ?>.</p>
<?php foreach ($groups as $group): $metrics = Comparison::metrics($group['current'], $group['reference']); ?>
<details><summary><?= \e($group['label']) ?> – alle Kennzahlen vergleichen</summary>
<div class="ots-table ots-comparison-details" role="region" aria-label="<?= \e('Vergleich: '.$group['label']) ?>" tabindex="0"><table class="uk-table uk-table-small uk-table-divider"><thead><tr><th>Kennzahl</th><th scope="col">Zeitraum A</th><th scope="col">Zeitraum B</th><th scope="col">Veränderung (Anzahl / PP)</th><th scope="col">Veränderung relativ</th></tr></thead><tbody>
<?php foreach ($metrics as $metric): ?><tr><th scope="row"><?= $metric['label'] ?></th><td><?= $comparisonNumber($metric['current'], $metric['rate']) ?><?= $metric['rate'] && $metric['current'] !== null ? ' %' : '' ?></td><td><?= $comparisonNumber($metric['reference'], $metric['rate']) ?><?= $metric['rate'] && $metric['reference'] !== null ? ' %' : '' ?></td><td><?= $comparisonNumber($metric['delta'], $metric['rate'], true) ?></td><td><?= $metric['relative'] === null ? '–' : $comparisonNumber($metric['relative'], true, true).' %' ?></td></tr><?php endforeach; ?>
</tbody></table></div></details>
<?php endforeach; ?>
<p class="w-muted">Die folgenden Diagramme zeigen weiterhin Zeitraum A; der Monatsverlauf zeigt dessen vollständiges Kalenderjahr.</p>
</section>
