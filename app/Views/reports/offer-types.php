<?php
declare(strict_types=1);
use App\Services\OfferTypeStatisticsService as Statistics;
\page_start('Angebote nach Typ', 'Erfolgsbilanz nach Angebotsdatum');
$number = static fn(int $n): string => number_format($n, 0, ',', '.');
$percent = static fn(?float $n): string => $n === null ? '–' : number_format($n, 1, ',', '.').' %';
$colors = ['freight_spot'=>'#3075b6','sea_freight'=>'#128278','intermodal_route'=>'#8056ae','warehouse_logistics'=>'#b66b12','general'=>'#697586'];
$statusColors = ['accepted'=>'#39843c','rejected'=>'#c34848','open'=>'#4688bf','expired'=>'#b88219','cancelled'=>'#8056ae','other'=>'#697586'];
$detailFilters = Statistics::filterQuery($selection, $comparison);
$countLink = static function(string $category, string $metric, int $count) use ($detailFilters, $number): string {
    if ($count === 0) { return $number($count); }
    $label = (['total'=>'Erstellt','sent'=>'Versendet'] + Statistics::STATUSES)[$metric];
    $url = '/system/offers/statistik/angebote?'.http_build_query($detailFilters + ['category'=>$category, 'metric'=>$metric]);
    return '<a class="ots-count-link" href="'.\e($url).'" aria-label="'.\e(Statistics::CATEGORIES[$category].' · '.$label.': '.$count.' Angebote anzeigen').'">'.$number($count).'</a>';
};

