# v1270 customer_uid_duplicate_on_vies_button

## Änderung

- Beim Klick auf **Firmendaten übernehmen** in der Kundenanlage/-bearbeitung wird die eingegebene UID jetzt sofort gegen bestehende Kunden geprüft.
- Wenn die UID bereits vorhanden ist, werden keine VIES-Firmendaten ins Formular übernommen.
- Der bestehende Kunde wird direkt in einer Warnmeldung angezeigt und kann über **Bestehenden Kunden öffnen** aufgerufen werden.
- Die bestehende harte Prüfung beim Speichern bleibt unverändert aktiv.

## Technik

- Erweiterung der Route `/admin/customers/check-vat` um UID-Dublettenprüfung vor dem VIES-Abruf.
- Erweiterung des Frontend-Handlings beim Button `Firmendaten übernehmen` um `duplicate_customer`-Antworten.
- Keine Datenbankänderung.
