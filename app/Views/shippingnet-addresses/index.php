<?php
declare(strict_types=1);
page_start('Shipping.net – Unternehmensabgleich','Adressdateien prüfen, zuordnen und abgleichen.');
$labels=\App\Services\ShippingnetAddressResultService::LABELS;
$jobs=$jobs ?? []; $job=$job ?? null;
?>
<link rel="stylesheet" href="/assets/admin/shippingnet-addresses.css?v=1">
<?php if ($error): ?><div class="uk-alert-danger" role="alert" data-w-toast-ignore="1"><?= e($error) ?></div><?php endif; ?>
<?php if ($job): ?>
<section class="w-form-panel uk-margin-bottom" id="snQueueStatus" data-job="<?= e($job['id']) ?>" data-status="<?= e($job['status']) ?>">
<h2><?= $job['kind']==='preview' ? 'Testlauf' : 'Importauftrag' ?> · <?= e($job['filename']) ?></h2>
<p class="sn-queue-message" role="status" aria-live="polite"><?= e($job['message']) ?></p>
<?php if ($job['status']==='queued'): ?><p class="w-small">Der Worker startet über den minütlichen Cron. Diese Seite kann geschlossen werden.</p><?php endif; ?>
<?php if ($job['error']): ?><p class="uk-text-danger"><?= e($job['error']) ?></p><?php endif; ?>
<?php if ($job['status']==='failed'): ?><form method="post" action="/admin/settings/shippingnet-companies"><?= csrf_field() ?><input type="hidden" name="job_id" value="<?= e($job['id']) ?>"><button type="submit" name="action" value="retry" class="uk-button uk-button-default">Erneut einreihen</button></form><?php endif; ?>
</section>
<?php endif; ?>
<?php if (isset($_GET['saved'])): ?><div class="uk-alert-success" role="status" data-w-toast-ignore="1">Gespeichert.</div><?php endif; ?>
<details class="w-form-panel uk-margin-bottom"><summary>Einstellungen</summary>
<form method="post" action="/admin/settings/shippingnet-companies" class="uk-form-stacked">
<?= csrf_field() ?><input type="hidden" name="action" value="settings">
<div class="uk-grid-small uk-child-width-1-2@m" uk-grid>
<div><label class="uk-form-label" for="snRecipients">Benachrichtigungsempfänger</label><textarea id="snRecipients" class="uk-textarea" name="recipients" data-editorjs="off" data-plain-text="1" rows="3"><?= e(implode("\n",$config['recipients'])) ?></textarea><p class="w-small w-muted">E-Mail-Adressen, eine je Zeile. Nur für den Unternehmensabgleich.</p></div>
<div><label class="uk-form-label" for="snExclusions">Ausgeschlossene Namenspräfixe</label><textarea id="snExclusions" class="uk-textarea" name="excluded_prefixes" data-editorjs="off" data-plain-text="1" rows="3"><?= e(implode("\n",$config['excluded_prefixes'])) ?></textarea></div>
<div><label class="uk-form-label" for="snNameScore">Mindestähnlichkeit Firmenname (%)</label><input id="snNameScore" class="uk-input" type="number" min="60" max="100" name="name_threshold" value="<?= (int)$config['name_threshold'] ?>"></div>
<div><label class="uk-form-label" for="snScore">Mindestscore Vorschlag (%)</label><input id="snScore" class="uk-input" type="number" min="60" max="100" name="score_threshold" value="<?= (int)$config['score_threshold'] ?>"></div>
</div>
<p><label><input class="uk-checkbox" type="checkbox" name="cron_enabled" value="1"<?= $config['cron_enabled'] ? ' checked' : '' ?>> Automatischen Unternehmensabgleich aktivieren</label></p>
<button type="submit" class="uk-button uk-button-primary">Einstellungen speichern</button>
</form></details>
<form method="post" action="/admin/settings/shippingnet-companies" class="w-form-panel uk-margin-bottom uk-form-stacked">
<?= csrf_field() ?><input type="hidden" name="action" value="preview">
<div class="uk-grid-small uk-flex-bottom" uk-grid><div class="uk-width-expand"><label class="uk-form-label" for="snFile">CSV-Datei aus dem Importeingang</label><select class="uk-select" id="snFile" name="filename" required><option value="">Datei auswählen</option><?php foreach ($files as $file): ?><option value="<?= e($file['name']) ?>"><?= e($file['name']) ?></option><?php endforeach; ?></select></div><div><button class="uk-button uk-button-primary" type="submit">Testlauf</button></div></div>
<p class="w-small w-muted">Alle CSV-Dateinamen werden unterstützt. Testläufe laufen im Hintergrund; sie ändern keine Datenbankdaten und verschieben keine Quelldateien.</p></form>
<?php if ($plan !== null): ?>
<section class="w-form-panel uk-margin-bottom">
<h2><?= !empty($plan['simulation']) ? 'Simulation – keine Daten wurden gespeichert' : 'Ergebnis des Unternehmensabgleichs' ?></h2>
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
<form id="snPreviewDecisions" method="post" action="/admin/settings/shippingnet-companies">
<input type="hidden" name="current_category" value="<?= e($category) ?>">
<?= csrf_field() ?><input type="hidden" name="filename" value="<?= e($plan['filename']) ?>"><input type="hidden" name="sha256" value="<?= e($plan['sha256']) ?>">
<input type="hidden" name="job_id" value="<?= e($job['id'] ?? '') ?>">
<?php $previousDecisions=$plan['decisions'] ?? []; $visibleLines=array_column($visibleRows,'line'); foreach ($visibleLines as $visibleLine) unset($previousDecisions[$visibleLine]); foreach ($plan['rows'] as $decisionRow) {
    if (in_array($decisionRow['action'],['assign','new_customer','new_branch'],true) && !in_array($decisionRow['line'],$visibleLines,true)) $previousDecisions[$decisionRow['line']]=array_intersect_key($decisionRow,array_flip(['action','customer_id','customer_address_id']));
} ?>
<input type="hidden" name="previous_decisions" value="<?= e(json_encode($previousDecisions,JSON_THROW_ON_ERROR)) ?>">
<p class="w-small">Der echte Lauf verarbeitet die gesamte Datei und die vorgemerkten Entscheidungen aus allen Kategorien.</p>
<div class="w-actions uk-margin"><button type="submit" name="action" value="preview" class="uk-button uk-button-default">Auswahl im Testlauf prüfen</button><button type="submit" name="action" value="run" class="uk-button uk-button-primary">Echten Lauf einreihen</button></div>
</form>
<?php endif; ?>
<p>Seite <?= $page ?> von <?= $pages ?>. Vorgeprüfte Entscheidungen bleiben beim Seitenwechsel erhalten.</p>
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
<p class="w-small"><?= e(trim(($row['data']['AddressPostalCode'] ?? '').' '.($row['data']['AddressCity'] ?? '').' '.($row['data']['AddressCountryID'] ?? ''))) ?> · Interner Name: <?= e($row['data']['InternalName'] ?? '') ?> · Kunde laut Shipping.net: <?= $row['is_customer_flag'] === null ? 'unbekannt' : ($row['is_customer_flag'] ? 'ja' : 'nein') ?></p>
<p class="w-small uk-text-break"><?= e($row['data']['AddressLine1'] ?? '') ?> · <?= e($row['data']['AddressTel1'] ?? '') ?> · <?= e($row['data']['AddressEmail'] ?? '') ?><?php if (!empty($row['data']['_uid'])): ?> · UID: <?= e($row['data']['_uid']) ?><?php endif; ?></p>
<?php require __DIR__.'/comparison.php'; ?>
<?php if ($row['status'] === 'error'): ?><details><summary>Rohinhalt zur Diagnose</summary><pre class="uk-text-break"><?= e($row['raw']) ?></pre></details><?php endif; ?>
<?php if (in_array($row['status'],['manual','branch'],true) && (!empty($plan['simulation']) || (int)$run['id'] === $latestRunId)):
    $simulation=!empty($plan['simulation']); $formId=$simulation ? 'snPreviewDecisions' : 'snResolve'.$row['line']; $prefix=$simulation ? 'decision['.$row['line'].']' : 'choice';
