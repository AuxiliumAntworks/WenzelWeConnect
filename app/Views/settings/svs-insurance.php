<?php declare(strict_types=1);

if (!empty($migrationMissing)) {
    page_start('SVS-Versicherung noch nicht installiert', 'Die Preisstaffel für SVS-Versicherung fehlt noch.');
    echo '<div class="uk-alert-danger" uk-alert><h3>Migration fehlt</h3><p>Bitte zuerst die SVS-Migration ausführen.</p></div>';
    echo '<div class="w-form-panel"><pre class="w-debug">mysql -u wenzel_u -p wenzel_db &lt; database/migrations/015_svs_insurance_scale.sql</pre></div>';
    page_end();
    return;
}

page_start('SVS-Versicherung', 'Preisstaffel nach Warenwert je Sendung zentral pflegen.');
alert_saved();
echo '<form method="post" enctype="multipart/form-data" class="w-form-panel">'.csrf_field();
echo '<div class="w-actionbar"><div><h2 class="w-card-title">SVS-Preisstaffel</h2><p class="w-card-subtitle">Diese Staffel wird vom Baustein „SVS-Versicherung“ verwendet.</p></div><div class="w-actions"><button class="uk-button w-primary"><span uk-icon="check"></span> Speichern</button><a class="uk-button uk-button-default" href="/system/offers/surcharges">Zurück</a></div></div>';
echo '<div class="uk-card uk-card-default w-card w-table-card"><table class="uk-table uk-table-divider uk-table-hover uk-table-middle"><thead><tr><th>Warenwert von</th><th>Warenwert bis</th><th>Preis / Sendung</th><th>Bezeichnung</th><th>Hinweis</th><th>Anfrage</th></tr></thead><tbody>';
foreach ($rows as $r) {
    echo '<tr><td><input type="hidden" name="id[]" value="'.(int)$r['id'].'"><input class="uk-input" name="goods_value_from[]" value="'.e(number_format((float)$r['goods_value_from'],2,',','')).'"></td>';
    echo '<td><input class="uk-input" name="goods_value_to[]" value="'.e($r['goods_value_to'] !== null ? number_format((float)$r['goods_value_to'],2,',','') : '').'" placeholder="offen"></td>';
    echo '<td><input class="uk-input" name="price_per_shipment[]" value="'.e($r['price_per_shipment'] !== null ? number_format((float)$r['price_per_shipment'],2,',','') : '').'" placeholder="auf Anfrage"></td>';
    echo '<td><input class="uk-input" name="label[]" value="'.e($r['label']).'"></td>';
    echo '<td><input class="uk-input" name="note[]" value="'.e($r['note']).'"></td>';
    echo '<td><label><input class="uk-checkbox" type="checkbox" name="requires_request['.(int)$r['id'].']" '.checked((bool)$r['requires_request']).'> nur Anfrage</label></td></tr>';
}
echo '</tbody></table></div><div class="uk-margin-top"><button class="uk-button w-primary"><span uk-icon="check"></span> Staffel speichern</button></div></form>';
page_end();
