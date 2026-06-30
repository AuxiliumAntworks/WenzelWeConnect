# v1327 – FTL-Beladungsart Kranbeladung

- Neue FTL-Beladungsart **Kranbeladung** ergänzt.
- Auswahl steht in Schnell-Preisanfragen und in der direkten Erfassung des Bausteins **Frachtkosten Tagespreise / SPOT** zur Verfügung.
- Neue FTL-Relationen enthalten die Auswahlwerte:
  - seitliche Beladung
  - Heckbeladung
  - Kranbeladung
- `loading_type=crane` wird strukturiert gespeichert und bei erneutem Bearbeiten korrekt vorausgewählt.
- Kranbeladung wird in Preisanfrage-Übersicht, Detailansicht, Mailausgabe, Angebotsdaten und PDF korrekt ausgegeben.
- Beim Einlesen älterer Beschreibungen wird der Text **Kranbeladung** erkannt und dem strukturierten Wert `crane` zugeordnet.
- Bestehende Werte `side` und `rear` bleiben unverändert kompatibel.
- Keine Datenbankmigration erforderlich.

Build-ID: `v1327_ftl_crane_loading`
