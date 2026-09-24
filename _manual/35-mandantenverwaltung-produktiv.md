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

`/system/settings/customer-defaults` verwaltet Netto-Zahlungsziel und Fakturenlauf getrennt je Mandant. Bündige Mandantenreiter mit markierter Auswahl und der kurze Hinweis im Formular zeigen das Speicherziel; die Auswahl wechselt keinen operativen Arbeitsmandanten. Lesen benötigt weiterhin `settings.view`, Speichern zusätzlich `settings.edit`. SYSADMIN kann alle registrierten Mandanten vorbereiten, andere Benutzer ausschließlich ihre aktiven Mitgliedschaften bei zugänglichen Mandanten. Ein signierter Formularbezug bindet Benutzer, Zielmandant, Version und gegebenenfalls die Arbeitsbereichsrevision. Ansichtswechsel/Impersonation dürfen nicht speichern. Gleichzeitige Änderungen liefern einen Konflikt; Werte und Audit werden gemeinsam gespeichert.

Vor Bereitstellung Migration `346_tenant_customer_defaults.sql` ausführen (lokaler Initialisierer: 041). Sie übernimmt die bisherigen globalen Werte ausschließlich für den historischen Mandanten `wenzel`; andere und später angelegte Mandanten starten unabhängig mit 30 Tagen je Feld. Bestehende mandantenbezogene Einstellungen werden bei Wiederholung nicht überschrieben. Wertebereich: 0–3650 Tage. Ohne Migration zeigt die Verwaltungsseite einen Updatehinweis und erlaubt kein globales Speichern.

Neue Kundenbeziehungen im Mandantenpilot verwenden den expliziten Mandanten; bestehende Kundenbedingungen bleiben unverändert. Angebote mit `tenant_id` verwenden den Angebotsmandanten, auch bei Hintergrund-/PDF-Aufrufen ohne Benutzerkontext, sowie dessen Kundenbeziehung. Angebote ohne gültige Zuordnung im bereits umgestellten Schema werden abgewiesen. Die noch nicht operativ umgestellte Wenzel-Anwendung (ohne Angebots-Mandantenspalte bzw. ohne Kundenpilot) liest die neuen Wenzel-Standardwerte. Diese Änderung aktiviert keinen operativen Mehrmandantenbetrieb und verteilt keine bestehenden Kunden-/Angebotsdaten.

Regressionen: `tests/tenant_customer_defaults_mariadb_test.php` prüft Migration/Wiederholung, Rechteentzug, SYSADMIN, Mandantentrennung, Grenzen, Formularbindung, Versionskonflikte und Audit-Rollback in einer isolierten synthetischen MariaDB. `tests/tenant_customer_defaults_runtime_test.php` prüft Angebotsmandant, getrennte Bedingungen gemeinsamer Kunden, explizite Nulltage und Formularziel. Bestehende Zahlungsbedingungstests bleiben gültig. Rückbau nur mit zusammengehörigem vorherigen Anwendungscode; neue Tabellen und Historie erhalten. Globale Altdaten werden nicht fortgeschrieben; vor einem Rückbau erforderliche Wenzel-Werte kontrolliert übernehmen. Keine neuen externen Dienste.

Die Standardwerteseite verwendet einen kompakten Seitenkopf, einen Rücksprung, zwei Eingabefelder und eine Speichern-Aktion. Der Browserregressionstest `tests/customer_defaults_browser_test.js` prüft bei 1440, 768 und 390 Pixeln Abstände, Bündigkeit, Überlauf und eindeutige Aktionen mit lokalen Assets und synthetischen Werten.


## Einrichtungsvorlagen aus Wenzel

