# v1195 – Button „Neu in Outlook anlegen“ sichtbar machen

## Problem
Auf der Lead-Detailseite wurde der Button „Neu in Outlook anlegen“ nicht zuverlässig angezeigt, obwohl der Outlook-Termin gelöscht wurde.

## Ursache
Die Sichtbarkeit hing zu eng an `outlook_sync_status = deleted_in_outlook` oder am URL-Parameter `calendar_pulled=deleted`. Wenn der Löschstatus nur über den Outlook-Eingang oder einen abweichenden Statuswert erkennbar war, blieb der Button verborgen.

## Änderung
- Erkennung gelöschter Outlook-Termine erweitert.
- Zusätzlich wird `lead_outlook_inbox.status = deleted_in_outlook` geprüft.
- Weitere Statuswerte wie `deleted`, `removed`, `not_found` werden berücksichtigt.
- Wenn kein aktives Outlook-Event mehr vorhanden ist und der Lead terminfähig ist, kann ebenfalls neu angelegt werden.
- Buttontext vereinheitlicht: „Neu in Outlook anlegen“.

## Prüfung
- PHP-Syntaxprüfung `public/index.php` erfolgreich.
