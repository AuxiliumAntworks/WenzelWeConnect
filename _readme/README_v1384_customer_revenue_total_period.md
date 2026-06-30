# Installation v1384

1. Paket vollständig über den bestehenden Programmstand kopieren.
2. Browser- und gegebenenfalls Proxy-/CDN-Cache für `revenue-charts.js` leeren.
3. Keine Datenbankmigration ausführen.

## Funktionstest

1. Kundenakt öffnen, zum Beispiel `/admin/customers/show?id=130`.
2. Register **Umsätze** öffnen.
3. Prüfen, dass unter **Zeitraum** zuerst **Gesamt** und danach die Jahre absteigend angezeigt werden.
4. **Gesamt** wählen.
5. Prüfen, dass Kennzahlen, Diagramme, Quellenvergleich und Adresstabelle alle vorhandenen Jahre berücksichtigen.
6. Einen einzelnen Jahresbutton wählen und anschließend zurückkehren; die jeweilige Auswahl muss gespeichert bleiben.
