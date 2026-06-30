# v1027 – PDF-Ausgabe ausschließlich aus Angebotsmatrix-Grunddaten

- Die Kopfzeilen oberhalb der Frachtmatrix im PDF wurden neu aufgebaut.
- Erste Zeile: Zonenmodell, Lademittel, Gewicht von/bis, Palettenhöhe und Stapelbarkeit.
- Zweite Zeile: Beschreibung aus den Grunddaten der Angebotsmatrix.
- Stammdaten aus Baustein-Einstellungen, Tarifmatrix oder Lademittel werden in dieser PDF-Kopfzeile nicht mehr beigemischt.
- Beim Übernehmen einer Stammmatrix in ein Angebot werden die Matrix-Grunddaten als Snapshot im Angebotsbaustein gespeichert.
- Beim Speichern der Grunddaten wird auch das Zonenmodell samt Bezeichnung im Angebotsbaustein gesichert.
- Keine Datenbankmigration erforderlich.
