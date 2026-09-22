<?php

use App\Services\DashboardReferenceDataService;

/** @var array<string,mixed> $fuelData */
/** @var bool $canRefresh */

$rows = is_array($fuelData['rows'] ?? null) ? $fuelData['rows'] : [];
$sourceUrl = (string)($fuelData['source_url'] ?? 'https://www.bmwet.gv.at/Themen/Energie/kosten.html');
$fetchedAt = trim((string)($fuelData['fetched_at'] ?? ''));
$isStale = !empty($fuelData['is_stale']);
$error = trim((string)($fuelData['error'] ?? ''));
$cutoff = (new DateTimeImmutable('today'))->modify('-2 years');
$parseDate = static function (array $row): ?DateTimeImmutable {
    $date = DateTimeImmutable::createFromFormat('d.m.Y', (string)($row['date'] ?? ''));
    return $date instanceof DateTimeImmutable ? $date : null;
};
$rows = array_values(array_filter($rows, static function (array $row) use ($parseDate, $cutoff): bool {
    $date = $parseDate($row);
    return $date !== null && $date >= $cutoff;
}));
$chartRows = $rows;
usort($chartRows, static function (array $a, array $b) use ($parseDate): int {
    return ($parseDate($a)?->getTimestamp() ?? 0) <=> ($parseDate($b)?->getTimestamp() ?? 0);
});
$chartSeries = [
    'diesel' => ['label' => 'Diesel', 'color' => '#82BC21'],
    'eurosuper' => ['label' => 'Eurosuper 95', 'color' => '#111429'],
    'super_plus' => ['label' => 'Super Plus', 'color' => '#175CD3'],
    'heating_oil_2000' => ['label' => 'Heizoel ab 2.000 l', 'color' => '#9A5B00'],
    'heating_oil_station' => ['label' => 'Heizoel Tankstelle', 'color' => '#B42318'],
];
$chartValues = [];
foreach ($chartRows as $row) {
    foreach (array_keys($chartSeries) as $key) {
        $value = is_numeric($row[$key] ?? null) ? (float)$row[$key] : 0.0;
        if ($value > 0) {
            $chartValues[] = $value;
        }
    }
}
$chartMin = $chartValues ? min($chartValues) : 0.0;
$chartMax = $chartValues ? max($chartValues) : 0.0;
if ($chartMax > $chartMin) {
    $padding = max(0.02, ($chartMax - $chartMin) * 0.08);
    $chartMin = max(0, $chartMin - $padding);
    $chartMax += $padding;
}
$chartWidth = 960;
$chartHeight = 320;
$chartPadLeft = 62;
$chartPadRight = 28;
$chartPadTop = 24;
$chartPadBottom = 44;
$plotWidth = $chartWidth - $chartPadLeft - $chartPadRight;
$plotHeight = $chartHeight - $chartPadTop - $chartPadBottom;
$pointFor = static function (int $index, float $value) use ($chartRows, $chartMin, $chartMax, $chartPadLeft, $chartPadTop, $plotWidth, $plotHeight): array {
    $count = count($chartRows);
    $x = $chartPadLeft + ($count > 1 ? ($plotWidth * $index / ($count - 1)) : ($plotWidth / 2));
    $range = max(0.0001, $chartMax - $chartMin);
    $y = $chartPadTop + $plotHeight - (($value - $chartMin) / $range * $plotHeight);
    return [$x, $y];
};
$pathFor = static function (string $key) use ($chartRows, $pointFor): string {
    $parts = [];
    foreach ($chartRows as $index => $row) {
        $value = is_numeric($row[$key] ?? null) ? (float)$row[$key] : 0.0;
        if ($value <= 0) {
            continue;
        }
        [$x, $y] = $pointFor($index, $value);
        $parts[] = ($parts ? 'L' : 'M').number_format($x, 1, '.', '').' '.number_format($y, 1, '.', '');
    }
    return implode(' ', $parts);
};
$axisLabels = [];
if ($chartValues) {
    for ($i = 0; $i <= 4; $i++) {
        $value = $chartMin + (($chartMax - $chartMin) * $i / 4);
        $y = $chartPadTop + $plotHeight - (($value - $chartMin) / max(0.0001, $chartMax - $chartMin) * $plotHeight);
        $axisLabels[] = ['value' => $value, 'y' => $y];
    }
}
$meta = [];
if ($fetchedAt !== '') {
    $meta[] = 'Zuletzt eingelesen: '.date('d.m.Y H:i', strtotime($fetchedAt) ?: time()).' Uhr';
}
$meta[] = $isStale ? 'Cache älter als 1 Stunde / Fallback' : 'Cache aktuell';

