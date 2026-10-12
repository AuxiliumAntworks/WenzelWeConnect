# Preisbasis im Excel-Import des Angebots

Stand: 08.10.2026. Lokal geprüft und zum Nutzerupload bereitgestellt; noch nicht hochgeladen oder im Zielsystem abgenommen.

## Ursache und Korrektur

Der tatsächliche Angebotsweg `/system/offers/freight` zeigte keine Preisbasis-Auswahl. Die vorherige Erweiterung war ausschließlich in der zentralen Matrixpflege eingebunden. Der Angebotsservice verwendete deshalb weiterhin den Parser ohne Auswahlwert; das Nutzerbeispiel mit freiem Kopftext wurde abgewiesen. Der gemeldete Angebotsbildschirm wurde lesend im angemeldeten Browser aufgenommen; seine Eingaben wurden weder neu geladen noch abgeschickt.

Im Abschnitt „Frachtdaten einfügen“ steht nun **Preisbasis der Importdaten** neben „Frachtart“, mobil darunter. Ohne Vorauswahl:

- **Palettenpreise:** Beträge unverändert übernehmen.
- **Sendungspreise:** durch die Menge der jeweiligen Staffel teilen, bestehende Rundung auf zwei Nachkommastellen. Bei zwei Paletten und 45,34 EUR werden 22,67 EUR gespeichert. Bei LDM gilt die tatsächliche LDM-Menge.

Der vorhandene Auswahlservice verarbeitet den Originaltext sowohl zur Validierung als auch beim Speichern mit derselben Preisbasis. Die Vorschauwerte werden nicht nochmals geteilt. Die freie Kopf-/Titelerkennung entspricht der zentralen Matrixpflege. Für diese Zonentabellen kommen Land, Lademittel, Maße und Gewichtsgrenzen aus den erfassten Frachtdaten; Titelangaben überschreiben sie nicht. Die bestehende Land-Rückfallregel auf das erfasste Absenderland bleibt bestehen.

Bei Fehlern bleiben der Rohtext, die Frachtdaten und die Preisbasis im vorhandenen Sitzungsentwurf erhalten. Alte offene Formulare ohne Auswahlparameter behalten ihren bisherigen Importvertrag; sie unterstützen dadurch nicht automatisch die neue freie Kopferkennung. Vor normalem Neuladen ungespeicherte Eingaben sichern. Die bestehenden Bestätigungs-, Berechtigungs-, CSRF-, Angebots-/Baustein- und Speicherwege wurden nicht geändert.

## Prüfungen

- Echter `OfferFreightSaveService` einschließlich `FreightMatrixImportService`, Materialisierung und Angebots-Snapshot gegen eine eigene native MariaDB ohne Netzwerk, nur temporäre synthetische Datenbank: FP/VP, alle 36 Nutzerpreise, Wiederholung, Speichern/Neuladen, Zonenmodell-Wiederverwendung, unveränderte Nachbarangebote/-bausteine, ignorierte Titelmaße sowie gültige und ungültige Auswahlwerte. Fehlereingaben ändern keine Daten; Text und VP-Auswahl bleiben erhalten. Alte Formulare ohne Auswahl weiterhin geprüft. Temporäre Datenbank nach dem Test entfernt.
- Bestehende Tests für automatische Zonenerkennung, Matrixspeicherung/-isolation, Navigation, Europaletten-/1100-kg-/Einwegpalettenimport, freie Köpfe/FP/VP/LDM/Gewicht und Monolithauslagerung bestanden.
- Echte Angebotsimport-View in synthetischer Browserhülle mit gemeinsamen Styles und gemeinsamem Kopf bei 1440 und 390 px gegen den lesend gesicherten Serverstand verglichen. Gesamtes Importformular, leere/befüllte Felder, langer Absenderort, Pflichtauswahl, FP/VP, wiederhergestellte Auswahl und vorhandene Formularwerte/Aktionen geprüft. Oberkanten und Höhen des neuen Feldpaars fluchten; mobil eine Spalte ohne Seitenüberlauf.
- `wc-form-grid` / `wc-field` gemäß `_docs/grafik-und-designregeln.md`, Abschnitt „Formulare“. Rücksprung über `page_back_action()` im gemeinsamen Kopf vor/nachher sichtbar und erreichbar. Keine CSS-/JS-Änderung, daher keine neue Asset-Version erforderlich.
- PHP-Syntax und Grafikrichtlinien-Scanner ausgeführt. Bestehende Gradient-/Hero- und alte Accordion-/Textimportgestaltung nicht umgebaut; keine allgemeine Designkonformität der Bestandsseite behauptet.
- Fünf Serverdateien vor Umsetzung und vor Bereitstellung ausschließlich lesend per SFTP abgeglichen; keine Abweichung zum lokalen Ausgangsstand. Parallele Projektänderungen erhalten.

## Upload und Rückweg

Zwei Laufzeitdateien gemäß `angebotsmatrix-import-preisbasis-upload.json` sichern und in dieser Reihenfolge hochladen:

1. `app/Services/OfferFreightSaveService.php`
2. `app/Views/offers/freight.php`

Die bereits ausgelieferten `FreightMatrixImportSelection`- und Matriximport-/Parserklassen bleiben Voraussetzung; ihr vorhandener Serverstand wurde lesend geprüft. Keine SQL-Migration, Einstellung oder Aktivierung. Tests und Dokumentation sind keine Laufzeitabhängigkeiten. Die Paketliste filtert den Git-basierten Gesamt-Upload nicht automatisch.

Rückweg: beide gesicherten Dateien gemeinsam wiederherstellen. Keine Datenbank zurückspielen; bereits importierte Werte verwenden das bestehende Datenformat.

## Offene Zielsystemabnahme

Status: **lokal geprüft und im Projektordner bereitgestellt**. Nutzerupload und produktive Abnahme offen. Abschlusskriterium nach Upload: normal neu geladenes Angebotsimportformular zeigt die Auswahl neben/unter Frachtart; leere Auswahl wird abgefangen und beide Optionen sind auf Desktop/Mobil erreichbar. Der Agent darf das tatsächlich ausgelieferte Formular anschließend lesend prüfen. Ein produktiver Import überschreibt Angebotswerte und wurde nicht zu Testzwecken ausgelöst. Der lokale Test ruft den echten Schreibservice mit synthetischen Daten auf; er ersetzt keine Prüfung des vollständig angemeldeten Schreibwegs und keinen vollständigen Rollen-Audit.
