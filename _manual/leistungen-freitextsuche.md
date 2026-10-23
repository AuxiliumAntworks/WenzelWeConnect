# Leistungen: Freitextsuche – 19.10.2026

Status: isoliert implementiert und lokal geprüft; drei Laufzeitdateien im normalen Projektordner für den Nutzerupload bereitgestellt. Noch kein Upload und keine produktive Abnahme der neuen Suche.

## Bedienung und Umfang

Die bestehende Leistungsübersicht unter `/system/settings/services` und ihrem Alias `/system/offers/services` erhält ein Feld „Freitextsuche“. Enter oder „Filtern“ durchsucht Bezeichnung, vollständige Beschreibung (einschließlich Editor-Inhalt), Laufzeit und zusätzlichen Preistext. Groß-/Kleinschreibung wird ignoriert, auch bei Umlauten. Alle durch Leerraum getrennten Wörter müssen irgendwo in diesen Feldern vorkommen; Reihenfolge und Feld dürfen unterschiedlich sein. Prozentzeichen, Unterstrich und sonstige Zeichen sind wörtlich, keine SQL-Platzhalter. Maximal 240 Unicode-Zeichen; ungültige Eingabeformen werden als leere Suche behandelt.

Frachtart, Typkategorie und Sparte schränken die Ergebnisse zusätzlich ein. Trefferzahl, Kennzahlen, Tabelle und Mobilkarten beruhen auf derselben gefilterten Menge. Ohne Suchtext bleibt der Bestand sichtbar; inaktive Leistungen sind weiterhin auffindbar. Suche und Filter bleiben bei Bearbeiten, Listenaktualisierung, Speichern, Validierungsrückkehr und Deaktivieren erhalten. „Zurücksetzen“ leert alle Filter. Die Auswahl verknüpfter Leistungen bleibt vollständig. Keine neue Route, Migration, Berechtigung, externe Verbindung, CSS- oder JavaScript-Datei.

## Upload und Rückweg

Nur diese drei Laufzeitdateien in dieser Reihenfolge hochladen:

1. `app/Services/OfferServiceSearch.php` (neu)
2. `app/Services/OfferServicesSettingsService.php`
3. `app/Views/settings/services.php`

Hashes: `leistungen-freitextsuche-upload.json`. Tests und synthetische Browserfixture gehören nicht ins öffentlich erreichbare Webverzeichnis. Die beiden Bestandsdateien wurden vor Bearbeitung und unmittelbar vor Bereitstellung lesend gegen den Server verglichen: identisch mit dem gesicherten Ausgangsstand. Vorhandene eigene Euro-/Prozentparameter bleiben erhalten; für diese beiden Dateien gilt jetzt dieses neuere Paket statt des älteren Parameterpakets. Keine neue Datenbankmigration erforderlich.

Vor Upload die beiden bestehenden Serverdateien sichern. Rückweg: zuerst alte View, danach alten Settings-Service zurückspielen; die neue reine Suchklasse kann ungenutzt liegen bleiben. Keine Datenbankrücksicherung und keine Rücksetzung zwischenzeitlich gespeicherter Leistungen. Offene Formulare bleiben kompatibel. Bei einem späteren Upload zwischenzeitliche Änderungen erneut abgleichen.

Nach Nutzerupload normal neu laden und Suchfeld, Enter/Filtern, mehrere Wörter, Kombination mit den drei Auswahlfiltern, Bearbeitungslink und Zurücksetzen auf Desktop und Mobil prüfen. Dafür reichen lesende GET-Aufrufe; keine operativen Leistungsdatensätze zu Testzwecken speichern. Ein Asset-Update ist nicht erforderlich.

## Prüfungen

Arbeitskopie `/private/tmp/weconnect-service-search-20261019`, ohne Produktivkonfiguration; synthetische SQLite-Daten. Syntax aller drei Laufzeitdateien und beider Testdateien geprüft. `tests/offer_service_search_test.php` prüft den tatsächlichen Settings-Service und die View: leere/ungültige Suche, Umlaute, mehrere Felder/Wörter, keine Treffer, kombinierte Filter, beide URL-Pfade, vollständige Verknüpfungsauswahl, Editieren, Speichern/Wiederladen und Deaktivieren sowie unveränderte Zahl der Katalogabfragen. Zusätzlich Editor-Klartext ohne Metadaten-Treffer, Eingabelänge und HTML-Escaping/XSS geprüft. Authentifizierungsgrenzen in dieser isolierten Fixture gestubbt; die vorhandenen produktiven Login-, Rechte- und Betriebsfreigabeaufrufe sowie Routenregeln wurden nicht verändert.

