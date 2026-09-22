<?php
declare(strict_types=1);
?>
<?php if ($plan['missing']): ?>
<section class="uk-margin-top" aria-labelledby="snMissingHeading">
<h3 id="snMissingHeading">In der Importdatei nicht enthaltene Kundennummern</h3>
<p>Diese Shipping.net-Zuordnungen sind in WeConnect hinterlegt. Ihre Kundennummer wurde in der geprüften Importdatei nicht gefunden. Der Hinweis bedeutet nicht, dass das Unternehmen in WeConnect fehlt. Bitte den Umfang des Shipping.net-Exports und die hinterlegte Kundennummer prüfen.</p>
<p class="w-small">Geprüfte Datei: <?= e($plan['filename'] ?? $run['filename'] ?? '') ?>. Verglichen wird die exakte BusinessPartnerNumber; die Ähnlichkeit von Firmennamen beeinflusst diesen Hinweis nicht.</p>
<?php foreach ($plan['missing'] as $missing): ?>
<div class="uk-margin-small-top">
<p><strong>Shipping.net-Kundennummer <?= e($missing['source_customer_number']) ?></strong> · Hinterlegter Name: <?= e($missing['source_customer_name']) ?><br>
Kundennummer fehlt in dieser Importdatei. <?= $missing['new_missing'] ? 'Fehlen erstmals festgestellt.' : 'Fehlen bereits aus einem früheren Abgleich bekannt.' ?>
<?php if (!empty($missing['customer_id'])): ?><a href="/system/customers/show/?id=<?= (int)$missing['customer_id'] ?>" target="_blank" rel="noopener noreferrer">Zugeordnetes Unternehmen in WeConnect öffnen</a><?php endif; ?></p>
<?php if (empty($plan['simulation'])): ?>
<form method="post" action="/system/settings/shippingnet-companies">
<?= csrf_field() ?><input type="hidden" name="action" value="acknowledge"><input type="hidden" name="mapping_id" value="<?= (int)$missing['id'] ?>"><input type="hidden" name="run_id" value="<?= (int)$run['id'] ?>">
<button class="uk-button uk-button-default" type="submit">Hinweis quittieren</button>
</form>
<?php endif; ?>
</div>
<?php endforeach; ?>
</section>
<?php endif; ?>
