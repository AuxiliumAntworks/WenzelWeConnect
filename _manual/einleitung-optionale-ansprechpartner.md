# Optionale Ansprechpartner in der Einleitung – 15.10.2026

Status: lokal geprüft und für den Nutzerupload bereitgestellt. Kein Agenten-Upload, keine produktive Aktivierung oder Zielsystemabnahme.

## Verwendung und Umfang

Nutzerentscheidung: Jahresofferte **und** Tagespreisofferte, ausdrücklich optional. Den folgenden Text bei Bedarf im vorhandenen Einleitungseditor einfügen. Bestehende Vorlagen und Angebote werden nicht automatisch ergänzt oder überschrieben. Die Vorlage bleibt über ihren gespeicherten Einleitungstext wartbar; keine neue Pflichtoption und keine Migration.

```text
{mandant_innendienst_unterschrift:60} | {mandant_aussendienst_unterschrift:60}
{mandant_innendienst_name} | {mandant_aussendienst_name}
{mandant_innendienst_funktion} | {mandant_aussendienst_funktion}
{mandant_innendienst_mobil} | {mandant_aussendienst_mobil}
{mandant_innendienst_email} | {mandant_aussendienst_email}
```

`|` trennt hier die beiden gleich breiten, rahmenlosen Spalten: Innendienst links, Kundenbetreuer rechts. Die Grafiken sind jeweils 60 mm breit und proportional hoch. Name und nachfolgende Angaben stehen zeilenweise bündig, auch bei unterschiedlichen Grafikhöhen. Einzelne Angaben können weggelassen werden. Ohne Grafik bleibt deren Zelle leer; fehlen beide Grafiken, entfällt die Grafikzeile. Vollständig leere Zeilen der Kontaktgruppe entfallen. Ohne die paarweise eingefügten Kontaktvariablen wird keine Kontaktgruppe ergänzt; gewöhnliche zweispaltige Tabellen behalten 25/75 Prozent, auch unmittelbar vor oder nach der Kontaktgruppe.

Die neue Variable „Innendienst – Unterschrift (Breite in mm)“ ist in der vorhandenen Variablenauswahl verfügbar. Einfache/doppelte Klammern sowie der historische Präfix `wenzel_` werden unterstützt. Die bestehenden Kontaktregeln gelten weiter: Innendienst-Mobilnummer mit bisherigem Telefonersatz, Kundenbetreuer-Mobilnummer ohne neuen Telefonersatz; fehlender Kundenbetreuer mit bisherigem Innendienst-Ersatz. Ein ausgewählter Kontakt ohne Grafik erhält keine Unterschrift einer anderen Person. Der bestehende reine Text-/SimplePdf-Ersatzpfad enthält weiterhin die Kontakttexte und keine SVG-Grafiken; die bildgestützte Zweispaltendarstellung wird mit mPDF geprüft.

Gemeinsame Muster: `OfferMiniTableRenderer`, `pdf.text.standard`, `pdf.signature`, bestehende Grafik-View und bestehender Jodit-/Variablendialog. Keine Seiten-, Formular-, Kopf- oder Rücksprungaktion geändert. Keine CSS-/JavaScript-Änderung und daher kein neuer Asset-Schlüssel erforderlich.

## Upload und Rückweg

Die sechs Laufzeitdateien samt SHA-256 und Reihenfolge stehen in [Uploadumfang](einleitung-optionale-ansprechpartner-upload.json):

1. `app/Services/OfferSignatureImageVariable.php`
2. `app/Views/OfferMiniTableRenderer.php`
3. `app/Tenancy/TenantOfferPdfSignature.php`
4. `app/Views/OfferContentRenderer.php`
5. `app/Tenancy/TenantOfferPdfText.php`
6. `app/Services/OfferTextVariableService.php`

Vor Upload die sechs Serverdateien sichern und mögliche spätere Änderungen abgleichen. Zusammengehöriges Paket in dieser Reihenfolge hochladen: zuerst die kompatiblen Helfer, dann ihre Aufrufer, zuletzt die Variablenauswahl. Der Nutzer startet den Upload. Keine Datenbankmigration, keine globale Aktivierung, keine Änderungen an gespeicherten Angeboten, historischen PDFs oder Versandnachweisen. Tests, Vorschau-Router und Prüfnachweise nicht auf den Webserver hochladen.

Die Serverdateien wurden vor Umsetzung und erneut vor Bereitstellung ausschließlich lesend mit der Ausgangsbasis identisch verglichen. Entwicklung und Tests erfolgten außerhalb des Uploadordners. Parallele Projektänderungen wurden erhalten; bei der Übernahme wird jede der sechs Dateien erneut gegen ihre Ausgangsbasis geprüft.

Rückweg: zuerst neu verwendete Innendienst-Grafikvariablen aus den konkret betroffenen Texten entfernen bzw. die davor gesicherten Texte wiederherstellen; danach nur das zusammengehörige Dateipaket unter Erhalt späterer Änderungen zurücknehmen. Sonst würde der alte Renderer den neuen Platzhalter nicht kennen. Keine Gesamtdatenbank-Rücksicherung.

## Nachweise und Grenzen

