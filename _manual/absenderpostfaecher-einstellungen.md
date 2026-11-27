# Absenderpostfächer in Einstellungsübersicht und -menü

Stand 26.11.2026 · Status: im Projektordner bereitgestellt, lokal geprüft, **nicht hochgeladen, Zielsystem nicht geprüft**.

## Anlass

Global Mind: Im Angebotsversand erschien „Kein Microsoft-Absender verfügbar“, obwohl w.moritz@global-mind.at bei Microsoft verbunden ist. Lesende Ist-Prüfung 26.11.2026: Für Mandant 2 (GlobalMind) gibt es keinen Eintrag in `tenant_m365_sender_grants`. Der Benutzer 33 ist kein Sysadmin. Ohne Mandantenfreigabe bietet `TenantM365SenderAccess` daher keinen Absender an. Die Verwaltungsseite `/system/settings/mail-senders` war bisher nur über den Button „Absenderpostfächer“ in den Maileinstellungen erreichbar.

## Nutzerentscheidungen 26.11.2026

1. Alle Mandanten (gemeinsamer Katalog `SettingsNavigationCatalog`).
2. Gruppe „Mail“, nach „Mailvorlagen“. Titel „Absenderpostfächer“, Text „Microsoft-Postfächer je Mandant als Absender freigeben.“, Icon `mail`.
3. Sichtbar nur für Benutzer, die die Seite öffnen dürfen. Das sind dieselben Benutzer wie bisher beim Controller: Sysadmin oder Recht `tenant_operation_permissions` Bereich `mail` für mindestens einen Mandanten. Kein Eintrag bei Ansichtswechsel oder Impersonation.
4. Nur im Wenzel-Arbeitsbereich. Die Seite bleibt bei weiteren Mandanten durch `TenantAreaBoundary` gesperrt, der Katalog filtert sie dort heraus. Die Freigaben für GlobalMind und WeCombi erfolgen über die Mandantenreiter auf der Seite.
5. Rechte unverändert. Produktiv (26.11.2026) haben nur Sysadmins und WeConnect Admin (für Wenzel) Zugang. Für `tenant_operation_permissions` gibt es weiterhin keine Pflegeoberfläche.

## Umsetzung

- `TenantM365SenderAdministration::menuVisible()` verwendet dieselbe Regel wie der Controller (`TenantOperationSettings::contexts(…,'mail')`, Schema vorhanden).
- `SettingsNavigationCatalog`: Eintrag in der Gruppe „Mail“, je Request und Benutzer zwischengespeichert. Bei einem DB-Fehler kein Eintrag. Kennzeichen „M“ (mandantenbezogen). Übersicht und beide Menüs nutzen denselben Katalog.
- Seite, Rücksprung („Maileinstellungen“), Rechte und Freigabelogik sind unverändert. Keine Migration, keine Daten- oder `.env`-Änderung, keine neuen Assets.

## Prüfungen (lokal)

- `tests/tenant_m365_sender_grants_mariadb_test.php` (isolierte MariaDB, erweitert um sichtbar für Sysadmin, Mail-Admin mit Schreib- und Leserecht; nicht sichtbar für Mitglied, Superadmin, gesperrten Sysadmin, Rollenentzug und gesperrten Mail-Admin): grün.
- `tests/settings_tenant_navigation_test.php` (erweitert um Position, Text, Kennzeichen „M“, Menü gleich Übersicht, gerendertes Desktop-/Mobilmenü, Ansichtswechsel/Impersonation, ohne Zugang): grün. Gegenprobe mit altem Katalog: rot wie erwartet.
- `tests/settings_navigation_test.php`: grün.
- Vorbestehend rot und im Ausgangsstand identisch: `tests/lead_introduction_test.php` (BudgetAccess-Stub) und `tests/monolith_growth_guard_test.php`.
- **Nicht durchgeführt:** Sichtprüfung im Browser (Desktop/Mobil). Lokal stand keine aktuelle Webinstanz zur Verfügung. Nach dem Upload in Übersicht `/system/settings/offers` und in beiden Menüs prüfen.

## Upload

Manifest `absenderpostfaecher-einstellungen-upload.json`: `app/Admin/SettingsNavigationCatalog.php` und `app/Tenancy/TenantM365SenderAdministration.php`. Keine Migration.

Sicherung des vorherigen Stands (hashgleich mit Server): `../WeConnect-Sicherungen/20261126-absenderpostfaecher-einstellungen/` mit SHA256SUMS und LIESMICH.

## Danach (Bedienung)

Als Sysadmin (z. B. WeConnect Admin) im Wenzel-Arbeitsbereich: Einstellungen → Mail → Absenderpostfächer → Reiter „GlobalMind“ → gewünschte Postfächer freigeben.

Hinweis: Auf der Seite steht weiterhin der Bestandshinweis „Der bestehende Angebotsversand wird dadurch noch nicht umgestellt.“ Er ist inhaltlich veraltet, weil der Mandanten-Angebotsversand die Freigaben nutzt. Unverändert gelassen, Klärung offen.
