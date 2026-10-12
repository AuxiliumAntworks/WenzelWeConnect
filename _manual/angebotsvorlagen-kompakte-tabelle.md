# Kompakte Bausteintabelle der Angebotsvorlagen

Stand: 08.10.2026. Nutzerentscheidung: kompakte Tabelle statt getrennter Listen je Leistungsgruppe. Isoliert vorbereitet und lokal geprüft; für den Nutzerupload im Projektordner bereitgestellt. Upload und Zielsystemabnahme stehen aus.

## Darstellung und Bedienung

Die Bausteinauswahl unter `/system/settings/block-templates` verwendet drei Spalten: Aktiv, Baustein und Leistungsgruppen/Reihenfolge. Struktur-Nr., Kategorie, Sparte, Code und bisheriger Strukturhinweis stehen beim Bausteinnamen. Ausgewählte Bausteine sind zusätzlich zur Checkbox mit den globalen hellblauen Datensatzfarben markiert. Gruppenzuordnung und beschriftetes Reihenfolgefeld stehen nebeneinander; mehrere Gruppen bleiben einzeln zuordenbar. Kleinere Reihenfolgenummern stehen weiterhin zuerst.

Die gemeinsame `wc-table--responsive`-Komponente zeigt auf Mobilgeräten beschriftete Zellen untereinander. Bis 1199 px stehen Vorlagenkarte und Bausteintabelle untereinander, damit die Tabelle auf Tabletbreite ausreichend Platz hat. Gemeinsamer Tabellenkopf mit angeschlossener Tabellenfläche, bestehender `page_back_action()`-Rücksprung im Kopf und beide Speicheraktionen bleiben erhalten. Ohne aktive Leistungsgruppen gibt es die zwei Spalten Aktiv und Baustein mit denselben Metadaten.

Die Anpassung ändert weder gespeicherte Zuordnungen noch Auswahlumfang, Pflicht-/Basisregeln, Berechtigungen, serverseitige Validierung oder Angebots-/PDF-Reihenfolge. Sie aktiviert keine Funktion. Die Beschreibung in der seitlichen Vorlagenkarte wurde nicht bearbeitet; die dort bestehende Textarea ohne Editor liegt außerhalb dieses Tabellenauftrags.

## Upload und Rückweg

Vier Laufzeitdateien gemäß `angebotsvorlagen-kompakte-tabelle-upload.json` hochladen:

1. `public/assets/admin/block-templates.css`
2. `public/assets/admin/offer-template-service-groups.css`
3. `public/assets/admin/offer-template-service-groups.js`
4. `app/Views/settings/block-templates.php`

Vorher die vier Serverdateien sichern. Assets zuerst, PHP-View zuletzt. Alle drei Assets verwenden URLs mit Inhalts-Hash; nach vollständigem Upload normal neu laden. Keine Migration und keine Änderung an `.env` erforderlich. Dieses Paket setzt die bereits installierte Leistungsgruppenimplementierung voraus. Tests und Vorschau-Router nicht hochladen. Rückweg: die vier gesicherten Dateien gemeinsam zurücknehmen; keine Datenbankrücksicherung.

Die vier Dateien wurden vor der Bereitstellung erneut per SFTP mit Hostschlüsselprüfung lesend abgeglichen. Serverstand und lokale Ausgangsbasis waren identisch; parallele Änderungen im Projekt wurden bei der Übernahme geschützt.

## Prüfungen

- Vier gezielte PHP-Regressionen: kompakter Formularvertrag, bestehende Vorlagenreihenfolge, Sparten-/Basisfilter mit Gruppen an/aus, Tagespreis-Auswahl. Neue Prüfung verarbeitet die tatsächlich gerenderten Formularfelder mit `OfferServiceTemplateService::fromPost()` und prüft Mehrfachzuordnung, unabhängige Reihenfolgen und Ablehnung unzulässiger LVS-Zuordnung.
- PHP-/JS-Syntax und Design-System-Audit bestanden.
- Reale geänderte View und Assets mit synthetischen Daten auf lokalem HTTP-Server geprüft. Desktop 1440 px und Mobil 390/320 px visuell kontrolliert, einschließlich oberer/mittlerer/unterer Tabellenbereiche, langer Namen, markierter/unmarkierter sowie zulässiger/gesperrter Auswahl. Zusätzliche Überlaufprüfung bei 1024/800 px; der bei 1024 px gefundene Engpass wurde behoben und erneut geprüft.
- Beide Speicherbuttons, Änderung der Reihenfolge in einer von zwei Gruppen, Hinzufügen einer weiteren Gruppe, Leistungswechsel, Zuordnung, Gruppenentfernung und Wiederladen geprüft. Die lokale HTTP-Fixture nutzt den echten Zuordnungs-/Validierungsservice, speichert den synthetischen Prüfstand aber in einer isolierten PHP-Session; sie ist keine vollständige Datenbank-/Controllerintegration.
- Leerer Tabellenzustand und Modus ohne Leistungsgruppen geprüft. Gemeinsamen Kopf-Rücksprung im unveränderten PHP-Aufruf, DOM und Desktopansicht kontrolliert; mobile Vorschau des Kopfes vorhanden, vollständige produktive Navigation nicht Teil der lokalen Fixture.
- Der Bestätigungsdialog zur Gruppenentfernung blockierte zwischenzeitlich die Browsersteuerung. Über den sichtbaren lokalen Dialog abgeschlossen; anschließendes Speichern und Wiederladen bestätigten die Entfernung. Kein operativer Datensatz wurde dafür verwendet.

## Offene Zielsystemabnahme

Nach Nutzerupload die genannte Vorlagenseite normal neu laden und prüfen, dass alle drei Asset-URLs die neuen Hashes haben und die Gruppenfelder initialisiert sind. Die ausgelieferte gesamte Tabelle sowie Kopf und Navigation auf Desktop und Mobil kontrollieren. Produktive Speicherversuche nur mit einem konkret autorisierten Testdatensatz. Keine produktive Abnahme oder vollständige Datenbankintegration für diesen Darstellungsnachtrag behauptet.