Migration `347_tenant_setup_templates.sql` nach 344–346 zusammen mit dem neuen Anwendungscode bereitstellen. Sie speichert einmalig die **zum Ausführungszeitpunkt vorhandene** Wenzel-Grundkonfiguration als eigenständige Vorlage `wenzel-initial`. Verwendet werden die mandantenbezogenen Unternehmens-Standardwerte (Zahlungsziel/Fakturenlauf), das effektive Mandantendesign aus Grunddesign plus Wenzel-Abweichungen sowie die Wenzel-Menüpräferenzen. Ein erneuter Lauf überschreibt den gespeicherten Stand nicht. Vor Ausführung die Wenzel-Werte in diesen Verwaltungsseiten prüfen; individuelle globale Legacy-Designwerte werden dadurch nicht zusätzlich importiert. Fehlt Wenzel oder das Grunddesign, entsteht keine Vorlage; nach der Migration genau einen Eintrag mit `code='wenzel-initial'` in `tenant_setup_templates` prüfen.

Unter `/system/settings/tenants` → **Neuer Mandant** ist die Wenzel-Vorlage vorausgewählt. Die Übersicht nennt Datenstand und Tageswerte; **Basiswerte verwenden** legt den Mandanten ohne eigene Konfigurationswerte an. Die Übernahme umfasst auch Markenbezeichnung, Logo und PDF-Texte: vor Verwendung für ein anderes Unternehmen dessen Markenangaben anpassen. Bestehende Mandanten werden nicht verändert und bieten keine Vorlagenübernahme an. Die Vorlagenwahl wechselt keinen Arbeitsmandanten.

Die Kopie wird mit eigenen Zielschlüsseln, Bereichshistorien und einem Herkunftsbeleg einschließlich Prüfsumme in derselben Transaktion wie der neue Mandant gespeichert. Ein Fehler rollt die gesamte Anlage zurück. Die vorhandene Registry-Berechtigung wird beim Schreiben erneut geprüft; Formularsignatur, CSRF und Ansichtswechsel-Sperre bleiben maßgeblich. Die signierte Vorlage muss beim Speichern noch denselben Inhalt besitzen. Auch mit Vorlage bleibt der neue Mandant deaktiviert.

Keine Kopie von Benutzern, Mitgliedschaften, Rollen, Rechtefreigaben, Domains, Mail-/Integrationszugängen, Secrets, Nummernkreisen/Zählern, Kunden oder Bewegungsdaten. Noch globale Fachkataloge und Textbausteine gehören nicht zum Umfang dieser Vorlage. Es gibt keine laufende Vererbung von Wenzel und keinen automatischen Abgleich. Das kopierte Design enthält sämtliche aktuellen Designfelder als eigene Werte; die bestehende Designverwaltung kann später ausdrücklich wieder Vererbung einstellen.

`TenantSetupTemplates` kapselt die versionierte Vorlagenstruktur und Übernahme für die spätere Verwendung in einem Einrichteassistenten. Der Assistent selbst und eine Verwaltung zum Aktualisieren/Versionieren weiterer Vorlagen sind noch nicht Bestandteil dieser Änderung. Eine neue Vorlagenversion darf bestehende Kopien nicht überschreiben. Herkunftsbelege und Bereichshistorien bleiben unverändert erhalten.

Lokal registriert `prepare-tenant-foundation.php` dieselbe SQL-Datei als Migration 042. Regressionen: `tenant_setup_templates_mariadb_test.php` (Momentaufnahme, Wiederholung, Unabhängigkeit, Rechte, Fehler-Rollback aller Protokolle), `tenant_setup_templates_controller_test.php` (signierte Auswahl, CSRF und manipulierte Formulare) und `tenant_setup_templates_browser_test.js` (Vorbelegung, Abwahl, Bestand und 1440/768/390 Pixel). Browseraufruf mit der vorhandenen Installation: `NODE_PATH=/private/tmp/weconnect-ui-tests/node_modules node tests/tenant_setup_templates_browser_test.js`.

Rückbau: vorherigen zusammengehörigen Anwendungscode wiederherstellen; Vorlagen, Herkunftsbelege und kopierte Mandantenwerte erhalten. Keine automatische Löschung oder Rückänderung angelegter Mandanten. Keine neuen externen Dienste, Runtime-URLs oder Konfigurationsschalter. Produktivmigration und Bereitstellung wurden hier nicht ausgeführt.

### Grundwert für Unternehmensvorgaben

