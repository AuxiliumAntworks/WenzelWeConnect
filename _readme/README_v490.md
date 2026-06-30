# v490 – Freigabeprozess ausgelagert

## Änderung
Der Freigabebereich wurde von der Angebotsseite entfernt.

## Angebotsseite
Im Aktionsbereich bleibt nur eine kompakte Statuszeile sichtbar:

- Freigabestatus
- Freigabeverantwortlicher
- Button `Freigabe`

Dadurch bleibt beim Bearbeiten und Prüfen des Angebots mehr Platz für die eigentlichen Angebotsdaten und Bausteine.

## Eigene Freigabeseite
Neue Seite:

```text
/admin/offers/approval?id=ANGEBOTS_ID
```

Dort enthalten:

- aktueller Freigabestatus
- Freigabeverantwortlicher
- Freigabe erneut anfordern
- Entscheidung/Rückmeldung
- Änderungswünsche
- vollständiges Freigabeprotokoll
- Versand-/Abstimmungsprotokoll

## Prozesslogik
Mehrere Änderungsrunden sind vorgesehen:

1. Freigabe anfordern
2. Rückmeldung/Änderungswunsch
3. Angebot intern überarbeiten
4. Freigabe erneut anfordern
5. Freigabe bestätigen
6. Kundenversand freigeben

## Versandlogik
Kundenversand bleibt weiterhin gesperrt, solange keine bestätigte Freigabe vorliegt.
Interner Versand bleibt möglich.
