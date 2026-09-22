<?php declare(strict_types=1);

page_start('Kunde über Telefonnummer öffnen', 'Kundendaten anhand einer Telefonnummer öffnen.');
echo '<div class="w-actionbar"><div><h2 class="w-card-title">Kunde über Telefonnummer öffnen</h2><p class="w-card-subtitle">URL-Parameter: <code>phone</code>, alternativ <code>tel</code> oder <code>number</code>.</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/system/customers"><span uk-icon="list"></span> Kundenübersicht</a></div></div>';
echo '<form method="get" class="w-form-panel uk-margin-bottom"><div class="uk-grid-small uk-flex-bottom" uk-grid><div class="uk-width-expand@m"><label>Telefonnummer</label><input class="uk-input" name="phone" value="'.e($phone).'" placeholder="+43 ..."></div><div class="uk-width-auto@m"><button class="uk-button w-primary"><span uk-icon="search"></span> Suchen</button></div></div></form>';
if ($phone === '') {
    echo '<div class="uk-alert-primary" uk-alert>Beispiel: <code>/system/customers/open-by-phone?phone=%2B4331366060</code></div>';
} elseif (!$matches) {
    echo '<div class="uk-alert-warning" uk-alert>Keine Kundendaten zur Telefonnummer <strong>'.e($phone).'</strong> gefunden.</div>';
} else {
    echo '<div class="uk-card uk-card-default uk-card-body w-card"><h3 class="w-section-title">Treffer</h3><div class="uk-overflow-auto"><table class="uk-table uk-table-divider uk-table-small uk-table-middle"><thead><tr><th>Kunde</th><th>Ansprechpartner</th><th>Telefon</th><th>Quelle</th><th></th></tr></thead><tbody>';
    foreach ($matches as $match) {
        echo '<tr><td><strong>'.e((string)$match['customer_name']).'</strong><div class="w-small w-muted">Trefferqualität: '.(int)$match['score'].'%</div></td><td>'.e((string)($match['contact_name'] ?: '—')).'</td><td>'.e((string)$match['phone']).'</td><td>'.e((string)$match['source']).'</td><td class="uk-text-right"><a class="uk-button uk-button-default uk-button-small" href="/system/customers/show?id='.(int)$match['customer_id'].'&phone_lookup=1">Öffnen</a></td></tr>';
    }
    echo '</tbody></table></div></div>';
}
page_end();
