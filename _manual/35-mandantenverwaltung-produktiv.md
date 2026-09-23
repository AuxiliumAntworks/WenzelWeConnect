# Mandantenverwaltung im Produktivbetrieb

Stand: 23.09.2026. Die bisherige Bindung der Verwaltung an `APP_ENV=local` entfällt. Migration 340 wurde laut Nutzer am 23.09.2026 produktiv eingespielt. Codebereitstellung und Konfigurationsschalter sind noch zu bestätigen. Migration 341 wurde laut Nutzer ebenfalls produktiv eingespielt und ergänzt die anfängliche Sysadmin-Zuordnung.

## Aktivierung

1. Zusammengehörigen Anwendungsstand und Datenbank sichern. Die Änderung umfasst `TenantAdministrationAvailability`, die sieben Verwaltungscontroller, `OfferSettingsController`, `Layout`, die Benutzer-Bearbeitungsview und die angepassten Mandantenviews.
2. Im regulären Deployment Migration `340_tenant_administration.sql` über `tools/migrate.php` ausführen. Zuvor mit `php tools/migrate.php status` und `php tools/migrate.php migrate --dry-run` alle offenen Migrationen prüfen. Der reguläre Runner führt auch andere offene Migrationen aus. Migration 340 erwartet eine bisher ohne lokale Pilot-Mandantentabellen betriebene Datenbank. Bei vorhandenen Pilot-Tabellen ist ein gesonderter Schemaabgleich erforderlich; weder Tabellen löschen noch die Migration ungeprüft als ausgeführt markieren.
3. Migration `341_tenant_registry_sysadmins.sql` ausführen: Sie vergibt auf ausdrücklichen Nutzerwunsch bestehenden aktiven Sysadmin-Konten die separate Berechtigung für Mandantenpflege und Benutzerzuordnung. Erkennung wie `Auth::isSysadmin()` über Rollencode oder Rollenname `sysadmin`, ohne feste Benutzer-ID. Gesperrte/deaktivierte Konten, Admins und Superadmins erhalten dadurch keinen neuen Grant. Bestehende separate Grants bleiben erhalten. Es handelt sich um eine einmalige Einrichtung: spätere Rollenänderungen synchronisieren diesen separaten Grant nicht; bei Entzug zusätzlich den Eintrag in `tenant_registry_administrators` entfernen.
4. In der produktiven `.env` `TENANT_PERMISSION_UI=1` setzen. `APP_ENV` bleibt auf dem vorhandenen Produktionswert. PHP-FPM/OPcache gemäß regulärem Deployment aktualisieren.
5. Mit dem berechtigten Konto unter `/system/settings/offers` den Abschnitt **Mandanten & Rechte** öffnen. Mandantenpflege und Benutzerzuordnung prüfen. Direkte Zugriffe mit einem nicht berechtigten Konto müssen 403 liefern; bei Ansichtswechsel/Impersonation sind die Ziele gesperrt und die Links ausgeblendet.

Migration 340 legt ausschließlich Verwaltungstabellen einschließlich Rollen, Datenstufen, Aktionsrechten, Entwürfen, Umfangseinstellungen und Änderungsprotokollen an. Wenzel, GlobalMind und WeCombi werden mit gesperrtem operativem Zugang angelegt; bekannte Einstiegsdomains werden vorbelegt. Bestehende Kunden und Angebote erhalten keine neue Zuordnung. Keine Benutzer, Rollen, Mitgliedschaften oder Verwaltungsdelegationen werden automatisch vergeben. Die produktive Mandantentrennung und ihre Betriebsfreigabe sind ein eigener Schritt.

## Rechteverwaltung und Einrichtung

Aktive Sysadmins besitzen unmittelbar die höchste Verwaltungsberechtigung für alle Mandanten. `TenantAdministrationAuthority` prüft dafür bei jedem Zugriff die aktuelle globale Rolle über Code oder Name `sysadmin`. Keine gesonderte Delegation, Mandantenmitgliedschaft oder operative Mandanten-/Bereichsfreigabe ist zur Administration nötig; das gilt auch für später angelegte Mandanten. Eigene Mitgliedschaften, Rollen und Rechte sind für Sysadmins bearbeitbar. Gesperrte/deaktivierte Konten erhalten diesen Zugriff nicht.

Für andere Benutzer besitzen Mandantenpflege/Benutzerzuordnung und fachliche Rechteverwaltung getrennte Berechtigungen. `tenant_registry_administrators` erlaubt die Stammdatenverwaltung, gewährt jedoch keine fachliche Rechteverwaltung. Letztere verlangt weiterhin einen aktiven Benutzer, eine aktive Mitgliedschaft, einen freigegebenen Mandanten/Bereich sowie eine ausdrückliche Delegation in `tenant_permission_administrators`. Ohne diese Einrichtung liefert **Mandanten & Rechte** für Nicht-Sysadmins 403. Aktions- und Umfangsverwaltung verlangen Delegationsstufe 3. Die Migration richtet diese fachlichen Freigaben bewusst nicht automatisch ein.

