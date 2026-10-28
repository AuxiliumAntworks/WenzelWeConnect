<?php
declare(strict_types=1);

page_back_action('/system', 'Startseite');
page_start('Europäische Feiertage', 'National gültige Feiertage, sortiert nach Datum.');
alert_saved();
if (!$ready): ?>
<div class="uk-alert-warning" uk-alert><strong>Funktion noch nicht bereit.</strong><br>Bitte zuerst <code>_database/migrations/195_european_holidays.sql</code> ausführen.</div>
<?php page_end(); return; endif; ?>
<div class="w-actionbar"><div><h2 class="w-card-title">Europäische Feiertage</h2><p class="w-card-subtitle">Feiertage für Dashboard und Planung. KI-Befüllung für <?= (int)$coverageYears[1] ?> bis <?= (int)$coverageYears[3] ?>; das laufende Jahr und vorhandene Vorjahre bleiben erhalten. Quellenabgleich bei <?= (int)$coverage['open'] ?> von <?= (int)$coverage['total'] ?> Länderjahren noch offen.</p></div></div>
<div class="uk-card uk-card-default w-card w-table-card uk-margin-bottom"><div class="uk-card-header"><h3 class="w-card-title uk-margin-remove">Nächste Feiertage</h3></div>
<?php if ($upcoming): ?><div class="w-table-wrap"><table class="uk-table uk-table-small uk-table-divider uk-table-middle"><thead><tr><th>Datum</th><th>Feiertag</th><th>Länder</th></tr></thead><tbody><?php foreach ($upcoming as $holiday): ?><tr><td><strong><?= e(date('d.m.Y', strtotime((string) $holiday['holiday_date']))) ?></strong></td><td><?= e((string) $holiday['holiday_name']) ?><?php \App\Views\EuropeanHolidaySourcesRenderer::render($holiday['_sources'] ?? $sources, $holiday); ?></td><td><span class="uk-label w-badge-inactive"><?= e((string) $holiday['country_codes']) ?></span></td></tr><?php endforeach; ?></tbody></table></div>
<?php else: ?><div class="w-empty">Keine kommenden Feiertage gefunden.</div><?php endif; ?></div>
<form method="get" class="w-form-panel uk-margin-bottom"><div class="uk-grid-small uk-flex-bottom" uk-grid>
<div class="uk-width-1-6@m"><label>Jahr</label><select class="uk-select" name="year"><option value="0">Alle Jahre</option><?php foreach ($years as $option): ?><option value="<?= $option ?>"<?= selected($year, $option) ?>><?= $option ?></option><?php endforeach; ?></select></div>
<div class="uk-width-1-4@m"><label>Land</label><select class="uk-select" name="country"><option value="">Alle Länder</option><?php foreach ($countries as $code => $name): ?><option value="<?= e($code) ?>"<?= selected($country, $code) ?>><?= e($name) ?> (<?= e($code) ?>)</option><?php endforeach; ?></select></div>
<div class="uk-width-expand@m"><label>Suche</label><input class="uk-input" name="q" value="<?= e($query) ?>" placeholder="Feiertag oder Land suchen"></div><div class="uk-width-auto@m"><button class="uk-button w-primary"><span uk-icon="search"></span> Filtern</button> <a class="uk-button uk-button-default" href="/system/tools/european-holidays"><span uk-icon="refresh"></span></a></div></div></form>
<div class="uk-card uk-card-default w-card w-table-card"><div class="uk-card-header"><div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap" style="gap:10px"><h3 class="w-card-title uk-margin-remove">Alle Feiertage</h3><div class="w-small w-muted"><?= count($rows) ?> Einträge</div></div></div><div class="w-table-wrap"><table class="uk-table uk-table-small uk-table-divider uk-table-middle"><thead><tr><th>Datum</th><th>Land</th><th>Feiertag</th><th>Typ</th></tr></thead><tbody>
<?php foreach ($rows as $holiday): ?><tr><td><strong><?= e(date('d.m.Y', strtotime((string) $holiday['holiday_date']))) ?></strong></td><td><?= e((string) $holiday['country_name']) ?> <span class="w-small w-muted"><?= e((string) $holiday['country_code']) ?></span></td><td><?= e((string) $holiday['holiday_name']) ?><?php \App\Views\EuropeanHolidaySourcesRenderer::render($holiday['_sources'] ?? $sources, $holiday); ?></td><td><span class="uk-label w-badge-inactive"><?= e((string) $holiday['holiday_type']) ?></span></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="4"><div class="w-empty">Keine Feiertage gefunden.</div></td></tr><?php endif; ?></tbody></table></div></div>
<?php page_end(); ?>
