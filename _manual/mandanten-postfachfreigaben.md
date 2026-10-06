# Persönliche Microsoft-Absender je Mandant

Stand: 06.10.2026. Verwaltung und gemeinsame Absenderprüfung lokal umgesetzt; Bereitstellung und Produktivabnahme separat nachweisen. Der bestehende Angebotsversand ist in diesem Paket **noch nicht auf die neue Prüfung umgestellt**. Die Verwaltungsseite weist auf diesen Vorbereitungsstand hin.

## Verbindliche Entscheidung

Persönliche Microsoft-Absenderpostfächer benötigen eine ausdrückliche Freigabe je WeConnect-Mandant. Das gilt auch für Shared Mailboxes innerhalb eines persönlichen Microsoft-Kontos. Microsoft-Berechtigung, bestehende Mandantenmitgliedschaft, ein Standardpostfach und die Übernahme der Mailkonfiguration vom primären Mandanten erzeugen keine Freigabe.

Ausdrückliche Nutzerentscheidung vom 06.10.2026: **Ein aktiver globaler Sysadmin darf seine eigenen Microsoft-Postfächer ohne Mandantenzuordnung verwenden.** Eigen bedeutet hier: Die Microsoft-Verbindung gehört zum tatsächlich handelnden WeConnect-Benutzer. Ein Sysadmin darf dadurch keine fremde persönliche Microsoft-Verbindung verwenden. Kontoaktivität, Microsoft-Verbindungsstatus, aktiviertes Postfach, `can_send`, `Mail.Send` und bei Shared Mailboxes zusätzlich `Mail.Send.Shared` bleiben erforderlich. Exchange entscheidet die tatsächliche Sendeberechtigung beim Versand. Technische Versandfreigaben und fachliche Angebotsprüfungen bleiben Aufgabe des jeweiligen Versandablaufs.

## Verwaltung

Nach Dateiupload und separater Schemaeinrichtung: **Einstellungen → Maileinstellungen → Absenderpostfächer**, jeweils im gewählten Mandanten. Direkter Pfad: `/system/settings/mail-senders?tenant=1` (ID nur für den tatsächlich gewählten Mandanten verwenden). Der Einstieg erscheint erst bei vorhandener Zuordnungstabelle und bestehender technischer Mail-Verwaltungsberechtigung.

Zugriff über die vorhandene `TenantOperationSettings`-Berechtigung für `mail`: technische Lesedelegation zeigt den Stand, technische Schreibdelegation erlaubt Freigabe/Widerruf; globaler aktiver Sysadmin benötigt keine Delegation. `settings.mail` allein reicht nicht zur Rechtevergabe. Gewöhnliche Benutzer können sich nicht selbst freigeben. Ansichtswechsel und Impersonation sind gesperrt.

Die Liste enthält die Postfächer aktiver Mandantenmitglieder sowie bereits erfasste Zuordnungen, die etwa nach Deaktivierung oder Löschung noch widerrufbar bleiben. Freigabe und Widerruf ändern jeweils nur ein Postfach in einem Mandanten. Änderungen werden atomar in `tenant_operation_audit` protokolliert. Veraltete Formulare liefern einen Konflikt; Akteur, Mandant, Postfach, Identität und Revision sind signiert und CSRF-geschützt.

Eine Freigabe ist an Benutzer, Microsoft-Verbindung und Microsoft-Identität sowie Postfachadresse, Typ und Graph-Postfach-ID gebunden. Ändert sich diese Identität, wirkt der alte Eintrag nicht für die neue Identität. Eine neue ausdrückliche Freigabe ist erforderlich. Eine nicht mehr verfügbare ausdrückliche Absenderauswahl führt nicht still zu einem anderen Postfach.

## Bereitstellung und Schema

