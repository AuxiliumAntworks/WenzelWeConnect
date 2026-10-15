# Unternehmensbaustein: gegliederte PDF-Werte

Stand 15.10.2026: isoliert umgesetzt, lokal geprüft und für den Nutzerupload im Projektordner bereitgestellt. Upload und produktive Abnahme sind offen.

## Bestätigter Umfang

Der Nutzer hat die Änderung für **alle PDF-Vorlagen mit Unternehmensbaustein** freigegeben und ausdrücklich jede Schriftverkleinerung ausgeschlossen. Gemeinsames Muster: `pdf.label-value`, `pdf.text.bold` und `pdf.section` gemäß `_docs/grafik-und-designregeln.md`, Abschnitte „PDF-Elementnamen“ und „Tabellen und Seitenumbrüche“; lokale Muster-View `app/Views/settings/design-patterns.php` geprüft.

Die beiden Spalten bleiben erhalten. Firmen-/Standortnamen sind tatsächlich fett, die Hauptadresse steht direkt unter dem Firmennamen. Telefon, E-Mail und Web erhalten kompakte Beschriftungsspalten. Rechtliches und Zertifizierungen stehen als eigene Gruppen über ihren Werten. Sämtliche Texte einschließlich Beschriftungen verwenden unverändert die übergebene Basisschriftgröße; keine reduzierte Labelschrift und kein automatisches Verkleinern des Unternehmensblocks. Unsichtbare Umbruchmöglichkeiten lassen lange Werte umbrechen. E-Mail-/HTTP(S)-Verknüpfungen behalten ihre vollständigen Ziele; unsichere URL-Schemata werden nicht verlinkt.

Kleine Tabellenzeilen erlauben Seitenwechsel zwischen Gruppen/Standorten. Lange Rechtstexte und Zertifikatslisten werden in fortsetzbare Abschnitte zerlegt, ohne gespeicherte Zeichen zu löschen. Die gemeinsame View gilt ohne Vorlagennamen-/Mandanten-Sonderfälle für alle Vorlagen; vorhandene Vorlage-Schriftwerte und Sichtbarkeitseinstellungen bleiben maßgeblich. Keine neuen vorlagenspezifischen Einstellungen oder fest codierten Sonderprofile.

Bestehende Daten, Abschnittsnummerierung, unterdrückte Kontaktbausteine, Ansprechpartner, Auftragskontakte, Freigaben, Versand, Zugriffsregeln und vorhandene PDF-Dateien/Archive bleiben erhalten. Die Änderung wirkt auf neu gerenderte Ausgaben. Webformulare, Navigation und Assets sind nicht betroffen; Rücksprungaktionen sind daher vor/nach der Änderung nicht berührt.

## Nachweise und Grenzen

- Produktiv-PDF WEL26-00666, Angebot 686, Seite 9 im angemeldeten Chrome lesend aufgenommen; entspricht dem Nutzerscreenshot. Keine Angebotsänderung, Freigabe oder Nachricht ausgelöst.
- SFTP mit strikter Hostschlüsselprüfung: Unternehmens-View, Kontakt-Renderer und Mandantenadapter vor Änderung und vor Bereitstellung bytegleich zum lokalen Ausgangsstand. Zunächst unterbrochener interaktiver Abgleich mit dem erfolgreichen Batch-Abgleich ersetzt. Berichte liegen bei den Prüfnachweisen.
- Isolierte Arbeitskopie `/private/tmp/weconnect-company-block-layout-20261015`, ohne Produktions-`.env`; synthetische SQLite-Testdaten. Keine produktiven Schreibtests.
- Neun mPDF-Prüffälle: vollständig, leer, lange Namen/E-Mail/URL, 10 und 12 pt, Seitenende, 24 Standorte sowie mehrseitige Rechtstexte/Zertifizierungen; außerdem der tatsächliche Kontaktgruppen-Wrapper am Seitenende und mit 24 Standorten. Poppler prüft gerenderte Schriftgrößen, Seitengrenzen, alle normalen Feldwerte, lange Textmengen und unveränderte Linkziele. Keine verkleinerte Unternehmensschrift in diesen Fällen.
- Vollseiten vor/nach sowie lange Inhalte, große Schrift, leere Angaben, Seitenwechsel und alle Seiten der Standort-/Text-Stressfälle visuell geprüft. Zusätzlich auf 390 px Breite gerenderte PDF-Ansicht betrachtet; dies ersetzt keinen Test eines mobilen PDF-Browsers. Produktives Briefpapier mit neuer View und separate mobile Browserdarstellung sind noch nicht abgenommen. Die Musterseite wurde lokal geprüft; eine störungsfreie visuelle Zielsystemprüfung der geöffneten Musterseite war bei paralleler Browsernutzung nicht möglich.
- Kontakt-Renderer-Regression bestanden: Escaping, Länder-/Postleitzahlen, bestehende mehrzeilige Inhalte, Reihenfolge, Rechte-/Sichtbarkeitsfilter anderer Kontakte, unterdrückte Bausteine und keine neuen Datenbanklesezugriffe. Die alte Assertion auf ein bestimmtes 5-mm-Abstandselement wurde durch Reihenfolgenprüfung und die tatsächliche PDF-Geometrieprüfung ersetzt.
- Mandanten-PDF-Regression bestanden: erfasste Unternehmensdaten, Mandantengrenzen, ungültige/fremde Profile, keine Live-Lesezugriffe beim Rendern. Neue Vorlagenprüfung: Jahresofferte, Tagespreisofferte und weiterer Vorlagentyp jeweils sichtbar/ausgeblendet; Daten unverändert.
- SimplePdf-Notausgabe: vorhandene Vorlagen-/Sichtbarkeitsregression bestanden; bekannte PHP-8.5-Deprecation bei `SimplePdf::text()` bleibt bestehen. Dieser bestehende Notpfad gibt die strukturierten Unternehmenskontaktdaten bereits im Ausgangsstand nicht aus; er wurde durch diesen reinen mPDF-View-Auftrag nicht erweitert. Keine behauptete gestalterische oder inhaltliche Gleichheit dieses Notpfads.
- Bestehender umfassender Test `daily_offer_company_section_pdf_test.php` scheitert bereits vor der Unternehmensdarstellung in `tenant_offer_pdf_settings_parity_test.php:62` an „Page/font settings differ from existing path“. Derselbe Fehler mit unveränderter Ausgangs-View reproduziert; keine fremde Einstellungsänderung in diesem Paket. Die betroffene Sichtbarkeit ist zusätzlich durch den neuen Vorlagentest abgesichert. Dieser übergreifende Altbefund bleibt separat offen.
- PHP-Syntax der endgültigen View und Tests bestanden.

