# Adresskarten: Angebots-PDF und Zuordnung mit Mandantendateien

Stand 20.10.2026: **Beide Laufzeitdateien inzwischen serverseitig identisch bestätigt (07:13:36 UTC). Keine neue Route, Oberfläche, Migration oder Aktivierung durch den Agenten. Produktive Fach-/PDF-Abnahme des neuen Kartenwegs weiterhin offen.**

## Serverreferenz und Umfang

Betroffene ausgelieferte Dateien ausschließlich lesend vor Entwicklung und vor Bereitstellung verglichen; letzter Abgleich 2026-10-20T06:47:14+00:00. Ausgangsdateien entsprechen dem Projektstand. Das vorausgehende sechsdateilige Schreibpaket einschließlich `TenantAddressMapFiles` und der Audit-ID-Korrektur ist inzwischen auf dem Server bestätigt. Das belegt den Upload, keine Migration, Bestandszuordnung, Aktivierung oder Schreibabnahme. Der letzte gesonderte Datenbefund vom 20.10. um 06:12:02 UTC zeigte noch keine Eigentümerspalte; in diesem Paket wurde das produktive Schema nicht erneut abgefragt oder verändert.

`TenantOfferPdfMaps` verwendet für interne, Kooperations- und öffentliche Angebotsaufnahmen den gemeinsamen `TenantAddressMapFiles`-Leser. Alte flache Namen und neue `tenants/<Mandant>/<Name>.png` funktionieren mit demselben berechtigten Kartendatensatz. Fremder Mandantenpfad, nicht zugeordnetes/fremdes Kartenobjekt, falscher Angebotskunde, Traversal und Symlinks werden abgewiesen. Bestehende PNG-, Dimensions-, Einzeldatei-, Gesamtgrößen- und Mengengrenzen bleiben erhalten; ebenso Reihenfolge, Titel, vollständige normalisierte Adresszeilen und Ausgabevertrag ohne internen Dateinamen.

Die einzige Kartenabfrage verwendet `LOCK IN SHARE MODE`. Der aufrufende PDF-Vorbereitungsdienst hält seine bestehende lesende Transaktion bis zum Ende der Aufnahme. Der Writer kann die Karte deshalb während des Bildlesens nicht ersetzen und anschließend das benötigte alte Bild entfernen. Interne und öffentliche Aufnahme wurden mit konkurrierender zweiter Verbindung geprüft. Die Sperre endet mit der Transaktion, vor der anschließenden PDF-Erzeugung; keine Kachelanfrage während einer Sperre. Bei Lock-Timeout/Deadlock schlägt die Aufnahme vollständig fehl, ohne halbes PDF oder Schreibaktion. In-flight-Rechte werden wie bisher in der gemeinsamen Momentaufnahme gelesen; folgende Abrufe sehen den Entzug.

`TenantOfferAddressMaps` prüft die Existenz und reguläre Dateiidentität über denselben Mandantendateispeicher. **Beim Zuordnen werden keine vollständigen Bildbytes geladen.** Der bereits gesperrte Kartendatensatz bindet den Namen. Fehlende Datei bricht atomar ab; Entfernen funktioniert weiterhin auch bei fehlendem/ungültigem Bild, sofern die sonstigen bestehenden Regeln erfüllt sind. Der optionale dritte Konstruktorparameter erlaubt einen expliziten Dateispeicher in isolierten Tests; der normale Controller verwendet weiterhin den Projektspeicher.

Bestehende Angebotsbearbeitungs- und Kundenleserechte, aktuelle Konten/Globale-Sysadmin-Prüfung, historische Entfernen-Semantik, Status-/Versandsperren, CSRF-/Kontextgrenzen im Controller, atomarer Audit und tatsächlicher Akteur bleiben erhalten. Kein neues eigenes Kartenrecht für diese Angebotszuordnung. Beim Kooperations-PDF bleibt die bestehende Ausnahme ohne zusätzliches Dokument-Datenrecht erhalten; öffentliche Links bleiben an Token, Host und Angebotsmandant gebunden. Keine neue Zugriffsregel, Rollenbelegung oder technische Freigabe.

## Prüfungen und PDF-Vergleich