Der Upload erfolgt mit Control–Option–U für die gesamte Git-Änderungsliste. `mandanten-postfachfreigaben-upload.json` dokumentiert ergänzend den ursprünglichen Paketumfang: acht Laufzeitdateien, ein CLI-Installer und eine Schema-Datei. Dieses Paket ergänzt die bisherigen Angebotspakete; es ersetzt deren kumulative Uploadmanifeste nicht. Keine neuen CSS-/JavaScript-Dateien, keine geänderten `.env`-Werte, keine Cronjobs und keine neuen externen URLs.

Vor Upload die drei vorhandenen Dateien `app/Http/routes.php`, `app/Admin/SettingsNavigation.php` und `app/Views/settings/mail.php` serverseitig sichern; neuere parallele Änderungen abgleichen. Neue Dienste/View/Controller zuerst, Routen und Einstieg zuletzt hochladen. Den Upload führt der Nutzer durch. Bis zur Schemaeinrichtung bleibt der neue Einstieg unsichtbar; bestehende Mailformulare und Versandwege bleiben verwendbar.

Anschließend zuerst **nur die lesende Vorschau** im Projektverzeichnis auf dem Server ausführen:

```sh
/opt/plesk/php/8.5/bin/php tools/install-tenant-mailbox-grants.php --json
```

Die Vorschau prüft benötigte Spalten, Primärschlüsseltypen und eine gegebenenfalls bereits vorhandene Zieltabelle. Erst nach passender Vorschau kann die separate Schemaeinrichtung erfolgen:

```sh
/opt/plesk/php/8.5/bin/php tools/install-tenant-mailbox-grants.php --apply --confirm=EMPTY_MAILBOX_GRANTS --json
```

Das Werkzeug benötigt das vorhandene private Verzeichnis neben `httpdocs`. Es schreibt dort den Vorherstand der Schemaprüfung, das verwendete SQL mit SHA-256 und das Ergebnis mit Dateimodus 0600. Es legt ausschließlich die leere `tenant_m365_sender_grants` an; bestehende Tabellen, Zeilen, Konten, Mandantenzugänge, Versandfreigaben und Rollen werden nicht verändert. Deshalb wird kein kompletter Datenbestand kopiert oder wiederhergestellt. Installationssperre und begrenzte Metadaten-Sperrwartezeit; wiederholte Ausführung prüft den vorhandenen Stand und schreibt keine bestehenden Freigaben um. Abweichende Strukturen werden nicht automatisch angepasst. Die maßgebliche SQL-Datei ist `_database/migrations/383_tenant_m365_sender_grants.sql`. Sie wird regulär über `tools/migrate.php` ausgeführt und protokolliert; die obigen Installer-Befehle bleiben als kompatible Vorschau/Einzelinstallation erhalten und verwenden dasselbe SQL. Bereits vorhandene Freigaben bleiben unverändert.

Schemaeinrichtung ist keine Freigabe eines Postfachs und keine Aktivierung der Angebotsumstellung. Rückweg dieses Vorbereitungspakets: drei bestehende Dateien auf ihre gesicherten Versionen zurücknehmen, soweit zwischenzeitliche Änderungen berücksichtigt sind. Die dann ungenutzten neuen Dateien und die additive Tabelle können bestehen bleiben. Keine Datenbank und keine Microsoft-Konten zurücksetzen. Nach einer späteren Versandanbindung muss deren Rückweg gesondert geprüft werden.

## Prüfstand und Grenzen

Isolierte Entwicklung: `/private/tmp/weconnect-mailbox-grants-y3_ps4eb`. Native MariaDB 10.11 mit Socket-only, abgeschaltetem Event-Scheduler und eigener zufällig benannter synthetischer Testdatenbank. Der Test entfernt diese Datenbank im `finally`; Tokenaustausch ist abgefangen, es wird keine Mail gesendet.

