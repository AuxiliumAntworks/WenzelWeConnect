# Kontakt-Funktionsvariable

Stand 14.10.2026: isoliert lokal geprüft; anschließend für den Nutzerupload bereitgestellt. Kein Upload, keine Aktivierung und keine produktive PDF-Abnahme durch den Agenten.

## Ursache und Korrektur

Die Variablen `mandant_aussendienst_funktion` und `mandant_innendienst_funktion` sowie ihre historischen `wenzel_`-Aliase verwendeten ausschließlich `role_title`. Die Kontaktpflege speichert die sichtbare Funktion dagegen in `function_title`. Dadurch blieb die Funktion unter dem Namen leer, obwohl sie im Kontakt und im PDF-Kopf vorhanden war.

Die gemeinsame reine Wertauflösung `OfferSignatureService::contactValue()` verwendet für diese Aufrufe nun `function_title`; bei fehlendem bzw. NULL-Feld bleibt `role_title` der Altbestandsrückfall. Eine ausdrücklich leere Funktion bleibt leer, entsprechend der Kontaktpflege. Angebots-/PDF-Texte, Mailvariablen und erfasste Mandanten-PDF-Stände nutzen bereits diesen Dienst. Namen, E-Mail, Telefon, Kontaktwahl, Signaturgrafiken, Layouts und Rechte bleiben unverändert. Es erfolgt kein Nachladen aktueller Kontaktdaten in erfasste PDF-Stände und keine Neuschreibung historischer PDF-Dateien.

Die vom Nutzer korrigierten Textplatzhalter im operativen Angebot wurden nicht gespeichert oder verändert. Dies ist eine Korrektur der Datenauflösung, keine Änderung eines PDF-/Bausteinlayouts. Das bestehende Text-/PDF-Muster wird weiterverwendet; keine Vorlagenwerte oder Renderer umgebaut.

## Prüfungen

Isolierte Arbeitskopie: `/private/tmp/weconnect-function-variable-4f0fnaxm`; synthetische SQLite-Datenbank im Arbeitsspeicher und erfasste synthetische PDF-Daten, keine Produktivverbindung.

- Neue Regression mit Ausgangscode: erwarteter Fehler „Expected Sales Manager got leer“; mit Korrektur bestanden.
- Sieben PHP-Tests bestanden: `offer_contact_function_variable_test.php`, `offer_signature_service_test.php`, `offer_sales_variables_test.php`, `offer_sales_signature_fallback_test.php`, `offer_text_variable_service_test.php`, `tenant_offer_pdf_function_variable_test.php`, `mail_template_services_test.php`.
- Abgedeckt: Funktionsfeld vor altem Titel, fehlende/NULL/ausdrücklich leere Werte, Kundenbetreuer und Innendienst, einfache/doppelte Klammern, historische Aliase, ausgeblendeter Kontaktbaustein, Innendienst-Rückfall, Mailaufbereitung und tatsächliche Editor-/PDF-Ausgabe. Zwei Mandanten, Ablehnung fremder Kontakte, HTML-Escaping und keinerlei Live-Datenbankzugriffe im erfassten PDF-Weg geprüft.
- PHP-Syntax der Laufzeitdatei und beider neuen Tests bestanden. Endgültiger Laufzeitdiff: fünf ergänzte Zeilen im vorhandenen Dienst.
- Synthetisches mPDF erzeugt, Text extrahiert und betroffene Seite visuell kontrolliert: Funktion zwischen Name und E-Mail, keine Überlagerung oder abgeschnittene Zeile. Reiner Textweg für den bestehenden Fallback geprüft. Keine Browser-/Formular-/CSS-Änderung; keine neue Desktop-/Mobilabnahme und kein vollständiger nativer PDF-Layoutvergleich.
- Zusätzlicher `offer_signature_renderer_test.php` scheitert an Zeile 29 („Graphic layout lost top spacer, exact image height or bottom offset“). Derselbe Fehler wurde in derselben isolierten Kopie mit unverändertem Ausgangsdienst reproduziert. Unabhängiger Bestands-/Testbefund; keine Änderung der Signaturgrafik in diesem Auftrag. Abschlusskriterium für diesen separaten Punkt: Grafikpfad/-höhen des bestehenden Tests gesondert klären. Kein pauschaler grüner Gesamtteststatus.

