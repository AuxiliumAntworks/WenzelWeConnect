# v1145 – Kundenanlage: Firmendaten über UID/VIES übernehmen

## Geändert
- In der Kundenanlage `/admin/customers/create` wurde die bestehende UID-Prüfung zur Funktion **Firmendaten laden** erweitert.
- Bei gültiger UID werden VIES-Daten direkt in das Formular übernommen:
  - UID
  - Kundenname
  - rechtlicher Name, sofern leer
  - Straße
  - PLZ
  - Ort
  - Land
- Der VIES-Endpoint `/admin/customers/check-vat` liefert zusätzlich eine geparste Adresse (`parsed_address`).
- Die bereits vorhandene Straßen-Normalisierung bleibt aktiv: `Str.`/`Str`/`Strasse` wird als `Straße` übernommen.
- Der Datenvergleich sendet bei Neuanlage jetzt den korrekten Formularwert `customer_name` mit.

## Sicherheit
- CSRF bleibt aktiv.
- Rechteprüfung bleibt `customers.edit`.
- Es werden nur Formularfelder vorbelegt; gespeichert wird erst mit Klick auf **Speichern**.

## Prüfung
- PHP-Syntaxprüfung: `public/index.php` erfolgreich.
