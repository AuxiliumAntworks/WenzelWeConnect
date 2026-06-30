# v1133 – Lead-Detail „Lead nicht gefunden“ behoben

## Problem
Beim Aufruf einer Lead-Detailseite konnte trotz vorhandener Lead-ID die Meldung „Lead nicht gefunden.“ erscheinen, wenn die zugehörige Kundenverknüpfung nicht sauber aufgelöst werden konnte.

## Lösung
- Lead-Detailabfrage von INNER JOIN auf LEFT JOIN umgestellt.
- Fehlender oder gelöschter Kundendatensatz blockiert die Lead-Detailseite nicht mehr.
- Fallback-Anzeige: „Öffentliche Anfrage / Kunde fehlt“.
- `wenzel_lead_full()` und Outlook-Synchronisierung ebenfalls robuster gemacht.
- Öffentliche Anfrage speichert ihre eigene Request-ID nicht mehr über `lastInsertId()`, sondern verifiziert sie über den eindeutigen Token.
- Sammelkunde „Öffentliche Anfragen“ wird nach Anlage immer nochmals über Kundennummer oder Name ermittelt; keine Rückgabe einer durch Audit verfälschten `lastInsertId()`.

## Geänderte Dateien
- `public/index.php`
