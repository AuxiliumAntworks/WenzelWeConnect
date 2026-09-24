<?php
$historyDate=static fn(?string $value):string=>$value?date('d.m.Y H:i:s',strtotime($value)):'—';
$historyLink=static fn(int $page):string=>'/system/tenders/approval-workflow?'.http_build_query(['tenant'=>$tenant,'id'=>$id,'history_page'=>$page]).'#approval-history';
?>
<section class="wc-section" id="approval-history" data-approval-history><header class="wc-section__header"><h2 class="wc-section__title">Freigabeverlauf</h2></header><div class="wc-section__body">
<p><?= (int)$history['count'] ?> Freigaberunde(n) · Neueste zuerst</p>
<?php if(!$history['rows']): ?><p>Keine Freigaberunden auf dieser Seite.</p><?php endif; ?>
<?php foreach($history['rows'] as $entry): ?>
<details data-approval-round="<?= (int)$entry['id'] ?>"><summary>Runde #<?= (int)$entry['id'] ?> · <?= e($labels[$entry['status']]??'Unbekannt') ?> · <?= $entry['mode']==='any'?'1 von X':'X von X' ?> · <?= e($historyDate($entry['created_at'])) ?></summary>
<p>Angefordert von <?= e($entry['requested_by_name']??'Nicht mehr verfügbar') ?> · Abschluss: <?= e($historyDate($entry['completed_at'])) ?></p>
<div class="wc-table-wrap"><table class="wc-table"><thead><tr><th>Prüfer</th><th>Entscheidung</th><th>Zeitpunkt</th><th>Begründung</th></tr></thead><tbody>
<?php foreach($entry['decisions'] as $decision): ?><tr><td><?= e($decision['name']??'Nicht mehr verfügbar') ?></td><td><?= e($labels[$decision['status']]??'Unbekannt') ?></td><td><?= e($historyDate($decision['decided_at'])) ?></td><td><?= nl2br(e($decision['note']??'')) ?></td></tr><?php endforeach; ?>
</tbody></table></div></details>
<?php endforeach; ?>
<p class="wc-field__help">Regel und Entscheidungen gehören zur jeweiligen Runde. Angezeigt werden die heutigen Benutzernamen. Der Verlauf erteilt keine neue Freigabe.</p>
<div class="wc-stack">
<?php if($history['page']>1): ?><?= \App\Admin\Ui::button('Neuere Runden',$historyLink($history['page']-1),'secondary') ?><?php endif; ?>
<?php if($history['page']*$history['page_size']<$history['count']): ?><?= \App\Admin\Ui::button('Ältere Runden',$historyLink($history['page']+1),'secondary') ?><?php endif; ?>
</div></div></section>
