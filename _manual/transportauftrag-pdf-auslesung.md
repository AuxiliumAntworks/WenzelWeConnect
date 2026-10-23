# Transportauftrag: PDF-Adressen auslesen

## Nachbesserung 22.10.2026: ausdrücklich angegebene Abholadresse

Der Nutzer öffnete den neuen produktiven Entwurf mit `18001035.pdf` und `18023173.pdf`. Im gesondert geöffneten, unveränderten Browser-Tab zeigte der in der Sitzung gespeicherte Auslesestand eine vollständige Empfängeradresse sowie Belegnummer und Liefertermin, aber leere Abholfelder und den Layout-Hinweis. Die Quelle der Empfängerwerte ist damit als gespeichertes Parserergebnis belegt. Der Nutzer gab den relevanten Dokumenttext an: eine dreizeilige `Lieferantenadresse:` und zusätzlich eine eigenständige vierzeilige `Abholadresse:`. Der Nutzer entschied ausdrücklich, dass bei diesem Muster die Abholadresse im vorhandenen Feld „Lieferantenadresse / Abholung“ stehen soll. Ihre Länder-/PLZ-/Ortszeile hat die Schreibweise `IT - 25028 VEROLANUOVA`.

`TransportDocumentParser` bevorzugt nun bei genau einem eigenständigen Abschnitt `Abholadresse:` dessen drei- oder vierzeilige Adresse vor der Lieferantenadresse aus der dreispaltigen Tabelle. Die ersten zwei Zeilen eines vierzeiligen Blocks werden im bestehenden einzeiligen Firmenfeld verbunden, danach folgen Straße sowie Land/PLZ/Ort. Die PLZ-Regel akzeptiert jetzt auch den Trennstrich zwischen zweibuchstabigem Ländercode und PLZ. Fehlt der ausdrückliche Abholabschnitt, bleibt die bisherige Lieferantenadresse als Abholung. Ist ein vorhandener Abholabschnitt unvollständig oder mehrfach vorhanden, wird stattdessen keine Lieferantenadresse geraten; die Abholfelder bleiben leer und können manuell ergänzt werden. Lieferadresse, Belegnummer, Termin und übrige Verarbeitung bleiben unverändert.

Uploadumfang dieser Ergänzung: erneut nur `app/Services/TransportDocumentParser.php`, mit den vorherigen Parseränderungen in derselben Datei. `tests/transport_document_parser_pickup_test.php` ist ein zusätzlicher lokaler Regressionstest. Keine Migration, Einstellung, JavaScript- oder Oberflächenänderung. Beide Parsertests, synthetische Fälle mit und ohne Abholblock, unmittelbar anschließender Block, unklare/mehrfache Abholblöcke, die wörtliche Nutzerabschrift der Abholadresse, das bisherige Bachl-Muster, PHP-Syntax und die bestehende Transportformular-Validierung in isolierter `/private/tmp`-Kopie bestanden. Zusätzlich wurde ein synthetisches PDF mit Tabelle und eigenständigem Abholblock über mPDF, die echte lokale Poppler-Auslesung und den Parser bis zu beiden Adressfeldern geprüft. Der konkrete produktive PDF-Text konnte wegen des Browser-Downloadzugriffs nicht bytegetreu mit Poppler geprüft werden; Nutzerabschrift und gespeicherter Formularstand sind die belegten Grenzen. Keine produktive Änderung, kein erneutes Auslesen oder Absenden ausgelöst. Nach Nutzerupload sind aktueller Serverdateistand, erneutes Auslesen des noch gültigen Entwurfs sowie Desktop-/Mobilanzeige im Zielsystem offen.

Performance/Sicherheit/NIS2: Die Auswertung durchsucht denselben bereits geladenen, auf 1 MiB begrenzten Text in einem Durchlauf nach Tabellen- und Abholüberschrift; kein zusätzlicher Poppler-Prozess, Datenbank-, Datei- oder Netzaufruf. Dokumentzugriff, Kunden-/Mandanten-/Sitzungsbindung, CSRF, Upload- und Zeitlimits, Protokollierung und Versand bleiben unverändert. Nur ausdrücklich beschriftete, eindeutig trennbare Abholadressen werden übernommen; manuelle Prüfung bleibt erforderlich. Rechtsrahmen und Grenzen wie in der vorigen Nachbesserung unten; keine Aussage zur organisatorischen NIS2-Konformität.

## Nachbesserung 22.10.2026: zweite Namenszeile

