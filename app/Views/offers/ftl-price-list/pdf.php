<?php declare(strict_types=1);
$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<p><strong>Ladeort:</strong> <?= $escape($list['loading_place']) ?></p>
<?php foreach ($groups as $group): ?>
<table class="data">
    <thead><tr style="page-break-after:avoid"><th><?= $escape($group['name']) ?></th><th style="text-align:right;width:32%">Preis je Komplettladung</th></tr></thead>
    <tbody><?php foreach ($group['rows'] as $row): ?>
        <tr><td><?= $escape($row['place']) ?></td><td style="text-align:right"><?= $escape(\App\Views\FtlPriceListRenderer::money($row['price_cents'])) ?></td></tr>
    <?php endforeach; ?></tbody>
</table>
<?php endforeach; ?>
