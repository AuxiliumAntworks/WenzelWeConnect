# Paket-Zusatzleistungen als Teilbereich von Stückgut

Stand: 13.10.2026. Nutzerentscheidung: Paket bleibt Teilbereich von Stückgut; im Paketbereich erscheinen nur ausdrücklich für Paket zugeordnete Zusatzleistungen.

## Bedienung

Unter `/system/settings/services` eine Leistung bearbeiten oder anlegen: Typkategorie **Zusatzleistung**, Frachtart **Stückgut**, anschließend **Teilbereich Stückgut** wählen:

- **Stückgut ohne Paket**: bisherige Leistungen und Vorgabe für neue Einträge; nicht im Paketkatalog.
- **Nur Paket**: ausschließlich im Paketkontext von Stückgut.
- **Stückgut einschließlich Paket**: ausdrückliche Freigabe für beide Teilbereiche.

Preislogik, Länder, Sparten, Aktivstatus und andere ausgewählte Frachtarten bleiben erhalten. Die Teilbereichsregel verändert keine Laufzeiten. Eine Auswahl „Nur Paket“ oder „einschließlich Paket“ erfordert Zusatzleistung und Stückgut. Bestehende Einträge, einschließlich Inselzuschlag, werden nicht automatisch neu zugeordnet: die fachlich gewünschten Paketleistungen nach Bereitstellung ausdrücklich pflegen.

Die Liste zeigt die Zuordnung als zusätzlichen Badge im vorhandenen Stil. Es gibt keine neue Frachtart und keine neue Sparte Paket.

## Angebotskontext und Bestand

`OfferServicePieceGoodsScope` bestimmt die Teilbereiche anhand der Frachtmatrizen derselben Logistik-/Leistungsgruppe: Paket-Ländertabelle (`PARCEL_COUNTRIES`), Lademittel `PK` oder als Paketversand markiertes Zonenmodell. Gespeicherte Matrizen haben Vorrang vor dem ausgewählten Katalogtarif. Aktive Frachtzeilen bzw. der gewählte Tarif begrenzen die Auswertung, sodass ersetzte Imports nicht zusätzlich gelten. Gruppen und Angebote werden nicht vermischt. Bei mehreren tatsächlich zugeordneten Matrizen gelten die jeweils vorhandenen Teilbereiche. Ohne Paketkennzeichnung bleibt Stückgut ohne Paket maßgeblich.

Die neue Eigenschaft wird ausschließlich im zentralen Katalog gespeichert. Bereits übernommene Angebotskopien werden weder umgeschrieben noch nach der aktuellen Katalogzuordnung ausgeblendet. Die bisherigen Länder-/Frachtartfilter der Kopien bleiben bestehen. Neue Übernahmen und die bestehende Live-Katalogdarstellung verwenden die Teilbereichsfilterung. Dadurch kann ein noch nicht übernommener Paketkatalog nach Aktivierung leer sein, solange keine Leistungen ausdrücklich zugeordnet wurden. Archivdateien, versandte PDFs, Versand, Freigaben und öffentliche Links werden nicht geändert.

Alte offene Einstellungsformulare ohne neues Feld bewahren die inzwischen gespeicherte Zuordnung. Neue Werte sind serverseitig auf die drei zulässigen Angaben begrenzt. Der Speichervorgang prüft `offers.services` erneut innerhalb der Transaktion; die bestehende Authentifizierung, CSRF, Rollenansicht und gemeinsame Berechtigungsinfrastruktur bleiben erhalten. Die vorhandene DB-Mutationsprotokollierung bleibt zuständig; es wird kein neuer externer Dienst eingeführt.

## Upload und Aktivierung

Status: **isoliert lokal umgesetzt und geprüft; im normalen Projektordner für den Nutzerupload bereitgestellt. Noch nicht hochgeladen, migriert oder produktiv abgenommen.**

