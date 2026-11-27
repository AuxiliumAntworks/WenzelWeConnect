# Frachtmatrix vollständig angebotsgebunden

Stand: 23.11.2026 – Status: **lokal geprüft, im Projektordner bereitgestellt, nicht hochgeladen, nicht produktiv abgenommen**

## Nutzerauftrag und Entscheidungen (23.11.2026)

- Frachtmatrix inklusive Zonen, PLZ, Zeilen, Preise und Paketversand-Kennzeichen wird **nur im jeweiligen Angebot/Baustein** gespeichert. Zentrale Zonenmodelle haben durch den Import keine Bedeutung mehr. Gilt für **alle Mandanten**.
- Neue Matrix nur per **Import** oder über die bestehenden **Kopierwege** (Angebot duplizieren, Preiserhöhung mit Kopie, Leistungsgruppe über Schreibtisch kopieren, Logistik wiederverwenden); jeder Kopierweg legt eine eigene Matrix an. Keine neue Oberfläche.
- Der Import liest und schreibt keine Zonenmodelle und keine Länderzonen mehr; Zonen ohne PLZ in der Datei bleiben ohne PLZ.
- Entfallen: Zonenmodell-Seiten (`/system/settings/zone-models`, `/system/settings/zone-model-import`) samt Menüeintrag, „PLZ aus Zonenmodell übernehmen“ und Zonenmodell-Übersicht im Frachtbaustein (Sysadmin), die Editor-Aktionen „In allgemeine Matrix übernehmen“, „Als neue allgemeine Matrix speichern“, „Matrix-Basis: Zonenmodell“, die bereits ausgeblendeten Wege „Matrix einfügen“ und „Matrix über Frachtdaten suchen“, die Standard-Matrix in der Baustein-Bibliothek, in der Preiswartung der Teil „Tarifmatrix-Preise“ samt Matrix-Auswahl.
- „Leere Frachtmatrix herunterladen“ bleibt lesend (aus den vorhandenen, nicht mehr gepflegten Zonenmodellen), bis neue Frachttabellen-Vorlagen kommen (eigenes späteres Arbeitspaket).
- Tabellen und Daten der Zonenmodelle (Produktion: 93) und der bisherigen zentralen Matrizen bleiben als Altbestand unverändert.
- Bestand: jede Angebotsmatrix erhält eine eigene Kopie. Maßgeblich sind die Preise im PDF. Angebot 166 (versendetes PDF ohne Matrix) bleibt unverändert.

## Ist-Befund (nur lesend, 23.11.2026)

- PDF liest Preise aus dem Angebots-Abbild `offer_freight_matrices/_rows/_cells`, Rückfall `offer_freight_tariff_lines`; die Bearbeitungsmaske zeigt die Preise aus `offer_freight_tariff_lines`. Beide sind in Produktion identisch (0 Abweichungen); die zentralen Matrixpreise waren nur Vorlage und nirgends sichtbar.
- Duplizieren und die übrigen Kopierwege übernahmen bisher die Matrix-ID → in Produktion 12 Matrizen von mehreren Angeboten gemeinsam genutzt.
- Abgleich mit 20 archivierten PDFs: alle versendeten PDFs mit Matrix = Abbild.

## Umsetzung

**Migration 538 (Schema, additiv):** `freight_tariff_sets.owner_offer_id`, `owner_block_instance_id`, `source_offer_matrix_id`, `migrated_from_tariff_set_id`, `zone_model_name`, `zone_model_sender_location`, `is_parcel_shipping`; `freight_tariff_zones.migrated_from_zone_id`; `freight_tariff_price_rows.source_offer_matrix_row_id`, `migrated_from_price_row_id`.

**Migration 539 (Bestand, wiederholbar):** je Angebots-Abbild eine eigene Matrix (alle Zonen der bisherigen Matrix, Zeilen mit Bezeichnung/Sortierung/Hinweis der bisherigen Matrixzeile, Preise aus dem Abbild, PLZ aus der bisherigen Matrixzone bzw. wie bisher im PDF aus dem Zonenmodell); Umstellung der Verweise in Preiszeilen, Abbild, Zonenaufschlägen, Bausteindaten (`freight_tariff_set_id`, nur dieser Wert) und Mandantenzuordnung; Bausteine ohne eigenes Abbild (Produktion: nur deaktivierte) erhalten eine unveränderte Kopie. Bisherige Matrizen, Zonenmodelle, Preise, Bezeichnungen, PDF-Inhalte und Archive bleiben unverändert.

**Code:** `App\Services\FreightMatrixOwnership` (Eigentum, Kopie, Ablösen nach Kopierwegen, Schreibschutz fremder Matrizen, PLZ aus dem Import); Import ohne Zonenmodell/Länderzonen; Kopierwege rufen `detachCopiedOffer()`; Editor (Anzeigen und Speichern) nur für die Matrix des eigenen Bausteins (fremde Matrix: HTTP 403); PDF/Stückgut-Logik lesen Zonenmodell-Name/PLZ/Paketversand an der Matrix, für Altbestand ohne Eigentum wie bisher.

## Prüfung (lokal)

- Migration 538/539 gegen die gesicherten Produktivdaten (lokale isolierte MariaDB): PDF-Stand 259/259 Bausteine und Bearbeitungsmaske 259/259 vorher = nachher (echter Code); bisherige Matrizen/Zonenmodelle 0 Datensätze verändert; Bausteintexte nur die Matrixnummer geändert; zweiter Lauf ohne Änderung; Laufzeit ca. 1 s.
- `tests/freight_matrix_ownership_mariadb_test.php` (AuditedPDO, native Prepares, Produktiv-sql_mode): Eigentum, Kopie inkl. aller Verweise, Quelle unverändert, Wiederholung, Altbestand, Mandant, Schreibschutz, PLZ aus Import.
- Bestandstests: Ausgangsstand und neuer Stand verglichen; angepasst wurden nur Tests, die die entfernten Funktionen bzw. das frühere Anlegen zentraler Zonenmodelle prüften. Details im Abschlussbericht des Arbeitspakets.
- Oberfläche: Preiswartung und Hinweisseite Desktop/Mobil per Screenshot geprüft; übrige Änderungen sind reine Entfernungen vollständiger Felder/Bereiche.

## Rückweg

Sicherung: `../WeConnect-Sicherungen/20261123-frachtmatrix-angebot/` (außerhalb des Projektordners; `dateien-vor-upload/` = Serverstand per Hash, `db-vor-migration/`, SHA-256, Anleitung). Rückweg = vorherige Dateien hochladen; die Datenbank kann migriert bleiben – lokal belegt: der bisherige Code zeigt auf den migrierten Daten PDF und Bearbeitungsmaske bei 259/259 Bausteinen unverändert. Einzelne Verweise ließen sich über die Herkunftsspalten `migrated_from_*`/`source_offer_matrix_*` per neuer nummerierter Migration zurückstellen; bisherige Matrizen sind unverändert vorhanden.

## Offene Punkte

- Neue Frachttabellen-Vorlagen zum Download, die der Import erkennt (eigenes Arbeitspaket, Anforderungen offen).
- Nach der Ausführung lesend prüfen, dass keine Preiszeilen mehr auf Matrizen ohne Eigentum verweisen (lokal mit dem Datenstand vom 23.11.2026: 0).
- Preiswartung Desktop: nach Wegfall „Matrix optional“ steht „Land optional“ allein in der Zeile (Lücke rechts) – Layoutentscheidung beim Nutzer offen.
- Produktive Abnahme nach Upload und Migration.
