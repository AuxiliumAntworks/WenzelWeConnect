<?php declare(strict_types=1);
use App\Services\IntermodalSegmentStatus;
page_start('Intermodal-Einstellungen','Feste Bahnterminals, Streckenabschnitte und Bahnverbindungen.');alert_saved();
$terminalNames=array_column($terminals,'name','id');
$segmentChoices=array_column($segments,null,'id');
$selectedIds=json_decode((string)($connection['segment_ids_json'] ?? '[]'),true) ?: [''];
?>
<div class="w-actionbar uk-margin-bottom"><h2 class="w-card-title">Intermodal</h2><div class="w-actions">
<a class="uk-button uk-button-default" href="/system/settings/intermodal-terminals">Terminals verwalten</a>
<?php if (\App\Auth\Auth::can('settings.design')): ?><a class="uk-button uk-button-default" href="/system/settings/design/#intermodal-icons">PDF-Symbole verwalten</a><?php endif; ?>
<a class="uk-button uk-button-default" href="https://railsmaps.com/de/europe" target="_blank" rel="noopener">Bahnnetz prüfen <span uk-icon="push"></span></a>
</div></div>
<?php if ($error!==''): ?><div class="uk-alert-danger" role="alert"><?= e($error) ?><?php if (($post['action'] ?? '')==='segment'): ?> Bitte eine ausgewählte Datei vor dem erneuten Speichern nochmals auswählen.<?php endif; ?></div><?php endif; ?>
<ul class="uk-subnav uk-subnav-pill"><li><a href="#segments">Streckenabschnitte</a></li><li><a href="#connections">Bahnverbindungen</a></li><li><a href="#services">Kartendienste</a></li></ul>
<?php $svc=$serviceSettings ?? []; ?>
<section id="services" class="w-form-panel uk-margin-bottom">
<h2 class="w-section-title">Kartendienste</h2>
<p class="w-small w-muted">Externe Dienste für die Streckenermittlung und -prüfung. Feld leer lassen = Vorgabe verwenden. Die öffentliche Overpass-API begrenzt die Rate stark; für zuverlässigen Betrieb hier einen Mirror oder eine eigene Instanz eintragen.</p>
<form method="post" class="uk-grid-small" uk-grid>
<?= csrf_field() ?><input type="hidden" name="action" value="services">
<div class="uk-width-1-1"><label>Overpass-URL (Bahnnetz-Suche)</label><input class="uk-input" type="url" name="intermodal_overpass_url" value="<?= e($svc['overpass'] ?? '') ?>" placeholder="https://overpass-api.de/api/interpreter"><p class="w-small w-muted">Mirror-Beispiele: <code>https://overpass.kumi.systems/api/interpreter</code>, <code>https://overpass.private.coffee/api/interpreter</code></p></div>
<div class="uk-width-1-1"><label>OpenRailwayMap-Overlay (Kachel-URL)</label><input class="uk-input" type="text" name="intermodal_railway_overlay_url" value="<?= e($svc['overlay'] ?? '') ?>" placeholder="https://tiles.openrailwaymap.org/standard/{z}/{x}/{y}.png"><p class="w-small w-muted">Platzhalter <code>{z}</code>/<code>{x}</code>/<code>{y}</code> erforderlich. Kommerzielle Nutzung: eigener Kachelserver.</p></div>
<div class="uk-width-2-3@m"><label>Bahn-Router-Basis-URL (optional, OSRM-kompatibel)</label><input class="uk-input" type="url" name="intermodal_rail_router_url" value="<?= e($svc['router'] ?? '') ?>" placeholder="leer = kein Bahn-Router"><p class="w-small w-muted">Nur eine eigene OSRM-Rail-/OpenRailRouting-Instanz eintragen; <code>signal.eu.org</code> ist zu unzuverlässig.</p></div>
<div class="uk-width-1-3@m"><label>Router-Profil</label><input class="uk-input" name="intermodal_rail_router_profile" value="<?= e($svc['profile'] ?? '') ?>" placeholder="train" maxlength="30"></div>
<div class="uk-width-1-1"><button class="uk-button w-primary" type="submit">Kartendienste speichern</button></div>
</form>
</section>
<?php $companyLockLifted=!empty($companyLockLifted); $canManageCompanyLock=!empty($canManageCompanyLock); ?>
<section id="company-lock" class="w-form-panel uk-margin-bottom" aria-labelledby="company-lock-title">
<h2 id="company-lock-title" class="w-section-title">Intermodal-Firmensperre</h2>
<form method="post">
<?= csrf_field() ?><input type="hidden" name="action" value="company_lock"><input type="hidden" name="company_lock_expected" value="<?= $companyLockLifted ? '1' : '0' ?>">
<div class="wc-form-grid">
<div class="wc-field"><label for="company-lock-lifted">Intermodal-Leistungen bei anbietenden Firmen</label>
<select id="company-lock-lifted" name="company_lock_lifted" class="uk-select" aria-describedby="company-lock-help"<?= $canManageCompanyLock ? '' : ' disabled' ?>>
<option value="0"<?= !$companyLockLifted ? ' selected' : '' ?>>Gesperrt – nur über Intermodal-Firma</option>
<option value="1"<?= $companyLockLifted ? ' selected' : '' ?>>Sperre aufgehoben – auch über andere Firmen</option>
</select></div>
<div class="wc-field"><label for="company-lock-scope">Geltungsbereich</label><output id="company-lock-scope" class="wc-field__value">Alle Mandanten und Angebote</output></div>
</div>
<p id="company-lock-help" class="w-small uk-margin-small-top">Sperre aufgehoben: Intermodal-Bausteine dürfen auch in Angeboten von Firmen ohne Intermodal-Leistungsregel angelegt, gespeichert, als PDF erzeugt und versendet werden. Die Angebotsprüfung meldet weiterhin „Falsches Unternehmen für Intermodal“. Standardleistungen bei Intermodal-Firmen bleiben gesperrt.</p>
<?php if ($canManageCompanyLock): ?>
<button class="uk-button w-primary" type="submit">Firmensperre speichern</button>
<?php else: ?>
<p class="w-small w-muted">Nur Sysadmins in ihrer eigenen Rollenansicht können diese globale Einstellung ändern.</p>
<?php endif; ?>
</form>
</section>
<?php $includedServices=is_array($includedServices ?? null) ? $includedServices : []; $includedRow=static function(string $index,array $row): string { ob_start(); ?>
<tr data-included-row>
<td data-label="Anzahl"><input type="hidden" name="included_services[<?= e($index) ?>][id]" value="<?= (int)($row['id'] ?? 0) ?>"><input class="uk-input uk-text-right" aria-label="Anzahl (Vorbelegung)" maxlength="20" name="included_services[<?= e($index) ?>][default_quantity]" value="<?= e((string)($row['default_quantity'] ?? '')) ?>"></td>
<td data-label="Bezeichnung"><input class="uk-input" aria-label="Bezeichnung" maxlength="190" name="included_services[<?= e($index) ?>][label]" value="<?= e((string)($row['label'] ?? '')) ?>"></td>
<td data-label="Standard"><label class="wc-check"><input class="wc-check__control" type="checkbox" name="included_services[<?= e($index) ?>][is_default]" value="1"<?= !empty($row['is_default'])?' checked':'' ?>><span class="wc-check__text">neuen Relationen vorbelegen</span></label></td>
<td data-label="Aktion"><button class="uk-button uk-button-default uk-button-small" type="button" data-included-remove>Entfernen</button></td>
</tr>
<?php return (string)ob_get_clean(); }; ?>
<link rel="stylesheet" href="/assets/admin/intermodal-relations.css?v=<?= e(substr(hash_file('sha256',__DIR__.'/../../../public/assets/admin/intermodal-relations.css') ?: '',0,12)) ?>">
<section id="included-services" class="w-form-panel uk-margin-bottom" aria-labelledby="included-services-title">
<h2 id="included-services-title" class="w-section-title">Enthaltene Leistungen</h2>
<p class="w-small">Katalog für den Intermodal-Baustein, gemeinsam für alle Mandanten. Markierte Einträge werden neuen Relationen vorbelegt; in Angeboten bleiben Anzahl und Text je Relation änderbar. Spätere Änderungen wirken nicht auf gespeicherte Angebote.</p>
<?php if (empty($includedServicesReady)): ?>
<div class="uk-alert-warning" role="alert">Für den Katalog fehlt das Datenbankupdate <code>483_intermodal_included_services.sql</code>.</div>
<?php else: ?>
<form method="post" data-included-services-form>
<?= csrf_field() ?><input type="hidden" name="action" value="included_services">
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive w-intermodal-table">
<thead><tr><th scope="col" class="w-intermodal-table__quantity">Anzahl</th><th scope="col">Bezeichnung</th><th scope="col" class="w-intermodal-table__check">Standard</th><th scope="col" class="w-intermodal-table__action"><span class="uk-hidden-visually">Aktion</span></th></tr></thead>
<tbody data-included-rows><?php foreach (array_values($includedServices) as $i=>$row) { echo $includedRow((string)$i,$row); } ?></tbody>
</table></div>
<template data-included-template><?= $includedRow('__ROW__',[]) ?></template>
<p class="w-small w-muted" data-included-empty<?= $includedServices ? ' hidden' : '' ?>>Noch keine Leistungen erfasst.</p>
<div class="wc-actions uk-margin-small-top"><button class="uk-button uk-button-default" type="button" data-included-add><span uk-icon="plus"></span> Leistung hinzufügen</button><button class="uk-button w-primary" type="submit">Leistungen speichern</button></div>
</form>
<?php endif; ?>
</section>
<section id="segments" class="w-form-panel uk-margin-bottom">
<h2 class="w-section-title">Streckenabschnitte</h2><p>Ein Abschnitt verbindet zwei feste Terminals in einer Fahrtrichtung. Vorlagen sind ungeprüft. Prüfen Sie den tatsächlich genutzten Verlauf einschließlich Terminalanschlüssen, bevor Sie ihn freigeben.</p>
<div class="uk-overflow-auto"><table class="uk-table uk-table-divider"><thead><tr><th>Name</th><th>Von → Nach</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($segments as $row): ?><tr><td><?= e($row['name']) ?></td><td><?= e(($terminalNames[$row['from_terminal_id']] ?? 'Terminal fehlt').' → '.($terminalNames[$row['to_terminal_id']] ?? 'Terminal fehlt')) ?></td><td><?= e(IntermodalSegmentStatus::LABELS[IntermodalSegmentStatus::fromRow($row)] ?? 'Ungeprüft') ?><?= empty($row['is_active'])?' · Inaktiv':'' ?></td><td><a class="uk-button uk-button-default uk-button-small" href="?segment=<?= (int)$row['id'] ?>#segment-editor">Bearbeiten</a></td></tr><?php endforeach; ?>
</tbody></table></div><a class="uk-button uk-button-default" href="/system/settings/intermodal#segment-editor">Neuer Abschnitt</a>
</section>
<form id="segment-editor" method="post" enctype="multipart/form-data" class="w-form-panel uk-margin-bottom" data-intermodal-segment-form>
<?= csrf_field() ?><input type="hidden" name="action" value="segment"><input type="hidden" name="id" value="<?= (int)($segment['id'] ?? 0) ?>"><input type="hidden" name="revision" value="<?= (int)($segment['revision'] ?? 0) ?>">
<h2 class="w-section-title"><?= $segment?'Streckenabschnitt bearbeiten':'Streckenabschnitt anlegen' ?></h2>
<div class="uk-grid-small" uk-grid>
<div class="uk-width-1-3@m"><label>Name *</label><input class="uk-input" name="name" required maxlength="190" value="<?= e($segment['name'] ?? '') ?>"></div>
<?php foreach (['from_terminal_id'=>'Abgangsterminal *','to_terminal_id'=>'Zielterminal *'] as $key=>$label): ?><div class="uk-width-1-3@m"><label><?= e($label) ?></label><select class="uk-select" name="<?= e($key) ?>" required><option value="">Bitte auswählen</option><?php foreach ($terminals as $terminal): ?><option value="<?= (int)$terminal['id'] ?>"<?= selected((int)($segment[$key] ?? 0),(int)$terminal['id']) ?>><?= e($terminal['name'].(empty($terminal['is_active'])?' (inaktiv)':'')) ?></option><?php endforeach; ?></select></div><?php endforeach; ?>
<div class="uk-width-1-2@m"><label>Streckenverlauf importieren (GeoJSON, max. 5 MB)</label><input class="uk-input" type="file" name="geometry_file" accept=".json,.geojson,application/geo+json,application/json" data-rail-file><p class="w-small w-muted">Eine LineString in Fahrtrichtung. Bei Bearbeitung ohne Datei bleibt der gespeicherte Verlauf erhalten.</p></div>
<div class="uk-width-1-2@m"><label>Oder vorhandene Vorlage verwenden</label><select class="uk-select" name="template" data-rail-template><option value="">Keine neue Vorlage</option><?php foreach ($templates as $key=>$template): ?><option value="<?= e($key) ?>"><?= e(implode(' → ',$template['stations'] ?? [$key])) ?> (ungeprüft)</option><?php endforeach; ?></select></div>
<div class="uk-width-1-1">
<?php $railRouterOn = \App\Services\IntermodalRoutingService::railRouterConfigured(); ?>
<div class="uk-flex uk-flex-wrap" style="gap:8px"><button class="uk-button w-primary" type="button" data-rail-proposal data-rail-source="auto">Strecke automatisch ermitteln</button><button class="uk-button uk-button-default" type="button" data-rail-proposal data-rail-source="network">Bahnnetz-Variante suchen</button><?php if ($railRouterOn): ?><button class="uk-button uk-button-default" type="button" data-rail-proposal data-rail-source="router">Weitere Variante suchen</button><?php endif; ?><button class="uk-button uk-button-text" type="button" data-rail-cancel hidden>Suche abbrechen</button></div>
<p data-rail-searching hidden class="w-small" role="status">Gleisverlauf und passende Terminalanschlüsse werden ermittelt. Die Suche läuft höchstens 13 Sekunden.</p>
<p class="w-small w-muted">Terminals auswählen und die Strecke automatisch ermitteln. Liegt eine Terminalposition neben dem Gleis, wird ein passender Gleispunkt in der Nähe verwendet. Die ermittelten Koordinaten und Abstände erscheinen unter der Karte. Prüfen Sie den Verlauf und speichern Sie ihn für die weitere Verwendung.</p>
<div data-rail-compare hidden class="uk-margin-small-top w-small uk-overflow-auto"></div>
<input type="hidden" name="geometry_geojson" data-rail-generated value="<?= e($segment['geometry_geojson'] ?? '') ?>"></div>
<div class="uk-width-1-1"><label><input class="uk-checkbox" type="checkbox" name="reverse_geometry" data-rail-reverse<?= isset($segment['reverse_geometry'])?' checked':'' ?>> Streckenverlauf für die Gegenrichtung umkehren</label></div>
<div class="uk-width-1-1"><label>Quelle / Grundlage der Prüfung</label><input class="uk-input" name="source_note" maxlength="500" value="<?= e($segment['source_note'] ?? '') ?>" placeholder="z. B. Betreiberunterlage oder dokumentierter Abgleich des Verlaufs"></div>
<div class="uk-width-1-1"><div data-rail-preview data-tile-url="<?= e(\App\Services\IntermodalRoutingService::osmTileUrl()) ?>" data-railway-overlay-url="<?= e(\App\Services\IntermodalRoutingService::railwayOverlayUrl()) ?>" style="height:420px;background:#eef2f6;border-radius:14px" data-coords="<?= e($segment['geometry_json'] ?? '[]') ?>"></div><p data-rail-preview-status class="w-small" aria-live="polite">Das Schienennetz-Overlay (OpenRailwayMap) zeigt die tatsächlichen Gleise; den Verlauf zum Ermitteln und Prüfen daran ausrichten und hineinzoomen. Über die Ebenen-Auswahl oben rechts abschaltbar.</p></div>
<div class="uk-width-1-1"><div data-rail-terminal-positions hidden class="w-small uk-margin-small-bottom" aria-live="polite"></div></div>
<div class="uk-width-1-2@m"><label for="rail-segment-status">Status *</label><select id="rail-segment-status" class="uk-select" name="status" required data-rail-status><?php foreach (IntermodalSegmentStatus::LABELS as $value=>$label): ?><option value="<?= e($value) ?>"<?= selected(IntermodalSegmentStatus::fromRow($segment ?? []),$value) ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
<div class="uk-width-1-2@m"><label>Verwendung</label><div class="uk-flex uk-flex-middle" style="min-height:40px"><label><input class="uk-checkbox" type="checkbox" name="is_active"<?= !isset($segment['is_active']) || !empty($segment['is_active'])?' checked':'' ?>> Aktiv</label></div></div>
<div class="uk-width-1-1"><p class="w-small w-muted">Ungeprüft: Entwurf. Funktional: in Angeboten verwendbar. Geprüft: zusätzlich fachlich geprüft.</p></div>
</div><button class="uk-button w-primary uk-margin-top" type="submit">Streckenabschnitt speichern</button>
</form>
<section id="connections" class="w-form-panel uk-margin-bottom">
<div class="wc-stack wc-stack--vertical uk-margin-bottom">
    <h2 class="w-section-title uk-margin-remove">Bahnverbindungen</h2>
    <form method="post" action="/system/settings/intermodal" class="wc-actions" data-generate-connections>
        <?= csrf_field() ?><input type="hidden" name="action" value="generate_connections">
        <button class="uk-button w-primary" type="submit"><span uk-icon="git-branch" aria-hidden="true"></span> Alle Bahnverbindungen erstellen</button>
        <a class="uk-button uk-button-default" href="/system/settings/intermodal#connection-editor">Neue Bahnverbindung</a>
    </form>
    <p class="wc-field__help uk-margin-remove">Aktive, funktionale oder geprüfte Abschnitte · alle durchgehenden Streckenfolgen in Fahrtrichtung · keine Rundfahrten. Vorhandene Verbindungen bleiben erhalten.</p>
    <?php if (is_array($generationResult ?? null)): ?>
    <div class="uk-alert-success" role="status">
        <strong><?= (int)$generationResult['created'] ?> Bahnverbindungen erstellt.</strong>
        <?= (int)$generationResult['existing'] ?> Streckenfolgen bereits vorhanden.
        <?= (int)$generationResult['usable_segments'] ?> verwendbare Abschnitte;
        <?= (int)$generationResult['excluded_segments'] ?> Abschnitte nicht verwendbar.
    </div>
    <?php if (!empty($generationResult['disconnected_junctions'])): ?>
    <div class="uk-alert-warning" role="status"><?= (int)$generationResult['disconnected_junctions'] ?> Abschnittsübergänge mit mehr als 250 m Gleisabstand wurden ausgelassen. Betroffene Terminals: <?= e(implode(', ', $generationResult['junction_terminals'])) ?>.</div>
    <?php endif; ?>
    <?php endif; ?>
