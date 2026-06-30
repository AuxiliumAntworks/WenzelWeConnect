# v548 – UID-Prüfung direkt im Kundendetail

## Neu

Auf der Kundendetailseite kann die UID jetzt direkt geprüft werden:

```text
/admin/customers/show?id=...
```

## Änderungen

- Button **UID prüfen** im Aktionsbereich
- Button **Jetzt prüfen** im Bereich **UID-Prüfprotokoll**
- Prüfung läuft per AJAX gegen den bestehenden Endpoint:

```text
/admin/customers/check-vat
```

## Verhalten

- Es werden die beim Kunden gespeicherten Stammdaten verwendet:
  - UID
  - Land
  - Firmenname
  - rechtlicher Name
  - Straße
  - PLZ
  - Ort
- Ergebnis wird direkt angezeigt
- Prüfung wird gespeichert
- Seite lädt danach neu und springt zum Prüfprotokoll

## Schutz

- Doppelklickschutz auf der Show-Seite
- bestehender serverseitiger Duplikatschutz bleibt aktiv
