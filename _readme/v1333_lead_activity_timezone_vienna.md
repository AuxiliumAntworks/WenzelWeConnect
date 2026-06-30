# Installation v1333

1. Paket vollständig über den bestehenden Programmstand kopieren.
2. Optional in der produktiven `.env` ergänzen:

   `APP_TIMEZONE=Europe/Vienna`

   Der Eintrag ist nicht zwingend erforderlich, da `Europe/Vienna` der feste Standardwert ist.
3. PHP-FPM/Hosting-Cache bei Bedarf neu laden.
4. Unter `/admin/customers/show?id=36` den Bereich „Leads & Aktivitäten“ prüfen.

## Erwartetes Ergebnis

- Österreichische Sommerzeit wird automatisch als UTC+02:00 berücksichtigt.
- Österreichische Winterzeit wird automatisch als UTC+01:00 berücksichtigt.
- Alte Outlook-E-Mail-Leads werden ohne Datenbankänderung korrekt angezeigt.
- Manuell erfasste Termine werden nicht zusätzlich verschoben.
