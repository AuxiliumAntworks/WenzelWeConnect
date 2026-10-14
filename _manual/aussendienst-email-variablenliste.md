# Kundenbetreuer-E-Mail in der Variablenliste – 12.10.2026

Status: lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Kein Upload; Zielsystemabnahme offen.

## Korrektur

Der vorhandene Platzhalter `{mandant_aussendienst_email}` fehlte im zentralen Systemkatalog und damit in der Variablenauswahl für Angebotstexte/Bausteine. Der Eintrag „Kundenbetreuer – E-Mail“ wurde ergänzt. Die vom Nutzer verwendete Kombination `{mandant_aussendienst_name}`, `{mandant_aussendienst_funktion}`, `{mandant_aussendienst_email}` bleibt gültig. Die historische Schreibweise `{wenzel_aussendienst_email}` wird bereits unterstützt. Keine neue `_mail`-Variable, keine Änderung der Ersetzung, Kontaktzuordnung, Rechte, Vorlagen oder gespeicherter Bausteine.

## Bereitstellung und Rückweg

Einzige Laufzeitdatei: `app/Services/OfferTextVariableService.php`, siehe `aussendienst-email-variablenliste-upload.json`. Keine Migration, Aktivierung oder Assetänderung. Nutzer startet den Upload. Vorhandene Serverdatei sichern, zwischenzeitliche Änderungen erhalten; Rückweg nur über diese Dateisicherung. Keine Datenbank-/Archivwiederherstellung. Neue Variablenwerte werden nicht eingeführt.

## Nachweise und offene Prüfung

- Betroffene Serverdatei vor und nach der isolierten Entwicklung ausschließlich lesend mit der Ausgangsbasis verglichen; unverändert. Parallele Projektänderungen erhalten.
- Erweiterte Regression `offer_sales_variables_test.php` scheitert vor der Korrektur am fehlenden E-Mail-Eintrag und besteht danach: vorhandene Werte, beide Klammerformen, fünf Editor-Kontexte und bestehender Innendienst-Ersatz.
- `editor_variable_catalog_test.php`, `mandant_variable_aliases_test.php` und `offer_text_variable_service_test.php` bestanden; PHP-Syntax geprüft.
- Bestehende Jodit-/EditorVariableCatalogService-/editor-variables-Komponente mit echtem Katalog bei 1280 und 390 px geprüft: Suche, Anzeige, Einfügen und Dialoggrenzen; Screenshots visuell kontrolliert. Keine View-/Layout-/Header-/Rücksprungänderung. Vollständige produktive Seiten und Zielsystem nach Upload noch nicht geprüft.
- Grafikcheck: 468 bestehende Risikosignale außerhalb dieser reinen Katalogänderung. Kein Anspruch pauschaler Designkonformität.
- Zusätzlicher Bestandsfehler: `global_variables_tenant_catalog_test.php:28` erwartet einen Katalogeintrag `name`; gleicher Fehler vor der Korrektur. Separat offen, kein Bestandteil dieses Auftrags.
- Abschluss nach Nutzerupload: normale Seite neu laden, „Kundenbetreuer – E-Mail“ in der Baustein-Variablenauswahl kontrollieren. Kein produktiver Schreib-/Versandtest ausgeführt.

## Sicherheitsbezug

Reine Katalogmetadaten, keine neuen Datenzugriffe, Abhängigkeiten, Secrets, Berechtigungen oder Versandwege. Bestehende Mandanten-/Kontaktauflösung und HTML-Verarbeitung unverändert; Alias-/Kontextregressionen bestanden. Rückweg über einzelne Datei. Betriebliche Zuständigkeiten und Meldeprozesse verbleiben gemäß `07-sicherheit-und-notfall.md` beim Betrieb.

Rechtsgrundlagen geprüft am 12.10.2026: [NIS2, Artikel 21](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), [österreichisches NISG 2026](https://ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065) und [offizielle Inkrafttretens-/Übergangsinformation](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html). Vollständiges Inkrafttreten am 01.10.2026; keine allgemeine Schonfrist für Sicherheitsmaßnahmen. Die konkrete organisatorische Betroffenheit wird durch diese Katalogkorrektur nicht neu beurteilt, keine NIS2-Konformitätsaussage.