Neue Mandanten bleiben deaktiviert. Der Selbstschutz für eigene Mitgliedschaften und Rollen bleibt für Nicht-Sysadmins bestehen. Formularsignatur, CSRF-Prüfung, Konflikterkennung und atomare Änderungsprotokolle bleiben wirksam. Die vorhandenen separaten lokalen Schalter für Design, Mandantenbetrieb, Arbeitsbereiche und operative Angebotswege werden durch diese Freigabe nicht verändert.

## Sysadmin-Verwaltung bereitstellen

Den Anwendungscode zusammen mit Migration `343_tenant_sysadmin_administration.sql` bereitstellen (lokaler Pilot: Migration 035). Sie ändert die Bearbeiterreferenz im Aktionsrechteprotokoll von der Mandantenmitgliedschaft auf das globale Benutzerkonto, damit auch Sysadmins ohne Mitgliedschaft vollständig protokolliert werden. Historische Einträge bleiben erhalten. Keine zusätzliche Sysadmin-Zuordnung per SQL nötig. Migration 341 bleibt als historische Migration unverändert; deren separat vergebene Registry-Grants sind unabhängig und bei einem vollständigen Berechtigungsentzug weiterhin gesondert zu entfernen.

Bei der ersten Rechtekonfiguration kann ein Sysadmin fehlende Angebotsbereichs-/Aktionspolicy-Zeilen anlegen; diese bleiben deaktiviert. Die Verwaltung aktiviert weder Mandanten noch operative Bereiche. Bestehende Fachrollen müssen weiterhin eingerichtet sein. Die Anpassung betrifft Mandanten-, Mitgliedschafts- und Rechteverwaltung, nicht die separaten operativen Rollout-Schalter. Feature-Schalter, Ansichtswechsel-Sperren, Formularsignatur, CSRF und Versionskonflikte bleiben wirksam.

Rollenentzug wirkt bei der nächsten Berechtigungsprüfung; erfolgreiche Schreibprüfungen sperren die betreffenden Datensätze innerhalb der Transaktion. Rückbau: vorherigen Anwendungscode gemeinsam wiederherstellen; der Audit-Fremdschlüssel auf `users` kann bestehen bleiben. Eine Rückkehr zur alten Mitgliedschaftsreferenz setzt voraus, dass alle historischen Bearbeiter eine passende Mitgliedschaft besitzen; keine historischen Protokolle löschen.

## Gemeinsame Einstiegsdomains

Migration `342_shared_tenant_entry_domains.sql` erlaubt dieselbe Einstiegsdomain bei mehreren Mandanten. Gemeinsam mit dem angepassten Anwendungscode bereitstellen; Einzelheiten zu Auflösung, Berechtigungsprüfung und Rückbau in Kapitel 32.

## Bestehende Benutzer Wenzel zuordnen

Das separat auszuführende SQL-Skript `_database/maintenance/assign_existing_users_to_wenzel.sql` ergänzt nach Migration 340 für alle zum Ausführungszeitpunkt vorhandenen Benutzer eine aktive Wenzel-Mitgliedschaft. Auch gesperrte/deaktivierte Konten erhalten die Mitgliedschaft; ihr Kontostatus bleibt unverändert. Bereits vorhandene Mitgliedschaften einschließlich deaktivierter Zuordnungen bleiben erhalten. Wiederholtes Ausführen ergänzt nur fehlende Zuordnungen. Später angelegte Benutzer werden nicht automatisch zugeordnet.

Das Skript auf der gewünschten Datenbank im Wartungsfenster ohne parallele Benutzer-/Mitgliedschaftsänderungen ausführen. Die Abschlussabfrage muss genau eine Zeile mit `fehlende_zuordnungen = 0` liefern. Fehlt der Mandant `wenzel`, wird nichts zugeordnet und die Abschlussabfrage liefert keine Zeile. Rollen, fachliche Rechte, Verwaltungsdelegationen und operative Mandantenfreigaben werden nicht vergeben. Der direkte SQL-Backfill schreibt kein personenbezogenes Verwaltungsprotokoll; Ausführung und Ergebnis im Deploymentprotokoll festhalten. Für einen gezielten Rückbau vorher den Mitgliedschaftsbestand sichern, damit bestehende Zuordnungen erhalten bleiben.

## Abschaltung und Rückfall

