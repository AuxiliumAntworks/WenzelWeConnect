<?php
use App\Services\ShippingnetAddressComparisonService;
use App\Services\ShippingnetAddressFormatService;
$source=$row['comparison_source'] ?? ShippingnetAddressComparisonService::source($row['data']);
$target=$row['comparison_target'] ?? null;
$csvSource=ShippingnetAddressComparisonService::csvSource($row);
$hasSource=!empty($plan['simulation']) ? !empty($job['id']) : !empty($run['id']);
$canAdopt=in_array($row['status'],['matched','manual','branch'],true) && $hasSource;
// Read-only VIES check also for faulty rows (user request 20.11.2026); value adoption stays limited to assignable rows.
$canVies=$canAdopt || ($row['status']==='error' && $hasSource && !empty($row['data']));
$sourceDisplay=array_replace($source,array_intersect_key(ShippingnetAddressFormatService::fields($source),$source));
$localDisplay=$target ? ($target['display_fields'] ?? array_replace($target['fields'],array_intersect_key(ShippingnetAddressFormatService::fields($target['fields']),$target['fields']))) : [];
$check=$target['vat_check'] ?? null;
$registryAddress=ShippingnetAddressFormatService::text((string)($check['vies_address'] ?? ''));
$registryFields=($registryAddress['fields'] ?? ['country_code'=>$registryAddress['country_code']])+['uid_number'=>$check['uid'] ?? '', 'legal_name'=>$check['vies_name'] ?? ''];
?>
<div class="sn-comparison uk-margin" aria-label="Adressvergleich" data-customer-id="<?= (int)($target['customer_id'] ?? 0) ?>" data-address-id="<?= (int)($target['address_id'] ?? 0) ?>" data-customer-name="<?= e($target['customer_name'] ?? '') ?>" data-address-label="<?= e($target['label'] ?? '') ?>" data-source-line="<?= (int)$row['line'] ?>" data-source-job="<?= e(!empty($plan['simulation']) ? ($job['id'] ?? '') : '') ?>" data-source-run="<?= empty($plan['simulation']) ? (int)($run['id'] ?? 0) : 0 ?>">
<?php if ($canVies): ?><div class="sn-adopt-token" hidden><?= csrf_field() ?></div><?php endif; ?>
<div<?= $canVies ? ' class="sn-vies-live"' : '' ?>>
<table class="uk-table uk-table-small uk-table-divider sn-comparison-table">
<caption class="uk-hidden-visually">Shipping.net aus CSV, WeConnect und VIES, Zeile <?= (int)$row['line'] ?></caption>
<thead><tr><th scope="col">Feld</th><th scope="col">Shipping.net</th><th scope="col">WeConnect</th><th scope="col">VIES</th></tr></thead>
<tbody>
<?php foreach (ShippingnetAddressComparisonService::FIELDS as $key=>$label):
    $different=$target && ShippingnetAddressComparisonService::differs($sourceDisplay[$key],$localDisplay[$key] ?? '',$key);
    $prepared=$csvSource!==null && $csvSource[$key]!==$sourceDisplay[$key];
?>
<tr data-field="<?= e($key) ?>" data-current="<?= e($target['fields'][$key] ?? '') ?>" data-source="<?= e($source[$key]) ?>" class="<?= $different ? 'is-different' : '' ?>">
<th scope="row"><?= e($label) ?><span class="sn-difference w-small"<?= $different ? '' : ' hidden' ?>>Abweichend</span></th>
<td data-label="Shipping.net"><span class="sn-source-value"><?= e($key==='country_code' ? (ShippingnetAddressFormatService::countryName($sourceDisplay[$key]) ?: '—') : ($sourceDisplay[$key]!=='' ? $sourceDisplay[$key] : '—')) ?></span>
<?php if ($prepared): ?><details class="w-small"><summary>CSV-Original</summary><span class="sn-csv-value"><?= e($csvSource[$key]!=='' ? $csvSource[$key] : '—') ?></span></details><?php endif; ?>
<?php if ($canAdopt): ?><div class="uk-margin-small-top"><button type="button" class="uk-button uk-button-default uk-button-small sn-adopt-field" data-adopt-field="<?= e($key) ?>" data-label="<?= e($label) ?>"<?= $different && $source[$key]!=='' ? '' : ' hidden' ?>><?= $key==='shippingnet_number' ? 'Shipping.net-Nummer übernehmen' : ($key==='uid_number' ? 'UID des Unternehmens übernehmen' : 'Wert übernehmen') ?></button></div><?php endif; ?>
</td>
<td class="sn-local-value" data-label="WeConnect"><?= e($key==='country_code' ? (ShippingnetAddressFormatService::countryName($localDisplay[$key] ?? '') ?: '—') : (($localDisplay[$key] ?? '')!=='' ? $localDisplay[$key] : '—')) ?></td>
<td data-label="VIES"<?php if (!in_array($key,['shippingnet_number','name_addition'],true)): ?> data-vies-result="<?= e($key) ?>"<?php endif; ?>><?= in_array($key,['shippingnet_number','name_addition'],true) ? 'Nicht zutreffend' : e($canAdopt ? '—' : (($key==='country_code' ? ShippingnetAddressFormatService::countryName($registryFields[$key] ?? '') : ($registryFields[$key] ?? '')) ?: 'Nicht bereitgestellt')) ?></td>
</tr>
<?php endforeach; ?>
<tr class="sn-formatted-address"><th scope="row">Adresse</th><td data-label="Shipping.net"><?= e(ShippingnetAddressFormatService::format($source) ?: '—') ?></td><td data-label="WeConnect" class="sn-formatted-local"><?= e($target ? (ShippingnetAddressFormatService::format($target['fields']) ?: '—') : '—') ?></td><td data-label="VIES" data-vies-result="address"><?= e($canAdopt ? '—' : ($registryAddress['text'] ?: 'Nicht bereitgestellt')) ?></td></tr>
</tbody></table>
<?php if ($canVies) require __DIR__.'/vies.php'; ?>
</div>
<?php if ($csvSource===null): ?><p class="w-small">CSV-Originalfelder nicht verfügbar (älterer Bericht oder fehlerhafte CSV-Struktur). Angezeigt werden die gespeicherten Importdaten.</p><?php endif; ?>
<?php if ($canAdopt): ?><p class="w-small">Einzelübernahmen speichern den Importwert sofort in WeConnect, auch aus einem Testlauf. Abweichende Hauptdaten bleiben bei Folgeimporten zur Entscheidung offen.</p><p class="sn-adopt-feedback w-small" role="status" aria-live="polite"></p><?php endif; ?>
<?php require __DIR__.'/vat-check.php'; ?>
<p class="sn-comparison-hint w-small w-muted" role="status"<?= empty($row['comparison_suggestion']) ? ' hidden' : '' ?>><?= !empty($row['comparison_suggestion']) ? 'Vergleich mit dem ersten Vorschlag. Es wurde noch keine Zuordnung gewählt.' : '' ?></p>
<a class="sn-comparison-link"<?= $target ? ' href="/system/customers/show?id='.(int)$target['customer_id'].'"' : ' hidden' ?> target="_blank" rel="noopener noreferrer">Unternehmen in WeConnect öffnen</a>
</div>
