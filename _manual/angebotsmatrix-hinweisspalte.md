# Angebotsmatrix: Spalte „Hinweis“ nachträglich ergänzen (12.11.2026)

## Anlass

Angebot 686, Baustein 9489 (`/system/offers/freight?offer_id=686&block_instance_id=9489`): Die Matrix soll nachträglich eine Hinweisspalte bekommen. Bisher kamen Hinweise nur über den Excel-Import mit Spalte „Hinweis“ ([frachtmatrix-hinweisspalte.md](frachtmatrix-hinweisspalte.md)), und die Bearbeitungsansicht zeigte sie nicht an.

## Nutzerentscheidungen 12.11.2026

- **Darstellung:** Unter der Matrix steht die Schaltfläche „Hinweisspalte hinzufügen“. Sie blendet rechts neben der letzten Zone die Spalte „Hinweis“ mit einem Textfeld je Zeile ein. Sobald ein Hinweis gespeichert ist, wird die Spalte immer angezeigt und die Schaltfläche entfällt.
- **Umfang:** alle Angebotsmatrizen mit Mengen- oder Gewichtszeilen. Ausgenommen sind die Länder-Paket-Tabelle und die Palettenmaut. Ein Hinweis wird entfernt, indem man das Feld leert. Ohne Hinweise entfällt die Spalte im PDF, wie bisher.
- **Neuimport:** Nachträglich eingetragene Hinweise bleiben beim erneuten Excel-Import je Zeilenbezeichnung erhalten (z. B. „bis 100 kg“). Bringt der Import eine eigene Spalte „Hinweis“ mit, gelten dessen Hinweise.

## Umsetzung

- **Ablage im Angebot statt in der Stammmatrix:** Produktiv werden Stammmatrizen teils von mehreren Angeboten genutzt; lesend geprüft am 12.11.2026, z. B. Tarifsatz 1 von 7 Angeboten. Ein Hinweis in `freight_tariff_price_rows` hätte daher beim nächsten Speichern auch fremde Angebote verändert. Der Hinweis liegt deshalb in `offer_freight_tariff_lines.hint_text`, so wie die angebotsbezogene Zeilenbezeichnung `from_text`.
- Migration `502_offer_freight_line_row_hints.sql`: eine NULL-Spalte, additiv, INSTANT-ADD (Tabelle produktiv rund 11.500 Zeilen), wiederholbar. Bedeutung der Werte: NULL = kein eigener Wert im Angebot, es gilt wie bisher der Hinweis der Stammzeile. Leertext = im Angebot bewusst entfernt.
- `App\Services\OfferFreightRowHint`:
  - `save()` schreibt beim Speichern der Matrix nur geänderte Zeilen und nur die Zeilen dieses Angebots und Bausteins. Ein angezeigter Stammhinweis wird dabei zum eigenen Wert des Angebots.
  - Serverseitige Prüfung wie beim Import: höchstens 500 Zeichen, keine `< >`.
  - `rememberForImport()` und `applyAfterImport()` übertragen Hinweise beim Neuimport anhand der Zeilenbezeichnung.
- `OfferFreightMatrixService::syncSnapshot()`: Im Angebotsstand gilt der Hinweis des Angebots vor dem der Stammzeile. Das PDF liest weiterhin nur den Angebotsstand. Zeile verschieben oder löschen und Preisänderungen behalten den Hinweis.
- Ansicht `app/Views/offers/freight.php`: Spalte, Felder und Schaltfläche erscheinen nur, wenn die Migrationen 491 und 502 ausgeführt sind. Ohne Migration bleibt die Ansicht unverändert.
- Browser-Skript `public/assets/admin/offer-freight-row-hint.js`, versioniert über einen Inhalts-Hash:
  - blendet die Spalte ein und setzt den Fokus in das erste Feld;
  - prüft vor dem Speichern mit derselben Regel wie der Server: roter Rand, `aria-invalid`, Meldung am Feld, Fokus; die Markierung verschwindet nach der Korrektur;
  - Zeile verschieben oder löschen wird nicht blockiert.
