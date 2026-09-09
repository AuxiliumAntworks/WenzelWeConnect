<?php
use App\Services\ShippingnetAddressComparisonService;
$source=$row['comparison_source'] ?? ShippingnetAddressComparisonService::source($row['data']);
$target=$row['comparison_target'] ?? null;
?>
<div class="sn-comparison uk-margin" aria-label="Adressvergleich">
<p class="sn-comparison-context w-small"><?php if ($target): ?><?= e($target['customer_name'].' · '.$target['number'].' · '.$target['label']) ?><?php else: ?>Noch kein WeConnect-Unternehmen zum Vergleich ausgewählt.<?php endif; ?></p>
<p class="sn-comparison-hint w-small w-muted"><?= !empty($row['comparison_suggestion']) ? 'Vergleich mit dem ersten Vorschlag. Es wurde noch keine Zuordnung gewählt.' : 'Vergleich mit aktuellen WeConnect-Stammdaten. Abweichungen sind markiert.' ?></p>
<a class="sn-comparison-link"<?= $target ? ' href="/admin/customers/show?id='.(int)$target['customer_id'].'"' : ' hidden' ?> target="_blank" rel="noopener noreferrer">Unternehmen in WeConnect öffnen</a>
<table class="uk-table uk-table-small uk-table-divider sn-comparison-table">
<caption class="uk-hidden-visually">Importadresse und aktuelle WeConnect-Adresse, Zeile <?= (int)$row['line'] ?></caption>
<thead><tr><th scope="col">Feld</th><th scope="col">Shipping.net / Import</th><th scope="col">WeConnect</th></tr></thead>
<tbody><?php foreach (ShippingnetAddressComparisonService::FIELDS as $key=>$label):
    $different=$target && ShippingnetAddressComparisonService::differs($source[$key],$target['fields'][$key]);
?><tr data-field="<?= e($key) ?>" data-source="<?= e($source[$key]) ?>" class="<?= $different ? 'is-different' : '' ?>"><th scope="row"><?= e($label) ?><span class="sn-difference w-small"<?= $different ? '' : ' hidden' ?>>Abweichend</span></th><td data-label="Import"><?= e($source[$key] ?: '—') ?></td><td class="sn-local-value" data-label="WeConnect"><?= e(($target['fields'][$key] ?? '') ?: '—') ?></td></tr><?php endforeach; ?></tbody>
</table>
</div>
