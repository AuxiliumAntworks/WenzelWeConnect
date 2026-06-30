# v1128 – Öffentliches Anfrageformular: isolierter UID-Endpunkt

- Öffentlichen Endpunkt `/anfrage/uid-check` und `/request/uid-check` isoliert.
- Keine Admin-Session, keine Kundenlogik, keine zentralen JSON-Helper im UID-Endpunkt.
- Endpoint liefert auch bei Fehlern immer JSON statt HTML-500-Ausgabe.
- Fehler werden serverseitig geloggt, der Client erhält eine neutrale Toast-Meldung.
- Keine Änderungen an Admin, Leads, Angeboten, Kunden, Navigation oder Datenbank.