\page_start('Treibstofftabelle', 'Aktuelle österreichische Treibstoffpreise aus der zentralen BMWET-Datenquelle.');
?>
<div class="uk-alert-primary" uk-alert>
    <strong>Zentrale Datengrundlage:</strong> Diese Seite verwendet dieselben gecachten Werte wie das Dashboard. Eine Aktualisierung wirkt daher systemweit.
</div>

<section class="w-actionbar" id="treibstoffpreise">
    <div>
        <h2 class="w-card-title">Treibstoffpreise aktuell</h2>
        <p class="w-card-subtitle">BMWET-Daten · letzte 2 Jahre · automatisches Einlesen maximal einmal pro Stunde</p>
    </div>
    <div class="w-actions">
        <?php if ($canRefresh): ?>
            <a class="uk-button uk-button-default" href="/system/tools/fuel-table?refresh=1#treibstoffpreise"><span uk-icon="refresh"></span> Aktualisieren</a>
        <?php endif; ?>
        <a class="uk-button uk-button-default" href="<?= e($sourceUrl) ?>" target="_blank" rel="noopener"><span uk-icon="link"></span> Quelle</a>
    </div>
</section>

<div class="uk-card uk-card-default w-card w-table-card">
    <?php if ($error !== ''): ?>
        <div class="uk-alert-warning uk-margin-remove-bottom" uk-alert>
            <strong>Hinweis:</strong> <?= e($error) ?><?= $rows ? '<br>Es werden die zuletzt gespeicherten Werte angezeigt.' : '' ?>
        </div>
    <?php endif; ?>
    <?php if (!$rows): ?>
        <div class="w-empty">Keine Treibstoffpreise aus den letzten 2 Jahren im Cache vorhanden.</div>
    <?php else: ?>
        <div class="uk-card-header">
            <div class="w-small w-muted"><?= e(implode(' · ', $meta)) ?></div>
        </div>
        <div class="w-table-wrap">
            <table class="uk-table uk-table-divider uk-table-small uk-table-middle">
                <thead>
                    <tr>
                        <th>Stichtag</th>
                        <th class="uk-text-right">Diesel</th>
                        <th class="uk-text-right">Eurosuper 95</th>
                        <th class="uk-text-right">Super Plus</th>
                        <th class="uk-text-right">Heizöl Extraleicht<br><span class="w-small w-muted">ab 2.000 Liter</span></th>
                        <th class="uk-text-right">Heizöl Extraleicht<br><span class="w-small w-muted">Tankstelle</span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td><strong><?= e((string)($row['date'] ?? '')) ?></strong></td>
                            <td class="uk-text-right"><?= e(DashboardReferenceDataService::formatFuelPrice($row['diesel'] ?? 0)) ?></td>
                            <td class="uk-text-right"><?= e(DashboardReferenceDataService::formatFuelPrice($row['eurosuper'] ?? 0)) ?></td>
                            <td class="uk-text-right"><?= e(DashboardReferenceDataService::formatFuelPrice($row['super_plus'] ?? 0)) ?></td>
                            <td class="uk-text-right"><?= e(DashboardReferenceDataService::formatFuelPrice($row['heating_oil_2000'] ?? 0)) ?></td>
                            <td class="uk-text-right"><?= e(DashboardReferenceDataService::formatFuelPrice($row['heating_oil_station'] ?? 0)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="uk-card-footer w-small w-muted">Quelle: Bundesministerium für Wirtschaft, Energie und Tourismus · Werte werden serverseitig gecacht und frühestens nach 60 Minuten erneut eingelesen.</div>
    <?php endif; ?>
</div>

<?php if ($rows && $chartValues): ?>
    <div class="uk-card uk-card-default w-card uk-margin-top">
        <div class="uk-card-header">
            <h3 class="w-card-title uk-margin-remove">Preisentwicklung</h3>
            <div class="w-small w-muted">Linienverlauf der verfügbaren BMWET-Werte innerhalb der letzten 2 Jahre.</div>
        </div>
        <div class="uk-card-body">
            <div class="w-fuel-chart-wrap">
                <svg class="w-fuel-chart" viewBox="0 0 <?= $chartWidth ?> <?= $chartHeight ?>" role="img" aria-label="Preisentwicklung der Treibstoffpreise">
                    <rect x="0" y="0" width="<?= $chartWidth ?>" height="<?= $chartHeight ?>" fill="#fff"></rect>
                    <?php foreach ($axisLabels as $axis): ?>
                        <line x1="<?= $chartPadLeft ?>" y1="<?= e(number_format((float)$axis['y'], 1, '.', '')) ?>" x2="<?= $chartWidth - $chartPadRight ?>" y2="<?= e(number_format((float)$axis['y'], 1, '.', '')) ?>" stroke="#e4e8ee" stroke-width="1"></line>
                        <text x="<?= $chartPadLeft - 10 ?>" y="<?= e(number_format((float)$axis['y'] + 4, 1, '.', '')) ?>" text-anchor="end" fill="#687080" font-size="12"><?= e(DashboardReferenceDataService::formatFuelPrice($axis['value'])) ?></text>
                    <?php endforeach; ?>
                    <?php if ($chartRows): ?>
                        <?php
                        $firstDate = $parseDate($chartRows[0])?->format('m.Y') ?? '';
                        $lastDate = $parseDate($chartRows[count($chartRows) - 1])?->format('m.Y') ?? '';
                        ?>
                        <text x="<?= $chartPadLeft ?>" y="<?= $chartHeight - 14 ?>" fill="#687080" font-size="12"><?= e($firstDate) ?></text>
                        <text x="<?= $chartWidth - $chartPadRight ?>" y="<?= $chartHeight - 14 ?>" text-anchor="end" fill="#687080" font-size="12"><?= e($lastDate) ?></text>
                    <?php endif; ?>
                    <?php foreach ($chartSeries as $key => $series): ?>
                        <?php $path = $pathFor((string)$key); ?>
                        <?php if ($path !== ''): ?>
                            <path d="<?= e($path) ?>" fill="none" stroke="<?= e((string)$series['color']) ?>" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"></path>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </svg>
            </div>
            <div class="w-fuel-chart-legend">
                <?php foreach ($chartSeries as $series): ?>
                    <span><i style="background: <?= e((string)$series['color']) ?>"></i><?= e((string)$series['label']) ?></span>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <style>
    .w-fuel-chart-wrap{width:100%;overflow:auto;border:1px solid #e4e8ee;background:#fff}
    .w-fuel-chart{display:block;width:100%;min-width:760px;height:auto}
    .w-fuel-chart text{font-family:Montserrat,Arial,sans-serif}
    .w-fuel-chart-legend{display:flex;flex-wrap:wrap;gap:10px 18px;margin-top:12px;color:#344054;font-size:13px;font-weight:800}
    .w-fuel-chart-legend span{display:inline-flex;align-items:center;gap:7px}
    .w-fuel-chart-legend i{display:inline-block;width:18px;height:3px}
    </style>
<?php endif; ?>
<?php \page_end(); ?>
