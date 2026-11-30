# Angebots-PDF (Mandantenweg): Laufzeit (30.11.2026)

Vorgänger zum Bestandsweg (Textvariablen, 10.10.2026): [angebots-pdf-laufzeit.md](angebots-pdf-laufzeit.md).

Nutzermeldung: „Die PDF-Erzeugung der Angebote ist langsam“, Beispiel Angebot 855 (WEL26-00830, Wenzel,
Tagespreisofferte, Entwurf, 35 Bausteine, 3 Frachtmatrizen mit 559 Zellen). Umfang: alle Mandanten
(Nutzerentscheidung). Produktiv laufen alle Mandanten (1, 2, 3) über den Mandanten-PDF-Weg
(`TENANT_OFFER_READS=1`, Bereich `offers` freigegeben); geprüft lesend am 30.11.2026.

## Gemessene Ursache (Server, Angebot 855, Nutzerfreigabe für Messläufe)

Ein PDF-Aufruf eines Entwurfs erfasst den Datenstand zweimal (vor dem Rendern und danach zur Kontrolle).

| Schritt | vorher | Abfragen |
|---|---|---|
| Erfassung 1 | 3,7 s | 9.863 |
| Rendern (mPDF, 14 Seiten) | 1,3 s | 0 |
| Erfassung 2 (Kontrolle) | 3,3 s | 9.317 |

Innerhalb der Erfassung (Zeitmarken und Stichproben-Profil):
- `TenantOfferCalculationAccess::validate()` 1,8 s: je Matrixzelle Einzelabfrage der Zone/Preiszeile und erneute
  Tariffreigabeprüfung (inkl. Altbesitzer-/Schemaabfrage) – jedes Mal für dieselben wenigen Tarife.
- `TenantOfferPdfCatalogs::capture()` 0,4 s: dieselben Einzelabfragen noch einmal.
- `TenantOfferPdfServiceResolution::resolve()` 1,1 s: `OfferLogisticsContextService::blocksForOffer()` lädt und
  ordnet sämtliche Bausteine des Angebots für jeden Leistungsbaustein neu (gut 20-mal identisch).

## Änderung

- `TenantOfferCalculationAccess`: Zone/Preiszeile → Tarif und bestätigte Freigaben je `validate()`-Aufruf einmal
  lesen. Zurückgesetzt bei jedem Aufruf; eine fehlende Freigabe wirft wie bisher.
- `TenantOfferPdfCatalogs`: Zone/Preiszeile → Tarif je Erfassung einmal lesen.
- `OfferLogisticsContextService::withOfferBlocksCached()`: Bausteinkontext je Angebot nur innerhalb des
  übergebenen Ablaufs gemerkt; `TenantOfferPdfServiceResolution::resolve()` nutzt ihn. Bearbeiten/Speichern und alle
  übrigen Aufrufer bleiben ohne Zwischenspeicher. Nichts wird über den Ablauf hinaus gespeichert.
- Prüfungen, Reihenfolge, Fehlermeldungen, Rechte, Mandantentrennung, Design und PDF-Inhalt unverändert.

## Nachweise

- Server, Echtdaten 855, korrigierte Klassen nur im Speicher des Messlaufs (keine Datei auf dem Server):
  PDF-Datenstand (SHA-256 `86dd4216…e3c36`) identisch mit dem bisherigen Code; Angebot während der Läufe unverändert.
- Gesamtablauf je drei Läufe: **vorher 8,37–8,56 s, nachher 2,96–3,15 s**; Abfragen 19.185 → 2.949;
  Seiten (14), PDF-Größe (577 KB) und Spitzenspeicher (44 MB) gleich.
- Lokal: neuer Test `tests/tenant_offer_pdf_reference_lookup_test.php` (Abfragezahl, gleiche Ablehnungen,
  Freigabeentzug zwischen zwei Aufrufen, Bausteinkontext nur im Ablauf); Ausgangsstand liefert dieselben Ablehnungen
  (6.304 statt 11 Abfragen). 194 betroffene Tests in Ausgangsstand und Arbeitskopie mit gleichem Ergebnis
  (bereits vorher rote Tests unverändert rot); `composer check` grün.

## Schritt 2 (Nutzerauftrag 30.11.2026 „Vorschläge umsetzen“)

- `OfferStructureService::rules()` normalisiert weiterhin bei jedem Lesezugriff (bestehende Absicht), schreibt aber nur
  noch fehlende Standardbereiche bzw. abweichende `sort_order` – dieselbe Wirkung wie die bisherigen Anweisungen
  `ON DUPLICATE KEY UPDATE area_key=area_key` bzw. `WHERE sort_order<>…`, ohne Null-Schreibvorgänge über die Audit-Schicht.
- `OfferServiceCatalogService::schemaEnsure()` läuft je Verbindung (Request) einmal statt bei jedem Katalogaufruf
  (Angebots-PDF: bisher 14-mal `ALTER TABLE … MODIFY price_mode`). Das ENUM entspricht Migration 459 (produktiv geprüft);
  die bestehende Pflege bleibt erhalten (Test `offer_service_catalog_transaction_mariadb_test.php`), in Transaktionen
  weiterhin keine DDL. Eine ersatzlose Entfernung habe ich deshalb nicht umgesetzt.
- Nutzerentscheidung: Öffnen/Download eines nicht eingefrorenen Angebots (`TenantOfferPdfOutput::open()`) prüft nach dem
  Rendern Zugriff und gespeicherten Angebotsinhalt (wie im PDF-Stand, inkl. Kontaktfilter), nicht mehr den vollständigen
  Stand mit Design, Katalogen und Einstellungen. Geänderter Inhalt → wie bisher „Bitte erneut öffnen“. Freigabe, Versand,
  Kundenlink, interner Versand, Statuswechsel und Preiserhöhungs-Archiv nutzen unverändert `create()`.
- Nachweise lokal: `tests/offer_read_path_noop_writes_mariadb_test.php` (korrekter Stand: 0 statt 22 INSERT/22 UPDATE,
  `updated_at` unverändert; abweichender Stand: Regelstand identisch zum bisherigen Code; 14 Katalogaufrufe 6 statt 19
  ALTER mit gleichem Schema), `tests/tenant_offer_pdf_open_content_recheck_test.php`. 253 betroffene Tests (inkl. Router/
  Rechte/Monolith) nacheinander in Ausgangsstand und Arbeitskopie: identische Ergebnisse (62 bereits vorher rot).
- Server-Messung für Schritt 2 vor Upload nicht durchgeführt (automatische Sicherheitsprüfung lehnte das Laden nicht
  hochgeladenen Codes mit Schreibpfaden ab). Laufzeitgewinn von Schritt 2 ist daher ungemessen; Messung nach Upload.

## Weiterhin offen

- Rendern (mPDF) ca. 1,3 s – kein konkreter Ansatz.
- `tests/tenant_offer_workflow_mariadb_test.php` scheitert schon im Ausgangsstand bei „Calculation references“
  (Rechteentzug für Tarif 1 wird nicht abgelehnt; vermutlich wegen der geteilten Katalogtarife seit 09.11.2026 – ungeprüft).

## Upload und Rückweg

Manifest `_manual/angebots-pdf-mandantenweg-laufzeit-upload.json` (acht Dateien in einem Zug, keine Migration).
Sicherung: `../WeConnect-Sicherungen/20261130-angebots-pdf-laufzeit/`.
Nach Upload: Hash der acht Dateien prüfen, Angebot 855 öffnen, Fehlerlog prüfen.