?>
<link rel="stylesheet" href="/assets/admin/offer-type-statistics.css?v=8">
<div class="w-actionbar"><div><h2 class="w-card-title">Angebote nach Typ</h2><p class="w-card-subtitle">Erstellung, Versand und Abschluss im Vergleich</p></div><div class="w-actions"><?php if (\App\Auth\Auth::can('tenders.view') && \App\Auth\Auth::can('tenders.analytics')): ?><?php if (\App\Http\TenantAreaBoundary::opens('/system/tenders/analysis')): ?><a class="uk-button uk-button-default" href="/system/tenders/analysis">Ausschreibungen nach Kategorie</a><?php else: ?><button class="uk-button uk-button-default" type="button" disabled title="Im aktuellen Mandanten noch nicht freigegeben"><span uk-icon="lock"></span> Ausschreibungen nach Kategorie</button><?php endif; ?><?php endif; ?><?php if (\App\Http\TenantAreaBoundary::opens('/system/offers/analysis')): ?><a class="uk-button uk-button-default" href="/system/offers/analysis">Statusauswertung</a><?php else: ?><button class="uk-button uk-button-default" type="button" disabled title="Im aktuellen Mandanten noch nicht freigegeben"><span uk-icon="lock"></span> Statusauswertung</button><?php endif; ?><a class="uk-button uk-button-default" href="/system/offers?scope=all">Angebote</a></div></div>
<?php if ($error !== ''): ?><div class="uk-alert uk-alert-danger" role="alert"><?= \e($error) ?></div><?php endif; ?>
<form method="get" action="/system/offers/statistik" class="uk-card uk-card-default uk-card-body w-card ots-filter">
    <?php foreach (['year'=>'Jahr', 'part'=>'Teilzeitraum'] as $group=>$groupLabel): ?>
    <div class="ots-presets" role="group" aria-label="<?= $groupLabel ?>-Vorauswahl">
        <span class="w-muted"><?= $groupLabel ?><?= $group === 'part' ? ' · '.\e(substr($selection['from'], 0, 4)) : '' ?></span>
        <div class="w-actions"><?php foreach ($presets as $key=>$preset):
            $yearButton = in_array($key, ['previous_year','current_year'], true);
            if (($group === 'year') !== $yearButton) { continue; }
            $active = $yearButton
                ? substr($selection['from'], 0, 4) === substr($preset['from'], 0, 4)
                : (preg_match('/^q([1-4])$/D', $key, $quarterMatch)
                    ? in_array((int)$quarterMatch[1], $selection['quarters'], true)
                    : ($key === 'h1' ? $selection['quarters'] === [1,2]
                        : ($key === 'h2' ? $selection['quarters'] === [3,4]
                            : !$selection['quarters'] && $selection['from'] === $preset['from'] && $selection['to'] === $preset['to'])));
        ?><button type="submit" name="preset" value="<?= \e($key) ?>" class="uk-button <?= $active ? 'w-primary' : 'uk-button-default' ?>" aria-pressed="<?= $active ? 'true' : 'false' ?>" formnovalidate><?= \e($preset['label']) ?></button><?php endforeach; ?></div>
    </div>
    <?php endforeach; ?>
    <?php foreach ($selection['quarters'] as $quarter): ?><input type="hidden" name="quarters[]" value="<?= $quarter ?>"><?php endforeach; ?>
    <div><label for="ots-period">Zeitraum</label><select id="ots-period" name="period" class="uk-select"><?php foreach (['custom'=>'Freie Auswahl','month'=>'Monat','quarter'=>'Quartal','quarters'=>'Quartale (Mehrfachauswahl)','year'=>'Jahr'] as $key=>$label): ?><option value="<?= $key ?>"<?= $selection['period'] === $key ? ' selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></div>
    <div><label for="ots-from">Von / Datum im Zeitraum</label><input id="ots-from" class="uk-input" type="date" name="from" required value="<?= \e($selection['from']) ?>"></div>
    <div><label for="ots-to">Bis (nur freie Auswahl)</label><input id="ots-to" class="uk-input" type="date" name="to" required value="<?= \e($selection['to']) ?>"></div>
    <div><label for="ots-created_by">Sachbearbeiter (Mehrfachauswahl)</label><select id="ots-created_by" name="created_by[]" class="uk-select" multiple size="5" aria-describedby="ots-creator-help"><?php foreach ($options['created_by'] as $option): ?><option value="<?= (int)$option['id'] ?>"<?= in_array((string)$option['id'], $selection['created_by'], true) ? ' selected' : '' ?>><?= \e($option['name']) ?></option><?php endforeach; ?></select><small id="ots-creator-help" class="w-muted">Mehrere mit Strg / ⌘ wählen. Ohne Auswahl: alle Sachbearbeiter.</small></div>
    <div><label for="ots-customer_id">Kunde</label><select id="ots-customer_id" name="customer_id" class="uk-select"><option value="">Alle</option><?php foreach ($options['customer_id'] as $option): ?><option value="<?= (int)$option['id'] ?>"<?= (string)$option['id'] === $selection['customer_id'] ? ' selected' : '' ?>><?= \e($option['name']) ?></option><?php endforeach; ?></select></div>
    <div><label for="ots-compare">Vergleichen mit</label><select id="ots-compare" name="compare" class="uk-select"><?php foreach (['none'=>'Kein Vergleich','previous_year'=>'Gleicher Zeitraum im Vorjahr','custom'=>'Freier Vergleichszeitraum'] as $key=>$label): ?><option value="<?= $key ?>"<?= $comparison['mode'] === $key ? ' selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></div>
    <div><label for="ots-compare-from">Vergleich von (freie Auswahl)</label><input id="ots-compare-from" class="uk-input" type="date" name="compare_from" value="<?= \e($comparison['selection']['from']) ?>"></div>
    <div><label for="ots-compare-to">Vergleich bis (freie Auswahl)</label><input id="ots-compare-to" class="uk-input" type="date" name="compare_to" value="<?= \e($comparison['selection']['to']) ?>"></div>
    <div class="w-actions"><button type="submit" class="uk-button w-primary">Auswerten</button><a class="uk-button uk-button-default" href="/system/offers/statistik">Zurücksetzen</a></div>
