<?php

use App\Services\DashboardReferenceDataService;

/** @var array<string,mixed> $fuelData */
/** @var bool $canRefresh */

$rows = is_array($fuelData['rows'] ?? null) ? $fuelData['rows'] : [];
$sourceUrl = (string)($fuelData['source_url'] ?? 'https://www.bmwet.gv.at/Themen/Energie/kosten.html');
$fetchedAt = trim((string)($fuelData['fetched_at'] ?? ''));
$isStale = !empty($fuelData['is_stale']);
$error = trim((string)($fuelData['error'] ?? ''));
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
        <p class="w-card-subtitle">BMWET-Daten · automatisches Einlesen maximal einmal pro Stunde</p>
    </div>
    <div class="w-actions">
        <?php if ($canRefresh): ?>
            <a class="uk-button uk-button-default" href="/admin/tools/fuel-table?refresh=1#treibstoffpreise"><span uk-icon="refresh"></span> Aktualisieren</a>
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
        <div class="w-empty">Noch keine Treibstoffpreise im Cache vorhanden.</div>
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
                    <?php foreach (array_slice($rows, 0, 10) as $row): ?>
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
<?php \page_end(); ?>
