<?php

declare(strict_types=1);

$report = is_array($report ?? null) ? $report : null;
$issues = $report !== null && is_array($report['issues'] ?? null) ? $report['issues'] : [];
$repairGroups = $report !== null && is_array($report['repair_groups'] ?? null) ? $report['repair_groups'] : [];
$reviewGroups = $report !== null && is_array($report['review_groups'] ?? null) ? $report['review_groups'] : [];
$offerDetails = is_array($offerDetails ?? null) ? $offerDetails : [];
$offerStatusLabels = array_column(\App\Services\OfferStatusService::defaults(), 1, 0);
$visibleIssues = ($offerId ?? null) !== null ? $issues : array_slice($issues, 0, 500);
$hiddenIssueCount = max(0, count($issues) - count($visibleIssues));
$issueLabels = [
    'ambiguous_matrix_row'=>'Matrixzeile ist nicht eindeutig',
    'ambiguous_orphan_matrix_source'=>'Verwaister Matrixstand ist nicht eindeutig',
    'ambiguous_saved_zone'=>'Gespeicherte Zone ist nicht eindeutig',
    'cell_linked_to_other_line'=>'Matrixzelle ist einer anderen Position zugeordnet',
    'conflicting_line_link'=>'Positionsverknüpfung widerspricht dem gespeicherten Stand',
    'conflicting_orphan_line_link'=>'Verwaiste Zellverknüpfung widerspricht der Angebotsposition',
    'duplicate_line_link'=>'Position ist mehrfach mit Matrixzellen verknüpft',
    'duplicate_orphan_line_link'=>'Position ist mehrfach mit verwaisten Matrixzellen verknüpft',
    'duplicate_row_zone_cell'=>'Matrix enthält mehrere Zellen für Zeile und Zone',
    'foreign_matrix_tenant'=>'Matrix gehört zu einem anderen Mandanten',
    'invalid_block_tariff_reference'=>'Tarifbezug des Blocks ist ungültig',
    'invalid_saved_cell_value'=>'Gespeicherter Zellenwert ist ungültig',
    'line_on_non_matrix_block'=>'Frachtposition liegt auf einem anderen Blocktyp',
    'missing_block_assignment'=>'Frachtposition hat keine Blockzuordnung',
    'missing_matrix_snapshot'=>'Gespeicherter Matrixstand fehlt',
    'missing_offer_block'=>'Zugeordneter Angebotsblock fehlt',
    'missing_saved_matrix_row'=>'Gespeicherte Matrixzeile fehlt',
    'missing_saved_row_label'=>'Bezeichnung der gespeicherten Matrixzeile fehlt',
    'missing_saved_zone'=>'Gespeicherte Zone fehlt im Matrixstand',
    'missing_saved_zone_reference'=>'Frachtposition hat keinen gespeicherten Zonenbezug',
    'offer_without_tenant'=>'Angebot hat keine Mandantenzuordnung',
    'saved_price_mismatch'=>'Gespeicherter Preis widerspricht dem Matrixstand',
    'shared_unassigned_matrix'=>'Nicht zugeordnete Matrix wird von mehreren Blöcken verwendet',
    'tariff_snapshot_mismatch'=>'Tarifbezug widerspricht dem Matrixstand',
];
$issueGuidance = [
    'ambiguous_matrix_row'=>'Gespeicherte Preiszeile sowie Bezeichnung und Palettenzahl im Frachtblock vergleichen und die historisch richtige Matrixzeile bestimmen.',
    'ambiguous_orphan_matrix_source'=>'Mehrere alte Matrixkennungen desselben aktiven Frachtblocks fachlich zuordnen.',
    'ambiguous_saved_zone'=>'Zonennummer, Zonenbezeichnung und Währung der gleich bezeichneten Zone im gespeicherten Matrixstand vergleichen.',
    'cell_linked_to_other_line'=>'Prüfen, welcher Angebotsposition die bereits belegte Matrixzelle fachlich zugeordnet werden muss.',
    'conflicting_line_link'=>'Verknüpfte Matrixzeile, Zone und gespeicherten Preis mit der Angebotsposition vergleichen.',
    'conflicting_orphan_line_link'=>'Zone, Zonenbezeichnung, Währung und Preis der alten Zellverknüpfung mit der gespeicherten Angebotsposition vergleichen.',
    'duplicate_line_link'=>'Mehrere Zellverknüpfungen derselben Angebotsposition prüfen und die historisch richtige Verbindung bestimmen.',
    'duplicate_orphan_line_link'=>'Mehrere verwaiste Zellverknüpfungen derselben Angebotsposition prüfen und die historisch richtige Verbindung bestimmen.',
    'duplicate_row_zone_cell'=>'Doppelte Matrixzellen derselben Zeilen-/Zonenkombination fachlich vergleichen.',
    'foreign_matrix_tenant'=>'Mandant des Angebots und Mandant des gespeicherten Matrixstands prüfen.',
    'invalid_block_tariff_reference'=>'Tarifbezug im gespeicherten Frachtblock anhand des damaligen Angebotsstands prüfen.',
    'invalid_saved_cell_value'=>'Gespeicherte Bezeichnung und Preisangabe der Frachtposition anhand des Angebotsdokuments prüfen.',
    'line_on_non_matrix_block'=>'Prüfen, welchem Fracht-Matrixblock die Position ursprünglich zugeordnet war.',
    'missing_block_assignment'=>'Ursprünglichen Frachtblock der Position anhand des historischen Angebotsstands bestimmen.',
    'missing_matrix_snapshot'=>'Den damals verwendeten Matrixstand aus archiviertem Angebot beziehungsweise gesicherten Quelldaten bestimmen.',
    'missing_offer_block'=>'Prüfen, ob der referenzierte Frachtblock gelöscht oder durch eine Version ersetzt wurde.',
    'missing_saved_matrix_row'=>'Ursprüngliche Preiszeile anhand Bezeichnung, Palettenzahl und archiviertem Angebotsstand bestimmen.',
    'missing_saved_row_label'=>'Fehlende historische Zeilenbezeichnung anhand des archivierten Angebotsstands ergänzen.',
    'missing_saved_zone'=>'Gespeicherte Zonen-ID mit dem damaligen Matrixstand vergleichen und die richtige Zone bestimmen.',
    'missing_saved_zone_reference'=>'Ursprüngliche Zone der Frachtposition anhand des archivierten Angebotsstands bestimmen.',
    'offer_without_tenant'=>'Angebot vor jeder weiteren Bearbeitung einem gültigen Mandanten zuordnen.',
    'saved_price_mismatch'=>'Gespeicherten Positionspreis und Preis der zugeordneten Matrixzelle anhand des freigegebenen Angebotsstands vergleichen.',
    'shared_unassigned_matrix'=>'Prüfen, welchem Frachtblock der gemeinsam verwendete Matrixstand historisch zugeordnet war.',
    'tariff_snapshot_mismatch'=>'Tarifbezug der Position mit dem Herkunftstarif des gespeicherten Matrixstands vergleichen.',
];
$issueDetailLabels = [
    'matrix_row_not_found'=>'Ursprungszeile nicht gefunden',
    'matrix_row_link'=>'Andere Matrixzeile verknüpft',
    'row_label'=>'Zeilenbezeichnung',
    'pallet_count'=>'Palettenzahl',
    'zone'=>'Zone',
    'price'=>'Preis',
];
$repairLabels = [
    'relink_matrix_row'=>'Matrixzelle mit der eindeutig passenden Zeile neu verknüpfen',
    'link_existing_cell'=>'Vorhandene Matrixzelle mit der Angebotsposition verbinden',
    'create_missing_cell'=>'Fehlende Matrixzelle aus dem gespeicherten Angebotswert ergänzen',
    'create_missing_row_and_cell'=>'Fehlende Matrixzeile und Zelle aus dem gespeicherten Angebotswert ergänzen',
    'adopt_orphan_cell'=>'Verwaiste Matrixzelle in den Angebotsmatrixstand übernehmen',
    'create_missing_row_and_adopt_orphan_cell'=>'Fehlende Matrixzeile ergänzen und verwaiste Zelle übernehmen',
];
$repairGuidance = [
    'relink_matrix_row'=>'Zone und Preis stimmen bereits; ausschließlich die gespeicherte Zeilenverknüpfung wird berichtigt.',
    'link_existing_cell'=>'Zeile, Zone und Preis stimmen; ausschließlich der fehlende Positionsbezug wird ergänzt.',
    'create_missing_cell'=>'Zeile und Zone sind eindeutig; die fehlende Zelle wird mit dem gespeicherten Angebotspreis ergänzt.',
    'create_missing_row_and_cell'=>'Preiszeile, Bezeichnung, Zone und Preis sind im Angebot eindeutig gespeichert und werden in den Matrixstand übernommen.',
    'adopt_orphan_cell'=>'Zelle, Zone und Preis sind bereits gespeichert; ausschließlich Matrix- und Zeilenbezug werden auf den vorhandenen Angebotsstand umgesetzt.',
    'create_missing_row_and_adopt_orphan_cell'=>'Die gespeicherte Zelle bleibt erhalten; ihre eindeutig bestimmte Matrixzeile wird ergänzt und beide werden dem vorhandenen Angebotsstand zugeordnet.',
];
$summaryLabels = [
    'offers_scanned'=>'Geprüfte Angebote',
    'affected_offers'=>'Angebote mit Prüfbedarf',
    'repairable_offers'=>'Angebote mit exakt reparierbaren Positionen',
    'active_freight_blocks'=>'Aktive Frachtblöcke',
    'lines_scanned'=>'Geprüfte Frachtpositionen',
    'lines_complete'=>'Vollständige Positionen',
    'lines_with_stale_source_row_reference'=>'Davon mit veraltetem Tarifzeilen-Verweis',
    'lines_repairable'=>'Exakt reparierbare Positionen',
    'lines_inactive'=>'Inaktive historische Positionen',
    'lines_review_required'=>'Manuell zu prüfende Positionen',
    'matrix_tenant_assignments_pending'=>'Fehlende Matrix-Mandantenzuordnungen',
];

