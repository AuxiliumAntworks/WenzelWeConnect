# v437 – Logistik-Leistungen: Checkbox-Auswahl korrekt laden

## Korrektur
- Die Checkboxen in `/admin/offers/block-edit/` für den Baustein **Logistik-Leistungen** werden nach dem Speichern nicht mehr automatisch alle angehakt.
- Es wird nun gespeichert, ob die Zuordnung bewusst bearbeitet wurde (`logistics_child_ids_touched`).
- Vor der ersten Speicherung bleiben alle passenden Logistik-Bausteine aus Kompatibilitätsgründen vorausgewählt.
- Nach der ersten Speicherung gilt ausschließlich die tatsächlich gewählte Auswahl.
- Eine bewusst leere Auswahl bleibt leer und fällt nicht mehr auf „alle Bausteine“ zurück.

## Betroffene Logik
- Edit-Maske der Logistik-Zuordnung
- Speichern von `logistics_child_ids`
- PDF-Zusammenfassung unter **Logistik-Leistungen**
- Unterdrückung separat ausgegebener, zugeordneter Logistik-Einzelbausteine