Nachweise: `_docs/pruefnachweise/unternehmensbaustein-pdf-darstellung/`. Reproduzierbare Tests: `tests/offer_company_block_layout_pdf_test.php`, `tests/offer_company_block_layout_geometry_test.py`, `tests/offer_company_block_layout_templates_test.php` sowie `tests/offer_contact_renderer_test.php`.

## Upload und Rückweg

**Einzige hochzuladende Laufzeitdatei:** `app/Views/offers/contact/company-pdf.php`. Keine Migration, keine Einstellung, keine neue Abhängigkeit und keine Browser-Asset-Version erforderlich. Exakter Umfang/SHA-256: `unternehmensbaustein-pdf-darstellung-upload.json`. Tests und Nachweise gehören nicht auf den Produktionsserver. Andere offene Projektänderungen nicht pauschal mit diesem Paket ausliefern; „Upload Changed Files“ wird durch das Manifest nicht gefiltert.

Vor Upload diese eine Serverdatei sichern und zwischenzeitliche Änderungen abgleichen. Der Nutzer führt den Upload aus. Die neue Darstellung greift beim nächsten tatsächlichen PDF-Rendern; bestehende archivierte Dateien bleiben bestehen. Nach Upload die PDF normal neu öffnen und den Unternehmensabschnitt mit dem Beispiel vergleichen; auch die übrigen tatsächlich verwendeten Vorlagen und ihre bestehenden Sichtbarkeitseinstellungen kontrollieren. Keine fachlichen Echtaktionen allein zur Prüfung auslösen. Bei aktivem PHP-OPcache gegebenenfalls den vorhandenen betrieblichen Aktualisierungsweg verwenden.

Rückweg: ausschließlich die gesicherte Unternehmens-View wiederherstellen, sofern keine zwischenzeitlichen Änderungen überschrieben werden. Keine Datenbank-/Angebotsrücksetzung nötig.

**Offen / Abschlusskriterium:** Nutzerupload und visuelle Zielsystemabnahme der tatsächlich neu erzeugten PDFs mit produktivem Briefpapier; separate mobile PDF-Browserprüfung. Die lokale Bereitstellung ist keine produktive Abnahme.

## Sicherheit und Betrieb

Der Eingriff ist auf die Darstellung bereits autorisierter Daten begrenzt. Mandantenzuordnung, globale Sysadmin-Regel, Authentifizierung/MFA/Geräteprüfung, CSRF, Integritäts-/Freigabeprüfungen und Auditwege werden nicht geändert. HTML-Escaping bleibt erhalten, Linkziele sind auf E-Mail und HTTP(S) begrenzt, keine externen Inhalte werden geladen. Keine Secrets, neuen Dienste, Runtime-URLs oder Abhängigkeiten. Isolierte Prüfungen, enger Dateiumfang, Sicherung und dateibezogener Rückweg begrenzen das Betriebsrisiko.

Offizielle Grundlagen am 15.10.2026 gelesen: [NISG 2026, RIS](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), insbesondere Sektor-/Größeneinordnung §§ 24–28, risikogerechte Maßnahmen/Nachweise §§ 32–35 und gestaffelte Inkrafttretens-/Übergangsregeln § 51. [NIS2-Richtlinie](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), Volltextabruf durch Schutzseite begrenzt. Die Darstellungsänderung ändert die rechtliche Betroffenheit nicht; die betreiberbezogene Einstufung und organisatorische Pflichten bleiben gemäß `_manual/07-sicherheit-und-notfall.md` gesondert zu bearbeiten. Keine NIS2-Konformitätsbehauptung.
