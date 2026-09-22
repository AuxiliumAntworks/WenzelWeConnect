<?php
\page_start('Treffer prüfen', 'Vorschläge kontrollieren, Tag-Zuweisung bestätigen und Ergebnis herunterladen');
if (!empty($flash)) echo '<div class="uk-alert-'.($flash['type']==='danger'?'danger':'success').'" uk-alert>'.e((string)$flash['message']).'</div>';
$completed = (string)$import['status'] === 'completed';
$statusLabels=['matched'=>'Sicherer Treffer','review'=>'Prüfen','ambiguous'=>'Mehrdeutig','unmatched'=>'Kein Treffer'];
$statusClasses=['matched'=>'uk-label-success','review'=>'uk-label-warning','ambiguous'=>'uk-label-warning','unmatched'=>''];
?>
<div class="w-actionbar"><div><h2 class="w-card-title uk-margin-remove"><?= e((string)$import['original_filename']) ?></h2><p class="w-card-subtitle uk-margin-small-top">Tags: <?php foreach ((array)$import['tags'] as $tag): ?><span class="uk-label uk-margin-small-right" style="<?= e(wenzel_tag_badge_style((string)$tag['color'])) ?>"><?= e((string)$tag['name']) ?></span><?php endforeach; ?></p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/system/tools/customer-reconciliation">Übersicht</a><?php if ($completed): ?><a class="uk-button w-primary" href="/system/tools/customer-reconciliation/download?token=<?= e((string)$import['import_token']) ?>"><span uk-icon="download"></span> Excel herunterladen</a><?php endif; ?></div></div>
<div class="uk-grid-small uk-child-width-1-2@s uk-child-width-1-5@l uk-margin-bottom" uk-grid>
<?php foreach ([['Datensätze','total_rows'],['Sicher','matched_rows'],['Prüfen','review_rows'],['Mehrdeutig','ambiguous_rows'],['Ohne Treffer','unmatched_rows']] as [$label,$key]): ?><div><div class="uk-card uk-card-default uk-card-body w-card"><div class="w-small w-muted"><?= e($label) ?></div><div class="uk-text-large uk-text-bold"><?= (int)$import[$key] ?></div></div></div><?php endforeach; ?>
</div>
<?php if (!$completed): ?><div class="uk-alert-primary" uk-alert>Sichere Treffer sind vorausgewählt. Unsichere Zuordnungen werden nur übernommen, wenn Sie bewusst ein Unternehmen auswählen.</div><?php endif; ?>
<form method="post" action="/system/tools/customer-reconciliation/apply">
<?= \csrf_field() ?><input type="hidden" name="token" value="<?= e((string)$import['import_token']) ?>">
<div class="uk-card uk-card-default w-card w-table-card"><div class="w-table-wrap"><table class="uk-table uk-table-small uk-table-divider uk-table-hover uk-table-middle"><thead><tr><th>Excel-Zeile</th><th>Quelldaten</th><th>Status</th><th>WeConnect-Zuordnung</th><th>Begründung</th></tr></thead><tbody>
<?php foreach ($import['rows'] as $row): ?>
<tr>
    <td><?= (int)$row['source_row_number'] ?></td>
    <td><strong><?= e((string)$row['source_name']) ?></strong><div class="w-small w-muted"><?= e(trim((string)$row['source_customer_number'].' · '.(string)$row['source_zip'].' '.(string)$row['source_city'], ' ·')) ?: '—' ?></div></td>
    <td><span class="uk-label <?= e($statusClasses[(string)$row['match_status']] ?? '') ?>"><?= e($statusLabels[(string)$row['match_status']] ?? (string)$row['match_status']) ?></span><div class="w-small w-muted uk-margin-small-top"><?= (int)$row['match_score'] ?> %</div></td>
    <td><?php if ($completed): ?><?= !empty($row['tag_applied']) ? '<strong>'.e((string)$row['customer_name']).'</strong><div class="w-small w-muted">'.e((string)$row['main_customer_number']).'</div>' : '<span class="w-muted">Nicht zugeordnet</span>' ?><?php else: ?><select class="uk-select uk-form-small" name="customer_id[<?= (int)$row['id'] ?>]"><option value="">Nicht zuordnen</option><?php foreach ($row['candidates'] as $candidate): ?><option value="<?= (int)$candidate['customer_id'] ?>" <?= $row['match_status']==='matched' && (int)$candidate['customer_id']===(int)$row['customer_id']?'selected':'' ?>><?= e((string)$candidate['name']) ?> · <?= e((string)$candidate['customer_number']) ?> · <?= (int)$candidate['score'] ?> %</option><?php endforeach; ?></select><?php endif; ?></td>
    <td><div class="w-small"><?= e((string)$row['match_method']) ?></div></td>
</tr>
<?php endforeach; ?>
</tbody></table></div></div>
<?php if (!$completed): ?><div class="w-actionbar uk-margin-top"><div><strong><?= (int)$import['matched_rows'] ?> sichere Treffer vorausgewählt</strong><div class="w-small w-muted">Bestehende Tags bleiben erhalten; die <?= count((array)$import['tags']) ?> gewählten Tags werden zusätzlich vergeben.</div></div><div class="w-actions"><button class="uk-button w-primary" onclick="return confirm('Ausgewählte Zuordnungen bestätigen und alle gewählten Tags vergeben?')"><span uk-icon="check"></span> Auswahl bestätigen &amp; Excel erstellen</button></div></div><?php endif; ?>
</form>
<?php \page_end(); ?>