- Neue Tests `offer_intro_two_contacts_test.php` und `tenant_offer_intro_two_contacts_test.php`: beide Rollen, getrennte Grafiken, 60-mm-Breiten, fünf bündige Reihen, Editor.js-Absätze/BR und Klartext, formatierte Werte, Nachbartabellen, optionale Einzelkontakte, fehlende Bilder, Alias-/Klammerformen, Variable im gemeinsamen Katalog, reine Textausgabe und echtes SimplePdf ohne verwaiste Grafik-Trennzeile; echte Jahres-/Tages-PDFs einschließlich langer Namen/Funktionen.
- Elf bestehende gezielte Regressionen bestanden: Grafikvariablen in beiden Wegen, Mini-Tabellen, Telefon-Leerzeilen, Kundenbetreuer-Signaturersatz, getrennte Inline-Variablen in beiden Wegen, Innendienst-Mobilersatz in beiden Wegen und Funktionsvariablen in beiden Wegen.
- Mandantenrenderer: ausschließlich erfasste Bilder; fremde Angebots-/Kontakt-/Mandantenzuordnung, fehlender Bildstand, Hashabweichung und externe SVG-Referenzen abgewiesen. Keine Live-Datenbankabfrage während der Ausgabe. Bestehende Berechtigungs- und Geräteprüfungen bleiben unverändert; keine neue Route oder Schreibfunktion.
- PDF-Bilder visuell geprüft: normale Kontakte, unterschiedliche Grafikhöhen, fehlende Grafiken und lange Texte ohne Überlagerung; echte Jahres- und Tagesvorlage. Namen in beiden Spalten liegen auf gleicher y-Koordinate. Fünf Kontrollseiten ohne neue Kontaktgruppe sind gegenüber dem Ausgangsstand pixelgleich, einschließlich der bisherigen Kundenbetreuer-Grafik und gewöhnlicher Tabellen.
- Chrome for Testing, isolierter bestehender Editor/Variablendialog: 1280- und 390-px-Viewport, Suche nach „Unterschrift“, beide Treffer vollständig lesbar, Einfügen der Innendienst-Grafikvariable in beiden Ansichten bestätigt. Keine produktiven Formulare gespeichert. Der bestehende produktive gemeinsame Kopf-Rücksprung wurde lesend aufgenommen; keine Änderung daran.
- Syntax der sechs Laufzeitdateien und drei Test-/Vorschaudateien sowie Klassenimport- und Design-System-Prüfung bestanden. Grafikrichtliniencheck meldet 459 Signale im isoliert vorhandenen Umfang; die vorhandenen Inline-PDF-Tabellenstile werden wiederverwendet. Daraus wird keine pauschale Konformität des Bestands abgeleitet.
- Bekannte unabhängige Prüfgrenze: `tenant_offer_pdf_mini_table_parity_test.php` scheitert bereits im unveränderten Ausgangsstand in `tenant_offer_pdf_settings_parity_test.php:62` mit „Page/font settings differ from existing path“. Kein nebenläufiger Umbau der Seiteneinstellungen in diesem Paket. Die gezielten Tabellenprüfungen und der eigene Vorher-/Nachher-PDF-Vergleich bestehen.

Synthetische Belege: `_docs/pruefnachweise/einleitung-optionale-ansprechpartner/`. Der Vorschaurouter ist nur für lokale synthetische Daten vorgesehen.

Offener Abschluss: nach Nutzerupload normale Neuladung der tatsächlichen Variablenauswahl sowie ein konkret autorisierter synthetischer PDF-Fall in beiden Zielvorlagen. Produktive Bedienung/Speichern und Ausgabe sind mit diesem Paket noch nicht abgenommen. Kein operatives Angebot wurde zur Prüfung geändert; keine Freigabe, Nachricht oder Kundenlink-Aktion ausgelöst.

## Sicherheit und NIS2

Im betroffenen Umfang berücksichtigt: sichere Wartung, unveränderte autorisierte Kontaktauflösung und Mandantentrennung, SVG-Bereinigung/Größenbegrenzung, eingeschränkte lokale Bildquelle, Integritätsprüfung erfasster Bilder, keine externen Bildabrufe, isolierte synthetische Prüfungen und datenerhaltender Rückweg. Keine neue Abhängigkeit, externe Runtime-URL, Secrets oder Berechtigungsänderung. Betriebsverantwortliche bleiben für Backup, Wiederherstellung, Monitoring und Vorfall-/Meldeprozesse gemäß [Sicherheits- und Notfallhandbuch](07-sicherheit-und-notfall.md) zuständig.

Offizielle Quellen am 15.10.2026: [NISG 2026, geltende Fassung, insbesondere §§ 24–28, 32–35, 51](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065) und [Inkrafttreten/Übergang laut Bundesamt für Cybersicherheit](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html): vollständig in Kraft seit 01.10.2026, Maßnahmen ab diesem Zeitpunkt erforderlich. Grundlage ist die [NIS2-Richtlinie](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de); deren Direktabruf war durch eine Browserprüfung eingeschränkt. Betreiberbezogene Anwendbarkeit und organisatorische Pflichten bleiben gesondert zu klären; keine Konformitätsbehauptung durch diese Darstellungsänderung.
