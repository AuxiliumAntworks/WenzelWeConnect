# v1362 – Weitere FTL-Beladungsarten

## Erweitert

- Die Auswahl **Beladung** in Schnell-/Tagespreis-Preisanfragen wurde um zwei Werte erweitert:
  - `Bitte definieren` (`loading_type=define`)
  - `Seiten- und Heckbeladung möglich` (`loading_type=side_rear`)
- Die bestehenden Werte bleiben unverändert verfügbar:
  - seitliche Beladung
  - Heckbeladung
  - Kranbeladung
- Die neuen Werte werden strukturiert gespeichert und beim erneuten Bearbeiten korrekt vorausgewählt.
- Ausgabe und Übernahme wurden für Preisanfrage-Listen, Detailansicht, Mail, Angebotsbaustein und PDF ergänzt.
- Beim Einlesen älterer Freitextbeschreibungen werden die neuen Bezeichnungen erkannt.

## Datenbank

- Keine Migration erforderlich; `loading_type` wird bereits als Textwert gespeichert.
