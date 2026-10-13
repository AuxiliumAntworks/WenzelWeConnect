<?php use App\Admin\Ui; ?>
<section id="customer-tab-panel-documents" class="wc-section w-tab-panel" data-customer-tab-panel="documents" role="tabpanel" aria-labelledby="customer-tab-button-documents" hidden>
<header class="wc-section__header"><h3 class="wc-section__title">Dokumente</h3></header><div class="wc-section__body">
<p class="wc-field__help"><?= count($customerDocuments)+count($customerAddressMaps) ?> von <?= (int)($customerGeneralDocumentCount??$customerDocumentCount) ?> sichtbaren Dokumenten und Adresskarten des aktiven Mandanten geladen.</p>
<?php if(!$customerDocuments && !$customerAddressMaps): ?>
<?= Ui::emptyState('Keine sichtbaren Dokumente','Für dieses Unternehmen sind im aktiven Mandanten keine Dokumente für dich sichtbar.','folder') ?>
<?php else: ?>
<div class="wc-table-wrap"><table class="wc-table"><thead><tr><th>Titel</th><th>Art</th><th>Datum</th></tr></thead><tbody>
<?php foreach($customerDocuments as $document): ?>
<tr><td><?= e($document['title']) ?></td><td><?= $document['document_type']==='letter'?'Anschreiben':'Datei' ?></td><td><?= e($document['document_date']?date('d.m.Y',strtotime($document['document_date'])):'—') ?></td></tr>
<?php endforeach; ?>
<?php foreach($customerAddressMaps as $map): ?>
<tr><td><?= e($map['title']) ?></td><td>Adresskarte</td><td><?= e($map['created_at']?date('d.m.Y',strtotime($map['created_at'])):'—') ?></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
</div></section>
