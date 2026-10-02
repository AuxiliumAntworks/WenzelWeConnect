# Angebotsfreigabe: vollständige Prüferauswahl und Uploadübergabe

## Verbindliche Nutzerentscheidung

02.10.2026: **„alle, Einschränkung folgt später“**. Die bisherige Auswahl aktiver interner Kontakte bleibt erhalten. Kein Filter nach verknüpftem Benutzerkonto, Kontostatus des Empfängers oder dessen Entscheidungsrechten. Sammelkontakte und Kontakte ohne Benutzerkonto bleiben auswählbar. Die bereits vorhandene Mandantenzuordnung und Kontaktaktivität bleiben wirksam; es werden keine mandantenfremden Kontakte automatisch freigegeben. Eine spätere Einschränkung ist ein eigener Auftrag.

Auswahl und Entscheidungsberechtigung sind getrennt. Die Anforderung vergibt keine Rechte, erzeugt keine Benutzer oder Mitgliedschaften und macht einen gewählten Kontakt nicht automatisch entscheidungsberechtigt. Der tatsächliche Benutzer wird beim Entscheiden weiterhin live geprüft. Die bereits ausdrücklich bestätigte globale Sysadmin-Ausnahme bleibt wirksam.

## Abgeschlossener Teilumfang

`TenantOfferApprovalContacts` liefert alle aktiven internen Kontakte des Mandanten mit den bisherigen Namen, E-Mail-, Bereichs- und Rollenangaben. Der vorbereitete Mandantencontroller verwendet diese Auswahl ohne benutzerbezogene Filter. Beim Anfordern entfällt dieselbe zusätzliche Benutzer-/Entscheidungsrechteprüfung; Kontaktaktivität und Mandantenzuordnung werden beim Schreiben weiterhin geprüft. Doppelte Kontakt-IDs werden zusammengeführt.

Die vorher fertig geprüften Lese- und Sysadmin-Teile sind im zusammengehörigen Paket enthalten: Freigabelesen verlangt Anmeldung sowie Angebots-/Freigabeleserecht, keine Bearbeitungsberechtigung; Historie bleibt mandanten- und objektbezogen. Globale Sysadmin-Entscheidungen werden transaktional live geprüft und mit tatsächlichem Akteur protokolliert. Keine fremden Zustimmungen erzeugt.

**Nicht enthalten:** vorbereitete Änderungen an `app/Views/offers/approval.php` und `TenantOfferApprovalPageData`. Diese liegen weiterhin nur in der älteren isolierten Arbeitskopie. Keine View, CSS-/JavaScript-Datei oder sichtbare Bestandsseite geändert. Die unvollständige Pilotoberfläche wird nicht aktiviert.

## Übergabe im normalen Projektordner

Auf Nutzerauftrag vom 02.10.2026 sind die folgenden **fünf Laufzeitdateien bereitgestellt**. Der Nutzer startet den Upload selbst. Abhängigkeiten vor Controller und Route übertragen:

1. `app/Tenancy/TenantOfferApprovalReadService.php` – neu.
2. `app/Tenancy/TenantOfferApprovalContacts.php` – neu.
3. `app/Tenancy/TenantOfferApproval.php` – Auswahl und bestätigte Sysadmin-Entscheidung.
4. `app/Http/Controller/TenantOfferOperationController.php` – Lese-/Auswahlanbindung.
5. `app/Http/routes.php` – ausschließlich Zugangsdeklaration der Freigabe-GET-Route geändert; andere Routen erhalten.

Zusammengehörig übertragen, Dateien vollständig und möglichst atomar ersetzen. **Keine neue Migration, keine Einstellungsänderung und keine Aktivierung erforderlich.** Der bereits produktiv dokumentierte Schema-Stand einschließlich Migration 366 bleibt Voraussetzung des späteren vollständigen Mandantenworkflows. Keine Datenbankänderung Teil dieser Übergabe.

`OfferReadMode` bleibt unverändert: nur `APP_ENV=local` und `TENANT_OFFER_READS=1`. Im laufenden Produktivmodus bleibt der bisherige Angebotscontroller einschließlich seines `offers.edit`-Schutzes zuständig. Dieser Upload aktiviert weder Rollenstandards noch neue Freigabe-/Versandwege.

