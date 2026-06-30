# v1151 Superadmin Ansicht als Funktion

## Neu
- Superadmins können das System temporär aus Sicht einer anderen Rolle/Funktion anzeigen.
- Neue Seite: `/admin/system/view-as-role`.
- Rollenansicht wirkt auf die Berechtigungsprüfung `Auth::can()`.
- Aktive Prüfansicht wird als Warnhinweis im Backend angezeigt.
- Benutzerrollen werden nicht verändert; die Auswahl gilt nur für die aktuelle Session.

## Zweck
- Berechtigungen aus Sicht von z. B. Innendienst, Außendienst oder Viewer prüfen.
- Gesperrte Funktionen reagieren mit der normalen Rechteprüfung.
- Aktionen werden weiterhin unter dem echten Superadmin-User protokolliert.

## Geändert
- `app/Auth/Auth.php`
- `app/Admin/Layout.php`
- `public/index.php`
