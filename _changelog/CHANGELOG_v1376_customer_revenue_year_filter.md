# v1376 – Jahresfilter für Umsätze im Kundenakt

## Neu

- Im Register **Umsätze** der Kundenakte werden die vorhandenen Umsatzjahre dynamisch als Buttons angezeigt.
- Die Jahre stammen aus den vorhandenen Umsatzbuchungen des Unternehmens beziehungsweise seiner Konzernstruktur und werden absteigend sortiert.
- Das aktuelle Jahr ist die Standardauswahl, sofern Daten dafür vorhanden sind; andernfalls wird das neueste verfügbare Jahr verwendet.
- Das zuletzt gewählte Umsatzjahr wird je Kunde in der Benutzersitzung gespeichert.
- Unternehmensumsatz, Konzernumsatz, Quellenvergleich, Deckungsbeiträge und Adressumsätze werden vollständig auf das gewählte Jahr begrenzt.
- Links zu Unternehmensauswertung, Konzernauswertung und Buchungen übernehmen den gewählten Jahreszeitraum.

## Konsistenzkorrektur Shipping.net

- Die SN-Kundennummer wird im Umsatzbereich als Primärschlüssel gekennzeichnet.
- Die SN-Adressnummer wird ausdrücklich nur noch als informativ angezeigt.
- Bei adressbezogenen Shipping.net-Umsätzen wird die SN-Kundennummer statt der informativen SN-Adressnummer dargestellt.

## Technik

- Keine Datenbankmigration erforderlich.
- Stylesheet-Cacheversion auf `v1376` erhöht.