page_start('Historische Angebots-Frachtstände', 'Produktivdaten sicher und ausschließlich lesend prüfen.');
?>
<div class="uk-alert-primary" uk-alert>
    <strong>Nur-Lese-Prüfung.</strong>
    Die Prüfung verwendet ausschließlich gespeicherte Angebotsdaten. Sie liest keine aktuellen Tarife und führt keine Reparaturen oder sonstigen Datenänderungen aus.
</div>

<?php if (($error ?? '') !== ''): ?>
    <div class="uk-alert-danger" uk-alert><?= e((string) $error) ?></div>
<?php endif ?>

<div class="uk-card uk-card-default uk-card-body w-card">
    <h2 class="w-card-title">Prüfumfang</h2>
    <form method="get" action="/system/system/offer-freight-snapshot-check" class="uk-form-stacked">
        <input type="hidden" name="run" value="1">
        <div class="uk-grid-small uk-flex-bottom" uk-grid>
            <div class="uk-width-expand@s">
                <label class="uk-form-label" for="offer-freight-snapshot-offer">Angebots-ID (optional)</label>
                <div class="uk-form-controls">
                    <input class="uk-input" id="offer-freight-snapshot-offer" name="offer_id" type="number" min="1" step="1" value="<?= e((string) ($offerInput ?? '')) ?>" placeholder="Leer lassen für alle Angebote">
                </div>
            </div>
            <div class="uk-width-auto@s">
                <button class="uk-button uk-button-primary" type="submit"><span uk-icon="search"></span> Prüfung starten</button>
            </div>
        </div>
    </form>