Lokale Sicherung, Patch, Prüfsummen und Übernahmebeleg: `/private/tmp/weconnect-offer-reviewer-selection-pbs_dw_e/`, insbesondere `handoff-before/`, `runtime.patch`, `handoff-manifest.json`, `project-staged.json`. Unmittelbar vor Übernahme alle 13 Zielpfade mit ihrem Ausgangsstand verglichen; keine parallelen Änderungen überschrieben. Nach Übernahme Paketgleichheit und Composer-Klassenauflösung bestätigt. Keine Serverübertragung ausgeführt.

**Serververgleich offen:** Zertifikatsgeprüfter lesender FTPS-Versuch am 02.10.2026 endete mit Timeout, bevor eine der fünf Dateien verglichen werden konnte. Keine Servergleichheit behauptet. Vor tatsächlichem Upload Serverdateien sichern und zwischenzeitliche Änderungen abgleichen, insbesondere die gemeinsame Routendatei. Das Paket ist zur Nutzerübergabe bereitgestellt, nicht produktiv abgenommen.

## Prüfungen

- Vollständige isolierte `tenant_offer_workflow_mariadb_test.php` bestanden: Auswahl ohne Benutzerbindung, ohne Entscheidungsrechte sowie mit gesperrtem/deaktiviertem Empfängerkonto möglich; Entscheidung dadurch weiterhin gesperrt. Sammelkontakt ohne Konto, doppelte IDs, inaktiver/fremder Kontakt, atomarer Rollback, 1-von-X/X-von-X, Rollenentzug und Wiederholschutz abgedeckt. Bestehende PDF-/Archiv-/Versand-/Kundenlinkfälle und bestätigte Sysadmin-Ausnahme bestehen. Ausschließlich synthetische Daten und In-Memory-Mailtransport; kein echter Versand.
- Isolierte `tenant_offer_approval_read_mariadb_test.php` bestanden: vollständige Kandidatenliste, Metadaten, Mandanten-/Objekt-/Akteursgrenzen, Kontaktfreigabeentzug und unveränderte historische Freigaben. Auswahlprüfung in lesender Transaktion.
- Tatsächliche Routenregistrierung/Controller-Dispatch, anonymer Zugriff, frühes 403, inaktiver Pilot sowie bestehende Controller-/Ansichtsstrukturtests bestanden.
- PHP-Syntax aller fünf Laufzeit- und acht Testdateien sowie Composer-Autoload im Projektordner bestanden. Keine Oberflächenbearbeitung in diesem Paket, daher keine neue visuelle Designabnahme behauptet. Frühere Vorschau- und Mobilgrenzen der noch unverbundenen Bestandsview bleiben separat dokumentiert.

Mitgelieferte acht Testdateien: `tests/tenant_offer_workflow_mariadb_test.php`, `tests/tenant_offer_approval_read_mariadb_test.php`, `tests/tenant_offer_approval_read_controller_test.php`, `tests/support/tenant_offer_approval_cases.php`, `tests/support/tenant_offer_approval_contacts_cases.php`, `tests/support/tenant_offer_sysadmin_decision_cases.php`, `tests/support/tenant_offer_sysadmin_workflow_cases.php`, `tests/support/tenant_offer_delivery_cases.php`. Tests müssen nicht auf den Webserver hochgeladen werden.

## Verbleibende Freigabeanbindung

Die Auswahlentscheidung ist abgeschlossen. Die vollständige Mandantenfreigabe bleibt offen: Der vorbereitete Benachrichtigungsweg kennt bisher nur Benutzerempfänger; Sammelkontakte und Kontakte ohne Benutzerkonto müssen vor Aktivierung wie im bisherigen Ablauf benachrichtigt werden. Auswahl zu speichern ist noch kein Nachweis dieses Mailwegs. Keine stillschweigende Auslassung von Empfängern als Abschluss akzeptieren.

Daneben bleiben Re-Anforderung/Zustandskompatibilität, historische PDF-Bindung ohne neuen Freigabezwang, alte und neue Protokolle, Rückmeldungen/Rücksprünge sowie Anschluss und Abnahme der vollständigen Bestandsansicht gemäß [Prüfprotokoll](angebotsfreigabe-bestandsansicht-2026-10-02.md) offen. Keine erneute Rückfrage zur vollständigen Prüferauswahl.

