<?php
use App\Services\Toll\TariffPresentation as TP;
$tariffQuery=['tenant'=>$tenant,'country'=>$tariffs['country'],'source'=>$tariffs['sourceId'],'q'=>$tariffs['search']];
$tariffUrl='/system/settings/toll?'.http_build_query($tariffQuery);
$snapshot=$tariffs['snapshot'];$tariffData=$tariffs['data'];
?>
<section class="wc-section uk-margin-top" id="official-tariffs">
<div class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Offizielle Mautgebühren</h2><p class="uk-margin-remove-bottom">Amtliche Tarifstände für alle Mandanten. Interne Korrekturen bleiben davon getrennt.</p></div></div>
<div class="wc-section__body">
<form method="get" action="/system/settings/toll#official-tariffs" data-tariff-filter>
<input type="hidden" name="tenant" value="<?= (int)$tenant ?>">
<div class="wc-form-grid">
<div class="wc-field"><label for="toll-country">Land</label><select class="uk-select" id="toll-country" name="country"><?php foreach($tariffs['countries'] as $code=>$label): ?><option value="<?= e($code) ?>"<?= $code===$tariffs['country']?' selected':'' ?>><?= e($label) ?></option><?php endforeach ?></select></div>
<div class="wc-field"><label for="toll-source">Offizielle Quelle / Tarifzeitraum</label><select class="uk-select" id="toll-source" name="source"<?= !$tariffs['sources']?' disabled':'' ?>><?php if(!$tariffs['sources']): ?><option>Kein Import verfügbar</option><?php endif ?><?php foreach($tariffs['sources'] as $id=>$source): ?><option value="<?= e($id) ?>"<?= $id===$tariffs['sourceId']?' selected':'' ?>><?= e(TP::sourceLabel($source)) ?></option><?php endforeach ?></select></div>
<div class="wc-field"><label for="toll-search">Fahrzeugklasse, Gebiet oder Tarif suchen</label><input class="uk-input" id="toll-search" type="search" name="q" maxlength="120" value="<?= e($tariffs['search']) ?>"></div>
</div><div class="w-actions uk-margin-top"><button type="submit" class="uk-button uk-button-default">Anzeigen</button></div>
</form>
<p class="w-small w-muted">Teilabdeckung: 14 amtliche Quellen bzw. Tarifzeiträume aus 7 Ländern. Länder ohne Import sind nicht automatisch mautfrei. Diese Tarifübersicht aktiviert noch keine Mautberechnung.</p>
<?php if ($tariffError!==''): ?><div class="uk-alert-danger" role="alert"><?= e($tariffError) ?></div><?php endif ?>
<?php if (($snapshot['last_status']??'')==='error'): ?><div class="uk-alert-warning" role="status">Letzte Aktualisierung fehlgeschlagen: <?= e($snapshot['last_error']) ?>. Der letzte erfolgreiche Tarifstand bleibt erhalten.</div><?php elseif(($_GET['tariffs']??'')==='updated'): ?><div class="uk-alert-success" role="status">Die amtliche Quelle wurde erneut abgerufen und geprüft.</div><?php endif ?>
<?php if(!$tariffs['sources']): ?><p role="status">Für <?= e($tariffs['countries'][$tariffs['country']]) ?> ist noch kein geprüfter Tarifimport verfügbar.</p>
<?php else: $source=$tariffs['sources'][$tariffs['sourceId']]; ?>
<h3><?= e(TP::sourceLabel($source)) ?></h3>
<p><a href="<?= e($source['url']??$source['index_url']) ?>" target="_blank" rel="noopener">Offizielle Quelle öffnen</a></p>
<p class="w-small"><?= e($source['limits']) ?></p>
<?php if($tariffData): ?>
<dl class="uk-description-list"><dt>Gültigkeit</dt><dd>Ab <?= e(TP::date($tariffData['valid_from'])) ?><?= $tariffData['valid_to']!==null?' bis '.e(TP::date($tariffData['valid_to'])):'' ?> · <?= e($tariffs['period']) ?></dd><dt>Letzter erfolgreicher Abruf</dt><dd><?= e(TP::timestamp($snapshot['successful_at'])) ?><?= $snapshot['origin']==='bundle'?' · bereitgestellter Importstand':'' ?></dd><?php if($snapshot['checked_at']): ?><dt>Letzter Aktualisierungsversuch</dt><dd><?= e(TP::timestamp($snapshot['checked_at'])) ?></dd><?php endif ?></dl>
<?php else: ?><div class="uk-alert-warning" role="status">Kein lesbarer geprüfter Tarifstand vorhanden. Bitte die amtliche Quelle aktualisieren.</div><?php endif ?>
<?php if($canRefresh): ?>
<form method="post" action="<?= e($tariffUrl) ?>#official-tariffs" data-tariff-refresh>
<?= csrf_field() ?><input type="hidden" name="action" value="refresh_tariffs">
<?php foreach($tariffFields as $name=>$value): ?><input type="hidden" name="<?= e($name) ?>" value="<?= e($value) ?>"><?php endforeach ?>
<button type="submit" class="uk-button uk-button-default">Diese Quelle aktualisieren</button><span class="w-small" data-tariff-progress aria-live="polite"></span>
</form>
<?php elseif(!$tariffs['ready']): ?><p class="w-small">Aktualisierung nach Einrichtung der Tarifverwaltung (Migration 473). Die bereitgestellten Tarife bleiben lesbar.</p>
<?php else: ?><p class="w-small w-muted">Aktualisierung durch einen globalen Sysadmin in eigener Rollenansicht.</p><?php endif ?>
<?php endif ?>
</div>
</section>
<?php if($tariffData): ?>
<section class="wc-section uk-margin-top" aria-label="Tarifsätze"><div class="wc-section__body">
<table class="uk-table uk-table-divider uk-table-small" data-toll-rates><thead><tr><th>Fahrzeug / Mautgebiet</th><th class="uk-text-right">Mautgebühr</th></tr></thead><tbody>
<?php foreach($tariffs['rows'] as $rate): ?><tr><td><?= e($rate['dimensions']) ?></td><td class="uk-text-right"><strong><?= e($rate['amount']) ?></strong><div class="w-small w-muted"><?= e($rate['tax']) ?></div></td></tr><?php endforeach ?>
<?php if(!$tariffs['rows']): ?><tr><td colspan="2">Keine Tarife für diesen Suchbegriff gefunden.</td></tr><?php endif ?>
</tbody></table></div></section>
<?= \App\Views\PaginationRenderer::render($tariffQuery,'/system/settings/toll',$tariffs['pagination']) ?>
<?php endif ?>
