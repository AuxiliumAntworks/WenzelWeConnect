# Installation v1057

1. Paket einspielen.
2. Migration `database/migrations/120_offer_block_structure_mapping.sql` ausführen.
3. Unter **Einstellungen → Bausteine** die Strukturzuordnungen kontrollieren.

Die Anwendung legt die Spalte zusätzlich zur Laufzeit an, falls die Migration noch nicht ausgeführt wurde. Die Migration wird dennoch empfohlen, da sie die bekannten Systembausteine initial zuordnet.
