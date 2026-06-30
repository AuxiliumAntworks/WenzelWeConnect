# v1361 – Microsoft OAuth SQL-Parameterkorrektur

## Behoben

- Der Microsoft-OAuth-Callback brach mit `SQLSTATE[HY093]: Invalid parameter number` ab.
- Ursache war die mehrfache Verwendung desselben benannten PDO-Parameters in SQL-Statements bei der Anlage des persönlichen Microsoft-Postfachs.
- Die betroffenen Statements verwenden jetzt eindeutige Parameter für `can_read` und `can_read_attachments`.
- Dieselbe Fehlerklasse wurde vorbeugend auch beim Hinzufügen und Aktualisieren von Shared Mailboxes sowie beim Speichern von Standardkonto, Standardpostfach und Standardabsender korrigiert.

## Datenbank

- Keine neue Migration erforderlich.
- Ein abgebrochener OAuth-Versuch kann nach Installation erneut durchgeführt werden.
