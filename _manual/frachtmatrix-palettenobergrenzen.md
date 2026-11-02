# Matriximport: Preise je Palette bis 15 / bis 33 Paletten

28.10.2026: lokal geprüft und im normalen Projektordner bereitgestellt. Kein Upload und keine produktive Änderung durch den Agenten.

## Belegter Ausgangsstand

Betroffen: Angebot 800, Baustein 11167 (`freight.table`, Katalog 3). Originaleingabe aus dem offenen Browserformular ausgelesen: eine Zone mit `1xxx-9xxx`, `bis 15 Paletten` = 167,81 und `Bis 33 Paletten` = 341,41. Preisbasis FP/Palettenpreise. Nutzer hat ausdrücklich bestätigt: beide Werte sind Preise je Palette.

Acht relevante Serverquelldateien ausschließlich lesend erfasst und mit dem lokalen Stand identisch verglichen. Mit der Originaleingabe genau diesen Parserstand ausgeführt: irrtümliche Erkennung als `parcel_weight_zones`, Ablehnung als Paket-/Gewichtsstaffel; keine Preiszeilen erkannt. Die bisherige Palettenstaffelerkennung akzeptierte „Pal.“ und nur Sendungspreise mit Textregionen, nicht die ausgeschriebene PLZ-Staffel. Produktiv hatte der betroffene Baustein zum Prüfzeitpunkt null Matrixzeilen. Kein erneuter produktiver Import als Test.

Produktives ENUM für `freight_tariff_sets.tariff_basis`: `PAL`, `LDM`, `KG`, `custom`; Preisbasis-Spalte vorhanden. Alle drei final betroffenen Serverdateien vor Übergabe erneut lesend mit der Ausgangsbasis verglichen. Benötigte Bestands-Zonentabellen sind vorhanden.

## Änderung

- Vorhandenen Palettenstaffelparser um „Palette“/„Paletten“ und vollständig geprüfte PLZ-Zeilen erweitert. Neuer interner Formatname `pallet_tier_postal_zones` verwendet den bestehenden postalischen Zonenmodellweg.
- Explizite Palettenpreise unverändert erhalten, keine Multiplikation oder Division durch 15/33 und keine Umdeutung in Sendungspauschalen. Bestehende kanonische Zeilenbeschriftung „bis 15 Pal.“ / „bis 33 Pal.“ und Mengenobergrenzen bleiben erhalten. 1xxx–9xxx wird über die bestehende PLZ-Logik zu 1000–9999.
- Speicherweg erhält Staffelbeschriftung und verwendet für dieses neue Format den zulässigen Matrixtyp `custom`; EUP bleibt separat als Lademittel erhalten, FP als Importpreisbasis.
- Angebotssnapshot wird im selben Importvorgang vor dem Commit verbindlich gespeichert. Bei Snapshotfehler vollständiger Rollback.
- Bestehende Textzonen/Sendungsgesamtpreise, Schema- und Berechtigungsprüfungen, Angebotskontext, CSRF, Bearbeitungssperren und Auditwege bleiben erhalten. Keine Änderungen an Views, CSS, JS, PDF-Renderern, Navigation oder Layout.

## Prüfungen und Grenzen

- Neuer Parsertest: Originaltext, acht Textformate, Preise, Obergrenzen, PLZ-Zuordnung, zwei Zonen; ungültige Preise, doppelte/fallende Grenzen, fehlende/fehlerhafte PLZ, überzählige Zellen und unpassende Preisbasen abgewiesen.
- Eigene netzwerklose MariaDB, synthetische Daten, produktives ENUM unverändert, echtes AuditedPDO mit versetzten Audit-IDs: Import/Wiederholungsimport, Speicherung/Neuladen, FP/EUP, PLZ, Snapshot und PDF-Daten/HTML, Preisbearbeitung, Kopieren, Schutz anderer Angebote/Bausteine, bestehender Schutz gegen Umrechnen/Neunummerieren der Obergrenzen und provozierter Snapshot-Rollback bestanden.
- Bestehende Parserregressionen für Sendungspreis-Staffeln, Einzelpreise, Preisbasisauswahl, Paletten/Maut, Gewicht/PLZ, Europaletten, LDM, Bestimmungsland und Bund bestanden. LDM-Test benötigt wegen einer bereits vorhandenen fehlenden manuellen Klasseneinbindung einen ergänzenden Autoloader; kein Laufzeitfehler dieses Pakets.
- Bestehende Sendungspreis-Speicher-/Angebotstests mit 54 Preisen, Textzonen, Kopieren, Bearbeiten und Rollback bestanden. Alte Testkopien mussten ausschließlich für den lokalen Socket und die bereits bestehende Migration 431 angepasst werden. Erste fehlgeschlagene Testläufe und abschließende erfolgreiche Wiederholungen sind getrennt im Nachweis enthalten.
- Drei Laufzeitdateien und neue Tests syntaktisch geprüft. Keine zusätzliche externe Anfrage, keine neue Schemaprüfung oder neue SQL-Abfrage im bisherigen erfolgreichen Importablauf. Keine behauptete Laufzeitverbesserung; keine Lastmessung.
- Keine Änderungen am Layout; gemeinsame Matrix-/PDF-Darstellung wird unverändert weiterverwendet. PDF-Inhalte/HTML geprüft, keine neue visuelle Desktop-/Mobil- oder vollständige PDF-Abnahme. Kein produktiver Schreibtest, keine Mail, kein Freigabe-/Statuswechsel. KI-Erkennung ist nicht Teil dieser Korrektur: den Button „Matrix importieren“ verwenden.
- Sicherheitsmaßnahmen im Umfang: strikte Staffel-/Preis-/PLZ-Validierung und atomare Speicherung, bestehender Zugriffsschutz erhalten, keine neuen Abhängigkeiten oder Secrets. Organisatorische Pflichten werden nicht durch diese Korrektur abgenommen; keine NIS2-Konformitätsbehauptung.

Nachweise: `nachweise/frachtmatrix-palettenobergrenzen-20261028/`.

## Nutzerupload

[Uploadmanifest](frachtmatrix-palettenobergrenzen-upload.json). Drei Dateien am bestehenden Pfad, in dieser Reihenfolge:

1. `app/Services/OfferFreightSaveService.php`
2. `app/Services/FreightMatrixImportService.php`
3. `app/Services/FreightMatrixPalletTierParser.php`

Keine Migration, Einstellung oder zusätzliche Aktivierung erforderlich. Die ersten beiden Dateien enthalten bereits vorhandene, serverseitig belegte Vorarbeiten; diese wurden erhalten. Nicht den ganzen Projektordner hochladen. Tests und Nachweise nicht auf den Webserver laden.

Danach im betroffenen Formular Preisbasis „Palettenpreise“ beibehalten und die unveränderte Tabelle über „Matrix importieren“ erneut importieren. Offene produktive Abnahme: zwei Zeilen mit Obergrenzen 15/33, Preisen 167,81/341,41 je Palette und Zone 1000–9999; Speichern/Neuladen sowie Angebots-PDF. Bis dahin keine produktive Fertigmeldung.

Rückweg: drei zuvor gesicherte Laufzeitdateien gemeinsam zurücknehmen. Gespeicherte Matrizen verwenden nur bestehende Spalten/Typen und Beschriftungen; keine Datenbank oder Angebotsdaten zurückspielen.