Nachgewiesen: ausdrückliche Freigabe/Widerruf, Mandanten- und Kontogrenzen, fehlende Standardfreigabe, Sysadmin ohne Mitgliedschaft, Fremdkonto-Ablehnung, Superadmin ohne Sonderrecht, Kontosperre, Mitgliedschafts-/Rollen-/Delegationsentzug, Shared-Scope, Identitätswechsel, gelöschte/verwaiste Postfächer, atomarer Audit-Rollback, Wiederholbarkeit, Schemaabweichung und Hashkonflikt, Widerruf während Tokenvorbereitung. Die gesperrte Prüfung erkennt einen Rollenentzug auch bei einem älteren Transaktionssnapshot. Tatsächlicher Controller gegen dieselbe native Datenbank: signierter Akteur-/Mandantenbezug, CSRF-Aufruf, Schreib-/Leserecht, Ansichtswechsel, erfolgreiche Speicherung und erneutes Laden sowie Konflikt veralteter Formulare. Login/CSRF/Redirect sind an der Testgrenze ersetzt; eine produktive HTTP-Abnahme wird daraus nicht behauptet.

Darstellung: echte neue View und gemeinsame Layout-/UI-Komponenten in lokaler synthetischer Vorschau, Desktop und 390-px-Mobilansicht; lange Namen, leere Liste, aktive/unwirksame Freigabe, Fehler und Nur-Lesen. Ein Rücksprung im gemeinsamen Header, responsive Tabelle, 44-px-Buttons, kein Seitenüberlauf. Vorhandene 57 benannten Mailformularfelder in der synthetischen Vorher-/Nachher-Ausgabe unverändert; neuer Einstieg auf Desktop und Mobil geprüft. Das produktive Markenlogo steht in der synthetischen Vorschau nicht zur Verfügung; daraus folgt keine Aussage über die produktive Markenansicht. Keine bestehenden Formfelder oder Versandaktionen geändert.

Serverabgleich am 06.10.2026: Die drei vorhandenen Deltadateien vollständig im Plesk-Editor gelesen; SHA-256 stimmt jeweils mit der lokalen Ausgangsbasis überein. Ohne Speichern verlassen. Kein Agenten-Upload, keine produktive Schemaausführung, keine echten Postfachgrants und keine Echtmail.

## Fortschritt 06.10.2026 – Kunden-PDF-Backend

`TenantOfferDelivery` kann ein ausdrücklich übergebenes `sender_mailbox_id` jetzt über die gemeinsame Postfachprüfung versenden. Auswahlbindung, Tokenvorbereitung, gesperrte Wiederprüfung, Antwortvorgaben, Archiv-BCC, Wiederholung und Sysadmin-Ausnahme sind lokal fachlich geprüft. Der alte Wenzel-Versand und seine Oberfläche bleiben unverändert. Details und verbleibende Anbindung: `angebotsversand-persoenliche-absender.md`. Die bisherigen Punkte 1–2 sind dadurch teilweise umgesetzt, nicht vollständig abgenommen.

## Offene Abschlusskriterien

1. Vorhandene Angebots-Absenderauswahl mit `TenantM365SenderAccess` verbinden. Bestehende Oberfläche, Antwortvorgaben und Auswahlabläufe erhalten; keine globale Microsoft-Auswahl als Rückfall.
2. Versandauftrag an das ausgewählte Postfach binden und Zugriff beim Schreiben gesperrt erneut prüfen. Tokenvorbereitung außerhalb der Transaktion, keine Wiederholung auf anderen Absender. Transport/Archiv-BCC/Empfänger, Benutzerkopie und Fehlerprotokoll vollständig gegen den bestehenden Versand abgleichen.
3. Nach Nutzerupload lesende Installervorschau auf dem Zielserver, Schemaeinrichtung separat nachweisen. Verwaltungsseite nach normalem Neuladen auf dem Zielsystem prüfen.
4. Erst nach fachlicher Versandparität und konkret autorisierter Empfangs-/Archivprüfung die entsprechende Angebotsumstellung aktivieren. Bis dahin keine vollständige Versandparität oder produktive Durchsetzung dieser neuen Postfachzuordnungen behaupten.