Ab Migration `348_customer_default_base.sql` steht SYSADMIN der erste Reiter „Grundwert“ zur Verfügung. Er enthält die gemeinsam vererbten Werte für Zahlungsziel und Fakturenlauf, initial aus den aktuellen Wenzel-Unternehmensvorgaben, ersatzweise jeweils 30 Tage. Die Migration erhält alle vorhandenen expliziten Mandanteneinstellungen. Mandanten ohne eigene Zeile erben automatisch; „Grundwert verwenden“ setzt eine vorhandene Vorgabe dauerhaft auf Vererbung zurück. Die beiden fachlich zusammengehörigen Werte werden gemeinsam umgeschaltet. „Eigene Werte“ speichert eine unabhängige Vorgabe, auch bei numerischer Gleichheit mit dem Grundwert. Quellwechsel wirken erst beim Speichern; vorhandene Kundendaten werden nicht umgeschrieben.

Nur SYSADMIN mit `settings.edit` darf den gemeinsamen Grundwert ändern; reguläre Benutzer behalten ihre bisherigen Mandantenrechte. Grundwertänderungen haben eine eigene Historie und laufen wie Mandantenänderungen transaktional. Formulare prüfen sowohl die lokale Version als auch die Grundwertversion. Auch Rückkehr zur Vererbung erhöht die lokale Version, sodass alte Formulare nicht erneut gültig werden.

Bereitstellung: zuerst Migration 346, dann 348 über den regulären Runner. Der lokale Initialisierer führt 348 als `043_local_customer_default_base.sql`. Die Verwaltungsseite fordert 348 an, solange sie fehlt. Regressionen für Vererbung, eigene Werte, Rückkehr zur Vererbung, Nulltage, SYSADMIN-/Rollenentzug, Wiederholbarkeit, Konflikte und Audit-Rollback sind im bestehenden MariaDB-Test enthalten; Browserprüfungen decken den Grundwert-Reiter und das Umschalten der Eingaben ab. Rückbau auf den vorherigen Anwendungscode beendet die Vererbung: Grundwert und eigene Tabellen erhalten und vor einem Rückbau wirksame Mandantenwerte kontrolliert sichern/übernehmen. Noch keine Produktionsbereitstellung.


## Basiswerte bei fehlenden eigenen Unternehmensvorgaben

Mit Migration `348_customer_default_base.sql` (lokal 043) gelten für Zahlungsziel und Fakturenlauf gemeinsame Basiswerte, wenn ein Mandant keine eigene Konfiguration besitzt oder ausdrücklich **Grundwert verwenden** auswählt. Bei erstmaliger Anlage der Basis werden die aktuellen Wenzel-Unternehmensvorgaben übernommen, ersatzweise 30 Tage. Vorhandene Basiswerte und eigene Mandantenwerte werden bei wiederholter Migration nicht überschrieben. SYSADMIN pflegt die Basis im Reiter **Grundwert** der Unternehmens-Standardwerte. Änderungen wirken auf erbende Mandanten; eigene Werte einschließlich 0 Tagen behalten Vorrang. Die Rückkehr von eigenen Werten zur Basis bleibt versioniert und protokolliert. Bestehende Kundenbedingungen werden nicht verändert.

Die Anlageoption **Basiswerte verwenden** erzeugt keine eigenen Konfigurationswerte. Eine ausdrücklich ausgewählte Einrichtungsvorlage erzeugt weiterhin eigene Kopien; diese erben erst nach einer bewussten Rücksetzung. Beim Design gilt bereits das Grunddesign für fehlende eigene Designfelder; ohne eigene Menüpräferenzen gilt die Standardnavigation. Mailzugänge, Rechte und andere sicherheitsrelevante Mandantenbindungen erhalten keinen mandantenübergreifenden Fallback.

Regressionen prüfen zusätzlich zur Basisverwaltung auch die Kombination mit Einrichtungsvorlagen: fehlende Werte folgen Basisänderungen, kopierte/eigene Werte einschließlich 0 bleiben erhalten. Diese Regel ersetzt die frühere Aussage, Mandanten ohne eigene Unternehmensvorgaben verwendeten unabhängig stets 30 Tage. Produktivmigration weiterhin ausstehend.


### Lokaler Integrationsnachweis vom 23.09.2026