?>
<?php if (!$simulation): ?><form id="<?= e($formId) ?>" method="post" action="/admin/settings/shippingnet-companies"><?= csrf_field() ?><input type="hidden" name="action" value="resolve"><input type="hidden" name="run_id" value="<?= (int)$run['id'] ?>"><input type="hidden" name="line" value="<?= (int)$row['line'] ?>"><input type="hidden" name="current_category" value="<?= e($category) ?>"><input type="hidden" name="page" value="<?= $page ?>"></form><?php endif; ?>
<div class="sn-address-choice uk-form-stacked uk-margin-top" data-form="<?= e($formId) ?>">
<?php if ($row['suggestions']): ?><div class="sn-suggestions uk-margin-small-bottom" aria-label="Vorschläge vergleichen"><?php foreach ($row['suggestions'] as $suggestion): ?><button type="button" class="uk-button uk-button-default uk-button-small" data-sn-compare-customer="<?= (int)$suggestion['customer_id'] ?>">Vergleichen: <?= e($suggestion['name'].' · '.$suggestion['location'].' · '.$suggestion['score'].' %') ?></button><?php endforeach; ?></div><?php endif; ?>
<div class="uk-grid-small uk-child-width-1-2@m" uk-grid>
<div><label class="uk-form-label" for="snAction<?= $row['line'] ?>">Entscheidung</label><select class="uk-select" id="snAction<?= $row['line'] ?>" name="<?= e($prefix) ?>[action]" form="<?= e($formId) ?>"><?php foreach ([''=>'Offen lassen','assign'=>'Bestehendem Kunden / Adresse zuordnen','new_branch'=>'Neue Niederlassung beim Kunden','new_customer'=>'Neuen Kunden anlegen'] as $action=>$label): ?><option value="<?= e($action) ?>"<?= $row['action'] === $action ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
<div><label class="uk-form-label" for="snSearch<?= $row['line'] ?>">Unternehmen suchen</label><input type="search" class="uk-input sn-customer-search" id="snSearch<?= $row['line'] ?>" placeholder="Firmenname, Nummer oder Ort" autocomplete="off"></div>
<div><label class="uk-form-label" for="snCustomer<?= $row['line'] ?>">Unternehmen / Vorschläge</label><select class="uk-select sn-customer-choice" id="snCustomer<?= $row['line'] ?>" form="<?= e($formId) ?>" name="<?= e($prefix) ?>[customer_id]"><option value="">Bitte auswählen</option><?php if ($row['customer_id']): ?><option value="<?= (int)$row['customer_id'] ?>" selected>Ausgewähltes Unternehmen #<?= (int)$row['customer_id'] ?></option><?php endif; ?><?php foreach ($row['suggestions'] as $suggestion): ?><option value="<?= $suggestion['customer_id'] ?>"><?= e($suggestion['name'].' · '.$suggestion['location'].' · '.$suggestion['score'].' %') ?></option><?php endforeach; ?></select></div>
<div><label class="uk-form-label" for="snAddress<?= $row['line'] ?>">Bestehende Adresse</label><select class="uk-select sn-address-choice-select" id="snAddress<?= $row['line'] ?>" form="<?= e($formId) ?>" name="<?= e($prefix) ?>[customer_address_id]"><option value="">Hauptadresse</option><?php if ($row['customer_address_id']): ?><option value="<?= (int)$row['customer_address_id'] ?>" selected>Adresse #<?= (int)$row['customer_address_id'] ?></option><?php endif; ?></select></div>
</div><p class="w-small sn-choice-feedback" role="status" aria-live="polite"></p>
<?php if (!$simulation): ?><button class="uk-button uk-button-primary" type="submit" form="<?= e($formId) ?>">Entscheidung speichern</button><?php endif; ?>
</div>
<?php endif; ?>
</article>
<?php endforeach; ?>
<?php require __DIR__.'/missing.php'; ?>
</section>
<?php endif; ?>
<section class="w-form-panel"><h2>Importläufe</h2><div class="uk-overflow-auto"><table class="uk-table uk-table-divider"><thead><tr><th>Datum</th><th>Datei</th><th>Status</th><th>Benachrichtigung</th></tr></thead><tbody><?php foreach ($runs as $item): ?><tr><td><?= e($item['created_at']) ?></td><td><a href="?run=<?= (int)$item['id'] ?>"><?= e($item['filename']) ?></a></td><td><?= e($item['status']) ?></td><td><?= e($item['notification_status']) ?><?php if ($item['notification_error']): ?><div><?= e($item['notification_error']) ?></div><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div></section>
<section class="w-form-panel uk-margin-top"><h2>Warteschlange</h2><p class="w-small">Status: queued = wartet, running = läuft, completed = abgeschlossen, failed = fehlgeschlagen.</p><div class="uk-overflow-auto"><table class="uk-table uk-table-divider"><thead><tr><th>Datei</th><th>Auftrag</th><th>Status</th><th>Datum</th></tr></thead><tbody><?php foreach ($jobs as $queued): ?><tr><td><a href="?job=<?= e($queued['id']) ?>"><?= e($queued['filename']) ?></a></td><td><?= $queued['kind']==='preview' ? 'Testlauf' : 'Import' ?></td><td><?= e($queued['status']) ?></td><td><?= e($queued['created_at']) ?></td></tr><?php endforeach; ?></tbody></table></div></section>
<script src="/assets/admin/shippingnet-addresses.js?v=3" defer></script>
<?php page_end(); ?>
