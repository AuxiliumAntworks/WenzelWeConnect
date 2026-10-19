<?php
use App\Admin\Ui;
use App\Tenancy\TenantOfferCustomerDocumentActionCatalog;
?>
<section class="wc-section" id="document-rights"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title"><?= count(TenantOfferCustomerDocumentActionCatalog::LABELS) ?> Kundendokumentfunktionen</h2></div></header><div class="wc-section__body wc-stack wc-stack--vertical">
<?php if ($documentError): ?><?= Ui::alert($documentError,'danger','Dokumentrechte nicht gespeichert') ?><?php elseif (isset($_GET['document_saved'])): Ui::toast('Dokumentrechte wurden gespeichert.','success'); endif; ?>
<?php if ($documentPanel['target']['own']): ?><?= Ui::alert('Eigene Rechte und zugewiesene eigene Rollen können hier nur angesehen werden.','info','Eigene Rechte geschützt') ?><?php endif; ?>
<p class="wc-field__help">Dokumentrechte gelten unabhängig von den übrigen Angebotsrechten. Datenstufen, Angebotszugriff und Freigaberegeln gelten zusätzlich.</p>
<form method="post" action="/system/tenant-actions#document-rights" class="wc-stack wc-stack--vertical" id="document-rights-form">
<?= csrf_field() ?><input type="hidden" name="document_rights" value="1"><input type="hidden" name="context" value="<?= e($documentFields['context']) ?>"><input type="hidden" name="signature" value="<?= e($documentFields['signature']) ?>">
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive"><thead><tr><th scope="col">Funktion</th><th scope="col"><?= $type==='user'?'Persönliche Ausnahme':'Rollenstandard' ?></th><?php if ($type==='user'): ?><th scope="col">Berechtigungsergebnis</th><?php endif; ?></tr></thead><tbody>
<?php foreach (TenantOfferCustomerDocumentActionCatalog::LABELS as $key=>$label): ?><tr><td data-label="Funktion"><?= e($label) ?></td><td data-label="Einstellung"><?php if ($documentPanel['target']['own']): ?><?= e($labels[$documentPanel['decisions'][$key]]) ?><?php else: ?><?= Ui::dropdown('decisions['.$key.']',$labels,$documentPanel['decisions'][$key],'document-right-'.str_replace('.','-',$key),['aria-label'=>$label]) ?><?php endif; ?></td><?php if ($type==='user'): ?><td data-label="Berechtigungsergebnis"><?= $documentPanel['effective'][$key]?'Erlaubt, sofern Objekt und Fachregeln passen':'Gesperrt' ?></td><?php endif; ?></tr><?php endforeach; ?>
</tbody></table></div>
<?php if (!$documentPanel['target']['own']): ?><?= Ui::button('Dokumentrechte speichern','','secondary','check',['type'=>'submit']) ?><?php endif; ?>
</form></div></section>
<section class="wc-section" id="document-rights-history"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Änderungshistorie der Dokumentrechte</h2></div></header><div class="wc-section__body wc-stack wc-stack--vertical">
<p class="wc-field__help">Letzte 20 Änderungen · UTC</p>
<?php if (!$documentPanel['history']): ?><?= Ui::emptyState('Noch keine Änderungen','Änderungen der Dokumentrechte werden hier protokolliert.','history') ?><?php else: ?>
<?php foreach ($documentPanel['history'] as $event): $before=json_decode($event['before_decisions'],true);$after=json_decode($event['after_decisions'],true); ?>
<details class="wc-accordion"><summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="icon: history" aria-hidden="true"></span><span class="wc-accordion__title"><?= e($event['occurred_at']) ?> · Benutzer #<?= (int)$event['actor_id'] ?></span><span class="wc-accordion__chevron" uk-icon="icon: chevron-down" aria-hidden="true"></span></summary><div class="wc-accordion__body"><ul><?php foreach (TenantOfferCustomerDocumentActionCatalog::LABELS as $key=>$label): if (($before[$key]??'inherit')===($after[$key]??'inherit')) continue; ?><li><?= e($label.': '.$labels[$before[$key]??'inherit'].' → '.$labels[$after[$key]??'inherit']) ?></li><?php endforeach; ?></ul></div></details>
<?php endforeach; ?><?php endif; ?></div></section>