42 MariaDB-Fälle für PDF-Dateiaufnahme und 45 für Angebotszuordnung bestanden, zusätzlich 16 bestehende Controllerfälle und die vorhandene Suite `tenant_offer_pdf_map_pages_test.php` einschließlich ihrer Dokumentgrundlage. Sieben PHP-Syntaxprüfungen. Eigene markierte MariaDB 10.11 am lokalen Unix-Socket, keine Netzwerklistener/Events, ausschließlich synthetische Daten. Keine operative Karte, Zuordnung, Mail oder öffentliche Freigabe verändert. Private Kopie der PDF-Abhängigkeiten und Schriftdateien; keine mPDF-Caches im uploadfähigen Projekt.

Abgedeckt: Inhaltsparität alte/neue Datei, Rohdaten/125 Zeilen, aktuelle Aktions-/Datenrechte, Sysadmin ohne Mitgliedschaft/Grants und mit persönlichem Verbot, Kontosperre/Rollenentzug, Betriebsfreigabe, Mandant/Kunde, öffentlicher Host/Token/Widerruf, fehlende Beziehungen, manipulierte Daten/Bilder, Dateipfade/Symlinks, Dimensionsgrenze, unveränderte 100-Karten-Grenze, konkurrierender Schreibzugriff, Folgeabruf nach Commit, Auditfehler, erhaltene Zuordnung bei Abbruch und Entfernen bei ungültiger Datei.

Die tatsächlich erfassten Vorher-/Nachher-Kartendaten wurden durch `TenantOfferPdfMapPages` und den unveränderten gemeinsamen `AddressMapPdfService::write()` gerendert: 125 Adressen auf vier Seiten. Alle vier Seiten visuell geprüft, alle 125 Zeilen im PDF-Text nachgewiesen; gerenderte PNGs und extrahierter Text sind vor/nach identisch. Vorhandene Titel-/Kundenzeile, Kartenbreite, Farben, Tabelle und Fortsetzungsseiten erhalten. Keine PDF-View, Schrift, Geometrie, Preis-/Tarifausrichtung oder Webansicht bearbeitet; keine neue Desktop-/Mobil-Abnahme behauptet. Testbild schematisch, ohne externe Kachel- oder Geocodingaufrufe.

**Offene Bestandsprüfung:** `tenant_offer_pdf_map_parity_test.php custom long` scheitert bereits mit dem unveränderten alten `TenantOfferPdfMaps` vor der Kartenprüfung an `Page/font settings differ from existing path`. Die vorhandene Layoutstruktur enthält zusätzlich `cover_layout`, `pdf_template_kind`, `block_lines_subheadings_only`, `block_lines_all` und `line_styles`; die gemeinsam vorhandenen Einstellungswerte sind gleich. Die Suite verlangt noch vollständige Array-Gleichheit mit der älteren Struktur. Test und Produktlayout nicht nebenbei geändert. Baseline-Fehler/Diagnose sind abgelegt; die vollständige Angebots-PDF-Vergleichssuite bleibt vor Angebotsaktivierung zu aktualisieren und erneut abzunehmen. Die neue gezielte Kartenprüfung ersetzt diesen ausstehenden Gesamtnachweis nicht.

## Aufwand und Grenzen

Vergleich gegen die unmittelbar vorherigen Serverklassen, unter gleichen lokalen Bedingungen mit identischen synthetischen Bildern und 125 Zeilen je Karte. Einzelmessungen dienen der Aufwandkontrolle, keine Produktionslast- oder Beschleunigungszusage. `baseline` bezeichnet den bisherigen Mandantendienst, `current` diesen Nachtrag.

PDF-Aufnahme:

| Stand | Karten | SQL-Abfragen | ms | zusätzliche PHP-Spitze (Bytes) |
| --- | ---: | ---: | ---: | ---: |
| baseline | 1 | 7 | 3.23 | 486304 |
| current | 1 | 7 | 2.718 | 486256 |
| baseline | 100 | 7 | 52.25 | 18363840 |
| current | 100 | 7 | 43.174 | 18363200 |

Sieben Abfragen bei einer und 100 Karten; kein neues N+1. Bildzugriffe und Datenvolumen wachsen mit der bereits begrenzten Kartenanzahl. EXPLAIN der begrenzten Zuordnungsabfrage nutzt `offer_address_maps.PRIMARY` über `offer_id` (`ref`) und die Karten-ID (`eq_ref`, eine Zeile); bestehende Sortierung über `created_at,map_id` bleibt mit Filesort. Keine neue Indexmigration; aktuelle Produktionspläne/Last vor Aktivierung gesondert prüfen. Neue gemeinsame Sperre kann parallele Bearbeitung verzögern; Aufnahme enthält ausschließlich erforderliche lokale Dateiarbeit, PDF-Rendering folgt nach Commit.

