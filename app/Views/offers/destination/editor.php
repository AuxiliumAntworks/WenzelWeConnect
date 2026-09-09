<?php
use App\Views\OfferDestinationRenderer;

echo '<div class="uk-width-1-1"><div class="uk-alert-primary" uk-alert><strong>Destinationen</strong><br>Abholadresse und Lieferadresse werden strukturiert erfasst und im Angebot/PDF als Tabelle ausgegeben. Kundenadressen können per Livesuche übernommen werden; manuelle Eingabe bleibt jederzeit möglich.</div></div>';
echo '<div class="uk-width-1-1">'.OfferDestinationRenderer::formHtml('pickup', $destinations['pickup'], 'Abholadresse', $offerCustomerId, $countryOptions).'</div>';
echo '<div class="uk-width-1-1">'.OfferDestinationRenderer::formHtml('delivery', $destinations['delivery'], 'Lieferadresse', $offerCustomerId, $countryOptions).'</div>';
