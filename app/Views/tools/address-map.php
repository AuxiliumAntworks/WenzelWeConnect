<?php declare(strict_types=1);
page_start('Adresskarte','Kundenadressen oder eine aus Excel kopierte Liste gemeinsam auf der Karte anzeigen.'); ?>
<link rel="stylesheet" href="/vendor/leaflet/leaflet.css">
<link rel="stylesheet" href="/assets/admin/offer-create-livesearch.css?v=2">
<link rel="stylesheet" href="/assets/admin/address-map.css?v=3">
<div class="w-actionbar"><h2 class="w-card-title">Adressen auf der Karte</h2><a class="uk-button uk-button-default" href="/system"><span uk-icon="arrow-left"></span> Zurück zur Übersicht</a></div>
<form id="address-map-form" class="wc-section uk-margin-top">
<div class="wc-section__body">
<?= csrf_field() ?>
<div class="wc-form-grid">
<label class="wc-field"><span>Datenquelle</span><select class="wc-select" name="source"><option value="list">Liste aus Excel</option><option value="customer"<?= $selectedCustomer?' selected':'' ?>>Alle Adressen eines Kunden</option></select></label>
<label class="wc-field" data-list-country><span>Standardland</span><select class="wc-select" name="country"><?php foreach($countries as $code=>$label):?><option value="<?= e($code) ?>"<?= $code==='AT'?' selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select><small class="wc-field__help">Gilt nur, wenn die Land-Spalte oder der Wert in der Zeile fehlt.</small></label>
</div>
<div data-customer-panel class="w-offer-live-field uk-margin">
<div class="w-offer-live-label"><label for="address-map-customer">Kunde</label><span>Livesuche</span></div>
<div class="w-offer-search-control"><span class="w-offer-search-control__icon" uk-icon="search"></span><input class="uk-input" id="address-map-customer" type="search" placeholder="Firmenname, Kundennummer oder Ort …" value="<?= e($selectedCustomer['name']??'') ?>" autocomplete="off"><div data-customer-results class="w-offer-live-results"></div></div>
<input type="hidden" name="customer_id" value="<?= (int)($selectedCustomer['id']??0) ?>">
<p class="wc-field__help">Bei Kundenadressen werden alle Adressarten geladen. Bei einer Excel-Liste dient die Kundenauswahl zum Speichern und Laden der Karten.</p>
</div>
<div class="wc-form-grid address-map-controls uk-margin-bottom">
<label class="wc-field"><span>Gespeicherte Kundenkarte</span><select class="wc-select" data-saved-maps><option value="">Bitte zuerst einen Kunden auswählen</option></select></label>
<div class="wc-actions"><button type="button" class="wc-button wc-button--secondary" data-load-map disabled>Karte laden</button><button type="button" class="wc-button wc-button--secondary" data-new-map>Neue Karte</button></div>
</div>
<div data-list-panel class="uk-margin">
<label class="wc-field"><span>Liste einfügen</span><textarea class="wc-textarea" name="list" rows="8" placeholder="PLZ&#9;Ort&#9;Land&#10;1010&#9;Wien&#9;AT&#10;80331&#9;München&#9;DE"></textarea><small class="wc-field__help">Excel-Zellen direkt kopieren und hier einfügen. Mit Kopfzeile: PLZ, Ort, optional Land, Name des Standortes und Straße in beliebiger Spaltenreihenfolge. Ohne Kopfzeile: PLZ · Ort · optional Land (oder Land · PLZ · Ort). Bis zu 10.000 Zeilen.</small></label>
</div>
<p class="wc-field__help">Alle Länder der Liste werden berücksichtigt. Die Punkte zeigen ungefähre PLZ-/Ortspositionen, keine Hauspositionen. Bei identischer Position werden die Einträge in einem gemeinsamen Punkt zusammengefasst.</p>
<div class="wc-actions"><button type="submit" class="wc-button wc-button--primary">Auf Karte anzeigen</button><button type="button" class="wc-button wc-button--secondary" data-stop hidden>Verarbeitung stoppen</button></div>
</div></form>
<section class="wc-section uk-margin-top"><div class="wc-section__body">
<div class="wc-form-grid address-map-controls">
<label class="wc-field"><span>Name der Karte</span><input class="wc-input" data-map-title maxlength="180" value="Adresskarte"></label>
<div class="wc-actions">
<button type="button" class="wc-button wc-button--secondary" data-pdf disabled><span uk-icon="file-pdf"></span> PDF</button>
<?php if($canSave??false): ?><button type="button" class="wc-button wc-button--primary" data-save-map disabled>Beim Kunden speichern</button><?php endif; ?>
</div></div>
<p class="wc-field__help">PDF mit Angebotsbriefpapier. Export und Speicherung enthalten die gesamte ermittelte Karte, unabhängig vom Anzeigefilter. Bei ausgewähltem Kunden wird dessen Name im PDF angedruckt. Gespeicherte Karten stellen auch die Eingabetabelle zur Bearbeitung wieder her. Nach Änderungen zuerst „Auf Karte anzeigen“ ausführen. „Beim Kunden speichern“ aktualisiert die geladene Karte einschließlich Name und Tabelle. Bestehende Zuordnungen in Leads und Angeboten verwenden die aktualisierte Karte. Für einen weiteren Eintrag „Neue Karte“ wählen. Gespeicherte Karten können unter „Dokumente zum Angebot“ ins Angebots-PDF übernommen werden.</p>
<?php if(!($storageReady??true)): ?><p class="uk-text-warning">Zum Speichern muss die Datenbankmigration 319 ausgeführt werden.</p><?php endif; ?>
<p data-map-saved-info role="status"></p>
</div></section>
<p data-map-status role="status" aria-live="polite"></p>
<section class="wc-section uk-margin-top"><div class="wc-section__body">
<div class="wc-actions uk-margin-bottom"><button type="button" class="wc-button wc-button--secondary" data-fit>Alle Punkte anzeigen</button><label>Land <select class="wc-select" data-country-filter><option value="">Alle Länder</option></select></label><label>Ergebnisse <select class="wc-select" data-result-filter><option value="">Alle Einträge</option><option value="located">Eingezeichnet</option><option value="problem">Zu prüfen</option></select></label></div>
<div data-map-canvas data-tile-url="<?= e($tileUrl) ?>" role="region" aria-label="Adresskarte"></div>
<p class="wc-field__help">Kartengrundlage: © <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> · PLZ-/Ortsdaten: <a href="https://www.geonames.org/" target="_blank" rel="noopener">GeoNames</a> (CC BY 4.0). Datenabdeckung und Genauigkeit variieren je Land.</p>
<div class="uk-overflow-auto"><table class="uk-table uk-table-divider uk-table-small"><thead><tr><th>Zeile</th><th>Adresse</th><th>Land</th><th>Ergebnis</th><th></th></tr></thead><tbody data-result-rows></tbody></table></div>
<div class="wc-actions"><button type="button" class="wc-button wc-button--secondary" data-previous>Zurück</button><span data-page></span><button type="button" class="wc-button wc-button--secondary" data-next>Weiter</button></div>
</div></section>
<script src="/vendor/leaflet/leaflet.js" defer></script>
<script src="/assets/admin/address-map.js?v=7-system1" defer></script>
<?php page_end(); ?>
