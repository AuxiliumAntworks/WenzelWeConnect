# v1196 Lead Outlook Missing Event Recreate Fix

## Problem
Bei Leads, deren verknüpfter Outlook-Termin in Outlook gelöscht wurde, konnte Microsoft Graph melden:

> The specified object was not found in the store.

In diesem Zustand wurde der Button **Neu in Outlook anlegen** nicht zuverlässig angezeigt, wenn die alte `outlook_event_id` noch am Lead gespeichert war oder der Status nur als `error` gespeichert wurde.

## Lösung
- Microsoft-Graph-Fehler auf fehlende/gelöschte Outlook-Objekte werden zentral erkannt.
- Lead-Detailseite zeigt **Neu in Outlook anlegen**, wenn der gespeicherte Outlook-Termin nicht mehr existiert.
- Auch Fehlertexte wie `The specified object was not found in the store` lösen die Wiederanlage-Logik aus.
- Beim Sync wird bei fehlendem Outlook-Objekt nicht mehr versucht, das alte Event zu patchen; stattdessen wird die alte Event-ID entfernt und ein neuer Termin erstellt.
- Outlook-Abgleich markiert fehlende Events sauber als `deleted_in_outlook`.

## Geändert
- `public/index.php`