- Bei einem Serverfehler bleiben die Eingaben über den vorhandenen Entwurfsweg der Frachttexte erhalten. Dafür ist `offer_row_hint` in `OfferFreightTextService::remember()` und `offer-freight-texts.js` ergänzt.
- CSS `wc-design-system.css`: Hinweisspalte 14rem breit und linksbündig wie im PDF. Bis 640 px ist sie 7,5rem breit, damit das Feld neben der fixierten ersten Spalte sichtbar ist. Auf Touch-Geräten haben die Felder eine Klickfläche von 44 px.
- Gemeinsame Muster: `uk-button uk-button-default` mit `plus`-Icon wie die übrigen Matrix-Werkzeuge, `uk-input uk-form-small` wie die Preisfelder, Fehlermuster `aria-invalid` und `--wc-color-danger`. Der Rücksprung bleibt unverändert einmal im Seitenkopf. Kein Textarea-Feld, deshalb gilt die Editorpflicht nicht.

## Nachtrag 12.11.2026: Hinweisspalte fehlte im PDF

Nutzermeldung nach dem ersten Eintrag in Angebot 686. Die Hinweise waren korrekt gespeichert: Baustein 10518, Angebotsstand Matrix 225, „100 kg“ und „200 kg“, produktiv lesend geprüft. Sobald ein Angebotsstand existiert, liest das PDF die Zeilen über `OfferFreightPdfDataService::customerMatrixRows()`. Diese Abfrage las `hint_text` nicht mit. Der Hinweis kam nur über den Ersatzweg `applyOfferMatrixRowLabels()` ins PDF, den die Tests vom 09.11. geprüft hatten.

Das ist ein Fehler aus dem Paket [frachtmatrix-hinweisspalte.md](frachtmatrix-hinweisspalte.md) und betrifft auch importierte Hinweise. Korrektur: Die Abfrage liest `r.hint_text` mit, sofern Migration 491 ausgeführt ist, und übergibt den Wert als `matrix_row_hint`.

Der erweiterte Test `offer_freight_row_hint_edit_test.php` prüft Angebotsstand → PDF-Gruppe → gerendertes HTML. Mit dem alten Stand schlägt er fehl (Hinweise leer), mit der Korrektur besteht er. Regressionslauf mit 265 Tests: unverändert gegenüber dem Ausgangsstand. Die Abweichung bei `offer_freight_snapshot_recovery_mariadb_test.php` im Sammellauf war ein Laufzeitabbruch (Exit-Code 124); einzeln besteht der Test in beiden Ständen.

Nicht geprüft: Mandanten-PDF-Weg (`TenantOfferPdfMatrices`), denn er enthält keine Hinweisspalte. Für Wenzel-Angebote wie 686 ist er nicht maßgeblich.

## Nicht geändert

- Stammmatrix-Editor (`/system/settings/tariff-matrix`), Import-Parser und PDF-Vorlagen sind unverändert. Die PDF-Spalte „Hinweis“ besteht seit 09.11.2026.
- „Matrix laden“ aus der Liste (`insert_matrix`) überträgt keine Hinweise, weil es eine andere Matrix ist. Beim Kopieren oder Versionieren von Angeboten wird die neue Spalte mitkopiert, weil die Kopierdienste ganze Zeilen übernehmen.
- Bestehende Ungleichheit, beauftragt war nur der Umgang mit nachträglich eingetragenen Hinweisen: Hinweise, die nur aus einem früheren Import stammen und im Angebot nie gespeichert wurden, gehen beim Neuimport ohne Hinweisspalte weiter verloren, so wie bisher.

## Altbefund (nicht geändert, gesondert zu klären)

Mobil (390 px) ist die fixierte erste Spalte der Angebotsmatrix im unveränderten Stand rund 387 px breit und überdeckt die Zonenpreise beim seitlichen Scrollen vollständig. Belegt im synthetischen Ausgangsstand: `nachweise/angebotsmatrix-hinweisspalte-20261112/s-grid.png`, obere Reihe. Auch die Hinweisspalte ist dort nur schmal sichtbar. Beim Hinzufügen und bei Fehlern scrollt das Skript den Feldanfang direkt neben die fixierte Spalte.

## Prüfung (lokal, isolierte Arbeitskopie `/private/tmp/weconnect-matrix-hint-edit-20261112`)

