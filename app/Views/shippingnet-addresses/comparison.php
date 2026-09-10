<?php
use App\Services\ShippingnetAddressComparisonService;
$source=$row['comparison_source'] ?? ShippingnetAddressComparisonService::source($row['data']);
$target=$row['comparison_target'] ?? null;
$canAdopt=in_array($row['status'],['matched','manual','branch'],true) && (!empty($plan['simulation']) ? !empty($job['id']) : !empty($run['id']));
?>
<div class="sn-comparison uk-margin" aria-label="Adressvergleich" data-customer-id="<?= (int)($target['customer_id'] ?? 0) ?>" data-address-id="<?= (int)($target['address_id'] ?? 0) ?>" data-customer-name="<?= e($target['customer_name'] ?? '') ?>" data-address-label="<?= e($target['label'] ?? '') ?>" data-source-line="<?= (int)$row['line'] ?>" data-source-job="<?= e(!empty($plan['simulation']) ? ($job['id'] ?? '') : '') ?>" data-source-run="<?= empty($plan['simulation']) ? (int)($run['id'] ?? 0) : 0 ?>">
<?php if ($canAdopt): ?><div class="sn-adopt-token" hidden><?= csrf_field() ?></div><?php endif; ?>
<table class="uk-table uk-table-small uk-table-divider sn-comparison-table">
<caption class="uk-hidden-visually">Importadresse und aktuelle WeConnect-Adresse, Zeile <?= (int)$row['line'] ?></caption>
<thead><tr><th scope="col">Feld</th><th scope="col">Shipping.net / Import</th><th scope="col">WeConnect</th></tr></thead>
<tbody><?php foreach (ShippingnetAddressComparisonService::FIELDS as $key=>$label):
    $different=$target && ShippingnetAddressComparisonService::differs($source[$key],$target['fields'][$key]);
?><tr data-field="<?= e($key) ?>" data-current="<?= e($target['fields'][$key] ?? '') ?>" data-source="<?= e($source[$key]) ?>" class="<?= $different ? 'is-different' : '' ?>"><th scope="row"><?= e($label) ?><span class="sn-difference w-small"<?= $different ? '' : ' hidden' ?>>Abweichend</span></th><td data-label="Import"><?= e($source[$key] ?: '—') ?><?php if ($canAdopt): ?><div class="uk-margin-small-top"><button type="button" class="uk-button uk-button-default uk-button-small sn-adopt-field" data-adopt-field="<?= e($key) ?>" data-label="<?= e($label) ?>"<?= $different && $source[$key]!=='' ? '' : ' hidden' ?>><?= $key==='shippingnet_number' ? 'Shipping.net-Nummer übernehmen' : ($key==='uid_number' ? 'UID des Unternehmens übernehmen' : 'Wert übernehmen') ?></button></div><?php endif; ?></td><td class="sn-local-value" data-label="WeConnect"><?= e(($target['fields'][$key] ?? '') ?: '—') ?></td></tr><?php endforeach; ?></tbody>
</table>
<?php if ($canAdopt): ?><p class="w-small">Einzelübernahmen speichern den gewählten Wert sofort in WeConnect, auch aus einem Testlauf. Ein späterer vollständiger Import führt weiterhin den normalen Stammdatenabgleich aus.</p><p class="sn-adopt-feedback w-small" role="status" aria-live="polite"></p><?php endif; ?>
<?php require __DIR__.'/vat-check.php'; ?>
<p class="sn-comparison-hint w-small w-muted" role="status"<?= empty($row['comparison_suggestion']) ? ' hidden' : '' ?>><?= !empty($row['comparison_suggestion']) ? 'Vergleich mit dem ersten Vorschlag. Es wurde noch keine Zuordnung gewählt.' : '' ?></p>
<a class="sn-comparison-link"<?= $target ? ' href="/admin/customers/show?id='.(int)$target['customer_id'].'"' : ' hidden' ?> target="_blank" rel="noopener noreferrer">Unternehmen in WeConnect öffnen</a>
</div>
