# v424 – Tarifmatrix: Zonen löschen final persistent

- `/admin/settings/tariff-matrix`
- Zonen-Löschen arbeitet jetzt über ein eigenes Delete-Formular je Zone statt über das große Matrix-Speicherformular.
- Dadurch werden `action`, `set_id` und `zone_id` zuverlässig übertragen.
- Neuer Persistenz-Guard `freight_tariff_deleted_zones` verhindert, dass gelöschte Zonen beim Öffnen oder Speichern aus Zonenmodell-/Länder-Stammdaten wieder synchronisiert werden.
- Abhängigkeiten werden explizit bereinigt:
  - Matrixpreise
  - Matrix-PLZ-Bereiche
  - Angebots-Frachtzeilen verlieren nur die Zonenzuordnung
- Reihenfolge der verbleibenden Matrixzonen wird erneut normalisiert.
