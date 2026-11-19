# Frachtkosten: Gültig ab/bis, Absenderland, Lademittel nach Kategorie (12.11.2026)

## Auftrag und Entscheidungen

- „Gültig ab/bis ausblenden, wird nicht gebraucht“ – Grunddaten dieser Matrix.
- Entscheidungen 12.11.2026: alle Mandanten; vorhandene Gültigkeitswerte bleiben unverändert erhalten; beim Bearbeiten nur das **Absenderland** ergänzen (PLZ/Ort bleiben im Erfassungsformular); Lademittel **nach Frachtart** filtern (Stückgut → Kategorie Stückgut, Teil-/Komplettladung → Kategorie Teil-/Komplettladung); bereits gewählte unpassende Lademittel bleiben sichtbar und ausgewählt.

## Umsetzung

- `app/Views/offers/freight.php`: „Gültig ab/bis“ als versteckte Felder mit dem bisherigen Wert (Speichern überschreibt nichts; Preiserhöhungstool +1 Jahr unverändert). Grunddaten: Frachtart, Absenderland, Bestimmungsland als Drittelzeile (Muster wie Länge/Breite/Höhe), Absenderland über `CountrySelectRenderer` / `country-select.js`, kein Pflichtfeld. Erfassungsformular: Vorbelegung des Lademittels mit dem ersten Lademittel der passenden Kategorie.
- `app/Services/OfferFreightSaveService.php`: Grunddaten speichern das Absenderland in denselben Bausteinschlüssel wie der Import (`freight_matrix_sender_country`), nur wenn das Feld gesendet wird; ungültige Codes werden abgelehnt.
- `app/Services/LoadEquipmentCatalogService.php`: zentrale Zuordnung `freightTypeCategories()`, `categoryAttribute()`; `freightPalletRows()` lädt die Kategoriespalte mit (gecachte Schemaprüfung, keine Zusatzabfrage je Zeile).
- `public/assets/admin/freight-load-unit-category.js` (neu, Inhalts-Hash-Version): filtert beide Lademittelauswahlen nach der gewählten Frachtart, auch beim Wechsel. `offer-freight-basis.js` kombiniert den Kategoriefilter mit der Lademittelsuche.
- Nur Anzeige: Gespeicherte Werte, Kategorien der Lademittel-Einstellungen, PDF und Berechtigungen bleiben unverändert. Keine Migration, keine `.env`-Änderung.

## Prüfungen (lokal)

- `php tests/freight_load_unit_category_test.php` – PASS (im Ausgangsstand rot).
- `node tests/freight_load_unit_category_browser_test.cjs` – PASS, 1440 px und 390 px: Filter Import/Grunddaten, Frachtartwechsel, erhaltene Auswahl, Suche + Kategorie, Absenderland (Wert, Livesuche, FormData), Gültigkeitswerte im Formular, Fluchten der Drittelzeile, kein Querscroll, versioniertes Asset. Bilder vorher/nachher: `_manual/nachweise/frachtkosten-lademittel-kategorie-20261112/`.
- `php tests/offer_freight_loading_units_mariadb_test.php` (eigene Instanz) – PASS vorher und nachher.
- 63 betroffene PHP-Tests: 31 rot, identisch zum Ausgangsstand (fehlende separate MariaDB-Instanzen, bekannte Altfehler); `composer check` grün; `monolith_growth_guard_test.php` mit derselben Altmeldung wie im Ausgangsstand.
- Nicht geprüft: echter Speichervorgang des Absenderlands gegen MariaDB (Speicherweg nur per Code-/Formulardatenprüfung), Darstellung im Zielsystem.

## Upload

Sechs Dateien laut `frachtkosten-lademittel-kategorie-upload.json`, Reihenfolge wie `order` (Service vor View, neues Skript vor der View). Danach `/system/offers/freight?offer_id=816&block_instance_id=11357` und `…13551` normal neu laden und prüfen.

Rückweg: Sicherung `../WeConnect-Sicherungen/20261112-frachtkosten-lademittel-kategorie/` (README, SHA256SUMS).

## Status

Hochgeladen durch den Nutzer, per Hashabgleich am 12.11.2026 bestätigt (alle 6 Dateien identisch, Server-mtime 13:38–13:39 UTC). Produktive Sichtprüfung im Zielsystem durch den Agenten nicht möglich (M365-Anmeldung) – offen.
