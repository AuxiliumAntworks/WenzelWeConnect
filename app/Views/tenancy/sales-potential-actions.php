<?php
use App\Admin\Ui;
use App\Tenancy\TenantOfferSalesPotentialActionCatalog;
?>
<section class="wc-section" id="sales-potential-rights"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title"><?= count(TenantOfferSalesPotentialActionCatalog::LABELS) ?> Umsatzpotenzialfunktionen</h2></div></header><div class="wc-section__body wc-stack wc-stack--vertical">
<?php if ($salesPotentialError): ?><?= Ui::alert($salesPotentialError,'danger','Umsatzpotenzialrechte nicht gespeichert') ?><?php elseif (isset($_GET['sales_potential_saved'])): Ui::toast('Umsatzpotenzialrechte wurden gespeichert.','success'); endif; ?>
<?php if ($salesPotentialPanel['target']['own']): ?><?= Ui::alert('Eigene Rechte und zugewiesene eigene Rollen können hier nur angesehen werden.','info','Eigene Rechte geschützt') ?><?php endif; ?>
<p class="wc-field__help">Umsatzpotenzialrechte gelten zusätzlich zu den übrigen Angebotsrechten. Datenstufe und Objektbereich des Angebots gelten zusätzlich.</p>
<form method="post" action="/system/tenant-actions#sales-potential-rights" class="wc-stack wc-stack--vertical" id="sales-potential-rights-form">
<?= csrf_field() ?><input type="hidden" name="sales_potential_rights" value="1"><input type="hidden" name="context" value="<?= e($salesPotentialFields['context']) ?>"><input type="hidden" name="signature" value="<?= e($salesPotentialFields['signature']) ?>">
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive"><thead><tr><th scope="col">Funktion</th><th scope="col"><?= $type==='user'?'Persönliche Ausnahme':'Rollenstandard' ?></th><?php if ($type==='user'): ?><th scope="col">Berechtigungsergebnis</th><?php endif; ?></tr></thead><tbody>
<?php foreach (TenantOfferSalesPotentialActionCatalog::LABELS as $key=>$label): ?><tr><td data-label="Funktion"><?= e($label) ?></td><td data-label="Einstellung"><?php if ($salesPotentialPanel['target']['own']): ?><?= e($labels[$salesPotentialPanel['decisions'][$key]]) ?><?php else: ?><?= Ui::dropdown('decisions['.$key.']',$labels,$salesPotentialPanel['decisions'][$key],'sales-potential-right-'.str_replace('.','-',$key),['aria-label'=>$label]) ?><?php endif; ?></td><?php if ($type==='user'): ?><td data-label="Berechtigungsergebnis"><?= $salesPotentialPanel['effective'][$key]?'Erlaubt, sofern Objekt und Fachregeln passen':'Gesperrt' ?></td><?php endif; ?></tr><?php endforeach; ?>
</tbody></table></div>
<?php if (!$salesPotentialPanel['target']['own']): ?><?= Ui::button('Umsatzpotenzialrechte speichern','','secondary','check',['type'=>'submit']) ?><?php endif; ?>
</form></div></section>
<section class="wc-section" id="sales-potential-rights-history"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Änderungshistorie der Umsatzpotenzialrechte</h2></div></header><div class="wc-section__body wc-stack wc-stack--vertical">
<p class="wc-field__help">Letzte 20 Änderungen · UTC</p>
<?php if (!$salesPotentialPanel['history']): ?><?= Ui::emptyState('Noch keine Änderungen','Änderungen der Umsatzpotenzialrechte werden hier protokolliert.','history') ?><?php else: ?>
<?php foreach ($salesPotentialPanel['history'] as $event): $before=json_decode($event['before_decisions'],true);$after=json_decode($event['after_decisions'],true); ?>
<details class="wc-accordion"><summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="icon: history" aria-hidden="true"></span><span class="wc-accordion__title"><?= e($event['occurred_at']) ?> · Benutzer #<?= (int)$event['actor_id'] ?></span><span class="wc-accordion__chevron" uk-icon="icon: chevron-down" aria-hidden="true"></span></summary><div class="wc-accordion__body"><ul><?php foreach (TenantOfferSalesPotentialActionCatalog::LABELS as $key=>$label): if (($before[$key]??'inherit')===($after[$key]??'inherit')) continue; ?><li><?= e($label.': '.$labels[$before[$key]??'inherit'].' → '.$labels[$after[$key]??'inherit']) ?></li><?php endforeach; ?></ul></div></details>
<?php endforeach; ?><?php endif; ?></div></section>
