# Ausschreibungen: 64 MiB je Dokument – 08.10.2026

## Umfang und Bereitstellung

Dokumentupload und neue Dokumentversionen erlauben 1 Byte bis einschließlich 64 MiB (67.108.864 Byte). Mehrfachupload weiterhin höchstens 20 Dateien und insgesamt 64 MiB je Übertragung. Größere Zusammenstellungen in mehreren Uploads übertragen. Einzel-Downloads verwenden dieselbe erhöhte Grenze; bestehende Rechte, Mandantenzuordnung, Integritätsprüfung, Versionsstände und atomare Speicherung bleiben erhalten.

Sieben Laufzeitdateien aus `ausschreibungen-64mb-upload.json` gemeinsam an ihren relativen Pfaden hochladen. Sie liegen im normalen Projektordner. Keine Migration, keine geänderten Assets und keine Aktivierungsflagge. Der Nutzer führt den Upload aus; bisher wurde nichts hochgeladen und die produktive Abnahme ist offen.

Antwortanhänge in Preisabfragen bleiben bei 20 MiB je neuer Datei / 32 MiB insgesamt; Microsoft-Mailimport bei 20 MiB. Die vorher gemeinsam verwendete Dokumentkonstante wurde für diese Wege getrennt, um sie nicht nebenläufig zu erweitern. ZIP-Download bleibt bei insgesamt 32 MiB; größere Dokumente einzeln herunterladen. PDF-/Mail-/Paketgrenzen bleiben unverändert und können unabhängig vom Upload eine kleinere Zusammenstellung verlangen.

## Servervoraussetzungen

Plesk bleibt Konfigurationsquelle: `upload_max_filesize` mindestens `64M`, `post_max_size` mindestens `72M` einschließlich Multipart-Reserve, `max_file_uploads` mindestens 20 und passende Webserver-/Proxygrenzen. Beide PHP-Größen wurden laut Betriebsprüfung am 06.10.2026 bereits mit `72M` bestätigt; am 08.10. nicht erneut live ausgelesen. Keine zusätzliche `.user.ini` ausliefern. Lokale Grenztests bestanden mit `memory_limit=256M`.

## Nachweise und Grenzen

- Alle sieben Serverdateien vor und nach der isolierten Vorbereitung ausschließlich lesend abgeglichen: identisch zum Ausgangsstand. Vorhandene parallele Projektänderungen erhalten.
- Reale Speicher-/Downloadprüfung in frischer synthetischer MariaDB 10.11 ohne Netzwerk: über 20 MiB und exakt 64 MiB bleiben bytegleich; 64 MiB + 1 sowie überschrittene Gesamtgröße werden ohne neue Dateien/Zeilen abgelehnt. Vollständige Ausschreibungsregression einschließlich Rechte/Entzug, Replay, Rollback, Versionen, Antwortanhänge, Freigaben und öffentlicher Links bestanden (`output_buffering=1` für enthaltene HTTP-Header-Tests).
- Controllergrenzen anhand tatsächlicher Dateigrößen, bestehende Uploadantworten/Fehler, Antwortuploadgrenzen und Mailimport geprüft. PHP-Syntax aller Laufzeitdateien bestanden.
- Bestehende gemeinsame Komponenten `Ui::filePicker`, `wc-form-grid`, `wc-field__help` und Rücksprung über `page_back_action()` erhalten. Geführtes Formular 1440/390 px vor/nach visuell verglichen: Pixelabweichung ausschließlich in der Zeile des Größenhinweises. Auswahl, Mehrfachauswahl, Drag-and-drop, Notiz sowie Rechte-/Sperrzustände lokal geprüft.
- Vorbestehende Abweichung: Ein sehr langer ausgewählter Dateiname verbreitert mobil den Dateipicker (Formular 340 px, Inhalt 442 px), vor/nach identisch. Keine Layoutkorrektur beauftragt oder umgesetzt. In der separaten Dokumentansicht besteht neben dem Kopf-Rücksprung die zusätzliche Aktion „Zur Ausschreibung“; unverändert und nicht separat visuell abgenommen. Keine umfassende Designkonformität behauptet. Designscan: 468 Bestandshinweise, keine neuen Styles.
- Offener Abschluss: nach Nutzerupload tatsächlich ausgelieferten Größenhinweis/Serverlimits prüfen; produktiver Speichertest nur mit konkret autorisiertem Testfall. Keine operativen Dokumente für Tests verändert.

## Rückweg

Vor Upload die sieben Serverdateien sichern. Nach Speicherung größerer Dateien die erhöhte Lesegrenze erhalten: pauschales Zurückspielen der alten Dokumentklasse würde Downloads über 20 MiB blockieren. Ein Rückweg muss die Uploadannahme getrennt begrenzen, während bestehende große Dateien lesbar bleiben. Keine Datenbank oder Dokumentdateien zurücksetzen.
