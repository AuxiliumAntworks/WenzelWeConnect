# Schriftliche Angebotsannahme: Firmenname statt „Mandant“

Stand: 02.11.2026. Lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Nicht hochgeladen, nicht produktiv abgenommen.

## Auftrag und Entscheidungen

Anlass: PDF zu Angebot 831, Baustein „Schriftliche Angebotsannahme“ zeigte rechts die feste Beschriftung „Mandant“. Nutzerentscheidungen vom 02.11.2026:

- Statt „Mandant“ steht der **Name des anbietenden Unternehmens** – dieselbe Regel wie die Variable `{company.name}`: zugeordnetes anbietendes Unternehmen (`offer_companies.name`), ohne Zuordnung Firmenname der Mandantenzentrale bzw. im bisherigen Weg der vorhandene Signatur-Firmenname.
- Gilt für **alle Vorlagen und Ausgaben**: Jahresofferte und Tagespreisofferte, bisheriger mPDF-Weg, Mandanten-PDF-Weg, native Ersatz-PDF und Textfassung.

Die linke Spalte „Kunde“, Schreiblinien, Abstände und Seitenumbruchverhalten bleiben unverändert. Fehlt ausnahmsweise jeder Name, bleibt die bisherige Beschriftung „Mandant“ (kein PDF-Abbruch).

## Umsetzung

- `OfferAcceptanceSignatureRenderer` erhält den Namen als Parameter (HTML escaped); lange Namen brechen im mPDF in der Spalte um, im nativen PDF höchstens dreizeilig über der Unterschriftslinie.
- Bisheriger Weg: `OfferPdfPresentationService::prepareRows()` ermittelt den Namen einmal je PDF und nur bei vorhandenem Unterschriftenblock über `OfferCompanySignatureService` (Regel von `{company.name}`). Rendering selbst liest nichts aus der Datenbank.
- Mandantenweg: Name ausschließlich aus dem bereits erfassten PDF-Stand (`parties.company.name`, sonst eigene `company_contact`-Zentrale desselben Mandanten). Keine Live-Abfrage, keine fremden Mandantendaten.
- Bereits freigegebene, versendete oder archivierte PDFs werden aus dem Archiv geliefert und nicht verändert. Neu erzeugte PDFs zeigen den Namen.

## Prüfungen

- Neue Regressionen `tests/offer_acceptance_party_name_test.php` (HTML/Text/nativ, Escaping, Fallback, lange Namen, mPDF Jahres- und Tagespreisofferte mit `pdftotext`) und `tests/offer_acceptance_party_name_tenant_test.php` (eigenständig und im Kontakt gruppiert, Zentralen-Fallback, Mandantentrennung, keine Live-Lesezugriffe): bestanden.
- Acht bestehende Annahme-/PDF-Dokumenttests bestanden. Von 154 Tests, die die geänderten Klassen verwenden, bestehen 108; die übrigen 46 scheitern im unveränderten Ausgangsstand (isolierte Kopie mit HEAD-Dateien) mit identischer Meldung – keine neue Regression. Klassenimporte und PHP-Laufzeitrichtlinie bestanden.
- Abfragezahl (SQLite-Fixture, `query`/`prepare`): Namensermittlung 5 Abfragen, einmal je PDF und nur mit Unterschriftenblock; wiederholte Aufbereitung +0; Rendering 0. Keine Schleifenabfragen. In der Fixture nicht gezählt: `exec()`-Aufrufe der bestehenden Schemaabsicherung `OfferCompanyService::ensureSchema()` im bisherigen Weg außerhalb von Transaktionen (dort bereits in vorhandenen PDF-Aufrufen verwendet).
- Sichtprüfung vorher/nachher: `nachweise/angebotsannahme-mandantenname-20261102/` (Jahres-, Tagespreisofferte, Mandantenweg; lange Namen mPDF/nativ).

## Prüfgrenzen

- Serverstand der acht Dateien nicht lesend verglichen (Zugriff in dieser Sitzung nicht verfügbar). Vor dem Upload abgleichen.
- Welcher Weg (bisherig oder Mandantenweg) produktiv für Angebot 831 aktiv ist und welcher Unternehmensname dort hinterlegt ist, wurde nicht geprüft.
- Keine produktive PDF-Erzeugung; Abnahme nach Upload: Angebot 831 normal neu öffnen und rechts den Unternehmensnamen prüfen.

## Upload

Manifest: `angebotsannahme-mandantenname-upload.json` – acht PHP-Dateien gemeinsam, keine Migration, keine Assets. Rückweg: die acht Ausgangsdateien gemeinsam zurücknehmen. Sicherheit/NIS2: keine neuen Rechte, Routen oder Datenquellen; Mandantentrennung im Mandantenweg getestet, Ausgabe escaped; keine Konformitätsaussage.
