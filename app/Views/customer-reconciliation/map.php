<?php
\page_start('Spalten zuordnen', 'Excel-Felder für den WeConnect-Abgleich festlegen');
if (!empty($flash)) echo '<div class="uk-alert-danger" uk-alert>'.e((string)$flash['message']).'</div>';
$headers = $inspection['headers'];
$suggest = static function (array $headers, array $needles): int { foreach ($headers as $column => $header) { $value=mb_strtolower((string)$header); foreach ($needles as $needle) if (str_contains($value,$needle)) return (int)$column; } return 0; };
$fields = [
    'name'=>['Unternehmen *',['firma','unternehmen','company','aussteller','name']],
    'customer_number'=>['Kundennummer',['kundennummer','kunden-nr','customer number']],
    'uid'=>['UID / VAT ID',['uid','vat','ust-id']], 'zip'=>['PLZ',['plz','postleitzahl','zip']], 'city'=>['Ort',['ort','stadt','city']],
    'country'=>['Land',['land','country']], 'website'=>['Website',['website','webseite','url']], 'email'=>['E-Mail',['e-mail','email']],
];
?>
<div class="w-actionbar"><div><h2 class="w-card-title uk-margin-remove"><?= e((string)$import['original_filename']) ?></h2><p class="w-card-subtitle uk-margin-small-top">Erkannte Kopfzeile: <?= (int)$inspection['header_row'] ?>. Bitte Zuordnung kontrollieren.</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/system/tools/customer-reconciliation">Abbrechen</a></div></div>
<form method="post" action="/system/tools/customer-reconciliation/analyze" class="w-form-panel">
    <?= \csrf_field() ?><input type="hidden" name="token" value="<?= e((string)$import['import_token']) ?>">
    <div class="uk-grid-small" uk-grid>
        <div class="uk-width-1-3@m"><label class="uk-form-label">Kopfzeile</label><input class="uk-input" type="number" min="1" max="1000" name="header_row" value="<?= (int)$inspection['header_row'] ?>" required></div>
        <div class="uk-width-2-3@m"><label class="uk-form-label">Tags für bestätigte Treffer *</label><div class="uk-card uk-card-default uk-card-body uk-padding-small"><?php foreach ($tags as $tag): ?><label class="uk-display-inline-block uk-margin-small-right uk-margin-small-bottom"><input class="uk-checkbox" type="checkbox" name="tag_ids[]" value="<?= (int)$tag['id'] ?>"> <span class="uk-label" style="<?= e(wenzel_tag_badge_style((string)$tag['color'])) ?>"><?= e((string)$tag['name']) ?></span></label><?php endforeach; ?></div><div class="w-small w-muted uk-margin-small-top">Mehrere Tags können gleichzeitig gewählt werden, z. B. „Holzmesse Kärnten“ und „2026“.</div></div>
        <?php foreach ($fields as $key => [$label,$needles]): $selected=$suggest($headers,$needles); ?>
            <div class="uk-width-1-2@m"><label class="uk-form-label"><?= e($label) ?></label><select class="uk-select" name="column_<?= e($key) ?>" <?= $key==='name'?'required':'' ?>><option value="">Nicht verwenden</option><?php foreach ($headers as $column=>$header): ?><option value="<?= (int)$column ?>" <?= $selected===(int)$column?'selected':'' ?>><?= e((string)$header) ?> (<?= e((string)$column) ?>)</option><?php endforeach; ?></select></div>
        <?php endforeach; ?>
    </div>
    <div class="w-actions uk-margin-top"><button class="uk-button w-primary"><span uk-icon="search"></span> Abgleich analysieren</button></div>
</form>
<div class="uk-card uk-card-default w-card w-table-card uk-margin-top"><div class="uk-card-header"><h3 class="w-section-title uk-margin-remove">Dateivorschau</h3></div><div class="w-table-wrap"><table class="uk-table uk-table-small uk-table-divider"><tbody>
<?php foreach ($inspection['preview'] as $rowNumber=>$row): ?><tr><th class="w-muted"><?= (int)$rowNumber ?></th><?php foreach ($row as $value): ?><td><?= e((string)$value) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
</tbody></table></div></div>
<?php \page_end(); ?>