In der markierten synthetischen Webinstanz sind die Migrationen `042_local_tenant_setup_templates.sql` und `043_local_customer_default_base.sql` vorhanden; die zugehörige Webkopie wurde aktualisiert. `python3 tests/tenant_setup_http_test.py` prüft nach echter lokaler Anmeldung die Basis-/Mandantenformulare und die Vorlagenauswahl. Ungültiger CSRF-Token, manipulierte Signatur, fremder Formularmandant und unbekannte Vorlage werden abgewiesen. Der Test legt keine Mandanten an und ändert keine Einstellungswerte. Lokale Einstiegspunkte: `/system/settings/customer-defaults?tenant=0` und `/system/settings/tenants`. Produktive Bereitstellung und Migrationen bleiben separat auszuführen.


## Firmendaten in der Mandantenpflege

Einstieg: **Mandantenpflege → Firmendaten**, beim bearbeiteten Mandanten mit vorgewähltem Ziel. `/system/settings/tenant-company-contact?tenant=<ID>` enthält Zentrale, Niederlassungen, PDF-Kontakttitel/Seitenumbruch und Signaturfelder der dem Mandanten zugeordneten anbietenden Unternehmen. Die frühere Karte unter **Kontaktdaten** entfällt. Der alte GET-Pfad `/system/settings/company-contact` leitet zur neuen Verwaltung; alte POST-Formulare werden mit Konflikt abgewiesen und schreiben nicht mehr global.

Voraussetzungen: Migration `349_tenant_company_contacts.sql`, `TENANT_PERMISSION_UI=1`, `offers.templates` und die vorhandene Berechtigung zur zentralen Mandantenpflege. SYSADMIN wird wie in der Mandantenpflege anerkannt. Ansichtswechsel/Impersonation sind gesperrt. Signierter Benutzer-/Mandanten-/Versionsbezug, CSRF, erneute Autorisierung beim Schreiben, Transaktion und Änderungsprotokoll schützen die Speicherung. Die zentrale Verwaltung darf auch deaktivierte Mandanten vorbereiten und aktiviert keinen operativen Zugang.

Migration 349 übernimmt bisherige zentrale Kontakt- und PDF-Werte sowie explizite Unternehmenssignaturen ausschließlich für Wenzel. Vorhandene lokale Pilot-Kontaktprofile bleiben erhalten und erhalten einmalig PDF-Metadaten; die vorhandenen Signaturzeilen werden bei Wiederholung nicht überschrieben. Neue Mandanten beginnen ohne Firmenidentität. Firmenname, UID, Firmenbuchdaten, Anschriften und rechtliche Texte werden weder aus der Wenzel-Einrichtungsvorlage noch als gemeinsame Basis vererbt. Leere Signaturfelder beziehen ihre Angaben aus dem Kontaktprofil desselben Mandanten, nicht mehr aus globalen Firmenvorgaben. Globale Altwerte werden nicht fortgeschrieben.

Signaturen bleiben je Mandant und anbietendem Unternehmen getrennt; die vorhandenen Wenzel-Zuordnungen werden erhalten. Weitere Kandidaten müssen in der bestehenden Ressourcenverwaltung für den Mandanten zugeordnet oder freigegeben sein. Manipulierte Firmen-IDs werden abgewiesen. Die Länderfelder verwenden die gemeinsame Livesuche und erhalten bereits gespeicherte Länderbezeichnungen.

Angebotsbezogene Mail- und Kontaktdatenauflösung verwendet den Angebotsmandanten, auch ohne Sitzungskontext. Ein fehlender Angebotsmandant im umgestellten Schema wird abgewiesen. Im noch nicht mandantenbezogenen Legacy-Betrieb ist Wenzel der explizite historische Bezug. Der bestehende mandantenbezogene PDF-Snapshot liest dasselbe Kontaktprofil; bereits erfasste Stände bleiben unverändert. Der Firmenkontakt-PDF-Pilot bleibt in seinen bestehenden Funktionsgrenzen; diese Verwaltung aktiviert keinen zusätzlichen Versand oder PDF-Rollout.