Zuordnung, einschließlich bestehender Berechtigungs-/Auditabfragen:

| Stand | Bildgröße (Bytes) | SQL-Abfragen | ms | zusätzliche PHP-Spitze (Bytes) |
| --- | ---: | ---: | ---: | ---: |
| baseline | 68 | 22 | 5.164 | 103880 |
| current | 68 | 22 | 5.143 | 103744 |
| baseline | 2097152 | 22 | 4.802 | 103936 |
| current | 2097152 | 22 | 4.286 | 103744 |

Die metadatenbasierte Prüfung bleibt bei 22 Abfragen und lädt auch das 2-MiB-Testbild nicht vollständig. Keine Schemaabfrage in einer Datensatzschleife und kein requestübergreifender Rechte-/Dateicache eingeführt. Unveränderte Schemahilfen nutzen weiterhin `DatabaseSchema`.

## Upload und Rückweg

[Uploadmanifest](adresskarten-angebots-pdf-upload.json):

1. `app/Tenancy/TenantOfferPdfMaps.php`
2. `app/Tenancy/TenantOfferAddressMaps.php`

Voraussetzung: bereits serverseitig bestätigter `app/Tenancy/TenantAddressMapFiles.php` aus dem Schreibpaket. Die neuen Hashes dieser beiden Dateien ersetzen ihre Stände in früheren Paketmanifesten. Nutzer führt den Upload aus; dieser Nachtrag enthält keine Migration und aktiviert keinen Pfad. Vor späterem Betrieb bleiben Migrationen 461/462, aktuelle Bestandszuordnung und alle übrigen Aktivierungsvoraussetzungen des Schreibpakets erforderlich.

Vor produktiver Nutzung neuer Mandantendateien kann auf die gesicherten Vorgängerdateien zurückgegangen werden; unbenutzte additive Klassen/Tabellen erhalten. Sobald neue Pfade produktiv referenziert werden, darf kein Rückfall auf ausschließlich flache Leser erfolgen. Keine Dateien, Belege oder Mandantenzuordnungen löschen, kein pauschaler Datenbank-Restore. Karten-/Angebotsdaten werden durch den Upload nicht verändert.

## Noch offen und Abschlusskriterien

- Lead-PDFs, alter Angebots-PDF-Weg und eigenständiger Karten-PDF-Export einschließlich richtigem Mandantenbriefpapier müssen neue Dateien kompatibel lesen; danach auch den vollständigen Renderer-/Schreibverbund prüfen.
- Eigene Kartenrechte in bestehender Administration, konkret bestätigte Wenzel-Erstbelegung, vollständige Controller-/Seiten-/JavaScript-Anbindung, bestätigter Altformularvergleich und bei Bedarf geklärter Übergang alter Löschformulare.
- Gezielte Migrationen 461/462, aktuelle Bestandsübernahme und explizite Betriebsfreigaben; vollständig ausgelieferte Desktop-/Mobil-/PDF-Prüfung und konkret freigegebene synthetische produktive Schreibabnahme.
- Vollständiger Angebots-Dokumentseitenanschluss und separate Angebotsaktivierung; oben belegte alte Gesamttest-Erwartung vorher klären. Keine zusätzlichen Testmails (3/3 bereits ausgeschöpft).

Sicherheits-/Betriebsnachweise: aktuelle Autorität, gebundene öffentliche Links, Mandantentrennung, begrenzter Dateizugriff, konsistente Aufnahme und atomare Zuordnung bleiben wirksam. Keine neuen externen URLs, Abhängigkeiten, Authentifizierungs- oder Meldeprozesse. Bestehende NIS2-Einordnung und Notfallzuständigkeiten aus `07-sicherheit-und-notfall.md` gelten unverändert; keine Konformitätsbehauptung.

Nachweise: `../_docs/mandantenfaehigkeit/adresskarten-angebots-pdf-2026-10-20/`. Isolierte Arbeitskopie und Baselines: `/private/tmp/weconnect-address-map-pdf-20261020/`.
