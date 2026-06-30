# v1214 – Angebotsliste 500-Fix nach „Meine Freigaben“

## Fehler behoben

- `/admin/offers/` konnte nach v1212/v1213 einen HTTP 500 auslösen.
- Ursache war ein falscher Funktionsaufruf bei der Prüfung der Freigabespalten:
  - falsch: `db_column_exists($pdo, 'offers', 'approval_status')`
  - korrekt: `db_column_exists('offers', 'approval_status')`
- Dadurch wurde ein `PDO`-Objekt an eine Funktion übergeben, die einen Tabellennamen als String erwartet.

## Korrigiert

- Prüfung der Spalten `approval_status` und `approval_responsible_contact_id` korrigiert.
- Betrifft nur die Angebotsliste und den Scope `Meine Freigaben`.
- Die Änderung aus v1213 für zonenweise Preiserhöhung in `%` oder `€` bleibt enthalten.

## Keine Änderungen

- Keine Änderungen an Header/Logo.
- Keine Änderungen an Fehlerseiten.
- Keine Änderungen an Frachtmatrix-Berechnung außer dem bereits enthaltenen v1213-Stand.