Im produktiven Formularentwurf mit dem Auftrags-PDF `18001035.pdf` wurden Belegnummer und Liefertermin angezeigt; beide Adressen blieben leer und der Hinweis auf ein nicht erkanntes Adresslayout erschien. Das beweist eine teilweise Textauslesung, aber ohne Zugriff auf den PDF-Inhalt oder den aktuellen Server-PHP-Stand nicht die genaue Ursache dieses Einzelfalls. Der Versuch, das angehängte PDF über den Browser für einen lokalen Vergleich zu laden, war technisch nicht möglich; die Plesk-Sitzung war beim Dateizugriff abgelaufen. An dem Entwurf wurde nichts geändert.

Die erste Rückmeldung des Nutzers deutete auf eine zusätzliche Namenszeile in beiden Adressspalten hin. Die spätere Abschrift präzisierte: Neben der dreizeiligen Lieferantenadresse steht eine eigenständige Abholadresse; der neue produktive Entwurf zeigte eine erkannte Empfängeradresse mit zweizeiligem Namen. Die lokale Parserregel akzeptierte zuvor genau drei Zeilen je Adressspalte. Mit einer synthetischen zweiten Namenszeile war ein entsprechender Adressausfall isoliert reproduzierbar. `TransportDocumentParser` akzeptiert nun drei oder vier Zeilen je Adressspalte: Bei vier Zeilen werden die ersten beiden Namenszeilen für das vorhandene einzeilige Firmenfeld mit Leerzeichen verbunden; Straße sowie Länder-/PLZ-/Ortszeile bleiben getrennt. Lieferanten- und Empfängerspalte dürfen unabhängig voneinander drei oder vier Zeilen haben. Die gesonderte Abholadresse wird in der Nachbesserung oben behandelt. Unbekannte oder nicht eindeutig trennbare Adressen bleiben leer und manuell bearbeitbar; Belegnummer und Termin folgen unverändert ihren bisherigen Regeln.

Uploadumfang dieser Nachbesserung: `app/Services/TransportDocumentParser.php`. Der neue Regressionstest `tests/transport_document_parser_second_line_test.php` und diese Dokumentation liegen ebenfalls im Projektordner. Keine Migration, keine neue Einstellung, keine Oberflächen-/Assetänderung. Die im älteren Paket unten genannten drei Dateien bleiben nur dann zusätzlich erforderlich, wenn sie auf dem Server noch nicht dem lokal geprüften Stand entsprechen. Im Browser war `transport-orders.js?v=bbc3e7bb0b7a` geladen; dieser Hash entspricht der lokalen JavaScript-Datei. Der PHP-Serverstand konnte in dieser Sitzung nicht erneut verglichen werden.

