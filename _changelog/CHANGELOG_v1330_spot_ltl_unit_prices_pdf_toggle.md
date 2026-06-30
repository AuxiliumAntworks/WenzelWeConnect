# v1330 – Einzelpreise für Stückgut/LTL im Tagespreis-PDF

- Im Baustein „Frachtkosten Tagespreise / Frachtkosten SPOT“ wurde ein optionaler Schalter ergänzt:
  - „Einzelpreise für Stückgut / LTL im PDF andrucken“
- Standardzustand ist deaktiviert, damit bestehende Angebote unverändert bleiben.
- Bei Aktivierung erhalten ausschließlich LTL- und Stückgut-Tabellen im PDF die zusätzliche Spalte „Einzelpreis“.
- FTL-Relationen und sonstige Zeilen bleiben unverändert.
- Der Gesamtpreis wird weiterhin separat unter den Tagespreispositionen ausgegeben.
- Leere Einzelpreise werden im PDF mit einem Gedankenstrich dargestellt.
- Die Einstellung wird je Angebotsbaustein im bestehenden `data_json` gespeichert; keine Datenbankmigration erforderlich.
