# Matrix: Checkbox „bis Menge“

Stand 13.10.2026: lokal umgesetzt und geprüft, im Projektordner zum Nutzerupload bereitgestellt. Kein Upload und keine produktive Abnahme durch den Agenten.

## Bedienung

In der Angebotsmatrix steht „bis Menge“ bei den Mengenzeilen neben „ab Menge“. Beim Ankreuzen wird die andere Auswahl abgewählt; beide können auch ausgeschaltet sein. Beispiel: `3 Pal.` → `bis 3 Pal.`. Vorhandene importierte bis-Zeilen sind bereits angekreuzt. Komplettladung und historische WP-Zeilen erhalten keine Mengen-Checkboxen.

Die Auswahl gilt für die jeweilige Angebotsmatrix und wird mit den vorhandenen Speicheraktionen gespeichert, erneut geladen sowie im Angebotsstand/PDF dargestellt. Mengen, Sendungsgesamtpreise und zentrale Tarifdaten werden durch den Checkboxwechsel nicht verändert. Die Funktion ist wie „ab Menge“ eine Mengenkennzeichnung. Bestehende Umrechnungsaktionen bleiben eigenständige Aktionen; diese Erweiterung führt keine automatische Umrechnung aus.

## Umsetzung und Schutz

Gemeinsame vorhandene Komponenten `wc-check`, `uk-checkbox`, `w-matrix-row-from` und `w-actions`; Desktop nebeneinander, schmale Ansicht untereinander. Keine CSS-Änderung. Der vorhandene Inhalts-Hash im Skriptverweis der Frachtansicht versioniert das geänderte JavaScript automatisch. Der Rücksprung bleibt einmalig über `page_back_action()` im gemeinsamen Kopf.

Bestehender Controller/Speicherservice und expliziter Angebot-/Baustein-/Tarifbezug; keine Route, neue Berechtigung oder Monolith-Erweiterung. Gebundene SQL-Parameter, escaped Ausgabe und Akteursfelder bleiben erhalten. Ungültige oder widersprüchliche Checkboxwerte ändern die betroffene Kennzeichnung nicht. Alte offene Formulare ohne bis-Feld setzen gespeicherte bis-Kennzeichnungen nicht zurück. Checkboxänderung und Snapshot werden gemeinsam zurückgerollt, falls der Angebotsstand nicht vollständig gespeichert werden kann.

