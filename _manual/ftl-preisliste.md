# Komplettladung-Preisliste für das große Offert

Stand 08.10.2026: isoliert implementiert und lokal geprüft; im Projektordner zum Nutzerupload bereitgestellt. Der Nutzer meldete beim Ausführen von Migration 400 Warnung #1265. Der Agent hat keinen Upload und keine produktiven Datenänderungen ausgeführt; produktive Abnahme weiterhin offen.

## Korrektur zur Warnung #1265 (08.10.2026)

Die erste Fassung von Migration 400 verwendete `block_type='freight'`, obwohl das vorhandene ENUM `freight_table` verlangt. Durch `INSERT IGNORE` kann der Eintrag trotz Warnung mit leerem ENUM-Wert angelegt worden sein. Der frühere MariaDB-Test bildete diese Spalte fälschlich als VARCHAR nach; seine Aussage zur Schemakompatibilität war daher unvollständig.

Migration 400 ist für neue Installationen korrigiert. **Wenn 400 bereits mit dieser Warnung ausgeführt wurde, anschließend `401_repair_ftl_price_list_block_type.sql` ausführen.** Ein Löschen oder Neuerstellen des Bausteins ist nicht erforderlich. 401 korrigiert ausschließlich den leeren/ungültigen Typ des Katalogeintrags `freight.ftl_price_list`; individuelle Bezeichnungen, Konfiguration, Angebotsinstanzen und Preise bleiben erhalten. Wiederholtes Ausführen ist unbedenklich. Wenn der Eintrag noch gar nicht existiert, zuerst die korrigierte 400 ausführen. Am normalen Migrationsweg werden 400 und 401 in Reihenfolge verarbeitet; ein bereits als erledigt registrierter Schritt 400 muss nicht zurückgesetzt werden.

Der Korrekturumfang besteht aus den beiden SQL-Dateien; keine weiteren Laufzeitdateien sind für diese Fehlerkorrektur erforderlich. Der Test verwendet jetzt die tatsächliche ENUM-Definition aus Migration 016, reproduziert Warnung 1265 und prüft Neuinstallation, Reparatur, Wiederholung sowie Erhalt vorhandener Inhalte unter strengem SQL-Modus. Lokal bestanden; produktive Reparatur und Kontrolle stehen noch aus.

Prüfabfrage nach 401:

```sql
SELECT code, block_type FROM offer_blocks WHERE code = 'freight.ftl_price_list';
```

Erwartet: genau ein Eintrag mit `block_type = freight_table`.

## Bedienung

Eigenständiger, wiederverwendbarer Baustein „Komplettladung-Preisliste“ (`freight.ftl_price_list`) in einer Komplettladung- oder Teil- und Komplettladung-Leistungsgruppe. Bestehende Spot-/Frachtbausteine bleiben erhalten. Der Baustein wird bestehenden Angeboten nicht automatisch hinzugefügt.

1. Den gemeinsamen Ladeort eintragen.
2. Excel-Zellen einschließlich Länderüberschriften kopieren und in „Preisliste aus Excel“ einfügen. Alternativ drei Spalten Land, Entladeort, Preis verwenden. Ländername oder ISO-Code ist möglich; die Ausgabe schreibt Ländernamen aus.
3. „Importvorschau aktualisieren“ zeigt die erkannten Länder, Entladestellen und Preise. Tabulatoren aus Excel werden im vorhandenen Editor.js als sichtbare Spaltentrenner `|` erhalten.
4. Mit den vorhandenen Bausteinaktionen speichern. Einleit-/Ausleittext, Status, Navigation und Seitenumbrüche bleiben wie bisher bedienbar.

Die Preise sind Verkaufspreise je Komplettladung in EUR für alternative Entladestellen; es gibt keine Gesamtsumme. Darstellung als kompakte Tabelle je Land mit einem gemeinsamen Ladeort. Quelle und Preiszeilen werden im Angebot gespeichert; spätere Katalogänderungen ersetzen keine gespeicherten Preise. Leeren des Editors und Speichern entfernt die Preiszeilen ausdrücklich.

Der vorhandene Texteditor samt gemeinsamer Variablenauswahl wird verwendet. Die strukturierten Importzeilen benötigen konkrete Länder, Orte und Beträge: dort eingefügte Variablen müssen vor der Preisprüfung durch Werte ersetzt werden. Variablen in Einleit- und Ausleittext funktionieren im bestehenden Angebotskontext. Es erfolgt keine dynamische Preisberechnung aus Textvariablen.

Maximal 500 Entladestellen und 200 KB Editorquelle pro Baustein. Unterstützte Beträge beispielsweise `1650`, `1.650,00 EUR`, `1 650,50` und `1650.50`. Unbekannte Länder, fehlende Spalten, doppelte Ziele innerhalb eines Landes, negative/ungültige Preise und andere Währungen werden mit Zeilenhinweis abgewiesen. Ungültige Eingaben bleiben zur Korrektur erhalten. Zwischenzeitlich geänderte Bausteine werden vor Überschreiben geschützt.

Die Datei `ftl-preisliste-aktuelle-liste.txt` enthält die 21 übermittelten Ziele mit Tabulatoren. Ortsnamen wurden entsprechend der Vorlage übernommen (auch „Stuttgard“ und „Györ“); keine stillschweigende Ortskorrektur. Der tatsächliche Ladeort ist noch einzutragen. Die Liste wurde keinem operativen Angebot zugeordnet.

