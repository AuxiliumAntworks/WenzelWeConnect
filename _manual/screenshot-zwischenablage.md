# Sysadmin: vollständige Seite in die Zwischenablage

Stand: 28.10.2026. Lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt; kein Upload und keine produktive Abnahme.

## Umfang und Bedienung

Am Ende der gemeinsamen Administrationsseiten (`Layout::pageEnd()`) steht „Screenshot kopieren“. Sichtbar für den aktuell angemeldeten aktiven globalen Sysadmin in eigener Rollenansicht. Vorhandene Live-Prüfung über `Auth::user()` und `Auth::isSysadmin()` / `SysadminAccess`; keine zusätzlichen Einzelrechte oder Mandantenmitgliedschaften. Fremde Rollenansicht, Impersonation eines normalen Benutzers, Rollenentzug und gesperrte Konten gewähren keine Anzeige. Bereits an den Browser ausgelieferte Inhalte werden durch diese lokale Bildfunktion weder neu angefordert noch serverseitig freigegeben.

Der Klick erstellt ein PNG über die volle Dokumentbreite/-höhe und schreibt es in die Zwischenablage. Sichtbare ungespeicherte Eingaben bleiben enthalten, Passwortfelder bleiben maskiert. Scrollposition und Originalformular werden nicht verändert. Statusmeldung für Erfolg, Lade-/Bildfehler, fehlende Browserunterstützung oder verweigerte Zwischenablage. Kein Versand, kein Upload, keine Speicherung auf dem Server und kein Auslesen der Zwischenablage durch die Anwendung. Die bestehende Funktion „Verbesserung vorschlagen“ bleibt unverändert.

Gemeinsames Muster: `Ui::button(..., secondary, camera)`, `w-actions`, bestehende Abstände und Status-Typografie; keine neue CSS-Datei. Klickhöhe 44 px. Rücksprung über `page_back_action()` im gemeinsamen Kopf unverändert. Beide neuen JavaScript-URLs erhalten SHA-256-Inhaltsversionen.

## Upload

Diese vier Dateien gemeinsam hochladen, Bibliothek und Skript vor der Layout-Datei:

- `public/vendor/html2canvas-pro/html2canvas-pro-2.5.2.min.js`
- `public/vendor/html2canvas-pro/LICENSE`
- `public/assets/admin/page-screenshot.js`
- `app/Admin/Layout.php`

Keine Migration, Konfiguration oder Aktivierungseinstellung. Tests und Handbuch gehören zur lokalen Übergabe und benötigen keinen Webupload. Die betroffene Serverdatei wurde vor Bearbeitung und vor Übergabe lesend per SFTP mit dem lokalen Ausgangsstand verglichen: identisch. Kein Online-Schreibzugriff.

Nach Nutzerupload stehen normale Neuladung, neue Asset-URLs, reale Zielformulare und Kopieren/Einfügen im verwendeten Browser zur produktiven Abnahme aus. Ein Rückbau betrifft nur den neuen Layout-Abschnitt und die beiden Hash-Listeneinträge; parallele Änderungen erhalten. Anschließend ungenutzte neue Assets entfernen. Kein Datenbank-Restore.

## Lokale Prüfnachweise