Protokolle, Test-PDF und PNG liegen in der isolierten Kopie unter `evidence/`.

## Upload, Rückweg und offene Abnahme

Einzige erforderliche Laufzeitdatei: `app/Services/OfferSignatureService.php`. Uploadmanifest: `kontakt-funktionsvariable-upload.json`. Beide neuen Tests sowie diese Dokumentation und der Changelog sind im Projekt enthalten; Tests müssen nicht auf den Produktivserver geladen werden. Vor Übernahme wurde die Projektdatei gegen die gesicherte Ausgangsdatei verglichen, damit parallele Änderungen nicht überschrieben werden.

Keine Migration, kein Einstellungswechsel, keine Asset-Versionierung und keine Änderung gespeicherter Angebotsbausteine erforderlich. Der Nutzer startet den Upload. Danach bei normalem Aufruf ein neu erzeugtes Angebots-PDF prüfen: die vorhandene Funktionsvariable muss die gepflegte Funktion anzeigen. Bereits heruntergeladene bzw. archivierte PDFs werden dadurch nicht rückwirkend geändert. Falls der Server PHP-OPcache ohne Zeitstempelprüfung verwendet, den bestehenden PHP-Deploymentablauf zur Cache-Erneuerung nutzen.

Offen: tatsächlicher Upload und Prüfung des ausgelieferten PDFs im Zielsystem. Der vorhandene Screenshot und die lesend geprüfte Produktiv-Kontaktpflege belegen den Fehler; das korrigierte Ergebnis ist bislang lokal nachgewiesen. Keine produktiven Schreib-/Versandtests. Rückweg: ausschließlich den unmittelbar vor Upload gesicherten Stand dieser Laufzeitdatei wiederherstellen, ohne Datenbank-Restore; zwischenzeitliche Änderungen erhalten.

## Sicherheit / NIS2

Risikogerechter Umfang: sichere Wartung und Integrität der Kontaktwertausgabe; vorhandene Autorisierung, Mandantentrennung und HTML-Escaping erhalten. Keine neuen Rechte, Routen, Abhängigkeiten, Secrets, externen Runtime-Ziele, Jobs oder Schreibzugriffe. Die bestehenden Betriebsverantwortlichkeiten, Sicherungs-/Wiederherstellungs- und Vorfallabläufe aus `07-sicherheit-und-notfall.md` bleiben maßgeblich.

Offizielle Grundlagen am 14.10.2026 geprüft: [NIS2, Artikel 21](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) und [Bundesamt für Cybersicherheit: Gesetzgebung](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html). Die Behörde nennt den 01.10.2026 als vollständiges Inkrafttreten des NISG 2026 und die Erfüllung der Vorgaben ab diesem Zeitpunkt; ergänzend [NISG 2026 im RIS](https://ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065). Betreiberbezogene rechtliche Betroffenheit und organisatorische Pflichten werden durch diese begrenzte Fehlerkorrektur nicht entschieden oder als erfüllt bestätigt. Keine NIS2-Konformitätsbehauptung.

## Nachprüfung im Zielsystem am 14.10.2026

Nach erneuter Nutzermeldung zur E-Mail wurden die geöffneten Produktivansichten lesend geprüft. Unterschiedliche Bearbeitungs-/PDF-Stände waren sichtbar: ein älteres PDF ohne E-Mail und mit unverändertem Mobil-Platzhalter, eine Editoransicht ohne E-Mail-Zeile sowie anschließend die aktuell geladene Bausteinvorlage mit Funktions-, Mobil- und E-Mail-Variable. Das daraus erneut über „Angebots-PDF öffnen“ geladene PDF für WEL26-00664 zeigt unter dem Namen Funktion, Mobilnummer und E-Mail vollständig; die betroffene Seite wurde visuell kontrolliert. Damit ist die betreffende Kontakttextausgabe für diesen konkreten Produktivfall nachgewiesen. Keine Speicherung, kein Upload und keine Kontakt-/Angebotsänderung durch den Agenten in dieser Nachprüfung. Kein weiterer E-Mail-Codefehler aus dem aktuellen Ergebnis ableitbar; kein pauschaler Abschluss anderer PDF-/Grafikprüfungen.
