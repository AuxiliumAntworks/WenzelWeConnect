# v540 – UID-Prüfprotokoll im Kundenbereich

## Neu

Jede UID-/VIES-Prüfung wird gespeichert.

## Tabelle

```sql
customer_vat_checks
```

Gespeichert werden:

- Kunde
- eingegebene UID
- geprüfte UID
- Länderkennzeichen
- UID-Nummer
- gültig ja/nein
- technische Prüfung ok ja/nein
- Meldung
- Name laut VIES
- Adresse laut VIES
- VIES-Prüfdatum
- Benutzer
- Datum/Uhrzeit der Prüfung
- Raw JSON

## Anzeige

Im Kundendetailbereich:

```text
/admin/customers/show?id=...
```

gibt es jetzt den Bereich:

```text
UID-Prüfprotokoll
```

mit chronologischer Liste der letzten 50 Prüfungen.

## Endpoint

Die bestehende Prüfung über:

```text
/admin/customers/check-vat
```

speichert nach jeder Abfrage automatisch einen Protokolleintrag.
