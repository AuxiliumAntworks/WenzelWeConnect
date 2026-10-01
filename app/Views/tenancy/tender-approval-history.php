<?php
$historyDate=static fn(?string $value):string=>$value?date('d.m.Y H:i:s',strtotime($value)):'—';
$historyLink=static fn(int $page):string=>'/system/tenders/approval-workflow?'.http_build_query(['tenant'=>$tenant,'id'=>$id,'history_page'=>$page]).'#approval-history';
?>
<section class="wc-section" id="approval-history" data-approval-history><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Freigabeverlauf</h2></div></header><div class="wc-section__body">
<p><?= (int)$history['count'] ?> Freigaberunde(n) · Neueste zuerst</p>
<?php if(!$history['rows']): ?><p>Keine Freigaberunden auf dieser Seite.</p><?php endif; ?>
<?php foreach($history['rows'] as $entry): ?>
<details class="wc-accordion" data-approval-round="<?= (int)$entry['id'] ?>"><summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="history" aria-hidden="true"></span><span class="wc-accordion__title">Runde #<?= (int)$entry['id'] ?> · <?= e($labels[$entry['status']]??'Unbekannt') ?> · <?= $entry['mode']==='none'?'Ohne Prüferfreigabe':($entry['mode']==='any'?'1 von X':'X von X') ?> · <?= e($historyDate($entry['created_at'])) ?></span><span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span></summary><div class="wc-accordion__body">
<p>Erstellt von <?= e($entry['requested_by_name']??'Nicht mehr verfügbar') ?> · Abschluss: <?= e($historyDate($entry['completed_at'])) ?></p>
<?php if(!empty($entry['stopped'])): ?><p><strong>Teilnahme beendet</strong> · <?= e($entry['stopped']['actor_name']??'Nicht mehr verfügbar') ?> · <?= e($historyDate($entry['stopped']['occurred_at'])) ?><br><?= nl2br(e($entry['stopped']['reason'])) ?></p><?php endif; ?>
<?php if(!empty($entry['reopened'])): ?><p><strong>Zur Bearbeitung geöffnet</strong> · <?= e($entry['reopened']['actor_name']??'Nicht mehr verfügbar') ?> · <?= e($historyDate($entry['reopened']['occurred_at'])) ?><br><?= nl2br(e($entry['reopened']['reason'])) ?></p><?php endif; ?>
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive"><thead><tr><th scope="col">Prüfer</th><th scope="col">Entscheidung</th><th scope="col">Zeitpunkt</th><th scope="col">Begründung</th></tr></thead><tbody>
<?php foreach($entry['decisions'] as $decision): ?><tr><td data-label="Prüfer"><?= e($decision['name']??'Nicht mehr verfügbar') ?></td><td data-label="Entscheidung"><?= e($entry['status']==='stopped'&&$decision['status']==='pending'?'Keine Entscheidung bis Teilnahmeende':($labels[$decision['status']]??'Unbekannt')) ?></td><td data-label="Zeitpunkt"><?= e($historyDate($decision['decided_at'])) ?></td><td data-label="Begründung"><?= nl2br(e($decision['note']??'')) ?></td></tr><?php endforeach; ?>
</tbody></table></div></div></details>
<?php endforeach; ?>
<p class="wc-field__help">Regel und Entscheidungen gehören zur jeweiligen Runde. Angezeigt werden die heutigen Benutzernamen. Der Verlauf erteilt keine neue Freigabe.</p>
<div class="wc-stack">
<?php if($history['page']>1): ?><?= \App\Admin\Ui::button('Neuere Runden',$historyLink($history['page']-1),'secondary') ?><?php endif; ?>
<?php if($history['page']*$history['page_size']<$history['count']): ?><?= \App\Admin\Ui::button('Ältere Runden',$historyLink($history['page']+1),'secondary') ?><?php endif; ?>
</div></div></section>