Nach ausdrücklicher Nutzerfreigabe am 13.10.2026 ausschließlich lesend per SSH abgeglichen: die vier geänderten bestehenden Laufzeitdateien sowie acht direkt beteiligte Kontext-/Berechtigungsdateien stimmen bytegenau mit dem Ausgangsstand überein. Neue Dienstdatei und Migrationsnummer 411 sind serverseitig noch nicht vorhanden. Lokale Ausgangsdateien vor Übernahme erneut verglichen; parallele Changelog-Ergänzungen erhalten. Kein Upload, keine produktive Migration und keine produktive Datenänderung.

Das Laufzeitpaket umfasst genau sechs Dateien; Prüfsummen stehen im [Uploadmanifest](zusatzleistungen-paket-upload.json):

1. `_database/migrations/411_offer_service_piece_goods_scope.sql`
2. `app/Services/OfferServicePieceGoodsScope.php`
3. `app/Services/OfferServiceCatalogService.php`
4. `app/Services/OfferServiceOptionsService.php`
5. `app/Services/OfferServicesSettingsService.php`
6. `app/Views/settings/services.php`

Der Nutzer startet den Upload selbst. Zuerst neuen Service, Migration und Einstellungsseite samt Einstellungsservice bereitstellen. Migration 411 über den etablierten Migrationsweg ausführen und die gewünschten Paketleistungen ausdrücklich zuordnen. Anschließend die beiden Katalog-/Auswahldienste zusammenhängend bereitstellen; damit wird die Filterung aktiviert. Bei gemeinsamem Upload aller sechs Dateien wird die Filterung bereits mit vorhandener Spalte aktiv und der Paketkatalog bleibt bis zur Zuordnung gegebenenfalls leer. Ohne die neue Spalte bleiben Oberfläche und Katalogfilter kompatibel zum bisherigen Stand. Keine automatische DDL im neuen Dienst.

Migration: additive Spalte `VARCHAR(16) NOT NULL DEFAULT 'standard'`, `ADD COLUMN IF NOT EXISTS`, `ALGORITHM=INSTANT`, begrenzte Metadaten-Sperrwartezeit von 5 Sekunden. Wiederholung erhält bereits gesetzte Werte. Getestet mit MariaDB 10.11. Bei abweichender Serverversion INSTANT-Unterstützung vor Ausführung prüfen; keinen ungeprüften COPY-Fallback verwenden. Keine Datenbank-Rücksicherung: bei Rücknahme vorher gesicherte Dateien verwenden und additive Spalte samt neuen Zuordnungen erhalten; vor Rücknahme die fachliche Wirkung des alten ungefilterten Live-Katalogs bewerten.

Nach Upload: normales Neuladen, neues Feld und Badge kontrollieren, konfigurierte Paket-/Stückgut-Kandidaten lesend im Zielsystem vergleichen. Bestehende CSS-/JS-Dateien wurden nicht geändert, daher keine neue Asset-Version erforderlich. Produktive Schreib-/Versandtests nur mit ausdrücklich autorisiertem Testfall.

## Prüfnachweise und Grenzen

Erfolgreich in isolierter Kopie mit synthetischen Daten:

