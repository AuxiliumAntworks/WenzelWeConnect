# Editor: kopierte Steuerzeichen bereinigen

Stand: 05.10.2026. Lokal geprüft und für Nutzerupload bereitgestellt; noch nicht hochgeladen oder produktiv abgenommen.

## Umfang und Verhalten

Auf Nutzerauftrag gilt die Korrektur für alle Felder des gemeinsamen Editor.js (`public/assets/admin/editorjs-init.js`). Der vorhandene Editor, seine Variablenauswahl und Darstellung bleiben bestehen. Keine neuen Editoren oder Formularfelder.

Die Bereinigung erfolgt ausschließlich beim Einfügen aus der Zwischenablage:

- Rohe Zeilenumbrüche und Tabulatoren innerhalb von HTML-Textknoten werden zu Leerzeichen. HTML-Absätze, explizite `<br>`-Umbrüche, Überschriften, Listen und erlaubte Inlineformatierung bleiben bestehen.
- Bei reinem Text werden einzelne Zeilenumbrüche innerhalb eines Absatzes zu Leerzeichen. Leerzeilen trennen Absätze; erkennbare Aufzählungen (`-`, `*`, `•`, `‣`, `▪`, Zahlen mit Punkt/Klammer) behalten ihre Zeilentrennung. Ohne HTML lässt sich ein harter Zeilenumbruch nicht sicher von einer mitkopierten Zeilenbegrenzung unterscheiden; hier gilt diese festgelegte Regel.
- Nicht druckbare C0/C1-Steuerzeichen, weiche Trennzeichen, Zero-Width-Space, BOM, Word-Joiner sowie Unicode-Richtungsüberschreibungen/-isolierungen werden entfernt. ZWJ/ZWNJ für zusammengesetzte Emojis und sprachlich notwendige Verbindungen bleiben erhalten, ebenso Umlaute, Währungszeichen und Variablen.
- Interne Editor.js-Kopien werden in ihrem eigenen Blockformat behandelt, auch verschachtelte Listen. Native Eingabefelder, schreibgeschützte Inhalte und Datei-/Bild-Paste werden nicht umgeleitet. Die bestehende Editor.js-HTML-Sanitierung bleibt zuständig.
- Enter und Umschalt+Enter bleiben wirksam. Bestandsinhalte werden beim Laden oder Speichern nicht nachträglich bereinigt; insbesondere Angebot 615 und versendete PDFs bleiben unverändert.

## Upload und Rückweg

Einzige hochzuladende Laufzeitdatei: `public/assets/admin/editorjs-init.js`.

Keine Migration, keine Konfigurationsänderung, kein Versand und kein Statuswechsel. Tests und dieses Handbuch gehören zur lokalen Übergabe, müssen nicht auf den Webserver. Keine anderen geänderten Projektdateien aus parallelen Aufträgen mit diesem Paket hochladen.

Serverdatei vor Upload sichern; der öffentliche Serverstand wurde unmittelbar vor Bereitstellung erneut gelesen und war bytegleich mit dem lokalen Ausgangsstand. Sicherung im isolierten Paket `/private/tmp/weconnect-editor-paste-20261005/baseline/public/assets/admin/editorjs-init.js`; Prüfsummen in `editor-einfuegen-upload.json`. Rückweg: ausschließlich die gesicherte Editor-Datei zurückspielen, keine Datenbankwiederherstellung.

Der bestehende Loader versieht `editorjs-init.js` mit einer Version aus dem Dateiänderungszeitpunkt. Der neue Datei-Zeitstempel muss beim Upload übernommen/aktualisiert werden. Nach Upload bei normalem Neuladen die geänderte `editorjs-init.js?v=…`-URL und die initialisierten Editor-/Variablenkomponenten kontrollieren. Bereits offene Formulare werden nicht neu geladen oder verändert; vorhandene Eingaben vor normalem Neuladen speichern. Kein erzwungener Hard-Reload.

## Prüfungen und Grenzen

Isolierte Testkopie außerhalb des Uploadordners; ausschließlich synthetische Daten. Je 13 Browserprüfungen auf Desktop und bei 390 px: HTML- und Plain-Text-Paste, Angebot-615-Textmuster, Absätze/BR, Fett/Kursiv, Überschriften, verschachtelte und reine Textlisten, Steuerzeichen, Emojis/ZWNJ/Variablen, Auswahl ersetzen, internes Editorformat, HTML-Sanitierung, unveränderter Bestand, Formularübermittlung und Wiederladen. Manuell zusätzlich Enter/Umschalt+Enter mit gespeichertem `<br>` bzw. separatem Absatz bestätigt. Neu laden aus lokaler Testablage geprüft.

Leere/befüllte gemeinsame Editorkomponente und lange Inhalte visuell auf Desktop und in schmaler Ansicht kontrolliert; keine CSS-/Layoutänderung. Syntaxprüfung der JavaScript-Dateien bestanden. Bestehender PHP-Test `tests/editorjs_html_security_test.php` bestanden; Design-System-Audit erfolgreich. Grafikcheck meldet 467 bereits vorhandene Bestandssignale, keine Gestaltung durch diesen Auftrag geändert.

Produktive Abnahme offen: nach Nutzerupload neue Asset-Version, einmaliges Einfügen, bewusst gesetzte Umbrüche und normaler Reload im Zielsystem prüfen. Kein produktiver Schreibtest oder PDF-Neuversand durchgeführt. Keine vollständige Abnahme sämtlicher Fachformulare; die gemeinsame Editor-Komponente wurde isoliert geprüft. Ein vollständiges Kopieren der Produktionsdatei `Layout.php` für einen zusätzlichen Vergleich wurde von der automatischen Freigabeprüfung als zu weitreichend abgelehnt; diese Datei ist nicht Bestandteil des Pakets und wurde nicht geändert.

## Regression wiederholen

Vom Projektordner eine ausschließlich lokale statische Testumgebung erstellen:

```sh
editor_preview=$(mktemp -d /private/tmp/weconnect-editor-check.XXXXXX)
ln -s "$PWD/public/assets" "$editor_preview/assets"
ln -s "$PWD/public/vendor" "$editor_preview/vendor"
ln -s "$PWD/tests" "$editor_preview/tests"
python3 -m http.server 8139 --bind 127.0.0.1 --directory "$editor_preview"
```

`http://127.0.0.1:8139/tests/support/editorjs-paste.html` öffnen und „Regressionen prüfen“ betätigen. Erwartet: 13 bestandene Prüfungen. Die Testseite speichert synthetischen Inhalt ausschließlich im lokalen Browser unter `editor-paste-fixture`. Sie greift auf keine Datenbank zu.