NIS2: Einordnung und amtliche Quellen des am selben Tag geprüften [Palettenstaffelpakets](matrix-palettenstaffeln.md#nis2-im-betroffenen-umfang) gelten unverändert. Im Umfang relevant sind falsche Mengenkennzeichnung, Teiländerungen und Zugriff auf andere Angebotsbausteine; abgesichert durch Eingabeprüfung, bestehende Zugriffspfade, Transaktion, Bestandsschutz und isolierte Regressionen. Keine neuen Abhängigkeiten, Secrets, externen Runtime-URLs, Jobs, Änderungen an MFA, Mandantentrennung oder Kryptografie. Betriebliche Einstufung, Verantwortlichkeiten und Vorfallprozesse bleiben gemäß `07-sicherheit-und-notfall.md` Betreiberaufgabe; keine NIS2-Konformitätsbehauptung.

## Prüfungen und Grenzen

- `offer_freight_row_label_test.php`: ab/bis/ohne, Speichern/PDF, numerische Reihenfolge, importierte Obergrenzen, alte/offene und ungültige Formulare, Voll-/WP-Zeilen, HTML-Escaping, Rollback, unveränderte Preise/Mengen/Stammdaten und andere Angebote/Bausteine.
- `offer_freight_pallet_tiers_test.php`: isolierte MariaDB ohne Netzwerk/Event-Scheduler, tatsächlicher Speicherservice mit getrennten Requests, Wiederladen/PDF, alle 54 Originalbeträge, Snapshot und absichtlich ausgelöster Fehler-Rollback. Synthetische Datenbank gelöscht, lokale Instanz gestoppt.
- `offer_freight_until_quantity_browser_test.js`: tatsächliche vollständige View mit synthetischer Seitenhülle, Vorher/Nachher bei 1440/390 px, Checkboxen und Tastatur, gegenseitiges Abwählen, Formulardaten und erneute Darstellung, lange Bezeichnungen, 44-px-Klickflächen, alle 54 Preise, kompletter Tabellenbereich, Rücksprung und Skript-Hash. Die Browserprobe selbst schreibt keine Datenbank; Speicherung separat über echte Services geprüft.
- Bestehende Matrixservice-, PDF-Daten-/Renderer-, Kopier-, Mandanten-PDF-, Parser-, Snapshot-Isolations- und Speicheraktions-/Rechteprüfungen bestanden. Der Speicheraktionstest enthält normalen Benutzer, Sysadmin ohne Einzelgrant, gesperrtes Konto und Rollenentzug. Keine neue produktive Rollenabnahme.
- Beide PDF-Renderer als synthetische Tabellenprobe gerendert und visuell geprüft: bis-Kennzeichnung, 54 unveränderte Beträge und rechtsbündige Preisfelder. Kein produktiver Gesamt-PDF-/Versandtest. Vorhandene SimplePdf-PHP-8.5-Deprecation und Testfixture-Hinweise der Kopierprüfung unverändert.
- PHP-/JS-Syntax und Design-System-Audit bestanden; Grafikprüfung weiterhin 468 Bestandshinweise. Ein zusätzlich versuchter separater Umrechnungstest startete mangels seiner eigenen lokalen `offerprice`-Instanz nicht; die Palettenstaffelprüfung umfasst die vorhandenen Umrechnungs-/Nummerierungsaktionen erfolgreich.

Nachweise: `_docs/pruefnachweise/matrix-bis-menge/`. Bekannte Bestandsgrenzen bleiben: horizontale mobile Scrollmatrix (allgemeine Richtlinie „Tabellen und Listen“), abgeschnittene lange Bezeichnungen mit vollständigem Tooltip, am rechten Rand der letzten Zonenspalte in der 390-px-Probe eine leichte Abschneidung (Spaltenende bei ca. 396 px). Vorher/Nachher identische horizontale Geometrie; keine zusätzliche Designkorrektur beauftragt. Das neue Checkboxpaar ist lesbar und überschneidungsfrei. Keine uneingeschränkte Layoutkonformität behauptet.

## Upload und Rückweg

Die **fünf Laufzeitdateien** in [matrix-bis-menge-upload.json](matrix-bis-menge-upload.json) gemeinsam übertragen. Voraussetzung ist das vorherige Palettenstaffelpaket; dessen sieben hier betroffene bzw. referenzierte Serverdateien wurden vor und unmittelbar nach der isolierten Arbeit ausschließlich lesend mit dem lokalen Ausgangsstand verglichen und waren bytegleich. Kein Schemawechsel, keine Migration oder gesonderte Aktivierung.

Reihenfolge bei Einzeldateiübertragung: Zeilenlabel-Service, PDF-Datenservice, Speicherservice, JavaScript, zuletzt Zeilenlabel-Partial. Vorher Dateien sichern. Der Nutzer startet den Upload; die Manifestliste filtert einen pauschalen Projektupload nicht. Andere parallele Änderungen bleiben erhalten. Die frühere Palettenstaffel-Uploadliste ist auf den gemeinsamen aktuellen Stand einschließlich JavaScript aktualisiert.

Rückweg vorzugsweise Vorwärtskorrektur. Rücknahme nur als zusammenhängendes Dateipaket aus der Sicherung, ohne Datenbank-Restore. Gespeicherte bis-Kennzeichnungen bleiben Datenbestand; ältere Oberfläche/Label-Ausgabe unterstützt generische bis-Kennzeichnungen nicht vollständig. Bei notwendiger Rücknahme betroffene Zeilen nicht erneut mit der älteren Oberfläche bearbeiten, bis die Unterstützung wiederhergestellt ist.

Offen nach Nutzerupload: normal neu laden, neuen Skript-Hash und vollständig initialisierte Checkboxen sowie Desktop/Mobil im Zielsystem lesend prüfen. Produktives Speichern/Neuladen/PDF nur an einem ausdrücklich autorisierten synthetischen Testangebot. Keine operativen Daten, Freigaben, Nachrichten, Kundenlinks oder Versandaktionen zu Testzwecken geändert.
