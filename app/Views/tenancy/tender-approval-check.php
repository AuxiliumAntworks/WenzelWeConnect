<?php use App\Admin\Ui; page_start('Freigabevorprüfung','Ausschreibungen'); ?>
<section class="wc-section"><header class="wc-section__header"><h2 class="wc-section__title">Prüfergebnis</h2><?= Ui::button('Zur Ausschreibung','/system/tenders/show?'.http_build_query(['tenant'=>$tenant,'id'=>$id]),'secondary') ?></header><div class="wc-section__body">
<p><strong><?= e($result['tender']['title']) ?></strong></p>
<p>Die Vorprüfung kontrolliert abgeschlossene Preisabfragen und finale Dokumente. Sie erteilt keine Freigabe und verändert den Status nicht.</p>
<?php if($result['ready']): ?><p role="status" data-approval-ready>Die geprüften Voraussetzungen sind erfüllt. Eine Freigabeentscheidung liegt damit noch nicht vor.</p><?php else: ?><div role="status" data-approval-blockers><strong>Vor einer Freigabe noch zu klären:</strong><ul><?php foreach($result['blockers'] as $blocker): ?><li><?= e($blocker) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<div class="wc-stack"><?= Ui::button('Preisabfragen prüfen','/system/tenders/requests?'.http_build_query(['tenant'=>$tenant,'id'=>$id]),'secondary') ?><?= Ui::button('Dokumente prüfen','/system/tenders/documents?'.http_build_query(['tenant'=>$tenant,'id'=>$id]),'secondary') ?></div>
<h3>Finale Dokumente</h3>
<?php if(!$result['documents']): ?><p>Keine finalen Dokumente vorhanden.</p><?php else: ?><div class="wc-table-wrap"><table class="wc-table"><thead><tr><th>Dokument</th><th>Version</th><th>Prüfung</th></tr></thead><tbody>
<?php foreach($result['documents'] as $document): ?><tr><td><?= e($document['original_name']) ?></td><td><?= (int)$document['version_no'] ?></td><td><?= ($document['verified']??false)?'Datei und Uploadbeleg geprüft':'Nicht verifiziert' ?></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?>
<p class="wc-field__help">Die Anzeige beschreibt den aktuellen Stand. Bei einer späteren Freigabe müssen Dokumente und Preisabfragen erneut geprüft und der freigegebene Stand festgehalten werden.</p>
</div></section><?php page_end(); ?>