Prüfnachweise: Vier synthetische Varianten mit drei beziehungsweise vier Zeilen auf Lieferanten- und Empfängerseite, ein unklarer PLZ-Fall, PHP-Syntax und die vorhandene Transportformular-Validierung in isolierter `/private/tmp`-Kopie bestanden. Das zuvor lokal geprüfte Bachl-Muster `18001019` wird unverändert vollständig gelesen. Die konkrete Datei `18001035.pdf`, erneutes Auslesen im produktiven Entwurf und produktive Anzeige bleiben ungeprüft. Performance: weiterhin ein Poppler-Aufruf pro Ausleseaktion und eine lineare Auswertung des begrenzten Texts; keine neuen Datenbank-, Datei- oder Netzabfragen. Sicherheit/NIS2 im betroffenen Umfang: keine Änderung an Dokumentzugriff, Mandanten-/Sitzungsprüfung, CSRF, Uploadgrenzen, Versand oder Secrets; unbekannte Layouts werden weiterhin nicht erraten. Rechtsquellen für den Risikorahmen: [EU-Richtlinie 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) und [österreichisches NISG 2026, § 1](https://ris.bka.gv.at/NormDokument.wxe?Abfrage=Bundesnormen&Anlage=&Artikel=&FassungVom=2026-10-10&Gesetzesnummer=20013065&Paragraf=1&Uebergangsrecht=), in Kraft seit 01.10.2026. Die rechtliche Betroffenheit des Unternehmens und betriebliche Melde-/Übergangspflichten wurden für diese Parserkorrektur nicht festgestellt; kein Konformitätsnachweis für den Gesamtbetrieb.

Früherer Zwischenstand am 22.10.2026 um ca. 12:33 Uhr: Code lokal geprüft und im normalen Projektordner bereitgestellt. Poppler wurde durch den Nutzer installiert und anschließend lesend auf dem Server bestätigt (`pdftotext version 24.02.0`). Zu diesem Zeitpunkt standen der Nutzerupload der drei korrigierten Dateien und die produktive Formularabnahme noch aus; der aktuelle PHP-Dateistand ist in der Nachbesserung oben als ungeprüft gekennzeichnet.

## Produktiver Befund

- Plesk-SSH-Terminal lesend geprüft: `/usr/bin/pdftotext` fehlt; `apt-cache policy poppler-utils` bestätigt „Installiert: (keine)“. Der öffentliche Upload speichert die PDFs erfolgreich, kann deshalb aber keine Adressen vorschlagen.
- Plesk PHP 8.5.12 / FastCGI: `open_basedir` auf `{WEBSPACEROOT}{/}{:}{TMP}{/}`, `disable_functions` enthält in der Domainansicht nur `opcache_get_status`. Die bisherige `is_file()`-/`is_executable()`-Vorprüfung für `/usr/bin/pdftotext` scheitert auch bei installiertem Werkzeug unter dieser Pfadbegrenzung.
- Der zweite Klick auf „Dokumente hochladen und auslesen“ verlangte nach erfolgreichem Upload nochmals beide Dateiauswahlen. Dateifehler und gespeicherter Dateiname überlagerten sich im Grid.
- Die ursprünglichen SHA256 aller drei Laufzeitdateien wurden am 22.10.2026 über die Plesk-Serverkonsole gelesen und stimmen mit den lokal gesicherten Ausgangsdateien überein. Kein Produktivcode geändert und kein Auftrag abgesendet.

## Installation durch Serveradministrator

Die lesende Simulation `apt-get -s install --no-install-recommends poppler-utils` nennt zwei neue Pakete, `poppler-utils` und `libpoppler134`, Version `24.02.0-1ubuntu9.11` aus Ubuntu noble-updates/noble-security. Keine Aktualisierungen, keine Entfernungen. Vor tatsächlicher Bestätigung den aktuellen Paketplan prüfen. Der angemeldete Serverbenutzer benötigt für sudo ein Passwort; keine Credentials im Chat hinterlegen.

```sh
sudo apt-get install --no-install-recommends poppler-utils
/usr/bin/pdftotext -v
```

`TRANSPORT_PDFTOTEXT_BIN` verwendet bereits standardmäßig `/usr/bin/pdftotext`; keine neue `.env`-Angabe nötig, sofern kein abweichender Pfad eingetragen wurde. Keine Migration. PHP-Dateibeschränkungen und deaktivierte Funktionen unverändert lassen.

## Uploadumfang

Aus dem normalen Projektordner an die bestehenden relativen Pfade hochladen:

- `app/Services/TransportDocumentTextExtractor.php`
- `app/Services/TransportOrderDraft.php`
- `public/assets/transport-orders.js`

Vor Upload diese drei Serverdateien sichern. Die Änderung ersetzt die unzuverlässige PHP-Dateiprüfung des Programms durch den bereits vorgesehenen direkten Prozessstart mit festem absolutem Konfigurationspfad und separaten Argumenten. Keine Shellauswertung, kein externer Dienst, keine KI; die PDF-Eingabedatei wird innerhalb der zulässigen PHP-Pfade geprüft. Größen-/Zeitlimit und manuelle Erfassung bei Auslesefehlern bleiben erhalten. Fehlende oder nicht startbare Programme führen weiter zum Hinweis.

Bereits gespeicherte Dokumentpaare lassen sich über dieselbe Aktion erneut auslesen, wenn keine neuen Dateien gewählt wurden. Dabei bleiben Dokument-ID und Originaldateien gleich. Im geöffneten Formular werden nur leere Felder ergänzt; vorhandene manuelle Korrekturen bleiben erhalten. Die Prüfbestätigung wird zurückgesetzt. Ein Dateiersatz benötigt weiterhin beide PDFs. Rechte-/Code-/Sitzungs-/CSRF-Prüfung und gemeinsames Upload-/Auslesebudget gelten weiterhin; nach Absenden kein erneutes Auslesen. Ohne extrahierten Text wird keine zusätzliche, unbelegte Layoutdiagnose mehr angezeigt.

Dateifehler stehen innerhalb der vorhandenen `wc-field__help`-Zeile vor dem gespeicherten Dateinamen, ohne zusätzliche Grid-Zeile. Bestehende Formular-/Accordion-/Editor-/Ländersuchkomponenten und restliche Beschriftungen erhalten. Das öffentliche Formular verwendet keinen administrativen Seitenkopf oder Rücksprung; daran nichts geändert. JavaScript wird bereits über einen aus dem Dateiinhalt berechneten Versionshash eingebunden.

## Prüfnachweise

Isolierte Arbeitskopie `/private/tmp/weconnect-transport-orders-20261022/work`; keine produktiven Testaufträge oder Benachrichtigungen.

- `tests/transport_pdf_runtime_test.php`: echte Poppler-Auslesung in PHP-Unterprozess mit `open_basedir` nur auf die Arbeitskopie. Programmpfad außerhalb dieses Bereichs, PDF innerhalb. Beide synthetischen Adressen korrekt erkannt; fehlendes Programm und relativer Programmpfad abgewiesen.
- `tests/transport_pdf_reread_test.php`: fehlendes Werkzeug, anschließende Wiederherstellung, erneutes Auslesen gespeicherter PDFs, identische Dokument-ID/-Hashes, keine Duplikate, unbekannter/fehlender Teilauftrag, abgeschlossener Auftrag und Ausleselimit.
- `tests/transport_order_validation_test.php`: Parser, unbekannte Layouts, Grenzen, Sitzung/Pfade, Editorinhalt, gemeinsames Budget und Ablaufbereinigung bestanden.
- `tests/transport_order_browser_test.cjs`: echte HTTP-Controller und isolierte MariaDB. Adressübernahme beim Upload, erneutes Auslesen ohne Dateiauswahl, Erhalt manueller Korrekturen, weiterhin erforderliches Dateipaar beim Ersetzen, keine überlagerten Dateifehler bei 1440/390 px. Drei Teilaufträge/sechs PDFs, Speichern und erneutes Laden, interne Anzeige, CSRF/Sitzungsgrenzen, Länder und Editor bestanden.
- Bereitgestelltes Originalmuster `18001019.pdf` lokal mit Poppler ausgelesen und die vollständige Seite gerendert: Lieferanten- und Lieferadressen mit Firmenname, Straße, Land, PLZ und Ort stimmen mit den jeweiligen beschrifteten Spalten überein. Keine Annahme allgemeiner CMR-/Scan-Erkennung; bestehende Parserregeln unverändert.
- PHP-/JavaScript-Syntax bestanden. Desktop-/Mobil-Screenshots der betroffenen Fehlermeldungen visuell geprüft; vollständige Formularzustände und Bestandsaktionen im Browsertest geprüft. Artefakte unter `work/tmp/transport-order-qa/`, Ausgangs-/Endhashes unter `/private/tmp/weconnect-pdf-address-fix-20261022/`.

Performance: pro Upload oder bewusstem erneuten Auslesen weiterhin ein begrenzter Poppler-Prozess; keine zusätzliche SQL-Abfrage, kein Dateikopieren beim erneuten Auslesen, keine externe Laufzeit-URL. Bestehendes Ausleselimit (15 Sekunden, 1 MiB Text) und sitzungsübergreifendes Budget erhalten. Keine allgemeine Performanceverbesserung behauptet.

Sicherheit/NIS2 im betroffenen Umfang: Originaldateien und Mandanten-/Kundencodebindung erhalten; keine globale PHP-Freigabe gelockert, kein Geheimnis ergänzt, keine Dokumentübertragung an externe Anbieter. Paketpflege bleibt Betriebsaufgabe gemäß `_manual/07-sicherheit-und-notfall.md`; keine pauschale Konformitätsbehauptung. Technische Referenz für direkten Prozessstart mit Argumentarray: https://www.php.net/proc-open.

## Abnahme und Rückweg

Nach Installation und Upload das noch gültige Formular normal neu laden, damit der neue Asset-Hash geladen wird. Ungespeicherte manuelle Eingaben zuvor sichern. Im Teilauftrag „Dokumente hochladen und auslesen“ anklicken; bereits gespeicherte PDFs müssen dafür nicht erneut ausgewählt werden. Vorgeschlagene Adressen mit den Originalen vergleichen. Produktives Absenden ist kein notwendiger Test und wurde nicht ausgelöst. Nach Ablauf der zweistündigen Formularsitzung den Bestelllink erneut öffnen und PDFs neu wählen.

Nachkontrolle am 22.10.2026 um ca. 12:33 Uhr (Europe/Vienna): `/usr/bin/pdftotext -v` funktioniert als Website-Benutzer. Die drei Serverdateien haben weiterhin die ursprünglichen SHA256; das bereitgestellte Update ist noch nicht hochgeladen. Offen: Nutzerupload, endgültiger Serverdatei-/Asset-Abgleich, Adressanzeige und Desktop-/Mobilabnahme im Zielsystem. Rückweg: ausschließlich die drei gesicherten Dateien wiederherstellen; keine Datenbankänderung. Das zusätzlich installierte Poppler-Paket nicht pauschal deinstallieren, falls es inzwischen anderweitig verwendet wird.
