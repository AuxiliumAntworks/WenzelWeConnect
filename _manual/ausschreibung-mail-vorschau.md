# Ausschreibungsabgabe: Mail-Vorschau (26.11.2026)

Nutzerauftrag 26.11.2026: In Schritt 7 der Ausschreibung (Reiter „Mail“, Formular „Ergebnisdokumente einreichen“) gibt es den Button „Mail-Vorschau“.

## Entscheidungen (26.11.2026)

- Gilt für alle Mandanten (gemeinsamer Mandantenpfad, keine mandantenspezifischen Zweige).
- Anzeige als Dialog über dem Formular; Eingaben bleiben erhalten.
- Button links neben „Ergebnisdokumente senden“ in einer gemeinsamen Aktionszeile (`wc-actions`). Folge: „Ergebnisdokumente senden“ ist auf dem Desktop nicht mehr volle Breite, sondern so breit wie sein Text; auf dem Handy unverändert.
- Platzhalter: Der Downloadlink ist ein Beispiel-Link (`…/portal/tender?vorschau=1` auf der Einstiegsdomain des Mandanten). Der Button „Ergebnisdokumente öffnen“ erscheint nur bei ausgewählten Dateien und `{download.url}` im Text. Ohne Kundenansprechpartner bleiben Anrede und Kontaktangaben leer, mit Hinweis.

## Technik

- `POST /system/tenders/delivery/preview` (`TenantTenderDeliveryController::preview`, Zugriff `tenders.view`, tenantReady): CSRF, dieselbe signierte Formularbindung wie beim Versand (`tender_delivery`/`send`, Mandant, Ausschreibung, Workspace), Schreibrecht, Versandrecht `tenders.delivery`; keine Rollenansicht/Impersonation.
- `TenantTenderDelivery::preview()` rendert über `TenderSubmissionMessage::render()` wie der Versand (Mandanten-Mailrahmen, Fußzeile, Variablen). Kein Schreibzugriff, kein Kundenlink, kein Transport, kein Statuswechsel. Hinweis, wenn `{download.url}` bei ausgewählten Dateien fehlt (der Versand würde dann abgelehnt).
- `public/assets/admin/tender-mail-preview.js`: liest den aktuellen Editor.js-Inhalt und das Formular und zeigt die Mail in einem `sandbox`-iframe (Skripte gesperrt, Links ohne Funktion).

## Prüfungen

- `tests/tenant_customer_tenders_mariadb_test.php` (isolierte MariaDB, `-d memory_limit=1G`): neue Fälle `tenant_tender_delivery_preview_cases.php` bestanden (Auflösung, Beispiel-Link, Hinweise, Mandanten-/Kontakt-/Dokument-/Rechtegrenzen, keine Schreibvorgänge/Mail). Der Test bricht danach im Fall „No-token fresh session disclosed package“ (Kundenportal) ab – ebenso im Vergleichslauf ohne die neuen Fälle, also Ausgangsstand.
- `tests/tenant_route_policy_test.php` grün. `tests/router_declarative_permissions_test.php` (`/system/login/device-request`) und `tests/monolith_growth_guard_test.php` (Status-/Sperrdienst) rot an fremden Stellen, nicht an den geänderten Dateien. `composer check` grün.
- Browser-Prüfgerüst (echte View, CSS/JS, Vorschauantwort aus dem echten Renderer) Desktop 1280 und Mobil 390: Position, Dialog, übermittelte Felder (aktueller Editorinhalt, Ansprechpartner, Dateiauswahl), kein Formularversand, keine JS-Fehler, kein horizontales Seitenscrollen.
- Offen: Prüfung im Zielsystem. Auf schmalen Bildschirmen ist die Mail im Vorschaurahmen breiter als der Rahmen und lässt sich waagerecht scrollen (Breite des gemeinsamen Mail-Designs).
