# v577 PDF-Struktur und Frachtmatrix-Auflösung korrigiert

## Problem
Die PDF-Ausgabe konnte weiterhin von der Angebotsansicht abweichen:

- Standalone-Bausteine wie `Zusatzleistungen` konnten durch die gruppierte PDF-Skip-Logik verschwinden.
- Die Frachtkosten-Diagnose meldete `0 auflösbare Matrixzeilen`, obwohl im Baustein eine Matrix-ID gespeichert war.
- Historische/alte Frachtzeilen ohne `block_instance_id` wurden in der PDF-Ausgabe nicht zuverlässig dem sichtbaren Frachtkosten-Baustein zugeordnet.

## Korrektur
- PDF-Child-Skip-Logik richtet sich jetzt zusätzlich nach der sichtbaren Nummerierung.
- Ein Baustein wird nur als Child übersprungen, wenn seine sichtbare Nummer tatsächlich zur Parent-Nummer passt, z. B. `1.2` zu Parent `1`.
- Ein Hauptpunkt wie `2 Zusatzleistungen` bleibt dadurch als Hauptpunkt erhalten.
- Logistik- und Kontaktgruppen filtern ihre Child-Ausgabe nach derselben sichtbaren Parent-Nummer.
- Frachtzeilenauflösung erweitert:
  1. direkte `block_instance_id`,
  2. globale alte Angebotszeilen mit passender `freight_tariff_set_id`,
  3. direkte Matrixauflösung aus der im Baustein gespeicherten Matrix-ID,
  4. historische globale Frachtzeilen ohne Blockbindung.
- Fracht-PDF-Check zeigt dadurch die wirklich für den aktiven Frachtbaustein auflösbaren Zeilen.
- SimplePdf-Fallback überspringt gruppierte Children nicht mehr, da dieser Fallback keine komplexen mPDF-Gruppen rendern kann.

## Geändert
- `public/index.php`
