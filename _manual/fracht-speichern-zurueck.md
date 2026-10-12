Erweiterung vom 08.10.2026: Auf Nutzerpräzisierung für alle Angebotsbausteine. Aktueller Umfang/Prüfstand: `bausteine-speichern-zurueck.md` und `bausteine-speichern-zurueck-upload.json`.

# Frachtbearbeitung: Speichern und zurück

Stand 08.10.2026: lokal geprüft und im normalen Projektordner bereitgestellt. Nutzerupload und produktive Abnahme offen. Keine Migration, keine Aktivierung und keine CSS-/JS-Änderung.

## Verhalten

Die Fracht-Speicherleiste ergänzt „Speichern und zurück“ direkt vor „Speichern und weiter“. Gemeinsames `wc-button--icon` mit linkem UIkit-Pfeil und bestehender dunkelblauer Navigationsfarbe. Tooltip: „Speichert mit aktuellem Status und öffnet den vorigen Baustein“. Matrix, Preise, Zeilen und gewählter Bearbeitungsstatus werden über dieselbe Transaktion gespeichert wie bei den bestehenden Aktionen. Erst danach erfolgt der Rücksprung. „Offen“ und „übersprungen“ werden nicht automatisch auf „fertig“ gesetzt.

Die Vorgängersuche verwendet dieselbe aktive Angebots-/Gruppenreihenfolge wie die bestehende Nachfolgersuche. Fremde, deaktivierte oder unbekannte Bausteine werden nicht als Vorgänger geöffnet. Gibt es keinen Vorgänger, führt die erfolgreiche Speicherung zur Angebotsübersicht. Ohne Bausteinbezug wird die Zusatzaktion nicht angezeigt; ohne Matrix bleibt die bestehende leere Ansicht unverändert. Keine zusätzlichen fachlichen Rechte oder Statusübergänge. Andere Bausteinformulare bleiben unverändert.

## Zusammengehöriger Uploadumfang

1. `app/Services/OfferStructureService.php`
2. `app/Services/OfferBlockNavigationService.php`
3. `app/Services/OfferFreightSaveService.php`
4. `app/Views/offers/freight-save-dock.php`

Neue Navigationsmethoden vor Speicherdienst und View bereitstellen, dann vollständig normal neu laden. Der Git-gesteuerte Upload umfasst möglicherweise weitere parallele Projektänderungen; die Paketliste filtert ihn nicht. Prüfsummen: `fracht-speichern-zurueck-upload.json`. Vier bestehende Tests erweitert; Dokumentation/Designregel/Changelog gehören ebenfalls zur Übergabe.

Vorheriger Serverstand und lokale Sicherung: `/private/tmp/weconnect-freight-prev-jba7rz7x/server/` bzw. `before/`. Rückweg: die vier gesicherten Dateien gemeinsam wiederherstellen. Bereits gespeicherte Matrixwerte und Status bleiben erhalten, kein Datenbank-Restore.

## Nachweise und offene Abnahme

- Genannte produktive Frachtseite lesend aufgenommen: fünf Aktionen vorhanden, Rückwärts-Speicheraktion fehlte. Gemeinsamer Kopf-Rücksprung vorhanden. Vier Serverdateien vor Entwicklung und unmittelbar vor Bereitstellung per SFTP gelesen und mit dem lokalen Ausgangsstand identisch.
- Isolierte SQLite-/MariaDB-Tests: Statuserhalt für offen/fertig/übersprungen, Preise/Snapshot, richtiger Vorgänger und Rückfall ohne Vorgänger, Angebot-/Bausteinbegrenzung, inaktiver Vorgänger, unbekannte/fremde IDs, gesperrtes Konto, Rollenentzug und atomarer Rollback bestanden. Bestehende Weiter-/Abschluss-/Übersichtsaktionen, alte Formulare und Ordnungsregressionen bestanden.
- PHP-Syntax und gezielter Design-System-Audit bestanden. Vorbestehender Quelltexttest `offer_freight_new_structure_test.php` scheitert identisch vor/nach Änderung bei Zeile 84 („offer matrix zone and row labels must come from the central tariff matrix“); keine Nebenänderung zur Anpassung dieses Tests.
- Desktop und 320-px-Mobilansicht visuell geprüft: alle sechs Iconaktionen in einer Zeile, jeweils 44 × 44 px; Statusauswahl und Tastaturfokus sichtbar. Gemeinsames Kopf-Rücksprungmuster unverändert, im Rendertest geprüft. Keine neuen CSS-/JS-Assets oder Cacheversion nötig.
- Lokaler Browser-POST wurde von Chrome mit `ERR_BLOCKED_BY_CLIENT` blockiert; daher kein erfolgreicher Ende-zu-Ende-Browser-Speichernachweis. Formularzuordnung und Aktion sind im DOM-Test geprüft, tatsächliche Speicherung/Weiterleitung in SQLite und nativer MariaDB. Kein produktiver Schreibtest.

Offen bleibt nach Nutzerupload die Abnahme der tatsächlich ausgelieferten Aktion, ihres Tooltips und der normalen Asset-/Komponenteninitialisierung auf Desktop/Mobil. Produktiven Speichertest nur an einem konkret autorisierten Testfall durchführen; keine operativen Preise allein für Tests ändern.