- `tests/offer_service_piece_goods_scope_test.php`: Paket-Ländertabelle, PK, Zonenmodell, Länder/Typ/Aktivstatus, getrennte Gruppen/Angebote, gemischte Matrizen, ersetzter Import, LTL und Laufzeiten unverändert, Angebotskopien in Editor/Legacy-/Mandanten-PDF erhalten.
- `tests/offer_service_piece_goods_scope_settings_test.php`: Anlage, Ändern, Neuladen, alte offene Formulare, ungültige Werte/Kombinationen, CSRF-/Rechteverweigerung und Rollenentzug vor Schreiben mit Rollback; Auth-Grenzen in diesem Speichertest gestubbt.
- `tests/offer_service_piece_goods_scope_access_test.php`: echte `Auth`/`SysadminAccess`-Prüfung mit aktivem Sysadmin ohne Einzelgrant/Mitgliedschaft, normalem Benutzer mit/ohne Grant, gesperrtem Konto und Rollenentzug innerhalb der Transaktion.
- `tests/offer_service_piece_goods_scope_mariadb_test.php`: echte MariaDB 10.11 ohne Netzwerk, wiederholte INSTANT-Migration, Bestandserhalt, Anlage/Änderung/Neuladen und altes Formular; Login-/HTTP-Grenzen gestubbt.
- Bestehende Prüfungen: `offer_service_catalog_takeover_test`, `offer_service_freight_surcharge_settings_test`, `offer_services_settings_new_structure_test`, `offer_service_parameter_texts_test`, `offer_service_freight_surcharge_test`, `tenant_offer_pdf_services_test`.
- Visuelle Prüfung im Browser: bestehende Live-Seite mit Rücksprung im gemeinsamen Header Desktop/Mobil aufgenommen; lokale vollständige Formularfläche, leer/befüllt, langer Name, drei Auswahlwerte und Fehlermeldung geprüft. Desktop 1440 px, Mobil 390 px; neues Feld 44 px hoch, kein horizontaler Seitenüberlauf; bestehende Preis-/Mindestwert-Feldpaare oben und in der Höhe bündig. Gemeinsames `wc-form-grid`/`wc-field`, vorhandenes `uk-select` und Badge-Muster. Einzelfeld belegt die Breite der bestehenden ca. 390-px-Formularspalte wegen seiner längeren Auswahltexte. Keine Umgestaltung anderer Felder.
- `php tools/graphics-guidelines-check.php`: 459 vorhandene Risikosignale, darunter bestehende Radien der Leistungsseite. Keine neue CSS-Regel. Bestehende Aktionsfläche, einfache Textareas und übrige Altgestaltung nicht im Auftrag umgebaut.

Offene Bestandsbefunde: `offer_service_complete_values_test.php` scheitert bei „Fields lost in POST“, `offer_additional_transit_test.php` bei „PDF omitted edited alternatives or duplicated standard“. Beide Fehler treten identisch im unveränderten Projektstand auf; keine Behebung in diesem Paket. Kein pauschal grüner Gesamttestlauf behauptet.

Offene Abschlusskriterien: Nutzerupload/Migration; fachliche Zuordnung der Paketleistungen; lesende Produktivabnahme auf Desktop und Mobil einschließlich der Katalogauswahl. Serverdateivergleich und abgegrenzte Bereitstellung sind abgeschlossen. Produktive PDF-Erzeugung, Versand, Freigaben und operative Schreibtests wurden nicht ausgelöst.

## NIS2 im betroffenen Umfang

Berücksichtigt: sichere Eingabeverarbeitung, vorhandener Zugriffsschutz und Rollenansicht, erneute Schreibprüfung, begrenzte additive Migration, Erhalt von Angebotsständen und Daten beim Rückweg, keine neuen Abhängigkeiten oder externen Runtime-URLs. Mandantenbezogene Angebotszugriffe bleiben in den bisherigen geschützten Aufrufwegen; die bestehende zentrale Leistungsdatenbank wird durch diesen Auftrag nicht mandantenfähig umgebaut. Die neue Erkennung liest nur die übergebenen Angebots-/Gruppenbezüge und gibt keine zusätzlichen Daten nach außen.

Offizielle Einordnung am 13.10.2026 geprüft: [Richtlinie (EU) 2022/2555, Art. 20/21/23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), [NISG 2026 § 51](https://ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273912/NOR40273912.html) und [Bundesamt für Cybersicherheit, Gesetzgebung](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html). Laut Bundesamt seit 01.10.2026 vollständig in Kraft; keine pauschale zusätzliche Übergangsfrist für die geforderten Maßnahmen. Rechtliche Betroffenheit der konkreten Gesellschaft anhand Tätigkeiten, Schwellenwerten und behördlicher Einordnung bleibt betreiberbezogen offen; dieses Paket trifft dazu keine Entscheidung und behauptet keine Konformität. Betrieb/Administration verantworten Sicherung, abgestimmten Upload und Abnahme; Sicherheitsverantwortliche bewerten Vorfälle und gesetzliche Meldungen nach `_manual/07-sicherheit-und-notfall.md`. Organisatorische Pflichten werden nicht durch diese Codeänderung erfüllt.
