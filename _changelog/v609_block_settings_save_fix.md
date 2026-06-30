# v609 – Speichern von Bausteinen in den Einstellungen

## Fehler
Beim Speichern eines bestehenden Bausteins unter `/admin/settings/blocks` wurde der aktuelle Datensatz im POST-Pfad nicht geladen. Die Variable `$editBlock` war deshalb nicht definiert, obwohl sie für Editor-Art, Bausteinart und bisherige Gruppenzuordnung benötigt wurde.

## Korrektur
- Der zu bearbeitende Baustein wird unmittelbar nach Auswertung der übermittelten ID aus `offer_blocks` geladen.
- Nicht vorhandene oder ungültige IDs werden kontrolliert zur Bausteinübersicht zurückgeleitet.
- Alle nachfolgenden Ableitungen verwenden nun den tatsächlich gespeicherten Datensatz.
