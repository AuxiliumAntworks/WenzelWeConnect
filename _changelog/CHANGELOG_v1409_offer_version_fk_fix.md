# v1409 – Neue Angebotsversion: Fremdschlüssel-Fehler behoben

## Fehlerbild

Beim Anlegen einer neuen Angebotsversion konnte das Kopieren der Bausteine mit `SQLSTATE[23000] / 1452` abbrechen. `offer_block_instances.offer_id` verwies dabei auf keine vorhandene Angebots-ID.

## Ursache

Der zentrale Audit-PDO-Wrapper erzeugt nach einem INSERT einen zusätzlichen Eintrag in `change_logs`. Dadurch kann `PDO::lastInsertId()` bereits die Audit-ID statt der gerade erzeugten Angebots-ID liefern.

## Korrektur

- Neue Angebots-ID wird über die eindeutige `offer_number` aufgelöst.
- Angebot und Bausteininstanzen werden atomar innerhalb einer Transaktion kopiert.
- Bei einem Fehler wird die gesamte unvollständige neue Version zurückgerollt.
- Audit-Ereignis wird erst nach erfolgreichem Commit geschrieben.
- Die Korrektur gilt sowohl für „Neue Version anlegen“ als auch für „Duplizieren“.

Keine Datenbankmigration erforderlich.