Rückweg nach einem späteren Upload: zusammengehörige gesicherte Serverdateien nach erneutem Abgleich wiederherstellen; zusätzliche unreferenzierte Klassen können liegen bleiben. Keinen Datenbankstand zurückspielen und keine protokollierten Entscheidungen oder Nachrichten erneut auslösen.


## Fortsetzung: kontaktbezogene Freigabeanforderungen

Am 02.10.2026 lokal abgeschlossen und im normalen Projektordner bereitgestellt: Neue Anforderungen des vorbereiteten Mandantenwegs adressieren die ausgewählten aktiven internen Kontakte direkt, einschließlich Sammelpostfächern und Kontakten ohne Benutzerkonto. Die bisherige gemeinsame Benachrichtigungseinstellung bleibt wirksam; Auswahl oder Mail verleihen keine Entscheidungsrechte. Alte Benutzer-Mailaufträge werden nicht umgedeutet. Kontakt, Mandant und konkrete Freigaberunde werden vor Versand erneut geprüft; Dubletten, Wiederholungen, geänderte Empfänger und unklare Versandresultate sind abgesichert.

Dazu ist eine getrennte additive Schemaerweiterung vorbereitet. Fünf Uploaddateien, lokaler Vorbereitungshelfer und vier Testdateien liegen an ihren normalen Projektpfaden. Vollständige Workflow-/Release-Pakettests und Schemaabgleich 23/23 auf synthetischer MariaDB bestanden. Uploadumfang, Reihenfolge, Rückweg und genaue Nachweisgrenzen: [`Kontakt-Mail-Paket`](../../_database/staged/tenant-offer-contact-notifications/README.md). FTPS-Lesevergleich erneut mit Timeout vor Dateiabruf; keine Serveränderung, Migration, Aktivierung oder echte Nachricht.

Der vorher oben offene Mailweg für neue Freigabeanforderungen ist damit **lokal umgesetzt**. Produktive Bestandsvorlagen, Rückmeldung bei erteilter Freigabe, erneute Anforderung/Zustandsbedingungen, historische Dokumentbindung und vollständige Bestandsansicht bleiben vor Aktivierung abzugleichen. Kein Abschluss der gesamten Angebotsfreigabe.


## Fortsetzung: bestehende Freigabezustände und erneute Anforderung

**02.10.2026 – lokal geprüft und für den Nutzerupload bereitgestellt.** Der produktive `OfferApprovalActionService` wurde im Plesk-Code-Editor ausschließlich lesend aufgenommen: Anforderung und Entscheidung haben keine zusätzliche Versandsperre; eine Entscheidung setzt eine offene Freigabe voraus, nicht zwingend den Angebotsstatus `approval_pending`. Die aktuelle Freigabeseite von Angebot 599 zeigt weiterhin „Freigabe anfordern / erneut anfordern“. Keine produktive Anforderung, Entscheidung, Speicherung oder Nachricht ausgelöst.

`app/Tenancy/TenantOfferApproval.php` übernimmt im vorbereiteten Mandantenweg dieselben Zustandsübergänge:

| Aktion | Bestehendes und nun auch im Mandantendienst abgebildetes Verhalten |
| --- | --- |
| Anfordern / erneut anfordern | Auch bei `requested`, `approved` und vorhandenen Versandzeitpunkten zulässig, wenn Akteur, Angebot und Mandant berechtigt sind. Neue aktuelle Runde; vorherige Runde im atomaren Workflow-Audit erhalten. |
| Angebotsstatus bei Anforderung | `accepted`, `rejected`, `expired`, `cancelled`, `archived` bleiben erhalten; sonst `approval_pending`. |
| Endgültig zustimmen | `approval_status=approved` und Angebotsstatus `approved`, wie im Bestand auch nach zuvor abgeschlossenem Status. Keine neu erfundene Statusregel. |
| Endgültig ablehnen | `approval_status=rejected`; nur `approval_pending` wechselt auf `review`, andere Angebotsstatus bleiben erhalten. |
| Teilentscheidung | Bestehende Regel `1 von X` / `X von X` bleibt unverändert. |

Dies hebt keine Inhaltsbearbeitungssperre auf. Versandzeitpunkte, alte Archivdateien, Versandnachweise und Kundenlinks bleiben unverändert. Ein bewusst erneut angeforderter aktueller Stand erhält einen neuen PDF-Nachweis; die bisherige Datei wird nicht überschrieben. Das ersetzt keine fehlende historische Dokumentbindung und erzwingt keine neue Anforderung für historische Angebote. Rechte, aktive Konten, Mandantengrenzen, aktuelle Formulare/Inhalte, technische Betriebsfreigaben und die bestätigte Sysadmin-Regel bleiben wirksam.

