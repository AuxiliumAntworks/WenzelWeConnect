# Leistungskatalog im Angebot speichern (Laufzeiten, Zusatzleistungen, Zuschläge)

Nutzerauftrag 11.11.2026: „Die Katalogdaten (Laufzeiten) sollen sowieso im Angebot gespeichert werden. Beim Anlegen/Speichern übernehmen.“
Voraussetzung für das Preiserhöhungstool (`_docs/preiserhoehungstool-konzept.md`).

## Nutzerentscheidungen 11.11.2026

| Thema | Entscheidung |
| --- | --- |
| Umfang | gewählte Laufzeit (Titel, Beschreibung, Staffel) und weitere Laufzeiten mit Preisen; ebenso Zusatzleistungen und Zuschläge, die bisher live lesen |
| Zeitpunkt | beim Anlegen (alle Anlegewege) und beim Speichern, falls noch keine Kopie besteht |
| Art der Kopie | vollständiger Katalog; Empfängerland/Logistikgruppe/Stückgutbereich filtern weiterhin bei Anzeige und PDF |

## Umsetzung

- `App\Services\OfferServiceCatalogSnapshot`: `capture()` speichert alle Katalogzeilen (`OfferServiceCatalogService::centralServices(false)`,
  aktiv und inaktiv, alle Typen, unverändert) unter `data_json.service_catalog_snapshot` (`version`, `captured_at`, `services`).
  `services()`/`byId()` liefern die Kopie oder – ohne Kopie – unverändert den Live-Katalog.
- Die bisherigen Lesestellen verwenden diese Quelle: Laufzeit-Ausgabe (gewählte Laufzeit, Ersatz), Zusatzleistungen ohne Angebotskopie,
  Übernahme „Zusatzleistungen übernehmen“, Bearbeitungsmaske, weitere Laufzeiten (`OfferAdditionalTransitService::catalog`).
  Unverändert live bleiben: die Katalogauswahl „… aus dem Katalog“ im Editor (bewusst heutiger Katalog), die Referenzliste der
  Leistungsbearbeitung und der Zusatz „zzgl. <Titel>“ verknüpfter Leistungen.
- Erfassung: `OfferBlockInstanceService::create()` (alle Anlegewege), `OfferBlockEditSaveService` (vor allen Lesewegen, nur wenn keine
  Kopie besteht), `OfferBlockTemplateService::reloadInstanceFromCurrentLibrary()` („Bausteinstandard laden“).
- `OfferBlockDataService::instanceData()` gibt den Schlüssel weiter (bisher nur bekannte Schlüssel), damit Wenzel- und Mandanten-PDF
  (`TenantOfferPdfServiceResolution`) dieselbe Kopie verwenden.
- Kopien und Versionen übernehmen die Katalogkopie mit `data_json`.
- Größe: produktiver Katalog 11.11.2026 = 56 Leistungen, ca. 20 KB je Baustein; eine Abfrage beim Erfassen.

## Auswirkungen

- Änderungen unter Einstellungen → Leistungen wirken auf neue Bausteine und auf Bestandsbausteine bis zu deren nächstem Speichern.
  Danach bleibt der übernommene Stand. Aktualisieren: „Bausteinstandard laden“.
- Keine Migration, keine Änderung bestehender Daten beim Upload. Bestandsbausteine erhalten die Kopie erst beim nächsten Speichern.

## Prüfungen (lokal, Arbeitskopie)

- `php tests/offer_service_catalog_snapshot_test.php` – OK: gleiche Ausgabe wie live direkt nach der Übernahme (Laufzeit und
  Zusatzleistungen inkl. weiterer Laufzeiten), Katalogänderung wirkt nicht mehr auf Kopien, aber weiter auf Bestand ohne Kopie,
  Länder-/Frachtartfilter und inaktive Leistungen wie bisher, Übernahme aus Kopie, Katalogauswahl heute, Lesewege, Erfassungsstellen.
- 155 bestehende Tests zu Leistungen/Laufzeiten/Bausteinen im Ausgangsstand und neu einzeln ausgeführt: 105 bzw. 107 grün; Unterschiede nur
  bei den beiden neuen Tests; alle übrigen Fehlschläge identisch vorbestehend.
- Nicht geprüft: Bedienung im Browser (Darstellung unverändert, keine Oberflächenänderung), Zielsystem.

## Bereitstellung

Upload laut `_manual/leistungskatalog-im-angebot-upload.json`, keine Migration, keine Aktivierung.
Sicherung: `../WeConnect-Sicherungen/20261111-leistungskatalog-im-angebot/`.
