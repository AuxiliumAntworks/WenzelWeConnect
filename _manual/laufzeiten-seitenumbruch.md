# Seitenumbruch vor weiteren Laufzeiten

Stand 08.10.2026: lokal umgesetzt und geprüft, für Nutzerupload bereitgestellt. Upload und Zielsystemabnahme offen.

## Bedienung

Im Zusatzleistungsbaustein direkt unter „Weitere Laufzeiten“ die Auswahl „Seitenumbruch vor weiteren Laufzeiten im PDF“ verwenden:

- „Kein zusätzlicher Seitenumbruch“ ist der unveränderte Standard.
- „Neue Seite vor weiteren Laufzeiten“ beginnt den Laufzeitenabschnitt auf der nächsten PDF-Seite.

Die Auswahl wird mit den vorhandenen Bausteinaktionen gespeichert und beim erneuten Öffnen geladen. Sie gilt zusätzlich zum bisherigen Seitenumbruch vor/nach dem gesamten Baustein. Gibt es keine auszugebenden Zusatzleistungen oder keine weiteren Laufzeiten, entsteht an dieser Grenze keine zusätzliche Leerseite. Die enthaltene Standardlaufzeit bleibt separat. Die Filter-/Entfernungslogik und die automatische Ausgabe ohne erstes Bausteinspeichern bleiben erhalten.

Das Feld verwendet `wc-form-grid`, `wc-field` und `uk-select`, am Desktop kompakt halbbreit und mobil einspaltig. Bestehende Akkordeons, Editoren, Aktionen und der Rücksprung über `page_back_action()` bleiben erhalten. Maßgebliche Abschnitte: `_docs/grafik-und-designregeln.md`, „Seitenstruktur“, „Akkordeons“, Formulare und „Tabellen und Seitenumbrüche“.

## Technik und Übergabe

Die Einstellung wird additiv als Boolean `additional_transit_page_break_before` in den bestehenden Baustein-JSON-Daten gespeichert. Fehlende Werte bedeuten ausgeschaltet. Alte offene Formulare ohne dieses Feld erhalten eine vorhandene Einstellung. Der Wert wird bei normalem Speichern und bei der bestehenden Übernahme von Zusatzleistungen berücksichtigt. Ungültige Werte werden zurückgewiesen; keine Änderung an Berechtigungen, CSRF, Status- oder Bearbeitungssperren.

Der HTML-Renderer nutzt den vorhandenen zentralen Seitenumbruchmarker. Die bestehende Logistikgruppen-Komposition schließt Abschnitte vor dem Umbruch; mPDF führt den Umbruch als eigene Seite aus. Der native PDF-Fallback trennt die beiden Abschnitte ebenfalls über seine vorhandene Seitenwechselfunktion.

Acht PHP-Dateien gemäß `laufzeiten-seitenumbruch-upload.json` gemeinsam hochladen. Keine Migration, keine neuen Assets oder Aktivierungsschalter. Der bereits ausgelieferte Stand der getrennten Laufzeit-/Zusatzleistungstabellen ist Voraussetzung; die Serverdateien wurden vor Bereitstellung lesend verglichen. Vor Upload betroffene Serverdateien sichern. Rückweg: gesicherte Dateien zurücksetzen, keine Datenbank zurückspielen; gespeicherte Einstellung bleibt im JSON erhalten, der frühere Renderer ignoriert sie.

## Prüfung und Grenzen

- Isolierte Regression: Standard aus, ein/aus, fehlendes Feld in Altformularen, ungültige Werte, SQLite-Speicherung und normalisiertes Wiederladen, PDF-Datenaufbereitung und Logistikgruppen, leere Abschnitte, native Abschnittsgrenzen.
- Echte mPDF-Dateien mit Einstellung aus/ein erzeugt: zwei Seiten ohne und drei Seiten mit internem Umbruch. Text- und Bildprüfung aller Seiten; Zusatzleistungen auf Seite 2, weitere Laufzeiten bei aktivierter Option auf Seite 3. Native Zweitseitenprobe ebenfalls gerendert und visuell geprüft.
- Bestehende Laufzeiten-, Service-Renderer-, Kopf-Rücksprung- und PDF-Erzeugungstests sowie Syntax der acht PHP-Dateien und Design-System-Audit bestanden.
- Lokaler Browser mit synthetischen Daten: 1440 px Desktop und 390 px Mobil, Auswahl ein/aus, Speichern/Wiederladen, kompakte Feldbreite, vorhandene lange Akkordeontitel, Header-Rücksprung und keine Browserwarnungen/-fehler geprüft. Keine CSS-/JS-Änderung, daher keine zusätzliche Assetversion nötig.
- Im unveränderten `SimplePdf::text()` meldet PHP 8.5 eine vorhandene Nullable-Parameter-Deprecation; die native PDF-Probe ist erfolgreich. Kein beiläufiger Umbau dieses Bestandsbereichs.
- Angebot #659 ist bei der aktuellen lesenden Prüfung bereits „Gesendet“ und für Bausteinbearbeitung gesperrt. Status und Angebotsdaten wurden nicht geändert. Produktive Bedien-/PDF-Abnahme nach Nutzerupload noch offen; dafür eine regulär bearbeitbare Version verwenden. Kein Produktions-Speichertest durchgeführt.
