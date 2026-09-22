<?php
declare(strict_types=1);
use App\Services\OfferTypeStatisticsService as Statistics;
\page_start('Angebote zur Kennzahl', 'Angebote nach Typ');
$backUrl = '/system/offers/statistik?'.http_build_query($filterQuery);
$number = static fn(int $value): string => number_format($value, 0, ',', '.');
?>
<link rel="stylesheet" href="/assets/admin/offer-type-statistics.css?v=8">
<div class="w-actionbar"><div><h2 class="w-card-title">Angebote zur Kennzahl</h2><?php if ($detail !== null): ?><p class="w-card-subtitle"><?= \e(Statistics::CATEGORIES[$detail['category']]) ?> · <?= \e((['total'=>'Alle Status','sent'=>'Versendet'] + Statistics::STATUSES)[$detail['metric']]) ?></p><?php endif; ?></div><div class="w-actions"><?php if ($result !== null): ?><a class="uk-button uk-button-default" href="<?= \e('/system/offers/statistik/angebote.xlsx?'.http_build_query($filterQuery + ['category'=>$detail['category'],'metric'=>$detail['metric']])) ?>">Excel exportieren (alle Treffer)</a><?php endif; ?><a class="uk-button uk-button-default" href="<?= \e($backUrl) ?>">Zurück zur Auswertung</a></div></div>
<?php if ($error !== ''): ?><div class="uk-alert uk-alert-danger" role="alert"><?= \e($error) ?></div><?php endif; ?>
<?php if ($result !== null): ?>
<section class="uk-card uk-card-default uk-card-body w-card uk-margin-top">
<p><strong data-offer-detail-total><?= $number($result['total']) ?></strong> Angebote · <?= \e(Statistics::periodLabel($selection)) ?></p>
<p class="w-muted">Zeitraum, Quartale, Sachbearbeiter und Kunde entsprechen der angeklickten Kennzahl. Jedes Angebot erscheint einmal. Aktuelle Daten; Änderungen seit dem Aufruf der Auswertung können die Anzahl verändern.</p>
<?php if (!$result['offers']): ?><p role="status"><?= $result['total'] ? 'Auf dieser Seite sind keine Angebote vorhanden.' : 'Keine Angebote für diese Auswahl.' ?></p><?php else: ?>
<div class="ots-table ots-detail-table" role="region" aria-label="Angebote zur Kennzahl" tabindex="0"><table class="uk-table uk-table-small uk-table-divider"><thead><tr><th scope="col">Angebot</th><th scope="col">Kunde</th><th scope="col">Datum</th><th scope="col">Gültig bis</th><th scope="col">Status</th><th scope="col">Sachbearbeiter</th></tr></thead><tbody>
<?php foreach ($result['offers'] as $offer): ?><tr data-detail-offer="<?= (int)$offer['id'] ?>"><th scope="row"><a href="/system/offers/show?id=<?= (int)$offer['id'] ?>"><?= \e(trim((string)$offer['offer_number']) ?: 'Angebot #'.$offer['id']) ?></a><?php if (trim((string)$offer['offer_title']) !== ''): ?><div class="w-small w-muted"><?= \e($offer['offer_title']) ?></div><?php endif; ?></th><td><?= \e(trim((string)$offer['customer_name']) ?: ((int)$offer['customer_id'] ? 'Kunde #'.(int)$offer['customer_id'] : 'Ohne Kunde')) ?></td><td><?= \e(substr((string)$offer['offer_date'], 0, 10)) ?></td><td><?= $offer['valid_until'] !== null ? \e((new DateTimeImmutable($offer['valid_until']))->format('d.m.Y')) : '–' ?></td><td><?= \e($offer['status_label']) ?><?php if ($offer['status_label'] === Statistics::STATUSES['rejected']): ?><div class="w-small w-muted"><?= \e($offer['reason']) ?></div><?php endif; ?></td><td><?= \e(trim((string)$offer['creator_name']) ?: '–') ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
<nav class="w-actions uk-margin-top" aria-label="Angebotsseiten">
<?php if ($result['page'] > 1): ?><a class="uk-button uk-button-default" href="<?= \e('/system/offers/statistik/angebote?'.http_build_query($filterQuery + ['category'=>$detail['category'],'metric'=>$detail['metric'],'page'=>min($result['pages'], $result['page'] - 1)])) ?>">Vorherige Seite</a><?php endif; ?>
<span>Seite <?= $number($result['page']) ?> von <?= $number($result['pages']) ?> · maximal <?= $result['page_size'] ?> Angebote je Seite</span>
<?php if ($result['page'] < $result['pages']): ?><a class="uk-button uk-button-default" href="<?= \e('/system/offers/statistik/angebote?'.http_build_query($filterQuery + ['category'=>$detail['category'],'metric'=>$detail['metric'],'page'=>$result['page'] + 1])) ?>">Nächste Seite</a><?php endif; ?>
</nav>
</section>
<?php endif; \page_end(); ?>
