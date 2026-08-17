# Kundenadressauswahl bei Leads

## Installation

1. Datenbankmigration `_database/migrations/262_lead_customer_address.sql` ausführen.
2. Anwendung und statische Assets wie gewohnt veröffentlichen.

## Funktionsumfang

- Nach der Kundenauswahl stehen Hauptadresse, Niederlassungen und weitere
  Kundenadressen direkt im Lead zur Auswahl.
- Die Auswahl wird als `leads.customer_address_id` gespeichert; `NULL` steht für
  die Hauptadresse.
- Beim Wechsel des Kunden werden nur dessen Adressen angeboten und die
  Zuordnung wird serverseitig geprüft.
- Bei Terminen kann die gewählte Kundenadresse zugleich als Terminort
  übernommen werden.

