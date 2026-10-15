# Innendienst-Mobilnummer mit Telefonrückfall – 14.10.2026

Status: isoliert lokal geprüft, im Projektordner zum Nutzerupload bereitgestellt. Kein Upload und keine produktive Abnahme.

## Verhalten und Umfang

`{mandant_innendienst_mobil}` verwendet die Mobilnummer des bereits zugeordneten Innendienstkontakts. Fehlt sie, ist sie NULL, leer oder enthält nur Leerzeichen, wird dessen Telefonnummer verwendet. Sind beide Nummern leer oder fehlt der Kontakt, bleibt der Wert leer. Keine fremde Person und keine Firmenzentrale als neuer Rückfall. Die bestehende Innendienst-/Verfasser-Zuordnung bleibt zuständig. Nummern werden nicht in der Datenbank verändert.

Der Platzhalter fehlte bisher in der Standardauflösung. Er ist jetzt im gemeinsamen Katalog, in Angebotstexten, Bausteinen, Angebots-Mailvariablen und dem erfassten Mandanten-PDF-Weg enthalten. Einfache und doppelte Klammern sowie historische `wenzel_`-Aliase werden aufgelöst. Die gemeinsame reine Wertfunktion `OfferSignatureService::contactMobileOrPhone()` liefert in allen drei Wegen dasselbe Ergebnis. Andere Mobilvariablen behalten ihre bisherige Bedeutung.

Keine Änderung von PDF-/Bausteinlayouts oder Vorlagenwerten, kein neues Formularfeld, keine Route, keine zusätzliche Datenabfrage und keine Änderung von Rechten oder Versandbedingungen. Bestehende historische PDF-Dateien werden nicht neu geschrieben. Eine Neuausgabe löst vorhandene Platzhalter mit der neuen Regel auf.

## Nachweise

Isolierte Arbeitskopie: `/private/tmp/weconnect-innendienst-mobile-bmxdx0gx`; synthetische SQLite-Datenbank im Arbeitsspeicher und erfasste synthetische PDF-Daten. Die fünf betroffenen Serverdateien wurden ausschließlich lesend mit dem lokalen Ausgangsstand verglichen.

- Neuer Regressionstest schlägt mit dem Ausgangsstand am fehlenden Katalogeintrag fehl und besteht mit der Ergänzung.
- Zwölf PHP-Regressionen bestanden: `offer_processor_mobile_fallback_test.php`, `tenant_offer_pdf_processor_mobile_fallback_test.php`, `offer_sales_mobile_variables_test.php`, `tenant_offer_pdf_sales_mobile_test.php`, `offer_signature_service_test.php`, `offer_text_variable_service_test.php`, `editor_variable_catalog_test.php`, `mandant_variable_aliases_test.php`, `user_phone_offer_variables_test.php`, `offer_text_variable_render_cache_test.php`, `offer_contact_function_variable_test.php`, `tenant_offer_pdf_function_variable_test.php`.
- Abgedeckt: Mobilvorrang, leere/fehlende/NULL-/Leerzeichenwerte, beide Nummern leer, fehlender Kontakt, bestehende Kontaktzuordnung, vier Aliasformen, Text-/Mail-/PDF-Ersetzung und HTML-Escaping auch der Rückfallnummer. Zwei Mandanten und Fremdmandantenablehnung im erfassten PDF-Weg; keine Live-Abfragen in diesem Weg.
- Echtes synthetisches PDF erzeugt; `Mobil: +43 316 888` bei leerer Mobilnummer mittels Textextraktion bestätigt und die betroffene Seite visuell geprüft.
- Bestehende gemeinsame Jodit-/EditorVariableCatalogService-/editor-variables-Komponente verwendet. Suche und Einfügen bei 1280 und 390 px getestet; Screenshots visuell kontrolliert. Richtlinienabschnitte Grundsatz, Formulare/Variablenauswahl, Responsive, PDF und Prüfcheckliste vor Umsetzung gelesen. Keine Seite, Header-/Rücksprungaktion, CSS oder JavaScript-Laufzeitdatei geändert; kein neuer Editor gewählt. Kein vollständiger Seiten- oder PDF-Vorlagenvergleich.
- PHP-Syntax aller fünf Laufzeitdateien und beider neuer PHP-Tests sowie JavaScript-Syntax des Browsertests bestanden. Prüfprotokolle und lokale Screenshots unter `evidence/` in der isolierten Arbeitskopie.

## Upload, Rückweg und offene Zielsystemprüfung

Die fünf Dateien aus `innendienst-mobil-telefon-rueckfall-upload.json` gemeinsam hochladen:

- `app/Services/OfferSignatureService.php`
- `app/Services/OfferTextVariableService.php`
- `app/Services/OfferMailVariableMap.php`
- `app/Services/EditorVariableCatalogService.php`
- `app/Tenancy/TenantOfferPdfContactVariables.php`

Keine Migration und keine Einstellung/Aktivierung erforderlich. Keine Assetänderung. Der Nutzer startet den Upload. Das Manifest beschränkt allgemeine Ordneruploads nicht automatisch. Vor Upload die zusammengehörigen Serverdateien sichern. Rückweg ausschließlich auf Dateiebene unter Erhaltung paralleler Änderungen; keine Datenbankwiederherstellung. Ein Rückweg auf den Ausgangscode lässt den neuen Platzhalter wieder unaufgelöst.

Offen: Nach Nutzerupload die Variablenauswahl bei normalem Neuladen und die Ersetzung eines zulässigen Zielsystem-Testfalls prüfen. Keine operativen Angebote oder Nachrichten allein zur Prüfung ändern oder versenden. Bei deaktivierter OPcache-Zeitstempelprüfung den bestehenden Deploymentablauf für den PHP-Cache verwenden. Lokale Tests sind keine produktive Abnahme.

## Sicherheit / NIS2

Betroffen sind sichere Wartung und die Integrität ausgegebener Kontaktwerte. Bestehende Mandantenprüfung und HTML-Escaping wurden im betroffenen Pfad geprüft. Keine neuen Zugriffspfade, Berechtigungen, Abhängigkeiten, Dienste, Secrets, Jobs oder produktiven Schreibzugriffe. Bestehende Konto-/Sysadmin-Regeln bleiben zuständig. Rückweg und betriebliche Verantwortung richten sich nach `07-sicherheit-und-notfall.md`; organisatorische Pflichten werden nicht durch diese Codeänderung erfüllt.

Offizielle Grundlagen am 14.10.2026 berücksichtigt: [Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), [Bundesamt für Cybersicherheit – Gesetzgebung](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html). Die Behörde nennt das vollständige Inkrafttreten des österreichischen NISG 2026 am 01.10.2026 und die Umsetzung der Maßnahmen ab diesem Datum. Die konkrete organisatorische Betroffenheit wird durch diesen begrenzten Auftrag nicht neu festgestellt. Keine NIS2-Konformitätsaussage.