## Bereitstellung und Migration

Der genaue Umfang einschließlich SHA-256 steht in `ftl-preisliste-upload.json`. Die dort unter `runtime_and_migration` genannten 23 Dateien zusammen bereitstellen; `documentation` mit übergeben. Testdateien unter `local_tests` bleiben lokal und müssen nicht auf den Webserver. Keine isolierten Testserver, Testdatenbanken, PDFs, Zugangsdaten oder temporären Werkzeuge hochladen.

Vor Upload Sicherung der betroffenen Serverdateien erstellen. Die Änderungen wurden gegen den tatsächlichen Serverstand lesend abgegrenzt; parallele lokale Änderungen blieben erhalten. Nach weiteren Änderungen vor einem späteren Upload erneut vergleichen.

Zuerst das vollständige Laufzeitpaket, danach die korrigierte Migration `400_offer_ftl_price_list.sql` und `401_repair_ftl_price_list_block_type.sql` über den bestehenden Migrationsweg ausführen. Voraussetzung ist Migration 398 (`service_group_kinds`/`service_group_terms`). Migration 400 legt ausschließlich einen zusätzlichen Katalogbaustein, seine Kategorie und Straßenzuordnung an. Sie ist wiederholbar und erhält vorhandene individuelle Katalogwerte. Keine bestehenden Angebote oder Vorlagen werden umgeschrieben. Kein neues Schema, Cronjob, externer Dienst oder Umgebungsparameter. Keine Mandanten-Betriebsfreigabe wird aktiviert.

Das neue JavaScript erhält seine URL-Version aus dem Dateiinhalt. Nach normalem Neuladen im Zielsystem Editor, Variablenauswahl, Importvorschau und geladenes `/assets/admin/ftl-price-list.js?v=…` kontrollieren. Anschließend anhand eines ausdrücklich festgelegten Testangebots Anlage/Zuordnung, Speichern/Neuladen, Kopieren/Versionieren, PDF und den vorhandenen Freigabe-/Archivablauf abnehmen. Produktiven Versand oder Statuswechsel nicht allein zur Prüfung auslösen.

Rückweg: neue Verwendung des Katalogbausteins über die bestehende Katalogverwaltung deaktivieren; gespeicherte Angebotsinstanzen und Daten erhalten. Nach erster Verwendung nicht einfach die Renderer/Editor-Dateien zurückrollen, da bestehende Instanzen diese benötigen. Keine pauschale Datenbankrücksicherung. Solange der neue Baustein noch nie verwendet wurde, können die gesicherten Laufzeitdateien gemeinsam zurückgespielt werden; Katalogeintrag dann deaktiviert lassen.

## Prüfungen und Grenzen

- PHP-/JavaScript-Parsergleichheit für alle 21 Originalzeilen, Centbeträge, Unicode, Editor-Roundtrip, verschiedene Preisformate, ungültige Eingaben, Duplikate, Mengenlimit, leere Listen und sichere HTML-Ausgabe.
- SQLite-Speichern/Neuladen sowie isolierter nativer MariaDB-Schreibtest: normaler Bearbeiter, globaler Sysadmin ohne Einzelgrant/Mitgliedschaft, gesperrtes Konto, Rollenentzug, veraltetes Formular, falscher Angebotsbezug, gesperrtes Angebot und bestehende Mandanten-Betriebsgrenze. Migration wiederholt und individuelle Katalogbezeichnung erhalten.
- Bestehende Baustein-, Fracht-, Logistik-, Kopier-, Validierungs- und PDF-Regressionen. Der bestehende Kopiertest protokolliert seine bekannten SQLite-Fixture-Warnungen zur fehlenden Spalte `default_sales_contact_id`, besteht jedoch; kein Nachrichtenversand.
- Tatsächliche gemeinsame Formularansicht isoliert bei 1440 und 390 Pixeln geprüft: Rücksprung im gemeinsamen Kopf, zweispaltige Felder auf Desktop/einspaltig mobil, bündige Eingabekanten, Excel-Paste, 21-Zeilen-Vorschau, lange Ortsnamen, fehlender Ladeort, ungültiger Preis, Variablenauswahl, Ein-Klick-Speichern und Wiederladen. Gemeinsame `wc-section`-/`wc-form-grid`-Komponenten, bestehender Editor und responsive UIkit-Tabelle verwendet. Kein neuer lokaler CSS-Sonderstil.
- Echte mPDF-Ausgabe mit 21 Zielen (3 Seiten im Testangebot) und 180 langen Zielen (15 Seiten); relevante Tabellen-/Umbruchseiten visuell geprüft, alle 180 Ziele genau einmal und in korrekter Reihenfolge nachgewiesen. Länderüberschriften bleiben mit erster Preiszeile zusammen. Mandanten-PDF-Komposition separat ohne Live-Datenzugriff geprüft.
- Syntax, Klassenimporte und Design-System-Audit bestanden. Produktiver Ausgangsbildschirm und alle 13 veränderten Bestandsdateien lesend mit dem Server abgeglichen.

Offen: Nutzerupload, produktive Migration, tatsächliche Zielsystemdarstellung einschließlich Cache/Asset-Version und fachliche Endabnahme nach Upload. Vollständige produktive Freigabe-, Versand-, Kundenlink- und Archivdurchläufe wurden nicht ausgeführt. Bestehende Regressionen und isolierte Prüfungen ersetzen diese Abnahme nicht.
