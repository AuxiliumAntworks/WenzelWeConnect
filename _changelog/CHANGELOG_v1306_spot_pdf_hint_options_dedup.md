# v1306 – SPOT-PDF: Hinweis-Optionen nur einmal ausgeben

## Korrigiert

- Im PDF-Hinweisblock des Frachtkosten-SPOT-Bausteins wurden ADR/B2C/Aviso/Ladebordwand teilweise mehrfach ausgegeben.
- Ursache: Optionsangaben wurden sowohl aus strukturierten Feldern als auch aus Positionsbeschreibungen erzeugt.
- Die PDF-Ausgabe verwendet ADR/B2C/Aviso/Ladebordwand jetzt ausschließlich aus strukturierten Feldern.
- Bestehende alte Beschreibungen werden defensiv bereinigt, damit bereits gespeicherte doppelte Optionszeilen nicht mehr im PDF erscheinen.

## Fachliche Ausgabe

Pro Position erscheinen die Optionsinformationen genau einmal, z. B.:

- kein Gefahrengut (ADR)
- Zustellung B2B
- kein Aviso
- Ladebordwand

## Geändert

- `public/index.php`
