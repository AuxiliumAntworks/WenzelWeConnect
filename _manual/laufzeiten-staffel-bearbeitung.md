# Laufzeiten: Staffel-Datenbasis im Angebotsbaustein bearbeiten

Stand: 09.10.2026. Nutzerauftrag für Angebot WEL26-00642, Baustein Laufzeiten.

## Verhalten

Unter der ausgewählten enthaltenen Laufzeit ist die Staffel-Datenbasis direkt bearbeitbar. Jede Zeile hat Bezeichnung, Laufzeit, Aufpreis/Hinweis und Hinweis. Zeilen lassen sich hinzufügen und entfernen. Die vorhandenen Baustein-Speicheraktionen speichern die Staffel der aktuell ausgewählten Leistung zusammen mit dem Baustein.

Die Änderungen liegen ausschließlich in `offer_block_instances.data_json.transit_scale_overrides`, nach Leistungs-ID getrennt. Zentrale Leistungsdefinitionen bleiben unverändert. Bereits gespeicherte Anpassungen anderer Laufzeiten bleiben beim Auswahlwechsel erhalten; innerhalb des offenen Formulars bleiben Eingaben beim Hin- und Zurückwechseln stehen. Gespeichert werden die Angaben der beim Speichern ausgewählten Laufzeit. Eine unveränderte Staffel erzeugt keine neue Angebotskopie; die bisherige Stammdatenanbindung bleibt dafür bestehen. Eine bewusst geleerte Staffel bleibt leer. Alte offene Formulare ohne neue Felder erhalten bereits gespeicherte Anpassungen.

Anzeige, normalisiertes Laden, Speichern und PDF-Datenaufbereitung verwenden dieselben Angebotswerte. Alle vier Werte gehen in die vorhandene PDF-Gestaltung ein. Enthaltene Leistung, grundsätzlicher Preisstatus und Länder-/Frachtartfilter bleiben erhalten. Keine Migration, keine Änderung historischer Angebotswerte/PDFs, keine produktiven Teständerungen.

## Gestaltung und Technik

Vorhandener Auswahl-/Vorschaubereich bleibt bestehen; die beauftragten Eingaben werden darin ergänzt. Gemeinsame `wc-form-grid`, `wc-field`, `wc-input` und Button-Komponenten: zwei Spalten am Desktop, eine auf Mobilgeräten. Strukturierte Einzelwerte werden als Eingabefelder bearbeitet; kein neues Textarea und keine neue Texteditorwahl. Der globale Kopf-Rücksprung über `page_back_action()` bleibt unverändert und einmal vorhanden. Keine CSS-Änderung. Neues JavaScript mit Inhalts-Hash in der Asset-URL; vorhandene Auswahlsteuerung bleibt erhalten.

Neue Logik im benannten `OfferTransitScaleService`, Darstellung in eigener View, Interaktion im Frontend-Asset. Bestehender Controller, Routen, Authentifizierung, Berechtigungs-, Sperr- und Speicherzugänge bleiben unverändert; kein neuer Zugriffspfad. Die Integration erweitert die vorhandenen Services, nicht Frontcontroller oder Übergangshandler.

## Nachweise

- Die produktive Ausgangsansicht wurde lesend aufgenommen; die vier betroffenen Bestandsdateien vor der Änderung und vor Bereitstellung per SFTP lesend abgeglichen. Jeweils identisch zur gesicherten Ausgangskopie.
- `tests/offer_transit_scale_test.php`: tatsächlicher Baustein-Speicherservice mit isolierter SQLite-Datenbank, erneutes Laden, alle vier Felder einschließlich Sonderzeichen und senkrechtem Strich, formseitige Wiederanzeige, PDF-HTML, unveränderte Stammdaten, alte Formulare, leere Staffel, unveränderte Standardstaffel und Bindung an die ausgewählte Leistung.
- Weitere bestandene Regressionen: Service-Renderer, Baustein-Speichern/zurück, Kopf-Rücksprung in fünf Editorvarianten, Laufzeiten-PDF-Layout und Länderanzeige, zusätzliche Laufzeiten einschließlich PDF, Reihenfolge der Zusatzleistungen.
- Synthetische Browserprüfung: Auswahlwechsel/hin-und-zurück, ausgefüllte und leere Eingaben, lange Inhalte, Hinzufügen, Entfernen, Speichern und Neuladen. Desktop-Eingabepaare mit identischer Oberkante und 44 px Höhe; mobile Eingaben bei 390 px in einer Spalte, Dokumentbreite 390 px ohne horizontalen Überlauf. Ganze betroffene Staffel einschließlich unterem Bereich geprüft. Kopf-Rücksprung weiterhin einmal vorhanden.
- Eine mPDF-Testseite aus den über den tatsächlichen Speicherservice gespeicherten Staffelwerten gerendert und visuell geprüft; alle vier Werte lesbar. Keine Änderung an PDF-Layout oder Rendering-Code.
- PHP-/JavaScript-Syntax bestanden. Grafikrichtliniencheck: dieselben 468 Bestands-Hinweise wie vorher; kein neues Signal.

## Bereitstellung und Abnahme

Sieben Laufzeitdateien stehen an den vorgesehenen Pfaden im normalen Projektordner. Genaue Reihenfolge und SHA-256: `laufzeiten-staffel-bearbeitung-upload.json`. Zuerst neuen Service, neue View und neues JavaScript bereitstellen, danach die vier Bestandsdateien. Keine Migration, Einstellung oder Job-Aktivierung erforderlich. Die zwei neuen Testdateien und dieses Handbuch sind lokale Entwicklungsnachweise und kein Laufzeitupload.

Sicherung des abgeglichenen Quellstands: `/private/tmp/weconnect-transit-scale-20261009/baseline`. Vor dem Nutzerupload dauerhafte Serversicherung des abgegrenzten Dateiumfangs anlegen. Rückweg ohne Datenbank-Restore: betroffene Aufrufer auf den gesicherten Stand zurücksetzen; additive JSON-Daten erhalten. Alte Programmstände kennen die individuellen Staffelwerte nicht und würden wieder die zentralen Staffeln ausgeben; bei einem Rückweg deshalb keine neuen Angebots-PDFs erzeugen, bis die Staffelanzeige wieder verfügbar ist. Neue Dateien erst nach Rücknahme ihrer Aufrufer entfernen.

Status: lokal geprüft und zum Nutzerupload bereitgestellt. Nicht hochgeladen oder produktiv abgenommen. Nach Nutzerupload prüft der Agent den tatsächlich ausgelieferten Baustein 9022, neue Asset-URL bei normalem Neuladen sowie Desktop/Mobil lesend. Produktives Speichern wird nicht als Wegwerftest verwendet. Die operativen Daten des genannten Angebots wurden nicht verändert.