</form>
<p class="w-muted">Q1–Q4 lassen sich einzeln ein- und ausschalten. Halbjahr wählt zwei Quartale; „Ganzes Jahr“ setzt die Quartalsauswahl zurück. Nur ausgewählte Quartale werden gezählt, auch wenn zwischen Von und Bis weitere Quartale liegen.</p>
<p class="w-muted">Monat, Quartal und Jahr verwenden den vollständigen Zeitraum, in dem das Von-Datum liegt. Freie Auswahl: beide Grenzen einschließlich; maximal zehn Jahre.</p>
<?php if ($report !== null): ?>
<p><strong><?= \e(Statistics::periodLabel($selection)) ?></strong> · Grundlage: Angebotsdatum, jeweils aktueller Status. Annahme- und Ablehnungsdatum begrenzen die Auswahl nicht. Angebote ohne Angebotsdatum und im Papierkorb sind ausgeschlossen.</p>
<div class="ots-kpis">
<?php foreach (['Angebote (eindeutig)'=>$report['total'],'Kategoriezuordnungen'=>$report['assignments'],'Angebote mit mehreren Typen'=>$report['multiple'],'Versendet'=>$report['totals']['sent'],'Angenommen'=>$report['totals']['accepted'],'Abgelehnt'=>$report['totals']['rejected']] as $label=>$value): ?><div class="uk-card uk-card-default uk-card-body w-card"><span><?= \e($label) ?></span><strong<?= $label === 'Angebote (eindeutig)' ? ' data-offer-type-total' : '' ?>><?= $number($value) ?></strong></div><?php endforeach; ?>
</div>
<p class="w-muted">Ein Angebot zählt pro Kategorie höchstens einmal. Mehrere spezielle Typen führen zu Mehrfachzuordnungen. Allgemein / Straße gilt ausschließlich ohne speziellen Typ, auch bei Angeboten ohne aktivierte Blöcke.</p>
<?php if (!$report['total']): ?><div class="uk-alert" role="status">Keine Angebote im gewählten Zeitraum.</div><?php endif; ?>
<section class="uk-card uk-card-default uk-card-body w-card uk-margin-top">
<h2 class="w-card-title">Kennzahlen je Kategorie</h2>
<p class="w-muted">Anzahl anklicken, um die zugehörigen Angebote zu öffnen – je Kategorie oder Status.</p>
<p class="w-muted">Erfolgsquote: angenommen / (angenommen + abgelehnt). Versandquote: angenommen / versendet (Versanddatum gesetzt). „–“ bedeutet: kein Nenner. Annahmen ohne Versanddatum können eine Versandquote über 100 % verursachen.</p>
<div class="ots-table" role="region" aria-label="Kennzahlen je Kategorie" tabindex="0"><table class="uk-table uk-table-small uk-table-divider"><caption class="uk-hidden-visually">Angebotszahlen und beide Erfolgsquoten</caption><thead><tr><th>Kategorie</th><th scope="col"><span class="ots-column-label" tabindex="0" title="Erstellt" uk-tooltip="pos: top">Erstellt</span></th><th scope="col"><span class="ots-column-label" tabindex="0" title="Anteil aller Angebote" uk-tooltip="pos: top">Anteil aller Angebote</span></th><th scope="col"><span class="ots-column-label" tabindex="0" title="Versendet" uk-tooltip="pos: top">Versendet</span></th><?php foreach (Statistics::STATUSES as $label): ?><th scope="col"><span class="ots-column-label" tabindex="0" title="<?= \e($label) ?>" uk-tooltip="pos: top"><?= \e($label) ?></span></th><?php endforeach; ?><th scope="col"><span class="ots-column-label" tabindex="0" title="Erfolgsquote" uk-tooltip="pos: top">Erfolgsquote</span></th><th scope="col"><span class="ots-column-label" tabindex="0" title="Versandquote" uk-tooltip="pos: top">Versandquote</span></th></tr></thead><tbody>
<?php foreach ($report['categories'] as $categoryKey=>$row): ?><tr><th scope="row"><?= \e($row['label']) ?></th><td><?= $countLink($categoryKey, 'total', $row['total']) ?></td><td><?= $percent($report['total'] ? 100 * $row['total'] / $report['total'] : null) ?></td><td><?= $countLink($categoryKey, 'sent', $row['sent']) ?></td><?php foreach (Statistics::STATUSES as $key=>$label): ?><td><?= $countLink($categoryKey, $key, $row[$key]) ?></td><?php endforeach; ?><td><?= $percent(Statistics::rate($row)) ?></td><td><?= $percent(Statistics::rate($row, true)) ?></td></tr><?php endforeach; ?>
</tbody></table></div>
</section>
<?php if ($comparisonReport !== null) { require __DIR__.'/offer-type-comparison.php'; } ?>
<div class="ots-charts">
<section class="uk-card uk-card-default uk-card-body w-card"><h2 class="w-card-title">Anzahl je Kategorie</h2>
<?php $maxCount = max(1, ...array_column($report['categories'], 'total')); foreach ($report['categories'] as $key=>$row): ?>
<div class="ots-bar-row"><span><?= \e($row['label']) ?></span><div class="ots-track"><span style="width:<?= 100 * $row['total'] / $maxCount ?>%;background:<?= $colors[$key] ?>"></span></div><strong><?= $number($row['total']) ?></strong></div>
<?php endforeach; ?></section>
<section class="uk-card uk-card-default uk-card-body w-card"><h2 class="w-card-title">Anteile der Kategoriezuordnungen</h2><p class="w-muted">100 % = <?= $number($report['assignments']) ?> Zuordnungen. Der Anteil an den <?= $number($report['total']) ?> eindeutigen Angeboten steht in der Tabelle; seine Summe kann über 100 % liegen.</p>
<?php $offset = 0; $stops = []; foreach ($report['categories'] as $key=>$row) { $end = $offset + ($report['assignments'] ? 100 * $row['total'] / $report['assignments'] : 0); $stops[] = $colors[$key].' '.$offset.'% '.$end.'%'; $offset = $end; } ?>
<div class="ots-donut" role="img" aria-label="Kategorieanteile; Werte in der folgenden Legende" style="background:<?= $report['assignments'] ? 'conic-gradient('.implode(',', $stops).')' : '#e6e8eb' ?>"><span><strong><?= $number($report['assignments']) ?></strong><small>Zuordnungen</small></span></div>
<ul class="ots-legend"><?php foreach ($report['categories'] as $key=>$row): ?><li><i style="background:<?= $colors[$key] ?>"></i><?= \e($row['label']) ?>: <?= $percent($report['assignments'] ? 100 * $row['total'] / $report['assignments'] : null) ?></li><?php endforeach; ?></ul></section>
<section class="uk-card uk-card-default uk-card-body w-card ots-wide"><h2 class="w-card-title">Statusverteilung je Kategorie</h2><p class="w-muted">Absolute Anzahl; archivierte und unbekannte Status stehen separat unter „Sonstige / archiviert“.</p>
<?php foreach ($report['categories'] as $row): ?><div class="ots-bar-row"><span><?= \e($row['label']) ?></span><div class="ots-stack" role="img" aria-label="<?= \e($row['label'].': '.implode(', ', array_map(static fn($key,$label)=>$label.' '.$row[$key], array_keys(Statistics::STATUSES), array_values(Statistics::STATUSES)))) ?>"><?php foreach (Statistics::STATUSES as $key=>$label): if (!$row[$key]) { continue; } ?><span title="<?= \e($label.': '.$row[$key]) ?>" style="width:<?= 100 * $row[$key] / $maxCount ?>%;background:<?= $statusColors[$key] ?>"><?= $row[$key] ?></span><?php endforeach; ?></div><strong><?= $number($row['total']) ?></strong></div><?php endforeach; ?>
<ul class="ots-legend"><?php foreach (Statistics::STATUSES as $key=>$label): ?><li><i style="background:<?= $statusColors[$key] ?>"></i><?= $label ?></li><?php endforeach; ?></ul></section>
<section class="uk-card uk-card-default uk-card-body w-card ots-wide"><h2 class="w-card-title">Erfolgsquote im Monatsverlauf</h2><p class="w-muted">Januar bis Dezember <?= \e($trend['year']) ?> · ganzes Jahr des Von-Datums, unabhängig vom übrigen Zeitraumfilter. Sachbearbeiter- und Kundenfilter gelten weiterhin. Je Angebotsmonat: angenommen / (angenommen + abgelehnt). Monate ohne Entscheidung bleiben als Lücke sichtbar. Dies ist keine historische Momentaufnahme des damaligen Status.</p>
<div class="ots-line-scroll" tabindex="0" role="region" aria-label="Monatliche Erfolgsquoten">
<?php $monthCount = count($trend['months']); $width = max(720, 75 * $monthCount); $x = static fn(int $i): float => 55 + ($monthCount > 1 ? $i * ($width - 85) / ($monthCount - 1) : ($width - 85) / 2); ?>
<svg class="ots-line" style="min-width:<?= $width ?>px" viewBox="0 0 <?= $width ?> 300" role="img" aria-labelledby="ots-line-title"><title id="ots-line-title">Monatliche Erfolgsquote je Kategorie; exakte Werte in der Tabelle darunter</title>
<?php foreach ([0,25,50,75,100] as $tick): $y = 245 - 2 * $tick; ?><line x1="55" y1="<?= $y ?>" x2="<?= $width - 30 ?>" y2="<?= $y ?>" stroke="#dfe3e8"/><text x="45" y="<?= $y + 4 ?>" text-anchor="end"><?= $tick ?> %</text><?php endforeach; ?>
<?php foreach (array_keys($trend['months']) as $i=>$month): ?><text x="<?= $x($i) ?>" y="280" text-anchor="middle"><?= \e(substr($month,5).'.'.substr($month,0,4)) ?></text><?php endforeach; ?>
<?php foreach (Statistics::CATEGORIES as $key=>$label): $previous = null; foreach (array_values($trend['months']) as $i=>$month): $rate = Statistics::rate($month[$key]); if ($rate === null) { $previous = null; continue; } $point = [$x($i), 245 - 2 * $rate]; if ($previous !== null): ?><line x1="<?= $previous[0] ?>" y1="<?= $previous[1] ?>" x2="<?= $point[0] ?>" y2="<?= $point[1] ?>" stroke="<?= $colors[$key] ?>" stroke-width="2"/><?php endif; ?><circle cx="<?= $point[0] ?>" cy="<?= $point[1] ?>" r="4" fill="<?= $colors[$key] ?>"><title><?= \e($label.': '.$percent($rate)) ?></title></circle><?php $previous = $point; endforeach; endforeach; ?>
</svg></div>
<ul class="ots-legend"><?php foreach (Statistics::CATEGORIES as $key=>$label): ?><li><i style="background:<?= $colors[$key] ?>"></i><?= $label ?></li><?php endforeach; ?></ul>
<details><summary>Monatswerte und beide Quoten anzeigen</summary><div class="ots-table" tabindex="0" role="region" aria-label="Monatliche Quoten"><table class="uk-table uk-table-small uk-table-divider"><thead><tr><th>Monat</th><?php foreach (Statistics::CATEGORIES as $label): ?><th><?= \e($label) ?><br>Erfolgs- / Versandquote</th><?php endforeach; ?></tr></thead><tbody><?php foreach ($trend['months'] as $month=>$rows): ?><tr><th scope="row"><?= \e($month) ?></th><?php foreach ($rows as $row): ?><td><?= $percent(Statistics::rate($row)) ?> / <?= $percent(Statistics::rate($row, true)) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div></details>
</section>
</div>
<section class="uk-card uk-card-default uk-card-body w-card uk-margin-top"><h2 class="w-card-title">Ablehnungsgründe je Kategorie</h2><div class="ots-reasons"><?php foreach ($report['categories'] as $row): ?><article><h3><?= \e($row['label']) ?></h3><?php if (!$row['reasons']): ?><p class="w-muted">Keine Ablehnungen.</p><?php else: ?><ul><?php foreach ($row['reasons'] as $reason=>$count): ?><li><?= \e((string)$reason) ?>: <strong><?= $number($count) ?></strong></li><?php endforeach; ?></ul><?php endif; ?></article><?php endforeach; ?></div></section>
<?php require __DIR__.'/offer-type-customers.php'; ?>
<?php endif; \page_end(); ?>
