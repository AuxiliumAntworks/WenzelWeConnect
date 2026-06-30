# v394 – Änderungsprotokoll Tabelle verbessert

## Geändert
- Tabelle im Änderungsprotokoll neu aufgebaut.
- Spaltenstruktur: Zeitpunkt, Benutzer, Bereich, Aktion, Datensatz, Änderungen, Rückgängig.
- Änderungen werden komprimiert als Anzahl angezeigt.
- Detailansicht pro Log-Zeile über Aufklappbereich.
- Vorher-/Nachher-Werte lesbarer dargestellt.
- Bereichs-Badges farblich differenziert.
- Schnellfilter um Aktion und Datumsbereich erweitert.
- Sticky Tabellenkopf und horizontale Scrollbarkeit ergänzt.
- Rückgängig-Aktion dezenter als Wiederherstellen-Button integriert.

## Technisch
- CSS-Version auf `v=394` erhöht.
- Neue Styles für `.w-logging-page`, `.w-log-table`, `.w-log-detail`, `.w-log-area-*`.
- Bestehende `change_logs`-Datenstruktur bleibt kompatibel.
