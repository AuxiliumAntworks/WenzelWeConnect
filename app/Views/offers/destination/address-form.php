<?php
$html = '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-small-top w-destination-address-card" data-destination-prefix="'.$safePrefix.'" data-offer-customer-id="'.(int)$offerCustomerId.'"><h4 class="uk-margin-small-bottom">'.htmlspecialchars($headline, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</h4>';
$html .= '<div class="uk-alert-primary uk-margin-small-bottom" uk-alert><strong>Adresse auswählen oder manuell eingeben</strong><br><span class="w-small">Gesucht wird in Kundenadressen ohne Rechnungsadresse und ohne Sonstiges. Die Felder darunter bleiben frei bearbeitbar.</span></div>';
$html .= '<div class="uk-grid-small uk-margin-small-bottom" uk-grid><div class="uk-width-1-1"><label>Adresse aus Kundenadressen übernehmen</label><div class="w-linked-select w-destination-address-picker"><input class="uk-input js-destination-address-search" type="search" autocomplete="off" placeholder="Adresse, Kunde, PLZ oder Ort suchen …"><div class="w-lead-live-results js-destination-address-results"></div></div><div class="w-small w-muted uk-margin-small-top">Treffer werden live geladen. Auswahl überschreibt die manuellen Adressfelder nur für diese Adresse.</div></div></div>';
$html .= '<div class="uk-grid-small" uk-grid>';
$html .= '<div class="uk-width-1-3@m"><label>Bezeichnung</label><input class="uk-input" name="'.$prefix.'_label" value="'.htmlspecialchars($row['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'" placeholder="z.B. Werk Graz"></div>';
$html .= '<div class="uk-width-1-3@m"><label>Name / Firma</label><input class="uk-input" name="'.$prefix.'_name" value="'.htmlspecialchars($row['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'" placeholder="z.B. Muster GmbH"></div>';
$html .= '<div class="uk-width-1-3@m"><label>Land</label>'.\App\Views\CountrySelectRenderer::select($countryOptions, $prefix.'_country', (string)$row['country'], false).'</div>';
$html .= '<div class="uk-width-1-2@m"><label>Straße</label><input class="uk-input" name="'.$prefix.'_street" value="'.htmlspecialchars($row['street'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'" placeholder="Straße und Hausnummer"></div>';
$html .= '<div class="uk-width-1-6@m"><label>PLZ</label><input class="uk-input" name="'.$prefix.'_zip" value="'.htmlspecialchars($row['zip'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'" placeholder="PLZ"></div>';
$html .= '<div class="uk-width-1-3@m"><label>Ort</label><input class="uk-input" name="'.$prefix.'_city" value="'.htmlspecialchars($row['city'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'" placeholder="Ort"></div>';
$html .= '</div></div>';
echo $html;
