<?php
$formId='snDecision'.$row['line'];
$selectedCustomerName=(string)($row['comparison_customer_name'] ?? '');
if ($selectedCustomerName==='' && (int)($row['comparison_target']['customer_id'] ?? 0)===(int)$row['customer_id']) $selectedCustomerName=(string)($row['comparison_target']['customer_name'] ?? '');
if ($selectedCustomerName==='') foreach ($row['suggestions'] as $candidate) if ((int)$candidate['customer_id']===(int)$row['customer_id']) {$selectedCustomerName=(string)$candidate['name'];break;}
?>
<div class="sn-address-choice sn-decision uk-form-stacked uk-margin-top" data-form="<?= e($formId) ?>">
<h4>Entscheidung</h4>
<?php if ($row['suggestions']): ?><div class="sn-suggestions uk-margin-small-bottom" aria-label="Vorschläge vergleichen"><?php foreach ($row['suggestions'] as $suggestion): ?><button type="button" class="uk-button uk-button-default uk-button-small" data-sn-compare-customer="<?= (int)$suggestion['customer_id'] ?>">Vergleichen: <?= e($suggestion['name'].' · '.$suggestion['location'].' · '.$suggestion['score'].' %') ?></button><?php endforeach; ?></div><?php endif; ?>
<div class="uk-grid-small uk-child-width-1-2@m" uk-grid>
<div><label class="uk-form-label" for="snAction<?= (int)$row['line'] ?>">Was soll übernommen werden?</label><select class="uk-select sn-decision-action" id="snAction<?= (int)$row['line'] ?>"><option value="">Offen lassen / manuell prüfen</option><?php foreach (\App\Services\ShippingnetDecisionService::ACTIONS as $value=>$label): ?><option value="<?= e($value) ?>"><?= e($label) ?></option><?php endforeach; ?></select></div>
<div><label class="uk-form-label" for="snSearch<?= (int)$row['line'] ?>">Unternehmen</label><input type="search" class="uk-input sn-customer-search" id="snSearch<?= (int)$row['line'] ?>" placeholder="Firmenname, Nummer oder Ort" autocomplete="off"></div>
<div><label class="uk-form-label" for="snCustomer<?= (int)$row['line'] ?>">Unternehmen / Vorschläge</label><select class="uk-select sn-customer-choice" id="snCustomer<?= (int)$row['line'] ?>"><option value="">Bitte auswählen</option><?php if ($row['customer_id']): ?><option value="<?= (int)$row['customer_id'] ?>" selected><?= e($selectedCustomerName ?: 'Unternehmen nicht verfügbar') ?></option><?php endif; ?><?php foreach ($row['suggestions'] as $suggestion): if ((int)$suggestion['customer_id']===(int)$row['customer_id']) continue; ?><option value="<?= (int)$suggestion['customer_id'] ?>"><?= e($suggestion['name'].' · '.$suggestion['location']) ?></option><?php endforeach; ?></select></div>
<div><label class="uk-form-label" for="snAddress<?= (int)$row['line'] ?>">Vorhandene Adresse (bei Zuordnung)</label><select class="uk-select sn-address-choice-select" id="snAddress<?= (int)$row['line'] ?>"><option value="">Hauptadresse</option><?php if ($row['customer_address_id']): ?><option value="<?= (int)$row['customer_address_id'] ?>" selected>Adresse #<?= (int)$row['customer_address_id'] ?></option><?php endif; ?></select></div>
</div>
<p class="w-small sn-decision-description" role="status"></p>
<p class="w-small sn-choice-feedback" role="status" aria-live="polite"></p>
<p class="w-small">VIES bestimmt die Hauptadresse. Eine abweichende Shipping.net-Adresse wird als Niederlassung zugeordnet; vorhandene Niederlassungen werden wiederverwendet. „Auffüllen“ ergänzt fehlende Werte. Zuerst Änderungen prüfen, anschließend ausdrücklich speichern.</p>
<button type="button" class="uk-button uk-button-default sn-decision-preview">Änderungen prüfen</button>
<div class="sn-decision-result uk-margin" hidden></div>
<button type="button" class="uk-button uk-button-primary sn-decision-apply" hidden>Geprüfte Entscheidung jetzt speichern</button>
<p class="w-small sn-decision-feedback" role="status" aria-live="polite"></p>
</div>
