# v585 – Lead-ID nach Anlage korrekt ermitteln

- Behebt die Meldung „Lead nicht gefunden“ direkt nach dem Speichern eines neuen Leads.
- Ursache: Der globale SQL-Audit-Wrapper erzeugt nach dem Lead-INSERT einen Audit-Datensatz. Dadurch konnte `PDO::lastInsertId()` die Audit-ID statt der neuen Lead-ID zurückgeben.
- Die ID wird nun zuerst gegen die Tabelle `leads` verifiziert und bei Bedarf über eine enge Insert-Signatur des gerade erzeugten Datensatzes aufgelöst.
- Erst nach erfolgreicher Verifikation erfolgt der Redirect auf `/admin/leads/show?id=...`.
