<?php

use App\Admin\Ui;
use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
page_start('Zuschläge & Treibstoff','Zentrale Definitionen für Mehrkosten, Maut, Zusatzleistungen, SVS, Gefahrgut und Treibstoff.');
    if (!empty($_GET['fuel_saved'])) { echo '<div class="uk-alert-success" uk-alert>Treibstoffzuschlagstabelle gespeichert.</div>'; }
    echo '<div class="w-actionbar"><div><h2 class="w-card-title">Zuschlagsarten</h2><p class="w-card-subtitle">Diese Liste bildet die fachlichen Bausteine für die Angebotsprüfung.</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/admin/offers/svs-insurance">SVS-Staffel</a><a class="uk-button uk-button-default" href="/admin/offers/blocks">Bausteine</a></div></div>';
    echo '<div class="uk-card uk-card-default w-card w-table-card"><table class="uk-table uk-table-divider uk-table-hover"><thead><tr><th>Zuschlag</th><th>Typ</th><th>Einheit</th><th>Beschreibung</th><th>Status</th></tr></thead><tbody>';
    foreach($types as $t) echo '<tr><td><strong>'.e($t['name']).'</strong><div class="w-small w-muted">'.e($t['code']).'</div></td><td>'.e($t['calculation_type']).'</td><td>'.e($t['unit'] ?: '—').'</td><td>'.e($t['description']).'</td><td>'.($t['is_active']?'<span class="uk-label w-badge-active">aktiv</span>':'<span class="uk-label w-badge-inactive">inaktiv</span>').'</td></tr>';
    echo '</tbody></table></div>';

    echo '<form method="post" id="fuel-surcharge-table" class="uk-card uk-card-default uk-card-body w-card uk-margin-large-top">'.csrf_field().'<input type="hidden" name="fuel_action" value="save_fuel_surcharges">';
    echo '<div class="w-actionbar"><div><h2 class="w-card-title">Treibstoffzuschlagstabelle</h2><p class="w-card-subtitle">Diese Tabelle wird von der Angebotsprüfung und dem Baustein „Treibstoffzuschläge“ verwendet.</p></div><div class="w-actions"><button class="uk-button w-primary" type="submit"><span uk-icon="check"></span> Tabelle speichern</button></div></div>';
    echo '<div class="w-table-card"><table class="uk-table uk-table-divider uk-table-small"><thead><tr><th>Aktiv</th><th>Gültig ab</th><th>Gültig bis</th><th>Diesel von</th><th>Diesel bis</th><th>Zuschlag %</th><th>Anpassung/Hinweis</th><th>Quelle</th></tr></thead><tbody id="fuelRows">';
    $rows = $fuel ?: [['valid_from'=>date('Y-m-d'),'valid_to'=>'','diesel_price_from'=>'','diesel_price_to'=>'','surcharge_percent'=>'','adjustment_timing'=>'','source_url'=>'','is_active'=>1]];
    foreach($rows as $i=>$f){
        echo '<tr>';
        echo '<td><input class="uk-checkbox" type="checkbox" name="is_active['.$i.']" '.checked((int)($f['is_active'] ?? 1)===1).'></td>';
        echo '<td><input class="uk-input" type="date" name="valid_from[]" value="'.e((string)($f['valid_from'] ?? '')).'"></td>';
        echo '<td><input class="uk-input" type="date" name="valid_to[]" value="'.e((string)($f['valid_to'] ?? '')).'"></td>';
        echo '<td><input class="uk-input" name="diesel_price_from[]" value="'.e((string)($f['diesel_price_from'] ?? '')).'"></td>';
        echo '<td><input class="uk-input" name="diesel_price_to[]" value="'.e((string)($f['diesel_price_to'] ?? '')).'"></td>';
        echo '<td><input class="uk-input" name="surcharge_percent[]" value="'.e((string)($f['surcharge_percent'] ?? '')).'"></td>';
        echo '<td><input class="uk-input" name="adjustment_timing[]" value="'.e((string)($f['adjustment_timing'] ?? '')).'"></td>';
        echo '<td><input class="uk-input" name="source_url[]" value="'.e((string)($f['source_url'] ?? '')).'"></td>';
        echo '</tr>';
    }
    for($i=count($rows); $i<count($rows)+3; $i++){
        echo '<tr><td><input class="uk-checkbox" type="checkbox" name="is_active['.$i.']" checked></td><td><input class="uk-input" type="date" name="valid_from[]"></td><td><input class="uk-input" type="date" name="valid_to[]"></td><td><input class="uk-input" name="diesel_price_from[]"></td><td><input class="uk-input" name="diesel_price_to[]"></td><td><input class="uk-input" name="surcharge_percent[]"></td><td><input class="uk-input" name="adjustment_timing[]"></td><td><input class="uk-input" name="source_url[]"></td></tr>';
    }
    echo '</tbody></table></div><div class="uk-margin-top"><button class="uk-button w-primary" type="submit"><span uk-icon="check"></span> Tabelle speichern</button></div></form>';
    page_end();
