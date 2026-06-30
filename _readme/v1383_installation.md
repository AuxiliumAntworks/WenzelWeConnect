# Installation v1383

1. Paket vollständig über den bestehenden Programmstand kopieren.
2. Keine neue Datenbankmigration ausführen.
3. Die zuvor fehlgeschlagene Umsatzzuordnung erneut speichern.

Hinweis: Bei dem bisherigen Fehler wurde die externe Kundenzuordnung möglicherweise bereits in `customer_external_ids` gespeichert, bevor das Aktualisieren der Umsätze am Fremdschlüssel abgebrochen wurde. Das ist unkritisch. Beim erneuten Speichern erkennt v1383 die vorhandene Zuordnung und verwendet deren verifizierte ID.

## Funktionstest

1. **Umsätze → Zuordnungen** öffnen.
2. Eine offene Translogica-Kundennummer auswählen.
3. Unternehmen und Haupt-, Projekt- oder Subadresse wählen.
4. **Zuordnung speichern**.
5. Prüfen, dass keine SQLSTATE-Fehlermeldung erscheint und die historischen Umsätze dem Unternehmen zugeordnet sind.