</div>
<div class="uk-overflow-auto"><table class="uk-table uk-table-divider"><thead><tr><th>Name</th><th>Streckenfolge</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($connections as $row): ?><tr><td><?= e($row['name']) ?></td><td><?= e(implode(' → ',array_map(static fn($id)=>$segmentChoices[$id]['name'] ?? 'Abschnitt fehlt',json_decode($row['segment_ids_json'],true)))) ?></td><td><?= empty($row['is_active'])?'Inaktiv':(in_array((int)$row['id'],$availableConnectionIds ?? [],true)?'Aktiv':'Abschnitte / Terminals prüfen') ?></td><td><a class="uk-button uk-button-default uk-button-small" href="?connection=<?= (int)$row['id'] ?>#connection-editor">Bearbeiten</a></td></tr><?php endforeach; ?>
</tbody></table></div></section>
<form id="connection-editor" method="post" class="w-form-panel" data-intermodal-connection-form>
<?= csrf_field() ?><input type="hidden" name="action" value="connection"><input type="hidden" name="id" value="<?= (int)($connection['id'] ?? 0) ?>"><input type="hidden" name="revision" value="<?= (int)($connection['revision'] ?? 0) ?>">
<h2 class="w-section-title"><?= $connection?'Bahnverbindung bearbeiten':'Bahnverbindung anlegen' ?></h2>
<label>Name *</label><input class="uk-input" name="name" required value="<?= e($connection['name'] ?? '') ?>"><p>Funktionale oder geprüfte Abschnitte in Fahrtrichtung aneinanderreihen. Das Ziel eines Abschnitts muss dem Abgang des nächsten entsprechen.</p>
<?php ob_start(); ?>
<div class="uk-grid-small uk-flex-middle uk-margin-small-bottom" uk-grid data-connection-leg><div class="uk-width-expand"><select class="uk-select" name="segment_ids[]" required aria-label="Streckenabschnitt"><option value="">Abschnitt auswählen</option><?php foreach ($segments as $row): ?><option value="<?= (int)$row['id'] ?>"<?= !IntermodalSegmentStatus::usable($row)?' disabled':'' ?>><?= e($row['name'].' · '.($terminalNames[$row['from_terminal_id']] ?? '?').' → '.($terminalNames[$row['to_terminal_id']] ?? '?').' · '.(IntermodalSegmentStatus::LABELS[IntermodalSegmentStatus::fromRow($row)] ?? 'Ungeprüft')) ?></option><?php endforeach; ?></select></div><div class="uk-width-auto"><button type="button" class="uk-button uk-button-default uk-button-small" data-leg-up aria-label="Abschnitt nach oben">↑</button><button type="button" class="uk-button uk-button-default uk-button-small" data-leg-down aria-label="Abschnitt nach unten">↓</button><button type="button" class="uk-button uk-button-default uk-button-small" data-leg-remove aria-label="Abschnitt entfernen">Entfernen</button></div></div>
<?php $legHtml=ob_get_clean(); ?>
<div data-connection-legs><?php foreach ($selectedIds as $id) { echo str_replace('value="'.(int)$id.'"','value="'.(int)$id.'" selected',$legHtml); } ?></div><template data-connection-leg-template><?= $legHtml ?></template>
<button class="uk-button uk-button-default" type="button" data-leg-add>Abschnitt hinzufügen</button>
<div class="uk-margin-top"><label><input class="uk-checkbox" type="checkbox" name="is_active"<?= !isset($connection['is_active']) || !empty($connection['is_active'])?' checked':'' ?>> Aktiv</label></div>
<button class="uk-button w-primary uk-margin-top" type="submit">Bahnverbindung speichern</button>
</form>
<script src="/assets/admin/intermodal-rail-geometry.js?v=1" defer></script>
<script src="/assets/admin/intermodal-settings.js?v=7-system1" defer></script>
<script src="/assets/admin/intermodal-included-services.js?v=<?= e(substr(hash_file('sha256',__DIR__.'/../../../public/assets/admin/intermodal-included-services.js') ?: '',0,12)) ?>" defer></script>
<?php page_end(); ?>