### Upload dieses Teils

**Eine Laufzeitdatei:** `app/Tenancy/TenantOfferApproval.php`. Sie liegt einschließlich der zuvor freigegebenen Sysadmin-/Kontaktauswahländerungen im normalen Projektordner. Fünf Tests/Fixtures sind ebenfalls bereitgestellt: `tests/offer_approval_existing_states_mariadb_test.php`, `tests/support/tenant_offer_approval_status_matrix.php`, `tests/support/tenant_offer_approval_state_cases.php`, `tests/support/tenant_offer_approval_cases.php`, `tests/support/tenant_offer_delivery_cases.php`.

Keine neue Migration, Einstellung oder Aktivierung in diesem Teilpaket. Das zuvor bereitgestellte Kontakt-Mail-Paket behält seine getrennte Schemaanforderung. Den Upload führt der Nutzer aus. Vor Upload aktuelle Serverdatei sichern und gegen zwischenzeitliche Änderungen vergleichen; der aktuelle produktive **Referenzablauf** wurde lesend bestätigt, ein vollständiger Hashabgleich der zu ersetzenden `TenantOfferApproval.php` ist nicht nachgewiesen. Kein Serverfile wurde bearbeitet oder gespeichert.

Rückweg: nur diesen abgegrenzten Dienst-Patch auf kompatiblem Stand zurücknehmen, vorausgegangene Sysadmin-/Kontaktauswahlkorrekturen erhalten. Keine historischen Runden, Archive, Versandnachweise oder Datenbankstände zurückspielen. Da der Pilot aus bleibt, wurde kein produktiver Bestandsablauf ersetzt.

### Prüfungen

- Unveränderter bestehender Freigabeservice: **60 Anforderungen und 30 Entscheidungen über 15 Angebotszustände** auf bewachter MariaDB, einschließlich vier vorheriger Freigabestatus, Versandzeitpunkt und frei konfiguriertem Status. Archiv-/Mailaufrufe abgefangen; statischer Audit-Brückendienst isoliert, keine weitere Verbindung möglich.
- Mandantendienst: dieselben **60/30 Zustandsfälle** mit tatsächlichen Rechten und Transaktionen. Vollständiges historisches Release-Paket mit PDF-/Archiv-/Versand-/Kundenlink-, Kontaktbenachrichtigungs- und Sysadmin-Regression bestanden.
- Fünf zusätzliche vollständige Wiederanforderungsabläufe aus freigegebenen, gesendeten, angenommenen, archivierten und benutzerdefinierten Zuständen: unterschiedlicher neuer PDF-Inhalt, erhaltene alte Dateien, korrekte aktuelle Bindung, abgewiesene alte Entscheidungsformulare und übersprungene alte Mailaufträge.
- Fehlgeschlagene erneute Anforderung erhält vorige Runde, Dokumentbindung, Dateien und Outbox vollständig. Rechteentzug, fremder Mandant, Papierkorb, Inhaltsänderung, doppelter Anforderungsschlüssel und fortbestehende Inhaltsbearbeitungssperre geprüft.

Arbeitskopie, Ausgangsdateien, Manifest und Testprotokolle: `/private/tmp/weconnect-offer-approval-states-_6kn04vw/`. Keine View-, CSS-, JS- oder PDF-Layoutänderung; keine neue visuelle Abnahme behauptet. Die reduzierte, inaktive Pilotansicht wurde nicht weiterentwickelt und sperrt „erneut anfordern“ noch in ihrer Anzeige. Der schon isoliert vorbereitete Adapter der vollständigen Bestandsansicht erlaubt die Anforderung nach Aktionsrecht; seine endgültige Anbindung bleibt offen.

**Nächste Abschlusskriterien:** vollständige Bestandsansicht mit Historie und Rückmeldungen anbinden; historische Freigaben ohne neue Dokumentbindung kompatibel fortführen; bestehende Mailvorlagen/Empfängerregeln vollständig abgleichen. Upload, Zielsystemprüfung und Aktivierung sind weiterhin getrennt offen.
