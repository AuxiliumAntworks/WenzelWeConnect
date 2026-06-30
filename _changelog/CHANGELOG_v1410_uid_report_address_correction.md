# v1410 – UID-Prüfberichte und VIES-Adresskorrektur

## Eigener Berichtsbereich

- Neue Übersicht `/admin/vat-checks` für alle monatlichen und manuellen UID-Prüfläufe.
- Eigene Detailseite `/admin/vat-checks/report?id=...` mit Kennzahlen, Filtern und Pagination.
- Filter für offene Adresskorrekturen, Abweichungen, ungültige UIDs, technische VIES-Fehler, erledigte Korrekturen und fehlerfreie Ergebnisse.
- Einstellungen und Prüfberichte sind fachlich getrennt; alte Berichts-URLs bleiben kompatibel.

## Adresskorrektur

Bei gültiger UID und relevanter Adressabweichung stehen je Prüfergebnis zwei Aktionen zur Verfügung:

- **Als Projektadresse korrigieren**
- **Als Niederlassungsadresse korrigieren**

Ablauf:

1. Die bisherige Hauptadresse wird als gewählter Adresstyp in `customer_addresses` gesichert.
2. Die eindeutig strukturierte VIES-Adresse wird als neue Hauptadresse in `customers` übernommen.
3. Korrekturtyp, Zieladresse, Zeitpunkt, Benutzer und Vorher-/Nachher-Snapshot werden am Prüfdatensatz protokolliert.
4. Der Vorgang läuft transaktional und ist gegen Doppelklicks abgesichert.

Nicht eindeutig in Straße, PLZ, Ort und Land zerlegbare VIES-Adressen werden nicht automatisch übernommen.

## Datenbank

Migration ausführen:

`_database/migrations/175_monthly_vat_address_corrections.sql`
