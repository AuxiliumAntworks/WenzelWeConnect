<?php declare(strict_types=1);
page_start('Intermodal-Einstellungen','Feste Bahnterminals, geprüfte Streckenabschnitte und Bahnverbindungen.');alert_saved();
$terminalNames=array_column($terminals,'name','id');
$segmentChoices=array_column($segments,null,'id');
$selectedIds=json_decode((string)($connection['segment_ids_json'] ?? '[]'),true) ?: [''];
?>
<div class="w-actionbar uk-margin-bottom"><h2 class="w-card-title">Intermodal</h2><div class="w-actions">
<a class="uk-button uk-button-default" href="/admin/settings/intermodal-terminals">Terminals verwalten</a>
<a class="uk-button uk-button-default" href="https://railsmaps.com/de/europe" target="_blank" rel="noopener">Bahnnetz prüfen <span uk-icon="push"></span></a>
</div></div>
<?php if ($error!==''): ?><div class="uk-alert-danger" role="alert"><?= e($error) ?><?php if (($post['action'] ?? '')==='segment'): ?> Bitte eine ausgewählte Datei vor dem erneuten Speichern nochmals auswählen.<?php endif; ?></div><?php endif; ?>
<ul class="uk-subnav uk-subnav-pill"><li><a href="#segments">Streckenabschnitte</a></li><li><a href="#connections">Bahnverbindungen</a></li></ul>
<section id="segments" class="w-form-panel uk-margin-bottom">
<h2 class="w-section-title">Streckenabschnitte</h2><p>Ein Abschnitt verbindet zwei feste Terminals in einer Fahrtrichtung. Vorlagen sind ungeprüft. Prüfen Sie den tatsächlich genutzten Verlauf einschließlich Terminalanschlüssen, bevor Sie ihn freigeben.</p>
<div class="uk-overflow-auto"><table class="uk-table uk-table-divider"><thead><tr><th>Name</th><th>Von → Nach</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($segments as $row): ?><tr><td><?= e($row['name']) ?></td><td><?= e(($terminalNames[$row['from_terminal_id']] ?? 'Terminal fehlt').' → '.($terminalNames[$row['to_terminal_id']] ?? 'Terminal fehlt')) ?></td><td><?= empty($row['is_active'])?'Inaktiv':(!empty($row['is_verified'])?'Geprüft':'Ungeprüft') ?></td><td><a class="uk-button uk-button-default uk-button-small" href="?segment=<?= (int)$row['id'] ?>#segment-editor">Bearbeiten</a></td></tr><?php endforeach; ?>
</tbody></table></div><a class="uk-button uk-button-default" href="/admin/settings/intermodal#segment-editor">Neuer Abschnitt</a>
</section>
<form id="segment-editor" method="post" enctype="multipart/form-data" class="w-form-panel uk-margin-bottom" data-intermodal-segment-form>
<?= csrf_field() ?><input type="hidden" name="action" value="segment"><input type="hidden" name="id" value="<?= (int)($segment['id'] ?? 0) ?>"><input type="hidden" name="revision" value="<?= (int)($segment['revision'] ?? 0) ?>">
<h2 class="w-section-title"><?= $segment?'Streckenabschnitt bearbeiten':'Streckenabschnitt anlegen' ?></h2>
<div class="uk-grid-small" uk-grid>
<div class="uk-width-1-3@m"><label>Name *</label><input class="uk-input" name="name" required maxlength="190" value="<?= e($segment['name'] ?? '') ?>"></div>
<?php foreach (['from_terminal_id'=>'Abgangsterminal *','to_terminal_id'=>'Zielterminal *'] as $key=>$label): ?><div class="uk-width-1-3@m"><label><?= e($label) ?></label><select class="uk-select" name="<?= e($key) ?>" required><option value="">Bitte auswählen</option><?php foreach ($terminals as $terminal): ?><option value="<?= (int)$terminal['id'] ?>"<?= selected((int)($segment[$key] ?? 0),(int)$terminal['id']) ?>><?= e($terminal['name'].(empty($terminal['is_active'])?' (inaktiv)':'')) ?></option><?php endforeach; ?></select></div><?php endforeach; ?>
<div class="uk-width-1-2@m"><label>Streckenverlauf importieren (GeoJSON, max. 5 MB)</label><input class="uk-input" type="file" name="geometry_file" accept=".json,.geojson,application/geo+json,application/json" data-rail-file><p class="w-small w-muted">Eine LineString in Fahrtrichtung. Bei Bearbeitung ohne Datei bleibt der gespeicherte Verlauf erhalten.</p></div>
<div class="uk-width-1-2@m"><label>Oder vorhandene Vorlage verwenden</label><select class="uk-select" name="template" data-rail-template><option value="">Keine neue Vorlage</option><?php foreach ($templates as $key=>$template): ?><option value="<?= e($key) ?>"><?= e(implode(' → ',$template['stations'] ?? [$key])) ?> (ungeprüft)</option><?php endforeach; ?></select></div>
<div class="uk-width-1-1"><button class="uk-button uk-button-default" type="button" data-rail-proposal>Verlauf aus Bahnnetz vorschlagen</button><p class="w-small w-muted">Ermittelt einmalig einen ungeprüften Netzvorschlag zwischen den ausgewählten Terminals. Der Vorschlag muss vor der Freigabe geprüft werden; im Angebot findet keine automatische Neuberechnung statt.</p><input type="hidden" name="geometry_geojson" data-rail-generated></div>
<div class="uk-width-1-1"><label><input class="uk-checkbox" type="checkbox" name="reverse_geometry" data-rail-reverse> Streckenverlauf für die Gegenrichtung umkehren</label></div>
<div class="uk-width-1-1"><label>Quelle / Grundlage der Prüfung</label><input class="uk-input" name="source_note" maxlength="500" value="<?= e($segment['source_note'] ?? '') ?>" placeholder="z. B. Betreiberunterlage oder dokumentierter Abgleich des Verlaufs"></div>
<div class="uk-width-1-1"><div data-rail-preview data-tile-url="<?= e(\App\Services\IntermodalRoutingService::osmTileUrl()) ?>" style="height:420px;background:#eef2f6;border-radius:14px" data-coords="<?= e($segment['geometry_json'] ?? '[]') ?>"></div><p data-rail-preview-status class="w-small" aria-live="polite">Die Karte zeigt den gespeicherten beziehungsweise ausgewählten Verlauf. Zum Prüfen hineinzoomen.</p></div>
<div class="uk-width-1-2@m"><label><input class="uk-checkbox" type="checkbox" name="is_verified"<?= !empty($segment['is_verified'])?' checked':'' ?>> Tatsächlich genutzten Verlauf geprüft</label></div>
<div class="uk-width-1-2@m"><label><input class="uk-checkbox" type="checkbox" name="is_active"<?= !isset($segment['is_active']) || !empty($segment['is_active'])?' checked':'' ?>> Aktiv</label></div>
</div><button class="uk-button w-primary uk-margin-top" type="submit">Streckenabschnitt speichern</button>
</form>
<section id="connections" class="w-form-panel uk-margin-bottom"><h2 class="w-section-title">Bahnverbindungen</h2><div class="uk-overflow-auto"><table class="uk-table uk-table-divider"><thead><tr><th>Name</th><th>Streckenfolge</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($connections as $row): ?><tr><td><?= e($row['name']) ?></td><td><?= e(implode(' → ',array_map(static fn($id)=>$segmentChoices[$id]['name'] ?? 'Abschnitt fehlt',json_decode($row['segment_ids_json'],true)))) ?></td><td><?= empty($row['is_active'])?'Inaktiv':(in_array((int)$row['id'],$availableConnectionIds ?? [],true)?'Aktiv':'Abschnitte / Terminals prüfen') ?></td><td><a class="uk-button uk-button-default uk-button-small" href="?connection=<?= (int)$row['id'] ?>#connection-editor">Bearbeiten</a></td></tr><?php endforeach; ?>
</tbody></table></div><a class="uk-button uk-button-default" href="/admin/settings/intermodal#connection-editor">Neue Bahnverbindung</a></section>
<form id="connection-editor" method="post" class="w-form-panel" data-intermodal-connection-form>
<?= csrf_field() ?><input type="hidden" name="action" value="connection"><input type="hidden" name="id" value="<?= (int)($connection['id'] ?? 0) ?>"><input type="hidden" name="revision" value="<?= (int)($connection['revision'] ?? 0) ?>">
<h2 class="w-section-title"><?= $connection?'Bahnverbindung bearbeiten':'Bahnverbindung anlegen' ?></h2>
<label>Name *</label><input class="uk-input" name="name" required value="<?= e($connection['name'] ?? '') ?>"><p>Geprüfte Abschnitte in Fahrtrichtung aneinanderreihen. Das Ziel eines Abschnitts muss dem Abgang des nächsten entsprechen.</p>
<?php ob_start(); ?>
<div class="uk-grid-small uk-flex-middle uk-margin-small-bottom" uk-grid data-connection-leg><div class="uk-width-expand"><select class="uk-select" name="segment_ids[]" required aria-label="Streckenabschnitt"><option value="">Abschnitt auswählen</option><?php foreach ($segments as $row): ?><option value="<?= (int)$row['id'] ?>"<?= empty($row['is_verified']) || empty($row['is_active'])?' disabled':'' ?>><?= e($row['name'].' · '.($terminalNames[$row['from_terminal_id']] ?? '?').' → '.($terminalNames[$row['to_terminal_id']] ?? '?')) ?></option><?php endforeach; ?></select></div><div class="uk-width-auto"><button type="button" class="uk-button uk-button-default uk-button-small" data-leg-up aria-label="Abschnitt nach oben">↑</button><button type="button" class="uk-button uk-button-default uk-button-small" data-leg-down aria-label="Abschnitt nach unten">↓</button><button type="button" class="uk-button uk-button-default uk-button-small" data-leg-remove aria-label="Abschnitt entfernen">Entfernen</button></div></div>
<?php $legHtml=ob_get_clean(); ?>
<div data-connection-legs><?php foreach ($selectedIds as $id) { echo str_replace('value="'.(int)$id.'"','value="'.(int)$id.'" selected',$legHtml); } ?></div><template data-connection-leg-template><?= $legHtml ?></template>
<button class="uk-button uk-button-default" type="button" data-leg-add>Abschnitt hinzufügen</button>
<div class="uk-margin-top"><label><input class="uk-checkbox" type="checkbox" name="is_active"<?= !isset($connection['is_active']) || !empty($connection['is_active'])?' checked':'' ?>> Aktiv</label></div>
<button class="uk-button w-primary uk-margin-top" type="submit">Bahnverbindung speichern</button>
</form>
<script src="/assets/admin/intermodal-rail-geometry.js?v=1" defer></script>
<script src="/assets/admin/intermodal-settings.js?v=2" defer></script>
<?php page_end(); ?>
