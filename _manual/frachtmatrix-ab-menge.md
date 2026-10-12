# Frachtmatrix: „ab Menge“ je Angebotszeile

Stand 07.10.2026: isoliert umgesetzt, lokal geprüft und für den Nutzerupload im Projektordner bereitgestellt. Noch kein Upload und keine produktive Abnahme.

## Verhalten und Bestand

Nutzerentscheidung: ausschließlich „ab x EUP“ anzeigen; Preise und Berechnung unverändert. Unter jeder Zeilenbezeichnung steht die Checkbox „ab Menge“ im bestehenden `uk-checkbox`-Muster. An-/Abwählen aktualisiert die Vorschau; die vorhandenen Speicherbuttons übernehmen die Einstellung. Keine freie Änderung der Menge oder Einheit. Der gespeicherte Präfix gilt für diesen Angebotsbaustein, Angebotsausgabe und neu erzeugte PDFs. Zentrale Tarifbezeichnungen bleiben unverändert. Historische PDF-Dateien werden nicht geändert.

Der Präfix wird im vorhandenen Angebotszeilentext gespeichert und in die vorhandenen Snapshots übernommen. Keine Migration, Konfiguration, neue Route oder Aktivierung. Alte offene Formulare ohne das neue Feld behalten den gespeicherten Zustand. Übermittlung enthält je angezeigter Zeile einen ausdrücklichen Aus-Wert; ungültige oder fehlende Werte ändern nichts. Schreibbereich: Angebot, Baustein (einschließlich ausdrücklich ungebundener Altzeilen), Tarif und vorhandene Zeile. Alle Zonen einer Zeile werden innerhalb einer Transaktion aktualisiert. Bestehender Zugangs-/Bearbeitungs-/CSRF-Weg bleibt erhalten, keine neuen Grants oder abweichenden Sysadminregeln.

Angebotskopien und neue Versionen übernehmen den gespeicherten Text. Neunummerieren erhält das „ab“; die bestehende Nummerierungslogik bleibt wirksam. Angebots-/PDF-Sortierung ignoriert den Präfix, damit die Zeilenreihenfolge nicht allein durch die Kennzeichnung wechselt. Die Gruppierung der schon bestehenden Neunummerierungsabfrage verwendet den ausgewählten Mengen-Ausdruck ausdrücklich, damit kein mehrdeutiger Spaltenname entsteht.

## Upload und Rückweg

Genau die sieben Laufzeitdateien in `frachtmatrix-ab-menge-upload.json` gehören zusammen. Reihenfolge dort: neuer Service, neue Teilview und JavaScript zuerst, danach Speicher-/PDF-Service und Controller, Hauptview zuletzt. Serverdateien vorher sichern und zwischenzeitliche Änderungen abgleichen; Dateien vollständig übertragen und atomar ersetzen. JavaScript wird in der Hauptview über SHA-256 versioniert. Tests und Dokumentation sind keine zusätzlichen Runtime-Abhängigkeiten.

Vor lokaler Übergabe die vier bisherigen PHP-Dateien zweimal lesend mit dem Server abgeglichen; Ausgangsstände identisch. Keine produktiven Daten-/Speicher-/Versandaktionen ausgeführt; Angebot 658 / Baustein 9021 nur lesend angesehen. Isolierte Arbeitskopie und Ausgangssicherungen: `/private/tmp/weconnect-freight-ab-20261007`.

Rückweg: gesicherte bisherige Dateien wiederherstellen; Datenbank nicht zurückspielen. Bereits gespeicherte `ab`-Texte bleiben als Angebotsdaten bestehen, werden von der früheren Katalogdarstellung aber gegebenenfalls überblendet. Keine pauschale Bereinigung gespeicherter Texte.

## Prüfungen

- Neue Regression mit tatsächlichem Speicher-Service und isolierter SQLite-Datenbank: Ein-/Ausschalten, Wiederholung, Altformulare, ungültige Werte, leere Altbezeichnungen, fremde Angebots-/Baustein-/Tarifzeilen, unveränderte Preise/Mengen/zentraler Tarif, Snapshot/PDF, Sortierung, Neunummerieren und Rollback; Markup-Escaping und Kontrollzustände.
- Bestehende Matrix-, PDF-Daten-, PDF-Renderer-, Snapshot-Isolations-, Navigations- und Monolith-Auslagerungsregressionen bestanden. Kopier-/Versionierungsregression um den Präfix erweitert und bestanden. Der bestehende Kopiertest meldet drei abgefangene Aktivitätsbenachrichtigungswarnungen wegen unvollständiger synthetischer Kundenspalten; Kopierprüfungen erfolgreich, kein Nachrichtenversand.
- PHP-Syntax, JavaScript-Syntax und Design-System-Audit bestanden. Grafikrichtlinienprüfung ausgeführt: 468 bestehende Risikosignale; keine neue CSS-/Radius-/Farbvariante eingeführt.
- Tatsächliches Tabellenmarkup mit synthetischen Daten im Browser vor/nach Änderung bei 1440 px und schmaler Mobilansicht (375–390 px) angesehen. An-/Abwählen, Tastatur/Leertaste, Speichern/Wiederladen, lange Bezeichnung, Null-/Negativpreise und fehlende Zellen geprüft. Die Browserfixture persistiert die neue Auswahl über Session und ruft den echten Service gegen die synthetische Datenbank auf; der vollständige Speicherweg wird separat durch den Integrationstest geprüft.
- Zwei PDFs durch die echte lokale Angebots-Pipeline erzeugt, beide Seiten gerendert und visuell verglichen: ausschließlich der beauftragte Präfix in der Matrix verändert, Preise und Layout erhalten. Keine operativen PDFs neu erzeugt.

## Offene Abnahme und Grenzen

- Nach Nutzerupload normale Neuladung der Frachtseite prüfen: neuer JavaScript-Hash, initialisierte Checkboxen und Darstellung auf Desktop/Mobil. Danach einen konkret autorisierten Testfall speichern und Angebots-/PDF-Ausgabe kontrollieren. Abschlusskriterium: Auswahl bleibt nach Laden erhalten und verändert ausschließlich den Präfix; keine unangemeldeten Schreibtests mit operativen Angeboten.
- Lokale visuelle Prüfung betrifft die geänderte Matrixfläche und synthetische PDFs; übrige Formulare, alle Benutzerrollen und produktive PDFs nicht erneut abgenommen. Die neuen Schreibabfragen wurden mit SQLite (MySQL-Syntaxadapter), nicht in einer neuen nativen MariaDB-Testserie geprüft.
- Bestandsdarstellung: Matrix mobil horizontal scrollbar; sehr lange Zeilenwerte passen nicht vollständig in das vorhandene Eingabefeld (Vollwert/Tooltip vorhanden). Desktop-Aktionsbuttons ragen bereits vor der Änderung in den rechten Eingabefeldbereich. Kein zusätzlicher Layoutumbau beauftragt; separat zu entscheiden, kein Nachweis allgemeiner Richtlinienkonformität.

## Darstellungsnachbesserung vom 07.10.2026

Kompaktere Matrix und wieder sichtbare Pfeilicons: siehe `frachtmatrix-kompakt.md`. Für bereits vorhandenes „ab Menge“ genügt das dort genannte Paket mit drei Laufzeitdateien. Die ursprüngliche Uploadliste wurde um die gemeinsame CSS-Datei ergänzt und die beiden View-Prüfsummen aktualisiert.
