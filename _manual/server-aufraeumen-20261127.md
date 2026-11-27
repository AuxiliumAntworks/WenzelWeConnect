# Server aufräumen (Stand 27.11.2026)

Die folgenden Dateien liegen noch auf dem Produktivserver. Im Projektordner sind sie gelöscht, und der Code bindet sie nicht mehr ein. Geprüft: Hashabgleich und Suche nach Datei- und Pfadnamen in `app/`, `public/`, `tools/`.

| Datei auf dem Server | Grund |
| --- | --- |
| `app/Services/OfferPriceAdjustmentSettingsService.php` | Preiswartung entfernt (Nutzerentscheidung D3 neu, 26.11.2026) |
| `app/Views/settings/price-adjustments.php` | Preiswartung entfernt |
| `app/Views/customers/tenant-offers.php` | ersetzt durch die gemeinsame Kundenansicht (Teilpaket 1) |
| `app/Views/customers/tenant-tenders.php` | ersetzt (Teilpaket 2) |
| `app/Views/customers/tenant-leads.php` | ersetzt (Teilpaket 3) |
| `app/Views/customers/tenant-revenue.php` | ersetzt durch `customers/revenue.php` (Teilpaket 6) |
| `_database/migrations/563_tenant_offer_public_links.sql` | umbenannt zu `564_…` (Nummernkollision); Inhalt ist ausgeführt |

**Vorgehen:** die 7 Dateien auf dem Server löschen. Danach prüft der Agent per Hash, dass sie entfernt sind.

**Sicherung:** `../WeConnect-Sicherungen/20261127-server-aufraeumen/` (Serverfassungen, SHA256SUMS).
