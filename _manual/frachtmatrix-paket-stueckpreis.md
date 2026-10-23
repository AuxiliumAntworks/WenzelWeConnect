# Paket-Stücktarif für komplett Österreich

Stand 20.10.2026: isoliert geprüft, sieben Laufzeitdateien im normalen Projektordner zum Nutzerupload bereitgestellt. Kein Agenten-Upload und keine produktive Abnahme des neuen Paketformats.

## Eingabe und bestätigter Umfang

Preisbasis **Paketpreise (PP)**, Lademittel **Paket**, Land **Österreich**. Der Betrag ist bearbeitbarer Quellinhalt, kein fest programmierter Tarif. Berechnung: Anzahl Pakete × 28,00 EUR; 3 Pakete ergeben 84,00 EUR.

```text
Anzahl	komplett Österreich
pro Paket	€ 28,00
```

TSV, Semikolon, Markdown, flache Chat-Zellfolge mit leeren Markdown-Tabellen, BOM/CRLF, Windows-1252 und geschützte Leerzeichen werden unterstützt. Ein einzelnes angehängtes „Preis“ ist zulässig; zusätzliche Bedingungen werden nicht aus der Preiszelle übernommen. Genau eine Preiszeile und eine Textzone; keine erfundenen Postleitzahlbereiche.

**Nutzerentscheidung 20.10.2026:** Maße und Gewicht über die vorhandenen Frachtfelder erfassen. Für das Beispiel Länge 262 cm, Breite 95,5 cm, Höhe 2 cm und Gewicht bis 15 kg dort eingeben. Die optionale Überschrift „Tarif für Pakete 262x95,5x2 cm – 15 KG“ wird erkannt, setzt aber keine Maße oder Gewichtsgrenzen. Die Vorschau weist bei dieser Überschrift auf die maßgeblichen Frachtfelder hin. Unbekannte Zusatzbedingungen im Titel werden nicht stillschweigend verworfen.

## Umsetzung

Der bestehende abgegrenzte Stückpreisparser unterstützt zusätzlich das Schema `parcel_country_unit`; das Bundschema `bundle_country` und seine Preisbasis FP bleiben erhalten. Paketquelle und PP werden zwingend zusammen geprüft, ebenso das passende Lademittel und Österreich. Bestehende Paket-Gewichts-/Ländertabellen behalten ihre bisherigen Wege.

Textzone, Zeilenname „pro Paket“, Preisbasis und unveränderter Betrag werden im bestehenden Import gespeichert. Angebotszeilen und Snapshot entstehen in derselben Transaktion; Snapshotfehler rollen den Import zurück. Keine neue Route, keine Fachlogik im Frontcontroller und keine Erweiterung eines Übergangs-Handlers.

KI-Zuordnung: `single_unit_price`, `per_package`, `single` mit belegter Quellzelle „pro Paket“ und Gebietszelle „komplett Österreich“. Die Überschrift bleibt außerhalb des Tarifbereichs ein Quellhinweis. Zellidentität, Geometrie, Beträge und Preisbasis werden weiter deterministisch geprüft. Individuelle KI-Anweisungen werden nicht überschrieben.

## Prüfungen

- Neun relevante ausgelieferte Dateien vor der Umsetzung und erneut vor Bereitstellung per SFTP ausschließlich gelesen und mit der lokalen Ausgangsbasis verglichen: identisch. Keine operativen Angebote geändert, keine Freigaben, kein Versand und kein externer KI-Aufruf.
- Parser-/KI-Prüfung der genannten Quellformate, Betrag 28,00, falsche Preisbasen/Länder/Lademittel, unzulässige Preise, zusätzliche Zeilen/Spalten, Bedingungen und Titelkonflikte; KI mit Regions- und Länderzuordnung sowie numerischer Titelzeile. Bundregression ebenfalls bestanden.
- Echte isolierte MariaDB über Unix-Socket, Netzwerk und Event-Scheduler aus: Import zweimal, Titelvariante, erneutes Laden, Preisbasis PP, manuelle Maße/Gewicht, Angebotszeile, Snapshot, PDF-Daten, Aktualisieren/Ersetzen, Bearbeiten auf 11,50, Mengenweg 3 × 28,00 = 84,00, unveränderte fremde Angebote/Bausteine und Rollback bei künstlichem Snapshotfehler. Je Test zufällige synthetische Datenbank, anschließend gelöscht. Vorhandene Preisbasis-Migration 431 ist Bestandteil des Testschemas; keine neue Migration im Paket.
- 13 gezielte Regressionen bestanden: Bund, neues Paketformat, KI-Basis/flexible Formate, Einzelpreis, Importauswahl, bisherige Einzonen-Pakete, Palettenstaffeln, Importpflichtfelder, PDF-Renderer, Zeilenbezeichnung, Preisvorschau und KI-Rücksprung.
- Paketmatrix und Importvorschau lokal bei 1440 und 390 px angesehen; gemeinsamer Kopf-Rücksprung über `page_back_action()` vorhanden. Nur fachliche Paket-/Textzonenzuordnung und Vorschautext ergänzt; keine CSS-/JS- oder Layoutänderung. Bestehende mobile Tabellenüberbreite und Überdeckung durch die feststehende erste Spalte bleiben gemäß Nutzerentscheidung zum Layout bestehen. Keine fehlerfreie mobile Gesamtabnahme behauptet.
- mPDF-Matrix und SimplePdf-Tabellenprobe gerendert und visuell geprüft: Paket, pro Paket, komplett Österreich, 28,00 und rechtsbündige letzte Preis-/Überschriftspalte. Bestehende Renderer unverändert; keine vollständige Jahres-/Tagesofferte geprüft. Bestehende PHP-8.5-Deprecation in SimplePdf unverändert.
- PHP-Syntax des endgültigen Pakets geprüft; Grafikprüfung Exit 0, 468 bestehende projektweite Hinweise. Externes KI-Bildlesen und produktive Zielsystemabnahme offen.

