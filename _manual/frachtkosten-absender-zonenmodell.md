# Frachtimport: Absender-PLZ/-Ort ausgeblendet, Zonenmodell über den Inhalt, Vorbelegung Europalette (12.11.2026)

Nachbesserung zu [frachtkosten-lademittel-kategorie.md](frachtkosten-lademittel-kategorie.md).

## Auftrag und Entscheidungen (12.11.2026, alle Mandanten)

- „Absendeort, Absende PLZ ???“ → PLZ und Ort im Erfassungsformular ausblenden, „wird nicht mehr benötigt“.
- Zonenmodell „über den Inhalt abgleichen, nachdem die PLZ bereinigt wurden“; bei gleichem Inhalt „darf es kein zweites Modell geben“.
- Bausteine mit gespeicherter PLZ/Ort: Werte verdeckt weitergeben (Re-Import wie bisher).
- Neue Bausteine ohne PLZ/Ort: Absender-/Standortwert und Geltungsbereich = nur das Absenderland (z. B. „AT“).
- Lademittel-Vorbelegung neuer Bausteine: Europalette (`EUR_120X80`), wenn sie aktiv ist und zur Frachtart passt, sonst keine Vorbelegung. Ursache des Screenshots (Container bei Stückgut): Der Code setzte „EUP“ voraus, dieses Lademittel gibt es nicht; Container ist in den Einstellungen korrekt der Kategorie Stückgut zugeordnet.

## Umsetzung

- `app/Views/offers/freight.php`: Absender-PLZ/-Ort als versteckte Felder mit dem gespeicherten Wert; Absenderland und Lademittel als Zweispaltenzeile (mobil untereinander). Vorbelegung Europalette.
- `app/Services/OfferFreightSaveService.php`, `OfferFreightImportValidation.php`, `FreightMatrixAiImportController.php`: PLZ/Ort keine Pflichtangaben mehr (Server und Browser); Absenderland bleibt Pflicht. Werte bleiben im Fehlerentwurf erhalten.
- `app/Services/ZoneModelService.php` (`findMatching`): Abgleich wie bisher über die bereinigten PLZ-Bereiche je Zone; bei mehreren inhaltsgleichen Modellen entscheidet weiterhin ein passender Absender, sonst wird das erste bestehende Modell (Sortierung, Name, ID) verwendet statt ein weiteres anzulegen. Gilt für jeden Importweg, der `ZoneModelService` nutzt (auch Einstellungen).
- Keine Migration, keine `.env`-Änderung, keine Datenänderung an Bestand.

## Prüfungen (lokal)

- Neu: `tests/freight_zone_model_content_match_test.php` – PASS; mit altem `ZoneModelService` rot (Duplikat statt Wiederverwendung).
- Echter Import ohne PLZ/Ort gegen isolierte MariaDB (Variante von `offer_freight_weight_import_test.php`, Scratchpad): zweifacher Import, 1 Zonenmodell, Absenderwert und Geltungsbereich „DE“ – PASS.
- Angepasst (bewusst geänderte Erwartung PLZ/Ort-Pflicht): `offer_freight_import_validation_test.php`, `freight_matrix_ai_controller_test.php`, `offer_freight_automatic_zone_test.php` – PASS. `freight_load_unit_category_test.php` und Browsertest (1440/390, Testseite jetzt mit Container vor Europalette wie in Produktion) – PASS; alter Stand wählte Container.
- 64 Fracht-/Zonen-/Importtests mit Instanzen `matrix-block`, `matrixdest`, `pallettoll`, `bundle20261020`, `parcel20261020`: 52 grün; die 12 roten (11 + Monolith-Wächter) sind im Ausgangsstand (Arbeitskopie) mit derselben Fehlermeldung rot (u. a. fehlende Migration 431 im Testaufbau, fehlende Klasse `FreightMatrixPalletToll` im Test, Transaktionsfehler in Paket-Speichertests).
- Produktion lesend: 70 aktive Zonenmodelle mit PLZ-Bereichen, alle mit unterschiedlichem Inhalt (Rohwertvergleich ohne Code-Bereinigung; normalisierte Duplikate damit nicht vollständig ausgeschlossen).
- Nicht geprüft: Darstellung im Zielsystem; Abstand 2 px zwischen Lademittel-Spalte und „Preisbasis“ darüber (unterschiedliche Grids, war zuvor ebenso).

## Upload

Fünf Dateien laut `frachtkosten-absender-zonenmodell-upload.json` in der Reihenfolge `order` (Services/Controller vor der View). Danach `/system/offers/freight?offer_id=816&block_instance_id=13551` normal neu laden.

Rückweg: `../WeConnect-Sicherungen/20261112-frachtkosten-lademittel-kategorie/stand-2-hochgeladen/` (README, SHA256SUMS). Inzwischen neu angelegte Zonenmodelle bleiben dabei bestehen.

## Status

Lokal geprüft und im Projektordner bereitgestellt; nicht hochgeladen, nicht produktiv abgenommen.
