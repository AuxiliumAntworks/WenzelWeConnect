# Kundenbetreuer-Mobilnummer als Variable – 14.10.2026

Status: isoliert lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Kein Upload und keine produktive Abnahme.

## Verhalten

`{mandant_aussendienst_mobil}` liefert die separate gespeicherte Mobilnummer des zum Angebot zugeordneten Kundenbetreuers. Eine fehlende Mobilnummer bleibt leer, auch wenn eine Festnetznummer vorhanden ist. Ohne Kundenbetreuer gilt dieselbe bestehende Innendienst-/Verfasser-Ersatzzuordnung wie bei den übrigen Kundenbetreuer-Variablen. Bestehende Telefonnummern und Kontaktzuordnungen werden nicht verändert.

Unterstützt in Angebotstexten, Bausteinen, beiden Angebots-PDF-Ausgabewegen und der gemeinsamen Angebots-Mailvariablenaufbereitung. Einfache/doppelte Klammern und der historische Präfix `wenzel_` sind kompatibel. Der zentrale Katalog zeigt „Kundenbetreuer – Mobiltelefon“; der bestehende Mailkatalog übernimmt den Eintrag auch in seine abgeleiteten Kontexte.

Keine PDF-Vorlagen- oder Bausteinlayoutänderung, kein neues Eingabefeld, keine neue Route, keine neuen Datenabfragen, Berechtigungen, Versandbedingungen oder Abhängigkeiten. Bestehende Vorlagen und historische Dokumente bleiben unverändert. Die Variable wirkt, wenn sie im Text verwendet wird.

## Upload und Rückweg

Genau vier Laufzeitdateien gemeinsam hochladen, siehe `aussendienst-mobil-variable-upload.json`:

- `app/Services/OfferTextVariableService.php`
- `app/Services/OfferMailVariableMap.php`
- `app/Tenancy/TenantOfferPdfContactVariables.php`
- `app/Services/EditorVariableCatalogService.php`

Keine Migration, Aktivierung oder Assetänderung nötig. Der Nutzer startet den Upload. Das Manifest beschränkt einen allgemeinen „Upload Changed Files“ nicht automatisch auf dieses Paket. Vorhandene Serverdateien vor Upload sichern; Rückweg über diese vier zusammengehörigen Dateiversionen unter Erhaltung paralleler Änderungen. Keine Datenbank- oder Archivwiederherstellung. Nach Rücknahme kann alter Code neu eingefügte Mobilplatzhalter nicht mehr auflösen.

Alle vier Serverdateien wurden vor Umsetzung und unmittelbar vor Bereitstellung ausschließlich lesend abgeglichen; sie entsprechen der jeweiligen lokalen Ausgangsbasis. Bestehende Projektänderungen bleiben erhalten. Die parallel bereitgestellte Korrektur der Kontakt-Funktionsvariablen wurde bei der abschließenden Regression als Abhängigkeit berücksichtigt, gehört aber nicht zu diesem Uploadumfang.

## Prüfnachweise

- Neuer Regressionstest scheiterte vor der Erweiterung am fehlenden Platzhalter und besteht danach.
- Acht PHP-Regressionen bestanden: `offer_sales_mobile_variables_test.php`, `tenant_offer_pdf_sales_mobile_test.php`, `offer_sales_variables_test.php`, `offer_text_variable_service_test.php`, `editor_variable_catalog_test.php`, `mandant_variable_aliases_test.php`, `user_phone_offer_variables_test.php`, `offer_text_variable_render_cache_test.php`.
- Geprüft: separate Festnetz-/Mobilwerte, fehlende Mobilnummer, fehlender Kontakt, bestehende Rollen-Ersatzzuordnung, vier Aliasformen, Text-/Mail-/PDF-Ersetzung, HTML-Escaping und fünf Editor-Kontexte.
- Erfasster Mandanten-PDF-Pfad: zwei Mandanten mit unterschiedlichen Mobilnummern, Fremdmandantenkontakt abgewiesen, keine zusätzlichen Live-Abfragen. Echtes PDF erzeugt und die ausgegebene Nummer mittels Textextraktion bestätigt.
- PHP-Syntax der vier Laufzeitdateien und JavaScript-Syntax des Browsertests bestanden.
- Bestehende Jodit-/EditorVariableCatalogService-/editor-variables-Komponente bei 1280 und 390 px getestet; Suche, Beschriftung, Dialoggrenzen und Einfügen bestanden, Screenshots visuell kontrolliert. Nachweise unter `_docs/pruefnachweise/aussendienst-mobil-variable/`. Keine Seiten-, Header-, Rücksprung-, View-, CSS- oder JavaScript-Laufzeitänderung; Rücksprungprüfung daher ohne betroffene Seite.
- Grafikrichtlinien-Check: 468 vorhandene Risikosignale; keine pauschale Designkonformitätsbehauptung. Keine unbeteiligten Ansichten umgebaut.

## Sicherheitsbezug und offene Zielsystemprüfung

Die Erweiterung verwendet ausschließlich bereits zugeordnete bzw. autorisiert erfasste Kontaktdaten. Bestehende Mandanten-, Rollen-, Konto- und Sysadmin-Prüfungen bleiben zuständig; keine neuen Zugriffspfade oder Berechtigungen. Mandantentrennung und HTML-Escaping sind im betroffenen Auflösungsweg geprüft. Keine Secrets, neuen Dienste, Lieferkettenänderungen, produktiven Datenänderungen oder Echtmails. Wiederherstellung erfolgt auf Dateiebene. Organisatorische Verantwortlichkeiten und Meldeprozesse verbleiben beim Betrieb gemäß `07-sicherheit-und-notfall.md`.

Offizielle Rechtsgrundlagen am 14.10.2026 berücksichtigt: [NIS2-Richtlinie](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) und [Gesetzgebungsinformation des österreichischen Bundesamts für Cybersicherheit](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html). Laut Bundesamt gilt das NISG 2026 seit 01.10.2026 vollständig; Maßnahmen sind ab diesem Zeitpunkt umzusetzen. Konkrete organisatorische Betroffenheit wird durch diese Variablenergänzung nicht neu festgestellt; keine NIS2-Konformitätsaussage.

Offen: nach Nutzerupload die tatsächlich geladene Variablenauswahl nach normalem Neuladen und die Ersetzung im Zielsystem prüfen. Keine produktiven Angebote oder Nachrichten allein zur Prüfung verändern. Lokale Komponentenprüfung und synthetische PDFs ersetzen keine produktive Gesamtabnahme.
