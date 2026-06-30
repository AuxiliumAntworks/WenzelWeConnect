# Installation v1376

1. Paket vollständig über den bestehenden Projektstand kopieren.
2. PHP-/OPcache bei Bedarf leeren.
3. Browsercache für das zentrale Design-System neu laden.
4. Eine Kundenakte mit Umsatzdaten öffnen und das Register **Umsätze** prüfen.

## Erwartetes Verhalten

- Vorhandene Jahre erscheinen als Buttons, zum Beispiel `2026`, `2025`, `2024`.
- Nach Auswahl eines Jahres bleiben alle Kennzahlen und Tabellen auf dieses Jahr eingeschränkt.
- Beim Verlassen und erneuten Öffnen derselben Kundenakte bleibt das zuletzt ausgewählte Jahr erhalten.
- Weiterführende Umsatzseiten öffnen mit dem ausgewählten Jahreszeitraum.

Es ist keine Datenbankmigration erforderlich.
