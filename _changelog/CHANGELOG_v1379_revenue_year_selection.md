# v1379 – Korrekte Jahresauswahl in der Umsatzübersicht

## Umsätze → Übersicht

- Der Zeitraum **Jahr** verwendet jetzt tatsächlich das ausgewählte Kalenderjahr.
- Bestehende URLs wie `period=year&from=2025-01-01&to=2025-12-31` werden rückwärtskompatibel als Kalenderjahr 2025 erkannt.
- Für den Zeitraum **Jahr** wird ein eigenes Auswahlfeld **Jahr** angezeigt.
- Die Jahresliste wird dynamisch aus den vorhandenen Umsatzdaten der gewählten Quelle und des ausgewählten Unternehmens beziehungsweise Konzerns erzeugt.
- Das aktuelle und das bereits ausgewählte Jahr bleiben auch ohne Buchungen auswählbar.
- Die Felder **Von** und **Bis** werden nur noch bei **Benutzerdefiniert** angezeigt und übertragen.
- Woche, Monat, Quartal und Halbjahr können einen vorhandenen Datumsanker aus bestehenden Links korrekt übernehmen, statt immer ungefragt auf den aktuellen Zeitraum zu springen.

## Filterverhalten

- Der Jahreswert wird zusammen mit den übrigen Filtereinstellungen gespeichert.
- Beim Wechsel zwischen Jahr und benutzerdefiniertem Zeitraum werden nur die jeweils relevanten Felder aktiviert.
- Das ausgewählte Unternehmen, die Quelle und die Auswertungsebene bleiben unverändert gekoppelt.

## Technik

- `RevenueService::periodRange()` um eine validierte Jahresauswahl und datumsbasierte Ankerlogik erweitert.
- Neue Methode `RevenueService::availableYears()` für dynamische, gefilterte Jahreslisten.
- Keine Datenbankmigration erforderlich.
- Build-ID: `v1379_revenue_year_selection`