- `tests/page_screenshot_browser_test.js`: tatsächliches gemeinsames PHP-Seitenende mit realem `Auth`/`SysadminAccess` und isolierter SQLite-Datenbank; aktive Sysadmin-Rolle ohne Grants, normale Rolle, Superadmin, Sperre, Rollenentzug, anonym und Rollenansicht. Keine operative Datenbank verwendet.
- Chrome, Desktop 1440 × 900 und Mobilansicht 390 × 900: tatsächliches PNG in die Browser-Zwischenablage geschrieben und wieder gelesen, 1440 × 6125 bzw. 390 × 6697 Pixel. Dokument-Seitenverhältnis, Inhalt unterhalb des Viewports, unveränderte Scrollposition/Eingaben und entfernte temporäre Renderkopie geprüft. Kopierte Bilder und Fußzeilen visuell angesehen; Passwortmaskierung sichtbar bestätigt.
- Vorher/Nachher-Koordinaten für Kopf, Eingabefeld und letzten Fachinhalt identisch; Rücksprung einmal im Kopf mit unverändertem Ziel. Neuer Button ohne Überlauf, 44 px hoch; lange synthetische Texte auf beiden Breiten geprüft.
- Verweigerte Zwischenablage, anschließender erneuter Versuch, fehlende Clipboard-API und nicht ladbare Bibliothek geprüft; kein falscher Erfolgsstatus, keine unbehandelten JavaScript-Fehler.
- PHP-/JavaScript-Syntax, `tests/page_header_kicker_test.php` und strenger Designaudit des neuen Skripts bestanden. Gesamter Grafikcheck: dieselben 470 Bestandsmeldungen; Layout-Designaudit dieselben 84 Bestandsmeldungen wie vorher, keine zusätzlichen Meldungen. Keine fremden Layoutkorrekturen.
- Letzter isolierter Messlauf vom Klick bis zum zurückgelesenen PNG: 389 ms Desktop, 254 ms Mobilansicht. Einzelmessungen mit lokalen Assets und synthetischer Seite, keine Last-/Produktivmessung und keine allgemeine Performancezusage. Ohne Klick wird die 209.948 Byte große Renderbibliothek nicht geladen und kein Bild berechnet. Canvas maximal 16 Megapixel, bei Touchgeräten 3 Megapixel sowie maximal 16.384 Pixel Kantenlänge; größere Seiten werden vollständig skaliert. Nach PNG-Erzeugung wird der Canvas-Speicher freigegeben, parallele Klicks sind gesperrt. Bestehende Sysadmin-Prüfung wird wiederverwendet.

## Grenzen und Sicherheit

Es wird die aktuell dargestellte Dokumentseite aufgenommen: geschlossene Bereiche und andere Paginierungsseiten werden nicht geöffnet. Es handelt sich um eine DOM-basierte Bildaufnahme; fremde eingebettete Inhalte, CORS-gesperrte Bilder, Video und nicht unterstützte CSS-Effekte können abweichen. Nicht jede Fachseite und kein physisches Mobilgerät geprüft; Safari/Firefox und die produktive Zielansicht sind offen. Sehr lange Seiten werden zum Schutz des Browsers verkleinert.

HTTPS und Browserfreigabe für das Schreiben von Bildern sind erforderlich. Der Clipboard-Aufruf erfolgt unmittelbar im Klick mit einem PNG-Promise gemäß der [WebKit-Dokumentation](https://webkit.org/blog/10855/async-clipboard-api/). Die Bibliothek [html2canvas-pro 2.5.2](https://github.com/yorickshan/html2canvas-pro/blob/main/CHANGELOG.md) wird fest lokal samt MIT-Lizenz ausgeliefert; npm-Tarball gegen die SHA-512-Integrität der Registry geprüft, keine Installationsskripte ausgeführt. Kein CDN zur Laufzeit. Die ursprüngliche html2canvas-Version 1.4.1 scheiterte lokal an vorhandenen `color()`-Werten und ist nicht Teil des Pakets. Grenzen der CSS-/DOM-Aufnahme bleiben trotz erfolgreicher Tests bestehen.

NIS2-Bezug: Zugriffstrennung, Secret-Schutz (maskierte Passwörter), lokale Verarbeitung, feste Abhängigkeit mit Integritätsnachweis, Fehlerbehandlung und begrenzter Ressourcenverbrauch. [EU-Richtlinie 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) und aktuelle [RIS-Fassung des NISG 2026](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065) als Grundlagen; rechtliche Betroffenheit und organisatorische Zuständigkeiten bleiben gemäß `_manual/07-sicherheit-und-notfall.md` betreiberbezogen offen. Keine Konformitätsbehauptung. Sichtbare vertrauliche Informationen können im kopierten Bild enthalten sein; Umgang und Weitergabe bleiben Aufgabe des handelnden Sysadmins. Die Anwendung protokolliert oder überträgt den Bildinhalt nicht.
