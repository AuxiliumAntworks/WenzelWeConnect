<?php
declare(strict_types=1);
use App\Services\OfferTypeStatisticsService as CustomerTypeStatistics;
?>
<section class="uk-card uk-card-default uk-card-body w-card uk-margin-top" data-offer-type-customers>
<div class="w-actionbar"><h2 class="w-card-title">Angebote nach Kunde und Kategorie</h2><div class="w-actions"><a class="uk-button uk-button-default" href="<?= \e('/system/offers/statistik/kunden.xlsx?'.http_build_query(CustomerTypeStatistics::filterQuery($selection, $comparison))) ?>">Excel exportieren</a></div></div>
<p><?= $number(count($report['customers'])) ?> Kunden · <?= \e(CustomerTypeStatistics::periodLabel($selection)) ?><?= $comparisonReport !== null ? ' · Hauptzeitraum A' : '' ?></p>
<p class="w-muted">Alle gewählten Filter gelten auch für diese Liste. Alphabetisch nach Kunde. „Gesamt“ zählt jedes Angebot einmal; ein Angebot mit mehreren Typen erscheint in mehreren Kategoriespalten.</p>
<?php if (!$report['customers']): ?><p class="w-empty">Keine Kunden mit Angeboten in dieser Auswahl.</p><?php else: ?>
<div class="ots-table ots-customers" role="region" aria-label="Angebote nach Kunde und Kategorie" tabindex="0">
<table class="uk-table uk-table-small uk-table-divider"><caption class="uk-hidden-visually">Anzahl Angebote pro Kunde und Kategorie im ausgewählten Zeitraum</caption>
<thead><tr><th scope="col">Kunde</th><th scope="col"><span class="ots-column-label" tabindex="0" title="Gesamt" uk-tooltip="pos: top">Gesamt</span></th><?php foreach (CustomerTypeStatistics::CATEGORIES as $label): ?><th scope="col"><span class="ots-column-label" tabindex="0" title="<?= \e($label) ?>" uk-tooltip="pos: top"><?= \e($label) ?></span></th><?php endforeach; ?></tr></thead>
<tbody><?php foreach ($report['customers'] as $customer): ?><tr data-offer-customer="<?= $customer['id'] ?>"><th scope="row"><?= \e($customer['label']) ?></th><td><strong><?= $number($customer['total']) ?></strong></td><?php foreach ($customer['categories'] as $count): ?><td><?= $number($count) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody>
<tfoot><tr><th scope="row">Gesamt</th><td><strong><?= $number($report['total']) ?></strong></td><?php foreach ($report['categories'] as $category): ?><td><strong><?= $number($category['total']) ?></strong></td><?php endforeach; ?></tr></tfoot>
</table></div>
<?php endif; ?>
</section>