`TENANT_PERMISSION_UI=0` blendet die Einstiege aus und liefert an allen sieben Verwaltungsseiten vor Datenbankzugriff 404. Gespeicherte Rechte bleiben bestehen; der Schalter widerruft keine fachlichen Rechte. Für einen Code-Rollback den zusammengehörigen vorherigen Anwendungsstand wiederherstellen und OPcache/FPM aktualisieren. Die zusätzlichen Tabellen können bestehen bleiben; keine automatische Rückmigration oder Löschung von Verwaltungsdaten.

## Regressionen

- `php tests/tenant_sysadmin_administration_mariadb_test.php`: aktuelle Sysadmin-Rolle, alle/neue/deaktivierte Mandanten, Verwaltung ohne Delegation oder Mitgliedschaft, eigene Rechte, Audit, Konflikte und Rollenentzug.

- `php tests/settings_tenant_navigation_test.php`: Produktions-/Lokalsichtbarkeit, Abschaltung und Ansichtswechsel.
- `php tests/tenant_administration_availability_test.php`: alle sieben Controller für GET/POST, Login, Abschaltung und Ansichtswechsel/Impersonation.
- `php tests/tenant_administration_migration_mariadb_test.php`: isolierte MariaDB, regulärer Migrationsrunner, wiederholter Lauf, fehlende automatische Grants, Verwaltungsspeicherungen und Audit.
- Bestehende MariaDB-Regressionen für Registry, Mitgliedschaften und Berechtigungsverwaltung prüfen Delegationen, Selbstschutz, Konflikte, Rechteentzug und Audit-Rollback.

Die MariaDB-Tests verbinden sich ausschließlich mit der markierten synthetischen lokalen Instanz. Sie ändern keine produktiven Daten.


## Design und Menüstruktur je Mandant

Einstieg für SYSADMIN: `/system/settings/tenant-design`. Die Mandantenreiter bieten Grunddesign und sämtliche registrierten Mandanten, auch ohne eigene Mitgliedschaft oder gesonderte Designfreigabe. Die globale SYSADMIN-Rolle wird bei jedem Zugriff und beim Speichern erneut geprüft. Andere Benutzer behalten ihre ausdrücklich vergebenen Rechte in `tenant_design_permissions`. Ansichtswechsel/Impersonation sind für beide Verwaltungen gesperrt.

Design bearbeiten → Änderungen als Vorschau prüfen → Musterseite/PDF-Vorschau → Design speichern. Ungespeicherte Entwürfe bleiben benutzer- und mandantengebunden und laufen nach einer Stunde ab. Kopieren, Vererbung vom Grunddesign, Wiederherstellen, Versionsprüfung und Historie bleiben erhalten. `/system/settings/design-patterns?scope=<ID>` öffnet den gespeicherten Stand direkt. Ohne Auswahl wird der erste berechtigte Mandant geöffnet, ersatzweise das freigegebene Grunddesign (`scope=0`). Marken-/Firmenname und Farben kommen aus dem Profil; Status-/Aktionsfarben bleiben global. Vorschauen wechseln keinen operativen Arbeitsmandanten.

„Menüstruktur bearbeiten und prüfen“ öffnet `/system/settings/tenant-menu?tenant=<ID>`. Nur SYSADMIN kann vorhandene Menüpunkte umbenennen, innerhalb ihres Hauptbereichs gruppieren und sortieren sowie ausblenden. Neue Zieladressen sind ausgeschlossen. „Änderungen prüfen“ zeigt einen ungespeicherten Stand in der Übersicht und in der tatsächlichen Desktop-/Mobilnavigation; erst „Menüstruktur speichern“ übernimmt ihn. „Standardstruktur prüfen“ bereitet eine Rücksetzung vor, die ebenfalls gespeichert werden muss. Änderungen sind versioniert und in `tenant_menu_history` protokolliert. Der SYSADMIN-Einstieg im Benutzermenü bleibt unabhängig von ausblendbaren Menüpunkten erreichbar.

Gespeicherte Menüs wirken im aktivierten Arbeitsmandanten-Kontext sowie in den Design-/Menüvorschauen. Ohne aktiven Arbeitsmandanten bleibt das gemeinsame Menü erhalten. Vorhandene Berechtigungs-/Kandidatenfilter und die Zielrouten bleiben maßgeblich; Sichtbarkeit vergibt oder entzieht keine fachlichen Rechte. Persönliche Schnellzugriffe, Hauptbereichsanker und Benutzermenü bleiben unabhängig. Die Designprofile wirken weiterhin in den Vorschauen; eine generelle Umstellung operativer Seiten, Kundenportale oder erzeugter PDFs ist nicht Bestandteil dieser Freigabe.