</div>

<?php if ($report !== null): ?>
    <?php
    $reviewRequired = (int) ($report['lines_review_required'] ?? 0);
    $objectReviewRequired = count(array_filter($issues, static fn(array $issue): bool =>
        (int)($issue['line_id'] ?? 0) < 1
    ));
    $hasReview = $reviewRequired > 0 || $issues !== [] || $reviewGroups !== []
        || (int)($report['affected_offers'] ?? 0) > 0;
    $repairable = (int) ($report['lines_repairable'] ?? 0);
    $tenantAssignments = (int) ($report['matrix_tenant_assignments_pending'] ?? 0);
    ?>
    <div class="<?= $hasReview ? 'uk-alert-warning' : ($repairable > 0 || $tenantAssignments > 0 ? 'uk-alert-primary' : 'uk-alert-success') ?> uk-margin-top" uk-alert>
        <?php if ($hasReview): ?>
            <strong>Prüfbedarf gefunden.</strong>
            <?php if ($reviewRequired > 0): ?>
                <?= $reviewRequired ?> Position<?= $reviewRequired === 1 ? '' : 'en' ?> benötigen eine fachliche Prüfung.
            <?php endif ?>
            <?php if ($objectReviewRequired > 0): ?>
                <?= $objectReviewRequired ?> Befund<?= $objectReviewRequired === 1 ? ' betrifft' : 'e betreffen' ?> Angebote, Bausteine oder Matrixstände unabhängig von einzelnen Positionen.
            <?php endif ?>
        <?php elseif ($repairable > 0 || $tenantAssignments > 0): ?>
            <strong>Exakt behebbare Lücken gefunden.</strong> Die Prüfung hat keine Änderungen ausgeführt.
        <?php else: ?>
            <strong>Prüfung ohne offenen Befund abgeschlossen.</strong>
        <?php endif ?>
    </div>

    <div class="uk-card uk-card-default uk-card-body w-card uk-margin-top">
        <div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap">
            <h2 class="w-card-title uk-margin-remove">Ergebnis</h2>
            <span class="uk-label w-badge-active">Nur lesend</span>
        </div>
        <div class="uk-overflow-auto uk-margin-top">
            <table class="uk-table uk-table-divider uk-table-small">
                <thead><tr><th>Kennzahl</th><th class="uk-text-right">Anzahl</th></tr></thead>
                <tbody>
                <?php foreach ($summaryLabels as $key=>$label): ?>
                    <tr><td><?= e($label) ?></td><td class="uk-text-right"><?= (int) ($report[$key] ?? 0) ?></td></tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>
        <p class="w-small w-muted uk-margin-small-top">Inaktive historische Positionen gehören zu deaktivierten Angebotsbausteinen. Sie werden im aktuellen PDF nicht ausgegeben, bleiben aber für Historie, Kopieren, Versionieren und eine mögliche Reaktivierung unverändert erhalten.</p>
    </div>

    <?php if ($repairGroups): ?>
        <div class="uk-card uk-card-default uk-card-body w-card uk-margin-top">
            <h2 class="w-card-title">Exakte Reparaturen nach Angebot</h2>
            <p class="w-muted">Diese Fälle sind anhand des gespeicherten Angebotsstands eindeutig. Die Oberfläche bleibt ausschließlich lesend; Reparaturen werden kontrolliert je Angebot über das CLI-Werkzeug ausgeführt.</p>
            <div class="uk-overflow-auto"><table class="uk-table uk-table-divider uk-table-small">
                <thead><tr><th>Angebot</th><th>Reparaturart</th><th>Änderungsumfang</th><th class="uk-text-right">Positionen</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($repairGroups as $group): ?>
                    <?php $groupOfferId = (int)($group['offer_id'] ?? 0); ?>
                    <?php $offerDetail = is_array($offerDetails[$groupOfferId] ?? null) ? $offerDetails[$groupOfferId] : []; ?>
                    <?php
                    $offerStatus = trim((string)($offerDetail['status'] ?? ''));
                    $offerDateRaw = substr(trim((string)($offerDetail['offer_date'] ?? '')), 0, 10);
                    $offerDateDisplay = '—';
                    if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $offerDateRaw)) {
                        $offerDateValue = \DateTimeImmutable::createFromFormat('!Y-m-d', $offerDateRaw);
                        $offerDateErrors = \DateTimeImmutable::getLastErrors();
                        if ($offerDateValue !== false && ($offerDateErrors === false || ($offerDateErrors['warning_count'] === 0 && $offerDateErrors['error_count'] === 0))) {
                            $offerDateDisplay = $offerDateValue->format('d.m.Y');
                        }
                    }
                    ?>
                    <?php foreach (is_array($group['codes'] ?? null) ? $group['codes'] : [] as $codeGroup): ?>
                        <?php $code = (string)($codeGroup['code'] ?? ''); ?>
                        <tr>
                            <td>
                                <strong><?= e(trim((string)($offerDetail['offer_number'] ?? '')) ?: ('#'.$groupOfferId)) ?></strong>
                                <div class="w-small"><?= e(trim((string)($offerDetail['customer_name'] ?? '')) ?: 'Unternehmen nicht verfügbar') ?></div>
                                <?php if (trim((string)($offerDetail['title'] ?? '')) !== ''): ?><div class="w-small w-muted"><?= e((string)$offerDetail['title']) ?></div><?php endif ?>
                                <div class="uk-margin-small-top"><?php if ($offerStatus !== ''): ?><?= \App\Views\OfferStatusRenderer::badge($offerStatus, $offerStatusLabels) ?><?php else: ?><span class="uk-label w-badge-inactive">Status unbekannt</span><?php endif ?> <span class="w-small w-muted">vom <?= e($offerDateDisplay) ?></span></div>
                                <div class="w-small w-muted">Interne ID #<?= $groupOfferId ?></div>
                                <a class="uk-button uk-button-default uk-button-small uk-margin-small-top" href="/system/offers/show?id=<?= $groupOfferId ?>" target="_blank" rel="noopener noreferrer">Angebot öffnen</a>
                            </td>
                            <td><?= e($repairLabels[$code] ?? $code) ?><br><code><?= e($code) ?></code></td>
                            <td><?= e($repairGuidance[$code] ?? 'Der gespeicherte Angebotsstand bestimmt die Änderung eindeutig.') ?></td>
                            <td class="uk-text-right"><?= (int)($codeGroup['affected_line_count'] ?? 0) ?></td>
                            <td class="uk-text-right"><a class="uk-button uk-button-default uk-button-small" href="/system/system/offer-freight-snapshot-check?run=1&amp;offer_id=<?= $groupOfferId ?>">Einzelprüfung</a></td>
                        </tr>
                    <?php endforeach ?>
                <?php endforeach ?>
                </tbody>
            </table></div>
        </div>
    <?php endif ?>

    <?php if (!empty($report['issue_counts'])): ?>
        <div class="uk-card uk-card-default uk-card-body w-card uk-margin-top">
            <h2 class="w-card-title">Befunde nach Art</h2>
            <div class="uk-overflow-auto"><table class="uk-table uk-table-divider uk-table-small">
                <thead><tr><th>Befund</th><th>Technischer Code</th><th class="uk-text-right">Anzahl</th></tr></thead>
                <tbody><?php foreach ($report['issue_counts'] as $code=>$count): ?>
                    <tr><td><?= e($issueLabels[(string) $code] ?? (string) $code) ?></td><td><code><?= e((string) $code) ?></code></td><td class="uk-text-right"><?= (int) $count ?></td></tr>
                <?php endforeach ?></tbody>
            </table></div>
        </div>
    <?php endif ?>

    <?php if ($reviewGroups): ?>
        <div class="uk-card uk-card-default uk-card-body w-card uk-margin-top">
            <h2 class="w-card-title">Fachprüfung nach Angebot</h2>
            <p class="w-muted">Die Angebote sind nach Anzahl der Befunde priorisiert. Angebotsnummer, Unternehmen, Titel, Status und Angebotsdatum dienen der fachlichen Zuordnung. Die Einzelprüfung zeigt sämtliche technischen Befunde des gewählten Angebots und bleibt ausschließlich lesend.</p>
            <div class="uk-overflow-auto"><table class="uk-table uk-table-divider uk-table-small">
                <thead><tr><th>Angebot</th><th>Befundart</th><th>Fachlicher Prüfschritt</th><th class="uk-text-right">Befunde</th><th class="uk-text-right">Positionen</th><th class="uk-text-right">Objektbefunde</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($reviewGroups as $group): ?>
                    <?php $groupOfferId = (int)($group['offer_id'] ?? 0); ?>
                    <?php $offerDetail = is_array($offerDetails[$groupOfferId] ?? null) ? $offerDetails[$groupOfferId] : []; ?>
                    <?php
                    $offerStatus = trim((string)($offerDetail['status'] ?? ''));
                    $offerDateRaw = substr(trim((string)($offerDetail['offer_date'] ?? '')), 0, 10);
                    $offerDateDisplay = '—';
                    if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $offerDateRaw)) {
                        $offerDateValue = \DateTimeImmutable::createFromFormat('!Y-m-d', $offerDateRaw);
                        $offerDateErrors = \DateTimeImmutable::getLastErrors();
                        if ($offerDateValue !== false && ($offerDateErrors === false || ($offerDateErrors['warning_count'] === 0 && $offerDateErrors['error_count'] === 0))) {
                            $offerDateDisplay = $offerDateValue->format('d.m.Y');
                        }
                    }
                    ?>
                    <?php foreach (is_array($group['codes'] ?? null) ? $group['codes'] : [] as $codeGroup): ?>
                        <?php $code = (string)($codeGroup['code'] ?? ''); ?>
                        <tr>
                            <td>
                                <strong><?= e(trim((string)($offerDetail['offer_number'] ?? '')) ?: ('#'.$groupOfferId)) ?></strong>
                                <div class="w-small"><?= e(trim((string)($offerDetail['customer_name'] ?? '')) ?: 'Unternehmen nicht verfügbar') ?></div>
                                <?php if (trim((string)($offerDetail['title'] ?? '')) !== ''): ?><div class="w-small w-muted"><?= e((string)$offerDetail['title']) ?></div><?php endif ?>
                                <div class="uk-margin-small-top"><?php if ($offerStatus !== ''): ?><?= \App\Views\OfferStatusRenderer::badge($offerStatus, $offerStatusLabels) ?><?php else: ?><span class="uk-label w-badge-inactive">Status unbekannt</span><?php endif ?> <span class="w-small w-muted">vom <?= e($offerDateDisplay) ?></span></div>
                                <div class="w-small w-muted">Interne ID #<?= $groupOfferId ?></div>
                                <a class="uk-button uk-button-default uk-button-small uk-margin-small-top" href="/system/offers/show?id=<?= $groupOfferId ?>" target="_blank" rel="noopener noreferrer">Angebot öffnen</a>
                            </td>
                            <td><?= e($issueLabels[$code] ?? $code) ?><br><code><?= e($code) ?></code></td>
                            <td><?= e($issueGuidance[$code] ?? 'Gespeicherte Angebots- und Matrixdaten fachlich vergleichen.') ?></td>
                            <td class="uk-text-right"><?= (int)($codeGroup['issue_count'] ?? 0) ?></td>
                            <td class="uk-text-right"><?= (int)($codeGroup['affected_line_count'] ?? 0) ?></td>
                            <td class="uk-text-right"><?= (int)($codeGroup['object_issue_count'] ?? 0) ?></td>
                            <td class="uk-text-right"><a class="uk-button uk-button-default uk-button-small" href="/system/system/offer-freight-snapshot-check?run=1&amp;offer_id=<?= $groupOfferId ?>">Einzelprüfung</a></td>
                        </tr>
                    <?php endforeach ?>
                <?php endforeach ?>
                </tbody>
            </table></div>
        </div>
    <?php endif ?>

    <?php if ($visibleIssues): ?>
        <div class="uk-card uk-card-default uk-card-body w-card uk-margin-top">
            <h2 class="w-card-title">Technische Zuordnung</h2>
            <p class="w-muted">Die Liste enthält ausschließlich technische IDs und keine Kunden-, Preis- oder Angebotsinhalte.</p>
            <?php if ($hiddenIssueCount > 0 && ($offerId ?? null) === null): ?>
                <div class="uk-alert-warning" uk-alert>Es werden die ersten 500 von <?= count($issues) ?> Befunden angezeigt. <?= $hiddenIssueCount ?> weitere Befunde sind in dieser Ansicht ausgeblendet.</div>
            <?php endif ?>
            <div class="uk-overflow-auto"><table class="uk-table uk-table-divider uk-table-small">
                <thead><tr><th>Befund</th><th>Abweichung</th><th>Angebot</th><th>Block</th><th>Matrix</th><th>Position</th><th>Aktion</th></tr></thead>
                <tbody><?php foreach ($visibleIssues as $issue): ?>
                    <?php $issueOfferId = (int)($issue['offer_id'] ?? 0); $issueBlockId = (int)($issue['block_instance_id'] ?? 0); ?>
                    <tr>
                        <td><?= e($issueLabels[(string) ($issue['code'] ?? '')] ?? (string) ($issue['code'] ?? '')) ?></td>
                        <td><?php $details = array_values(array_filter(array_map(static fn(string $detail): string => $issueDetailLabels[$detail] ?? '', is_array($issue['details'] ?? null) ? $issue['details'] : []))); ?><?= $details ? e(implode(', ', $details)) : '—' ?></td>
                        <td><?= $issueOfferId ?: '—' ?></td>
                        <td><?= $issueBlockId ?: '—' ?></td>
                        <td><?= (int) ($issue['matrix_id'] ?? 0) ?: '—' ?></td>
                        <td><?= (int) ($issue['line_id'] ?? 0) ?: '—' ?></td>
                        <td><?php if ($issueOfferId > 0 && $issueBlockId > 0): ?><a class="uk-button uk-button-default uk-button-small" href="/system/offers/freight?offer_id=<?= $issueOfferId ?>&amp;block_instance_id=<?= $issueBlockId ?>" target="_blank" rel="noopener noreferrer">Fracht prüfen</a><?php else: ?>—<?php endif ?></td>
                    </tr>
                <?php endforeach ?></tbody>
            </table></div>
        </div>
    <?php endif ?>
<?php elseif (empty($error) && empty($requested)): ?>
    <p class="w-muted uk-margin-top">Ohne Angebots-ID werden alle vorhandenen Angebote geprüft. Bei einem großen Bestand kann der Lauf etwas dauern.</p>
<?php endif ?>
<?php page_end(); ?>
