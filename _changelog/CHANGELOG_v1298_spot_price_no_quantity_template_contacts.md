# v1298_spot_price_no_quantity_template_contacts

## Fracht SPOT / Tagespreis

- Preisdefinition korrigiert: Preis ist ein Positionspreis je Zeile.
- Die Anzahl der Lademittel beeinflusst den Preis nicht mehr.
- Gilt konsistent für:
  - Preisanfrage / Preisantwort
  - Live-Berechnung der Preisantwort
  - Baustein Frachtkosten SPOT
  - PDF-Gesamtpreis Tagespreis/SPOT
  - Plaintext-Ausgabe
- Texte und Feldbezeichnungen von „Einzelpreis“ auf „Positionspreis“ umgestellt, damit keine Multiplikation pro Lademittel suggeriert wird.

## Angebotsvorlage Spot / Kontaktbausteine

- Kontakt-Gesamtbaustein übernimmt bei Vorlagen jetzt nur jene Kontakt-Child-Bausteine, die in der Vorlage tatsächlich ausgewählt sind.
- Wenn „Ansprechpartner“ in der Vorlage nicht angehakt ist, wird der Ansprechpartner-Child nicht automatisch durch die Kontakt-/PDF-Fallback-Logik ergänzt.
- Die Unterdrückung wird im Kontakt-Gesamtbaustein gespeichert und von PDF-Fallback sowie Auto-Ergänzung respektiert.

## Technische Prüfung

- `php -l public/index.php`: OK