- `tests/offer_freight_row_hint_edit_test.php` (SQLite, Kette über echte Services):
  - Ohne Migration bleibt die Funktion aus; nur mit Migration 491 bleibt der Stamm-Fallback unverändert.
  - Es werden nur die eigenen Zeilen beschrieben; die Stammmatrix und ein zweites Angebot mit derselben Stammmatrix bleiben unverändert.
  - Angebotsstand und PDF-Spalte (gerendertes HTML) folgen dem Hinweis.
  - Ein erneutes Synchronisieren nach dem Verschieben von Zeilen behält den Hinweis; Leeren entfernt ihn.
  - Fremde Zeilen werden ignoriert; die Prüfung weist Fehler ohne Schreibzugriff ab.
  - Neuimport: Übertrag je Bezeichnung; ein Import mit eigener Hinweisspalte hat Vorrang.
- `tests/offer_freight_row_hint_mariadb_test.php` (isolierte MariaDB, native Prepares, Tabellen nach Produktivschema):
  - Migration 502 zweimal ausgeführt, Bestandszeilen unverändert.
  - Schreiben, Prüfung und Übertrag beim Neuimport geprüft.
- Ausführungsplan produktiv (EXPLAIN, nur lesend): Der Editor-Lesezugriff nutzt die Indizes auf Baustein und Tarifsatz und liest 1 Zeile.
- `tests/offer_freight_row_hint_browser_test.cjs` (echte Ansicht, Chrome, 1440/800/390 px):
  - Schaltfläche, Einblenden, Fokus, Spalte als letzte, kein Überlauf der Seite.
  - Ungültige Eingabe blockiert das Speichern, wird markiert und fokussiert; die Markierung verschwindet nach der Korrektur.
  - Zeilenverschiebung wird nicht blockiert.
  - Gespeicherte lange Hinweise, wiederhergestellter Entwurf nach Serverfehler.
  - Ohne Migration keine Änderung der Ansicht.
  - Randfarbe im Fehlerfall `rgb(180,35,24)`, auch beim Fokus.
  - Screenshots: `nachweise/angebotsmatrix-hinweisspalte-20261112/`.
- Vorher-/Nachher-Vergleich von 265 Fracht-, Matrix- und PDF-Tests: identische Ergebnisse. Die 84 bzw. 83 roten Tests waren im Ausgangsstand schon rot (fehlende MariaDB-Instanzen bzw. Migrationen); einzige Abweichung ist der neue Test. `freight_matrix_row_hint_test.php` besteht.
- Weitere Prüfungen:
  - `monolith_growth_guard_test.php`: im Ausgangsstand und nachher identisch rot (matrix-pdf.php, Altbefund).
  - Klassenimportprüfung und PHP-Laufzeitrichtlinie bestanden.
  - Grafikcheck: 468 Risikosignale, unverändert gegenüber dem Ausgangsstand.
- Nicht durchgeführt:
  - `tools/migrate.php migrate --dry-run`, weil das Skript die Produktions-`.env` lädt;
  - SimplePdf-Fallback mit Angebotshinweis (gleicher Datenweg wie mPDF);
  - produktive Abnahme.

## Upload

`_manual/angebotsmatrix-hinweisspalte-upload.json` enthält 11 Dateien einschließlich Migration 502 und der PDF-Korrektur. Die Reihenfolge ist beliebig. Danach führt der Nutzer `php tools/migrate.php migrate` aus. Anschließend zeigt Angebot 686 / Baustein 9489 nach normalem Neuladen die Schaltfläche „Hinweisspalte hinzufügen“.

Sicherung: `../WeConnect-Sicherungen/20261112-angebotsmatrix-hinweisspalte/`. Rückweg: die 7 gesicherten Dateien zurückspielen. Die Spalte bleibt bestehen, kein Datenbank-Restore.

## NIS2 im betroffenen Umfang

Eingabe mit Freitext. Längenbegrenzung und Zeichenprüfung erfolgen serverseitig. Die Ausgabe wird im Web und im PDF escaped. Es gilt die bestehende Routenberechtigung (`offers.edit`-Weg der Frachtbearbeitung) mit CSRF; Schreibzugriffe sind auf Angebot, Baustein und Tarifsatz begrenzt. Die Mandantentrennung bleibt unverändert, weil die Daten im bestehenden Angebotsbezug liegen. Es gibt keine neuen Abhängigkeiten, externen Aufrufe oder Secrets. Eine NIS2-Konformität wird damit nicht behauptet.