Bereitstellung: Migrationen `344_tenant_design_patterns.sql` und `345_tenant_menu_structure.sql` im regulären Migrationslauf ausführen, dann `TENANT_PERMISSION_UI=1` und `TENANT_DESIGN_UI=1` setzen. Beide Verwaltungen sind damit auch außerhalb der lokalen Umgebung verfügbar. Migration 344 erhält vorhandene Profile/Rechte und legt sonst ein vollständiges Grunddesign mit Katalogstandardwerten sowie erbende Mandantenprofile an. Individuelle globale Designwerte werden nicht automatisch übernommen; Grunddesign vor Freischaltung prüfen. Für später angelegte Mandanten wird beim ersten SYSADMIN-Zugriff ein leeres, vom Grunddesign erbendes Profil angelegt. Migration 345 legt Menüprofile und Historie ohne Menüänderungen an. Lokal ergänzt der Initialisierer die Menütabellen als Migration 037.

Gemeinsam bereitstellen: Controller/Services/Views für Design und Menü, `NavigationCatalog` und `SettingsNavigationCatalog`, Layout, deklarative Routen sowie vorhandene Designassets. Nach Bereitstellung als SYSADMIN zwei Mandanten unterschiedlich gestalten, Vorschau/Speichern und Menü-Rücksetzung prüfen. Rückbau: `TENANT_DESIGN_UI=0`; Profile und Historie erhalten. Danach gilt wieder die globale Musterseite mit `settings.design`. Keine neuen externen Dienste oder URLs. Noch nicht produktiv bereitgestellt.

## Unternehmens-Standardwerte je Mandant

`/system/settings/customer-defaults` verwaltet Netto-Zahlungsziel und Fakturenlauf getrennt je Mandant. Mandantenreiter und die hervorgehobene Mandantenbezeichnung zeigen das Speicherziel; die Auswahl wechselt keinen operativen Arbeitsmandanten. Lesen benötigt weiterhin `settings.view`, Speichern zusätzlich `settings.edit`. SYSADMIN kann alle registrierten Mandanten vorbereiten, andere Benutzer ausschließlich ihre aktiven Mitgliedschaften bei zugänglichen Mandanten. Ein signierter Formularbezug bindet Benutzer, Zielmandant, Version und gegebenenfalls die Arbeitsbereichsrevision. Ansichtswechsel/Impersonation dürfen nicht speichern. Gleichzeitige Änderungen liefern einen Konflikt; Werte und Audit werden gemeinsam gespeichert.

Vor Bereitstellung Migration `346_tenant_customer_defaults.sql` ausführen (lokaler Initialisierer: 041). Sie übernimmt die bisherigen globalen Werte ausschließlich für den historischen Mandanten `wenzel`; andere und später angelegte Mandanten starten unabhängig mit 30 Tagen je Feld. Bestehende mandantenbezogene Einstellungen werden bei Wiederholung nicht überschrieben. Wertebereich: 0–3650 Tage. Ohne Migration zeigt die Verwaltungsseite einen Updatehinweis und erlaubt kein globales Speichern.

Neue Kundenbeziehungen im Mandantenpilot verwenden den expliziten Mandanten; bestehende Kundenbedingungen bleiben unverändert. Angebote mit `tenant_id` verwenden den Angebotsmandanten, auch bei Hintergrund-/PDF-Aufrufen ohne Benutzerkontext, sowie dessen Kundenbeziehung. Angebote ohne gültige Zuordnung im bereits umgestellten Schema werden abgewiesen. Die noch nicht operativ umgestellte Wenzel-Anwendung (ohne Angebots-Mandantenspalte bzw. ohne Kundenpilot) liest die neuen Wenzel-Standardwerte. Diese Änderung aktiviert keinen operativen Mehrmandantenbetrieb und verteilt keine bestehenden Kunden-/Angebotsdaten.

Regressionen: `tests/tenant_customer_defaults_mariadb_test.php` prüft Migration/Wiederholung, Rechteentzug, SYSADMIN, Mandantentrennung, Grenzen, Formularbindung, Versionskonflikte und Audit-Rollback in einer isolierten synthetischen MariaDB. `tests/tenant_customer_defaults_runtime_test.php` prüft Angebotsmandant, getrennte Bedingungen gemeinsamer Kunden, explizite Nulltage und Formularziel. Bestehende Zahlungsbedingungstests bleiben gültig. Rückbau nur mit zusammengehörigem vorherigen Anwendungscode; neue Tabellen und Historie erhalten. Globale Altdaten werden nicht fortgeschrieben; vor einem Rückbau erforderliche Wenzel-Werte kontrolliert übernehmen. Keine neuen externen Dienste.