Lokal ist dieselbe Migration als `044_local_tenant_company_contacts.sql` eingespielt und die Webkopie aktualisiert. Nachweise: `tenant_company_contacts_mariadb_test.php` (Übernahme/Wiederholung, Rechte, Mandantentrennung, Signaturen, Null-/fremde Bezüge, Konflikte, Audit-Rollback und Legacy-Schreibsperre), `tenant_company_contacts_browser_test.js` (Desktop/Tablet/Mobil, Länder-Livesuche), `tenant_company_contacts_http_test.py` (echte lokale Formulare einschließlich unverändertem Speichern und Konflikt), bestehende PDF-/Kontakt-/Signatur- und Routenprüfungen. Der HTTP-Test erhöht die Revision und erzeugt einen Auditbeleg mit unveränderten synthetischen Werten.

Produktiv Anwendung und Migration 349 gemeinsam bereitstellen, nach Sicherung und regulärer Migrationsvorschau. Noch nicht produktiv ausgeführt. Beim Rückbau sind in der neuen Verwaltung geänderte Werte kontrolliert zu sichern bzw. in den alten Speicher zu übernehmen; bloßer Code-Rollback verwendet sonst die alten globalen Stände. Neue Tabellen und Historien erhalten. Keine neuen externen Runtime-URLs oder Dienste.


### WeCombi als eigener Mandant

Migration `350_wecombi_company_assignment.sql` nach 349 ordnet die vorhandenen anbietenden Unternehmen mit exakt normalisiertem Namen `WeCombi` oder `WeCombi GmbH` in der Firmendatenverwaltung dem registrierten Mandanten `wecombi` zu. Sie übernimmt Wenzels gespeicherte WeCombi-Signaturzeilen, erhält bereits vorhandene Zielwerte und entfernt anschließend die Quellzuordnung. Ein fehlendes WeCombi-Kontaktprofil erhält ausschließlich eindeutig zuordenbare WeCombi-Angaben; die vollständige Signaturanschrift bleibt als Signaturfeld erhalten. Alte Wenzel-Formulare werden über die Profilrevision ungültig. Wiederholung überschreibt keine WeCombi-Bearbeitungen.

Die explizite Firmenidentitätszuordnung verhindert, dass alte Ressourcenfreigaben WeCombi erneut unter Wenzel anzeigen oder beschreibbar machen. Angebote, Angebotsfirmen-IDs, Nummernkreise und kommerzielle Ressourcen-/Historienzuordnungen bleiben unverändert. Deren fachliche Umstellung ist nicht Teil dieser Kontaktkorrektur. Vor Produktivlauf den Unternehmensnamen und die Mandantenkennung prüfen; bei abweichenden Namen greift die gezielte Migration nicht. Kein Match ist kein Löschauftrag.

Lokal als Migration 045 eingespielt. Im aktuellen synthetischen Webbestand gibt es keine WeCombi-Angebotsfirma; der vollständige Transfer mit vorhandenen Daten wird in der wegwerfbaren MariaDB-Regression geprüft. Produktiv noch nicht ausgeführt. Für Rückbau Zuordnungen und Signaturstände vorher sichern; keine automatische Rückübertragung.

### Mandantenvariablen in der zentralen Übersicht

Unter `/system/settings/global-variables` sind die vorhandenen Firmenplatzhalter als **Mandant – Angebots-Mail** mit Beispielen dokumentiert: `{company.name}` (Alias `{company}`), `{company.address}`, `{company.phone}`, `{company.website}`, `{company.url}`, `{company.logo_url}`, `{company.extra}`, `{company.uid}`, `{company.register}`, `{company.court}`, `{company.legal_notes}` und `{company.certifications}`. Auch doppelte Klammern werden unterstützt. Die Werte werden bei Angebots-Mailvorlagen aus dem Angebotsmandanten und dem zugeordneten anbietenden Unternehmen aufgelöst; Pflege über **Mandantenpflege → Firmendaten** mit bestehender Berechtigung. Die Übersicht zeigt Beispiele, keine mandantenübergreifenden Echtdaten. Diese Katalogergänzung erweitert nicht die Platzhalterauflösung in Mustertexten oder im PDF-Pilot und benötigt keine Migration.
