<?php use App\Services\TenderOverviewTimeline; ?>
<table class="header"><tr><td>
<?php if($design['logo'] !== ''): ?><img src="<?= $e($design['logo']) ?>" height="36" alt=""><br><?php endif; ?>
<span class="brand"><?= $text($report['tenant_name']) ?></span><br>
<span class="small">Stand: <?= $e($date($report['created_at'])) ?></span>
</td><td width="35mm" align="right"><img src="<?= $e($qr) ?>" width="94" height="94" alt="QR-Code zur Ausschreibung"><br><span class="small">In WeConnect öffnen</span></td></tr></table>
<h1>Ausschreibungsübersicht</h1>
<p class="title"><?= $text($t['title']) ?></p>
<p class="small">Interne Übersicht · <a href="<?= $e($report['url']) ?>">Ausschreibung #<?= (int)$t['id'] ?> in WeConnect</a> · Anmeldung erforderlich</p>
<h2>Grunddaten</h2>
<table class="facts">
<?php foreach(array_chunk($facts,2,true) as $pair): ?><tr><?php foreach($pair as $label=>$value): ?><td><span class="label"><?= $e($label) ?></span><br><?= $text($value) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
</table>
<?php if(trim((string)($t['description']??''))!==''): ?><h3>Beschreibung</h3><p><?= $text($t['description']) ?></p><?php endif; ?>
<h2>Dokumente</h2>
<?php if(!$report['documents']): ?><p>Keine Dokumente vorhanden.</p><?php else: ?>
<table class="documents"><thead><tr><th width="49%">DOKUMENT</th><th width="21%">BEREICH</th><th width="30%">STAND</th></tr></thead><tbody>
<?php foreach($report['documents'] as $document): ?><tr><td><?= $text($document['original_name']) ?><?php if(in_array((int)$document['id'],$report['appended_document_ids']??[],true)): ?><br><span class="small">Als PDF angehängt</span><?php endif; ?></td><td><?= $e($groups[$document['document_group']]??$document['document_group']) ?></td><td>Version <?= (int)$document['version_no'] ?><br><span class="small"><?= !empty($document['successor_id'])?'Durch neuere Version ersetzt':'Aktuell' ?><br><?= $e($date($document['created_at'])) ?></span></td></tr><?php endforeach; ?>
</tbody></table>
<?php endif; ?>
<div class="approval-summary"><h2>Freigabe</h2>
<p><strong><?= $e(TenderOverviewTimeline::approvalLabel($a)) ?></strong></p>
<?php if(!$a&&($t['status_code']??'')==='approval'): ?><p>Altstatus: Zur Freigabe gesendet. Keine dokumentierte Freigabeentscheidung vorhanden.</p><?php endif; ?>
<?php if($a): ?>
<p>Verfahren: <?= $e(['none'=>'Keine Freigabe erforderlich','any'=>'1 von X','all'=>'X von X'][$a['mode']]??$a['mode']) ?><br>Erfasst: <?= $e($date($a['created_at'])) ?><?php if($a['completed_at']??null): ?><br>Abgeschlossen: <?= $e($date($a['completed_at'])) ?><?php endif; ?></p>
</div>
<?php foreach($a['decisions']??[] as $decision): ?><p><strong><?= $text($decision['name']) ?></strong> · <?= $e(TenderOverviewTimeline::decisionLabel($decision['status'])) ?><?php if($decision['decided_at']): ?> · <?= $e($date($decision['decided_at'])) ?><?php endif; ?><?php if(trim((string)$decision['note'])!==''): ?><br><?= $text($decision['note']) ?><?php endif; ?></p><?php endforeach; ?>
<?php else: ?></div><?php endif; ?>
<h2>Abgabe</h2>
<?php if(!$s): ?><p>Keine Abgabe dokumentiert.</p><?php else: ?>
<p><strong>Ausschreibung abgegeben</strong><br><?= $e($date($s['submitted_at'])) ?></p>
<table class="facts"><tr><td><span class="label">Abgabeart</span><br><?= $e(['portal'=>'Kundenportal','email'=>'E-Mail','other'=>'Sonstige'][$s['channel']]??$s['channel']) ?></td><td><span class="label">Dokumentiert von</span><br><?= $text($s['submitted_by_name']) ?></td></tr></table>
<?php foreach(['destination'=>'Ziel','external_reference'=>'Referenz','note'=>'Bemerkung'] as $field=>$label): if(trim((string)($s[$field]??''))==='')continue; ?><p><span class="label"><?= $e($label) ?></span><br><?= $text($s[$field]) ?></p><?php endforeach; ?>
<?php endif; ?>
<h2>Zeitachse</h2>
<?php foreach($report['timeline'] as $event): ?>
<table class="event"><tr><td class="marker"><img width="20" height="48" src="<?= $e('data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="20" height="48" viewBox="0 0 20 48"><path d="M10 0V48" stroke="'.$design['pdf_footer_accent_color'].'" stroke-width="2"/><circle cx="10" cy="12" r="5" fill="'.$design['color_surface'].'" stroke="'.$design['pdf_footer_accent_color'].'" stroke-width="2"/></svg>')) ?>" alt=""></td><td class="time"><?= $e($date($event['at'])) ?></td><td><strong><?= $text($event['title']) ?></strong><br><span class="small"><?= $text($event['detail']) ?></span></td></tr></table>
<?php endforeach; ?>
