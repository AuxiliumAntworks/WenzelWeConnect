<?php
declare(strict_types=1);
page_start('Shipping.net – Unternehmensabgleich','Adressdateien prüfen, zuordnen und abgleichen.');
$labels=\App\Services\ShippingnetAddressResultService::LABELS;
$jobs=$jobs ?? []; $job=$job ?? null;
?>
<link rel="stylesheet" href="/assets/admin/shippingnet-addresses.css?v=6">
<?php if ($error): ?><div class="uk-alert-danger" role="alert" data-w-toast-ignore="1"><?= e($error) ?></div><?php endif; ?>
<?php if ($job): ?>
<section class="w-form-panel uk-margin-bottom" id="snQueueStatus" data-job="<?= e($job['id']) ?>" data-status="<?= e($job['status']) ?>">
<h2><?= $job['kind']==='preview' ? 'Testlauf' : 'Importauftrag' ?> · <?= e($job['filename']) ?></h2>
<p class="sn-queue-message" role="status" aria-live="polite"><?= e($job['message']) ?></p>
<?php require __DIR__.'/progress.php'; ?>
<?php if ($job['status']==='queued'): ?><p class="w-small sn-queue-waiting">Der Worker startet über den minütlichen Cron. Diese Seite kann geschlossen werden.</p><?php endif; ?>
<?php if ($job['error']): ?><p class="uk-text-danger"><?= e($job['error']) ?></p><?php endif; ?>
<?php if ($job['status']==='failed'): ?><form method="post" action="/system/settings/shippingnet-companies"><?= csrf_field() ?><input type="hidden" name="job_id" value="<?= e($job['id']) ?>"><button type="submit" name="action" value="retry" class="uk-button uk-button-default">Erneut einreihen</button></form><?php endif; ?>
</section>
<?php endif; ?>
<?php // Adresspool Paket 2 (Nutzerentscheidung 23.11.2026): der Abgleich schreibt nicht mehr in den Adressstamm. ?>
<div class="uk-alert-primary" role="status" data-w-toast-ignore="1">Der Unternehmensabgleich ist abgeschaltet: Er legt keine Unternehmen oder Niederlassungen mehr an und ändert keine Zuordnungen. Neue Dateien im Importeingang werden automatisch als Systemadressen übernommen und im Unternehmen unter „Adressen“ angezeigt.</div>
<?php if (isset($_GET['saved'])): ?><div class="uk-alert-success" role="status" data-w-toast-ignore="1">Gespeichert.</div><?php endif; ?>
<details class="w-form-panel uk-margin-bottom"><summary>Einstellungen</summary>
<form method="post" action="/system/settings/shippingnet-companies" class="uk-form-stacked">
<?= csrf_field() ?><input type="hidden" name="action" value="settings">
<div class="uk-grid-small uk-child-width-1-2@m" uk-grid>
<div><label class="uk-form-label" for="snRecipients">Benachrichtigungsempfänger</label><textarea id="snRecipients" class="uk-textarea" name="recipients" data-editorjs="off" data-plain-text="1" rows="3"><?= e(implode("\n",$config['recipients'])) ?></textarea><p class="w-small w-muted">E-Mail-Adressen, eine je Zeile. Nur für den Unternehmensabgleich.</p></div>
<div><label class="uk-form-label" for="snExclusions">Ausgeschlossene Namenspräfixe</label><textarea id="snExclusions" class="uk-textarea" name="excluded_prefixes" data-editorjs="off" data-plain-text="1" rows="3"><?= e(implode("\n",$config['excluded_prefixes'])) ?></textarea></div>
<div><label class="uk-form-label" for="snNameScore">Mindestähnlichkeit Firmenname (%)</label><input id="snNameScore" class="uk-input" type="number" min="60" max="100" name="name_threshold" value="<?= (int)$config['name_threshold'] ?>"></div>
<div><label class="uk-form-label" for="snScore">Mindestscore Vorschlag (%)</label><input id="snScore" class="uk-input" type="number" min="60" max="100" name="score_threshold" value="<?= (int)$config['score_threshold'] ?>"></div>
<?php // Adresspool Paket 2 (Nutzerentscheidung 23.11.2026): Mandant der Shipping.net-Systemadressen als Einstellung, Startwert Wenzel. ?>
<div><label class="uk-form-label" for="snPoolTenant">Mandant der Systemadressen</label><select id="snPoolTenant" class="uk-select" name="pool_tenant_id"><option value="0">Keine Übernahme in die Systemadressen</option><?php foreach (($tenants ?? []) as $tenantId=>$tenantName): ?><option value="<?= (int)$tenantId ?>"<?= (int)($config['pool_tenant_id'] ?? 0)===(int)$tenantId ? ' selected' : '' ?>><?= e((string)$tenantName) ?></option><?php endforeach; ?></select><p class="w-small w-muted">Neue Dateien im Importeingang werden automatisch als Systemadressen dieses Mandanten übernommen.</p></div>
</div>
<p><label><input class="uk-checkbox" type="checkbox" name="sales_volume_only" value="1"<?= !empty($config['sales_volume_only']) ? ' checked' : '' ?>> Nur Unternehmen mit Umsatz seit 2022 einlesen (HasSalesVolumeSince2022)</label></p>
<p><label><input class="uk-checkbox" type="checkbox" name="cron_enabled" value="1"<?= $config['cron_enabled'] ? ' checked' : '' ?>> Automatischen Unternehmensabgleich aktivieren</label></p>
<button type="submit" class="uk-button uk-button-primary">Einstellungen speichern</button>
</form></details>
<form method="post" action="/system/settings/shippingnet-companies" class="w-form-panel uk-margin-bottom uk-form-stacked">
<?= csrf_field() ?><input type="hidden" name="action" value="preview">
<div class="uk-grid-small uk-flex-bottom" uk-grid><div class="uk-width-expand"><label class="uk-form-label" for="snFile">CSV-Datei aus dem Importeingang</label><select class="uk-select" id="snFile" name="filename" required><option value="">Datei auswählen</option><?php foreach ($files as $file): ?><option value="<?= e($file['name']) ?>"><?= e($file['name']) ?></option><?php endforeach; ?></select></div><div><button class="uk-button uk-button-primary" type="submit">Testlauf</button></div></div>
<p class="w-small w-muted">Alle CSV-Dateinamen werden unterstützt. Testläufe laufen im Hintergrund; sie ändern keine Datenbankdaten und verschieben keine Quelldateien.</p></form>
<?php if ($plan !== null): ?>
<section class="w-form-panel uk-margin-bottom">
<h2><?= !empty($plan['simulation']) ? 'Ergebnis des Testlaufs' : 'Ergebnis des Unternehmensabgleichs' ?></h2>
<p><?= e($plan['filename'] ?? $run['filename'] ?? '') ?> · <?= $plan['total_rows'] ?? count($plan['rows']) ?> Zeilen</p>
<?php if (!empty($plan['error'])): ?><div class="uk-alert-danger" data-w-toast-ignore="1"><?= e($plan['error']) ?></div><?php endif; ?>
<?php if (!empty($plan['missing_deferred'])): ?><div class="uk-alert-warning" data-w-toast-ignore="1">Mindestens eine Zeile hat keine lesbare Kundennummer. Die Erkennung fehlender Adressen ist für diesen Lauf zurückgestellt.</div><?php endif; ?>
<?php $counts=$plan['counts'] ?? array_count_values(array_column($plan['rows'],'status')); $category=$plan['category'] ?? ''; $simulation=!empty($plan['simulation']); ?>
<nav class="sn-categories" aria-label="Ergebniskategorien">
<?php foreach ([''=>'Alle']+$labels as $key=>$label): $count=$key==='' ? ($plan['total_rows'] ?? count($plan['rows'])) : ($counts[$key] ?? 0); $active=$category===$key; ?>
<?php if ($simulation): ?><button type="submit" form="snPreviewDecisions" name="category" value="<?= e($key) ?>" class="uk-button <?= $active ? 'uk-button-secondary' : 'uk-button-default' ?>" aria-pressed="<?= $active ? 'true' : 'false' ?>"><?= e($label) ?>: <?= (int)$count ?></button>
<?php else: ?><a class="uk-button <?= $active ? 'uk-button-secondary' : 'uk-button-default' ?>" href="<?= e('?'.http_build_query(['run'=>(int)$run['id'],'category'=>$key])) ?>"<?= $active ? ' aria-current="page"' : '' ?>><?= e($label) ?>: <?= (int)$count ?></a><?php endif; ?>
<?php endforeach; ?></nav>
<p role="status"><?= (int)($plan['filtered_rows'] ?? $plan['total_rows'] ?? count($plan['rows'])) ?> Einträge · <?= e($labels[$category] ?? 'Alle Kategorien') ?></p>
<?php if (!empty($plan['simulation'])): ?>
<form id="snPreviewDecisions" method="post" action="/system/settings/shippingnet-companies">
<input type="hidden" name="current_category" value="<?= e($category) ?>">
<?= csrf_field() ?><input type="hidden" name="filename" value="<?= e($plan['filename']) ?>"><input type="hidden" name="sha256" value="<?= e($plan['sha256']) ?>">
<input type="hidden" name="job_id" value="<?= e($job['id'] ?? '') ?>">
<input type="hidden" name="previous_decisions" value="{}">
<p class="w-small">Der echte Lauf verarbeitet die gesamte Datei. Einzelentscheidungen werden nach Prüfung direkt gespeichert.</p>
<div class="w-actions uk-margin"><button type="submit" name="action" value="preview" class="uk-button uk-button-default">Testlauf aktualisieren</button><button type="submit" name="action" value="run" class="uk-button uk-button-primary">Echten Lauf einreihen</button></div>
</form>
<?php endif; ?>
<p>Seite <?= $page ?> von <?= $pages ?>. Einzelentscheidungen vor dem Seitenwechsel prüfen und speichern.</p>
<?php if (!empty($plan['simulation'])): ?>
<label for="snPreviewPage">Ergebnisseite</label><input id="snPreviewPage" class="uk-input uk-form-width-small" type="number" name="page" min="1" max="<?= $pages ?>" value="<?= $page ?>" form="snPreviewDecisions"><button form="snPreviewDecisions" name="action" value="page" class="uk-button uk-button-default">Seite anzeigen</button>
<?php else: ?>
<div class="w-actions"><?php if ($page > 1): ?><a class="uk-button uk-button-default" href="?run=<?= (int)$run['id'] ?>&amp;category=<?= e(rawurlencode($category)) ?>&amp;page=<?= $page-1 ?>">Zurück</a><?php endif; ?><?php if ($page < $pages): ?><a class="uk-button uk-button-default" href="?run=<?= (int)$run['id'] ?>&amp;category=<?= e(rawurlencode($category)) ?>&amp;page=<?= $page+1 ?>">Weiter</a><?php endif; ?></div>
<?php endif; ?>
<?php if (!$visibleRows): ?><p>Keine Einträge in dieser Kategorie.</p><?php endif; ?>
<?php foreach ($visibleRows as $row): ?>
<article class="uk-card uk-card-default uk-card-body uk-margin-top" data-line="<?= (int)$row['line'] ?>" data-status="<?= e($row['status']) ?>">
<h3>Zeile <?= (int)$row['line'] ?> · <?= e($row['number']) ?> · <?= e($row['data']['AddressName1'] ?? '') ?></h3>
<p><strong><?= e($labels[$row['status']] ?? $row['status']) ?></strong> · <?= e($row['message']) ?></p>
<?php require __DIR__.'/comparison.php'; ?>
<?php if ($row['status'] === 'error'): ?><details><summary>Rohinhalt zur Diagnose</summary><pre class="uk-text-break"><?= e($row['raw']) ?></pre></details><?php endif; ?>
<?php if (in_array($row['status'],['matched','manual','branch'],true) && (!empty($plan['simulation']) || (int)$run['id'] === $latestRunId)) require __DIR__.'/decision.php'; ?>
</article>
<?php endforeach; ?>
<?php require __DIR__.'/missing.php'; ?>
</section>
<?php endif; ?>
<section class="w-form-panel"><h2>Importläufe</h2><div class="uk-overflow-auto"><table class="uk-table uk-table-divider"><thead><tr><th>Datum</th><th>Datei</th><th>Status</th><th>Benachrichtigung</th></tr></thead><tbody><?php foreach ($runs as $item): ?><tr><td><?= e($item['created_at']) ?></td><td><a href="?run=<?= (int)$item['id'] ?>"><?= e($item['filename']) ?></a></td><td><?= e($item['status']) ?></td><td><?= e($item['notification_status']) ?><?php if ($item['notification_error']): ?><div><?= e($item['notification_error']) ?></div><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div></section>
<section class="w-form-panel uk-margin-top"><h2>Warteschlange</h2><p class="w-small">Status: queued = wartet, running = läuft, completed = abgeschlossen, failed = fehlgeschlagen.</p><div class="uk-overflow-auto"><table class="uk-table uk-table-divider"><thead><tr><th>Datei</th><th>Auftrag</th><th>Status</th><th>Datum</th></tr></thead><tbody><?php foreach ($jobs as $queued): ?><tr><td><a href="?job=<?= e($queued['id']) ?>"><?= e($queued['filename']) ?></a></td><td><?= $queued['kind']==='preview' ? 'Testlauf' : 'Import' ?></td><td><?= e($queued['status']) ?></td><td><?= e($queued['created_at']) ?></td></tr><?php endforeach; ?></tbody></table></div></section>
<?php $countryAliases=[];foreach (\App\Support\CountryNormalizer::definitions() as $code=>$aliases) foreach ($aliases as $alias) $countryAliases[mb_strtolower($alias,'UTF-8')]=$code;foreach (\App\Services\ShippingnetAddressFormatService::COUNTRY_NAMES as $code=>$name) $countryAliases[mb_strtolower($name,'UTF-8')]=$code; ?>
<script type="application/json" id="snCountryConfig"><?= json_encode(['names'=>\App\Services\ShippingnetAddressFormatService::COUNTRY_NAMES,'aliases'=>$countryAliases],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR) ?></script>
<script src="/assets/admin/shippingnet-normalize.js?v=1" defer></script>
<script src="/assets/admin/shippingnet-addresses.js?v=12-system1" defer></script>
<script src="/assets/admin/shippingnet-address-fields.js?v=3-system1" defer></script>
<script src="/assets/admin/shippingnet-vies.js?v=3-system1" defer></script>
<script src="/assets/admin/shippingnet-decisions.js?v=1-system1" defer></script>
<?php page_end(); ?>