Arbeitskopie/Nachweise: `/private/tmp/weconnect-parcel-country-20261020`. Tests: `tests/freight_matrix_parcel_country_test.php`, `tests/offer_freight_parcel_country_test.php`, `tests/freight_matrix_parcel_country_pdf_test.php`; Browser-Router `tests/support/freight_matrix_parcel_country_router.php` nur mit synthetischen Daten verwenden.

## Upload und Rückweg

Sieben Laufzeitdateien laut `frachtmatrix-paket-stueckpreis-upload.json`. **Zuerst `app/Services/FreightMatrixBundleParser.php`, anschließend die übrigen sechs Dateien als zusammengehöriges Paket hochladen.** Die gemeinsame Klasse liefert die von den anderen Dateien verwendeten Schemakonstanten. Keine neue Migration, Einstellung, Abhängigkeit oder Asset-Version. Die zentralen Parser-/Auswahldateien aus dem bereits ausgelieferten Bundpaket bleiben unverändert und sind nicht erneut erforderlich. Dieses Paket aktualisiert sieben gemeinsame Dateien des früheren Bundpakets; dessen alte Prüfsummen beschreiben den damaligen Stand.

Tests, Vorlage und Dokumentation gehören zum Auftrag, benötigen keinen Runtime-Upload. Den Upload startet der Nutzer. Kein allgemeiner Ordnerupload, der parallele Änderungen mitnehmen könnte. Nach vollständigem Upload anhand einer ausdrücklich freigegebenen Testmatrix tatsächlichen Import, Preisbasis, Speichern/Neuladen und PDF im Zielsystem abnehmen; keine produktiven Wegwerftests.

Rückweg: die sieben vor dem Upload gesicherten Dateiversionen zusammen wiederherstellen, kein Datenbank-Restore. Bereits gespeicherte Paketpreise nutzen das vorhandene Speicherformat und bleiben erhalten. Vor Upload nach längerer Wartezeit Projekt-/Serverstand erneut abgleichen.

## Performance und Sicherheit / NIS2

Erkennung weiterhin auf die ersten 30 Zeilen begrenzt, neue Quelltabelle höchstens 1 MiB, eine Zone und eine Preiszeile. Parser/KI-Validierung ohne zusätzliche Datenbank-, Datei- oder Netzwerkanfragen. Speicherung verwendet bestehende mengenbegrenzte Wege und Transaktionen; kein neuer Cache und keine neue Schemaprüfung. Keine allgemeine Performanceverbesserung behauptet.

Bestehende aktuelle Konto-, Sysadmin-, Mandanten-, Geräte- und CSRF-Prüfungen unverändert. Keine neue Rolle oder Zugriffsroute. Werte werden weiter gebunden gespeichert und in Views escaped. Regressionen prüfen Quellintegrität, Preisgrenzen, Fremddatenerhalt und atomaren Rollback. Keine neue vollständige Rollenabnahme. NIS2-relevante Wartungs-/Integritätsmaßnahmen und Rückweg im Auftragsumfang dokumentiert; rechtliche/betriebliche Einordnung und am selben Tag geprüfte offizielle Grundlagen siehe `frachtmatrix-bund.md` und `07-sicherheit-und-notfall.md`. Keine NIS2-Konformitätsbehauptung.
