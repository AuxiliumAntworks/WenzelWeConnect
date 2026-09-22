<?php declare(strict_types=1);

page_start('Länder', 'Länder als zentrale Basis für Zonenmodelle, Frachtmatrizen und Importe verwalten.');
alert_saved();
if (($_GET['error'] ?? '') === 'missing') {
    echo '<div class="uk-alert-danger" uk-alert>Bitte Ländercode und Ländername angeben.</div>';
}
echo '<div class="w-actionbar"><div><h2 class="w-card-title">Länder zentral verwalten</h2><p class="w-card-subtitle">Hier werden Länder und die zugehörigen Regionen als zentrale Basisdaten gepflegt.</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/system/settings/country-regions"><span uk-icon="location"></span> Bundesländer & Regionen</a><a class="uk-button uk-button-default" href="/system/settings/zone-models">Zonenmodelle</a><a class="uk-button uk-button-default" href="/system/settings/package-sizes">Lademittel</a><a class="uk-button uk-button-default" href="/system/settings/weight-classes">Gewichte</a></div></div>';
echo '<div class="uk-grid-small" uk-grid><div class="uk-width-1-3@l"><form method="post" class="w-form-panel">'.csrf_field().'<input type="hidden" name="action" value="save_country"><input type="hidden" name="id" value="'.(int)$form['id'].'"><h3 class="w-section-title">'.($form['id']?'Land bearbeiten':'Land anlegen').'</h3><div class="uk-grid-small" uk-grid><div class="uk-width-1-3"><label>Ländercode</label><input class="uk-input" maxlength="2" name="country_code" value="'.e($form['country_code']).'" placeholder="AT" required></div><div class="uk-width-2-3"><label>Land</label><input class="uk-input" name="name" value="'.e($form['name']).'" placeholder="Österreich" required></div><div class="uk-width-1-1"><label>Beschreibung</label><textarea class="uk-textarea" rows="4" name="description">'.e((string)$form['description']).'</textarea></div>';
if ($hasCountryEuFlag) {
    echo '<div class="uk-width-1-2 uk-flex uk-flex-middle"><label><input class="uk-checkbox" type="checkbox" name="is_eu"'.checked((bool)$form['is_eu']).'> EU-Land</label></div>';
}
echo '<div class="uk-width-1-2 uk-flex uk-flex-middle"><label><input class="uk-checkbox" type="checkbox" name="is_active"'.checked((bool)$form['is_active']).'> aktiv</label></div><div class="uk-width-1-2"><label>Sortierung</label><input class="uk-input" type="number" name="sort_order" value="'.e((string)$form['sort_order']).'"></div></div><div class="uk-margin-top"><button class="uk-button w-primary uk-width-1-1">Land speichern</button></div></form></div>';
echo '<div class="uk-width-2-3@l"><div class="uk-card uk-card-default w-card w-table-card"><table class="uk-table uk-table-divider uk-table-hover uk-table-middle"><thead><tr><th>Land</th><th>Beschreibung</th>'.($hasCountryEuFlag?'<th>Gebiet</th>':'').'<th>Status</th><th class="uk-text-right">Aktion</th></tr></thead><tbody>';
foreach ($countries as $country) {
    echo '<tr><td><strong>'.e($country['name']).'</strong><div class="w-small w-muted">'.e($country['country_code']).'</div></td><td>'.e(editorjs_plain_text((string)$country['description'])).'</td>'.($hasCountryEuFlag?'<td>'.(!empty($country['is_eu'])?'<span class="uk-label w-badge-active">EU</span>':'<span class="uk-label w-badge-disabled">Nicht-EU</span>').'</td>':'').'<td>'.($country['is_active']?'<span class="uk-label w-badge-active">aktiv</span>':'<span class="uk-label w-badge-inactive">inaktiv</span>').'</td><td class="uk-text-right"><div class="w-table-actions"><a class="uk-button uk-button-default uk-button-small" href="/system/settings/tariff-countries?edit='.(int)$country['id'].'">Bearbeiten</a></div></td></tr>';
}
if (!$countries) {
    echo '<tr><td colspan="5"><div class="w-empty">Noch keine Länder gepflegt.</div></td></tr>';
}
echo '</tbody></table></div></div></div>';
page_end();
