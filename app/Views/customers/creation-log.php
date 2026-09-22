<?php
\page_start('Kunden-Neuanlageprotokoll', 'Protokollierte Kundenneuanlagen zur Kontrolle durch Superadmins, neueste zuerst.');
?>
<div class="w-actionbar"><a class="uk-button uk-button-default" href="/system/customers">Zur Kundenübersicht</a></div>
<p class="w-small w-muted">Bei neuen Einträgen bleiben Kundenname und Kundennummer zum Anlagezeitpunkt erhalten. Ältere Einträge verwenden die verfügbaren Stammdaten.</p>
<p><?= (int)$total ?> Neuanlagen · Seite <?= (int)$page ?> von <?= (int)$pages ?></p>
<div class="uk-overflow-auto">
<table class="uk-table uk-table-divider uk-table-small">
<thead><tr><th>Angelegt am</th><th>Kundennummer</th><th>Kunde</th><th>Angelegt von</th><th>Kontrolle</th></tr></thead>
<tbody>
<?php foreach ($rows as $row): ?>
<tr>
<td><?= e((string)$row['created_at']) ?></td>
<td><?= e($row['main_customer_number']) ?></td>
<td><?= e($row['customer_name']) ?></td>
<td><?= e($row['creator_name']) ?></td>
<td><?php if ($row['customer_id']): ?><a href="/system/customers/show?id=<?= (int)$row['customer_id'] ?>">Kunde öffnen</a><?php else: ?>Kunde nicht mehr vorhanden<?php endif; ?></td>
</tr>
<?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="5">Keine Kundenneuanlagen protokolliert.</td></tr><?php endif; ?>
</tbody></table></div>
<nav class="uk-flex uk-flex-between" aria-label="Protokollseiten">
<?php if ($page > 1): ?><a class="uk-button uk-button-default" href="/system/customers/creation-log?page=<?= $page - 1 ?>">Zurück</a><?php endif; ?>
<?php if ($page < $pages): ?><a class="uk-button uk-button-default" href="/system/customers/creation-log?page=<?= $page + 1 ?>">Weiter</a><?php endif; ?>
</nav>
<?php \page_end(); ?>