Bestehende Tests `offer_service_custom_catalog_test.php`, `offer_service_piece_goods_scope_test.php` und `offer_service_parameter_texts_test.php` bestanden. Grafikrichtliniencheck erfolgreich ausgeführt; weiterhin 468 bestehende projektweite Risikosignale, keine neue CSS-Regel.

Produktive Ausgangsseite lesend auf Desktop/Mobil aufgenommen. Lokale Browserprüfung bei 1440 px und 390 px: leeres und befülltes Suchfeld, langer Suchtext, Enter und Filtern, Trefferliste/Mobilkarte, Nulltreffer, Bearbeitungslink mit Suchwert und Zurücksetzen. Gemeinsames `uk-input` im bestehenden Filterraster; neue Suchzeile volle Breite für längere feldübergreifende Suchbegriffe, bestehende Auswahlfilter und Aktionen unverändert. Eingaben jeweils 44 px hoch; bestehende Desktop-Auswahlfelder fluchten, mobil eine Spalte und kein horizontaler Überlauf (390 px Dokumentbreite). Rücksprung genau einmal im gemeinsamen Seitenkopf mit unverändertem Ziel; globale Headerlogik unverändert. Keine Textareas oder Bearbeitungsfelder umgebaut.

Vorhandene Abweichung: Die helle lokale Filterfläche entspricht nicht der allgemeinen Farbvorlage aus `_docs/grafik-und-designregeln.md`, Abschnitt „Filter und Suche“. Gemäß Bestandsschutz keine ungefragte Umgestaltung. Produktivnavigation, komplette Editorinitialisierung und Rollenvarianten sind in der synthetischen Vorschau nicht vollständig nachgebildet. Zielsystemprüfung nach Upload bleibt offen; lokale Prüfung ist keine produktive Abnahme.

## Performance, Sicherheit und Betrieb

Suchbegriffe einmal je Request normalisiert; Klartext nur bei nicht leerer Suche und nach den vorhandenen Auswahlfiltern verarbeitet. Keine neue SQL-Abfrage, kein externer Aufruf, kein persistenter Suchcache und keine Schemaänderung. Der vollständige Katalog wird bereits bisher für die Liste und Verknüpfungsauswahl benötigt; dessen bestehendes Ladeverhalten bleibt erhalten. Neuer Zusatzaufwand linear zur Anzahl und Textlänge der verbleibenden Leistungen, Anzahl Suchwörter durch 240 Zeichen begrenzt.

Isolierter Vorher/Nachher-Vergleich des tatsächlichen Settings-Service, synthetische 5.000 Zeilen, je 20 Aufrufe, Median aus drei Prozessen, View-Ausgabe zur Vergleichbarkeit ausgeblendet: vorher 3.217,24 ms, nachher mit zwei Suchwörtern 3.295,33 ms; jeweils 20 Katalogabfragen, 12 MiB PHP-Spitzenspeicher, 5.000 Treffer. Kein Produktionsbenchmark und keine behauptete Beschleunigung. Messdaten in `performance.json` der Arbeitskopie.

Keine Erweiterung der gelesenen Datenmenge oder Zugriffsrechte; Suchtext gelangt nicht in SQL und wird in HTML escaped. Bestehende Sysadmin-, Kontoaktivitäts-, Rollenansichts-, Mandanten-, MFA-/Geräte- und CSRF-Regeln bleiben bestehen. Keine Versand-/Freigabe-/Archivaktion. NIS2 risikobezogen: Eingabegrenzen, sichere Ausgabe, Regressionen, Verfügbarkeit und rücksetzbares Dateipaket berücksichtigt. Die am selben Tag für das Leistungsparameterpaket konsultierten offiziellen Grundlagen und organisatorischen Nachweisgrenzen gelten unverändert (siehe `leistungsparameter-eigene.md`, Abschnitt „Sicherheit und NIS2“, sowie `07-sicherheit-und-notfall.md`). Keine neue rechtliche Betroffenheitsbewertung und keine Konformitätsbehauptung.

Offen: Nutzerupload der drei Dateien und anschließende lesende Desktop-/Mobilabnahme im Zielsystem.
