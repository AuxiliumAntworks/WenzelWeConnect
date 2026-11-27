<?php
use App\Admin\Ui;
use App\Tenancy\OfferActionCatalog;
$labels=['inherit'=>$type==='user'?'Rollenstandard verwenden':'Nicht festgelegt','allow'=>'Erlauben','deny'=>'Verweigern'];
page_back_action('/system/settings/tenant-rights?tenant='.$tenant,'Mandanten & Rechte');
page_start('Angebotsrechte · '.$panel['target']['name'],$type==='role'?'Wirksame Rollenstandards':'Persönliche Ausnahmen und Berechtigungsergebnis');
?>
<div class="wc-stack wc-stack--vertical">
<?= Ui::alert('Speichern ändert die wirksamen Aktionswerte im Mandantenmodell. Datenstufen, Objektumfang und fachliche Prüfungen gelten zusätzlich. Noch nicht angeschlossene Systemwege verwenden weiterhin ihre bisherigen Regeln.','info','Wirksame Aktionsrechte') ?>
<div class="wc-stack"><?= Ui::badge($panel['context']['name'],'neutral','world') ?></div>
<?php if($error): ?><?= Ui::alert($error,'danger','Nicht gespeichert') ?><?php elseif(isset($_GET['saved'])): Ui::alertSaved(); endif; ?>
<section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">39 Angebotsfunktionen</h2></div></header><div class="wc-section__body wc-stack wc-stack--vertical">
<?php if($panel['target']['own']): ?><?= Ui::alert('Eigene Rechte und zugewiesene eigene Rollen können hier nur angesehen werden.','info','Eigene Rechte geschützt') ?><?php endif; ?>
<p class="wc-field__help"><?= $type==='user'?'„Rollenstandard verwenden“ entfernt die persönliche Ausnahme. Das Berechtigungsergebnis prüft Datenstufe und Aktion, noch kein konkretes Angebot.':'Rollen werden kombiniert: Eine verweigernde Rolle hebt die Erlaubnis einer weiteren Rolle nicht auf. „Nicht festgelegt“ entfernt die Festlegung dieser Rolle.' ?></p>
<form method="post" action="/system/tenant-actions" class="wc-stack wc-stack--vertical">
<?= csrf_field() ?><input type="hidden" name="context" value="<?= e($fields['context']) ?>"><input type="hidden" name="signature" value="<?= e($fields['signature']) ?>">
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive"><thead><tr><th>Funktion</th><th><?= $type==='user'?'Persönliche Ausnahme':'Rollenstandard' ?></th><?php if($type==='user'): ?><th>Berechtigungsergebnis</th><?php endif; ?></tr></thead><tbody>
<?php foreach(OfferActionCatalog::LABELS as $key=>$label): ?><tr><td data-label="Funktion"><?= e($label) ?></td><td data-label="Einstellung"><?php if($panel['target']['own']): ?><?= e($labels[$panel['decisions'][$key]]) ?><?php else: ?><?= Ui::dropdown('decisions['.$key.']',$labels,$panel['decisions'][$key],'effective-'.str_replace('.','-',$key),['aria-label'=>$label]) ?><?php endif; ?></td><?php if($type==='user'): ?><td data-label="Berechtigungsergebnis"><?= $panel['effective'][$key]?'Erlaubt, sofern Objekt und Fachregeln passen':'Gesperrt' ?></td><?php endif; ?></tr><?php endforeach; ?>
</tbody></table></div>
<?php if(!$panel['target']['own']): ?><?= Ui::button('Aktionsrechte speichern','','secondary','check',['type'=>'submit']) ?><?php endif; ?>
</form></div></section>
<section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Änderungshistorie</h2></div></header><div class="wc-section__body">
<p class="wc-field__help">Letzte 20 Änderungen · UTC</p>
<?php if(!$panel['history']): ?><?= Ui::emptyState('Noch keine Änderungen','Änderungen über diese Verwaltung werden hier protokolliert.','history') ?><?php else: ?>
<?php foreach($panel['history'] as $event): $before=json_decode($event['before_decisions'],true);$after=json_decode($event['after_decisions'],true); ?>
<details><summary><?= e($event['occurred_at']) ?> · Benutzer #<?= (int)$event['actor_id'] ?></summary><ul><?php foreach(OfferActionCatalog::LABELS as $key=>$label): if($before[$key]===$after[$key])continue; ?><li><?= e($label.': '.$labels[$before[$key]].' → '.$labels[$after[$key]]) ?></li><?php endforeach; ?></ul></details>
<?php endforeach; ?><?php endif; ?></div></section>
<?php if (!empty($documentPanel)): require __DIR__.'/document-actions.php'; endif; ?>
<?php if (!empty($priceRequestPanel)): require __DIR__.'/price-request-actions.php'; endif; ?>
<?php if (!empty($salesPotentialPanel)): require __DIR__.'/sales-potential-actions.php'; endif; ?>
</div><?php page_end(); ?>
