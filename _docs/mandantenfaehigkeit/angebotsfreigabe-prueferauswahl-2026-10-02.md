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


## Fortsetzung: Freigabehistorie aus altem und neuem Protokoll

**02.10.2026 – lokal geprüft und im normalen Projektordner zum Nutzerupload bereitgestellt.** Der reine Lesedienst führt `offer_approval_log` und die Freigabeereignisse aus `tenant_offer_workflow_audit` im vorhandenen Datenvertrag der Bestandsansicht zusammen. Anforderungen erscheinen wie bisher je gewählter Kontaktperson; Entscheidungen verwenden den tatsächlich protokollierten Akteur und die im damaligen Vorher-/Nachherstand belegte Prüferzeile. Vergangene Runden bleiben sichtbar, auch wenn die aktuelle Prüferliste inzwischen ersetzt wurde. Teilzustimmung/Teilablehnung und endgültige Entscheidungen bleiben unterscheidbar. Ein globaler Sysadmin ohne Prüferzuordnung wird nicht als Zustimmung anderer Prüfer dargestellt; die protokollierte Ausnahme steht in der Rückmeldung.

Unlesbare oder widersprüchliche Detailnachweise bleiben als Ereignis mit ursprünglichem Aktionscode und ausdrücklichem Hinweis erhalten; daraus wird keine Entscheidung oder Kontaktzuordnung erfunden. Fremde Angebots-/Mandantenbezüge im Detaildatensatz werden nicht ausgegeben. Namen werden wie im alten Protokoll aus den vorhandenen Kontakt-/Benutzereinträgen gelesen; gelöschte Namen werden nicht rekonstruiert und fehlende Zuordnungen nicht aus heutigen Zuständigkeiten abgeleitet.

Das bisherige `offer_mail_log` wird um gespeicherte Freigabebenachrichtigungen ergänzt. Ursprünglicher Empfänger, Status, Betreff und Fehlertext bleiben erhalten; ungeklärter Versand wird nicht als Erfolg dargestellt. Die gemeinsame Liste enthält die zeitlich letzten 20 Einträge, auch bei identischen IDs und Zeitpunkten aus unterschiedlichen Tabellen. Beide neuen Abfragen prüfen zusätzlich zum wiederholten Angebots-/Akteurskontext den Mandanten des Protokollsatzes. Ausschließlich Lesezugriff, kein Backfill, keine Schemawartung und kein Mailversand.

### Uploadumfang und Rückweg dieses Teils

Zwei Laufzeitdateien zusammen übertragen, zuerst die neue Klasse:

1. `app/Tenancy/TenantOfferApprovalHistory.php`
2. `app/Tenancy/TenantOfferApprovalReadService.php`

Vier Entwicklungsdateien liegen ebenfalls im Projektordner; kein Webserverupload nötig: `tests/tenant_offer_approval_read_mariadb_test.php`, `tests/tenant_offer_workflow_mariadb_test.php`, `tests/support/tenant_offer_approval_history_cases.php`, `tests/support/tenant_offer_approval_history_workflow_cases.php`.

Keine neue Migration, Einstellung oder Aktivierung. Fehlende optionale Mandanten-Protokolltabellen bleiben mit dem alten Bestand kompatibel. Die Kontakt-Mail-Schemaerweiterung aus dem separaten Paket wird für diesen Leseschritt nicht vorausgesetzt. Vor Nutzerupload aktuellen Serverstand sichern und auf parallele Änderungen abgleichen; in diesem Teil kein neuer Serverdateiabgleich nachgewiesen. Rückweg: den abgegrenzten Lesedienst-Diff zurücknehmen, gemeinsame frühere Berechtigungs-/Kontaktauswahländerungen erhalten; die dann unbenutzte neue Klasse kann liegen bleiben. Keine Datenbank zurückspielen, keine Entscheidungen oder Nachrichten wiederholen.

### Nachweise und Grenzen

- Bewachte synthetische MariaDB: gemischte Historie, mehrere Runden, Teil-/Endentscheidungen, echte Akteurszuordnung, Sysadmin ohne Prüfer, fehlerhafte JSON-/Objektbezüge, fremde/verborgene Eltern, gleiche IDs/Zeitpunkte, Mikrosekunden, alle sieben Mailzustände und gemeinsames 20er-Limit geprüft. Alte Geschäftsdaten sowie neue Audit-/Mailzeilen vor/nach Lesen unverändert. Bestehende Rechte-, Sperr-, Rollenentzugs-, Sysadmin- und Betriebsgate-Prüfungen bestanden.
- Vollständiger lokaler Angebotsworkflow mit PDF, Archiv, Freigabe, Versand, Kundenlink, erneuter Anforderung und Kontaktmails bestanden. **197 tatsächlich erzeugte Freigabe-Auditdatensätze als 213 Historienzeilen vollständig aufbereitet, darunter sieben Sysadmin-Entscheidungen.** Nur synthetische Daten und abgefangene Transporte; erwartete Fehlersimulationen lösen keine echten Nachrichten aus.
- GET-/Controllerregression, PHP-Syntax und endgültiger Paketabgleich bestanden. Sechs Code-/Testdateien auf unveränderte Ausgangsfassungen geprüft und bytegleich übernommen; parallele Ausschreibungs-/Vorlagenänderungen erhalten. Isolierte Arbeitskopie und Manifest: `/private/tmp/weconnect-offer-approval-history-zqr4hmtf/`.

**Weiter offen:** Die vollständige Bestandsansicht muss den vorbereiteten Lesedatenvertrag noch verwenden; die reduzierte Pilotansicht wird dadurch nicht zur Bestandsansicht. Neue interne/externe Angebotszustellungen, Kundenlink-Mails und Versandfolgemeldungen sind mit dieser Ergänzung noch nicht vollständig in das gemeinsame Mailprotokoll integriert. Deren Datenverträge, Ergebnis-/Rücksprungmeldungen, historische Dokumentbindung sowie Mailvorlagen-/Empfängerparität bleiben Abschlusskriterien. Keine View-, CSS-, JS- oder PDF-Layoutänderung und keine neue visuelle Abnahme in diesem Paket. Nutzerupload, Zielsystemabnahme und Aktivierung bleiben getrennt offen; Pilot nicht einschalten.


## Fortsetzung: vollständige Quellen des Versandprotokolls

**02.10.2026 – lokal geprüft und im Projektordner bereitgestellt.** Der vorhandene Lesedatenvertrag ergänzt jetzt auch `tenant_offer_deliveries` (Kunden-PDF), `tenant_offer_internal_deliveries`, `tenant_offer_customer_link_deliveries` und `tenant_offer_sent_notifications`. Zusammen mit altem `offer_mail_log` und Freigabebenachrichtigungen werden damit alle sechs aufgenommenen Mailquellen gelesen. Die gemeinsame Liste behält die bisherigen maximal 20 neuesten Einträge. Gleiche IDs oder Zeitpunkte unterschiedlicher Quellen werden nicht als Dubletten verworfen; DATETIME und DATETIME(6) bleiben korrekt sortiert.

Gespeicherter Empfänger, Betreff und Status werden nicht aus heutigen Kontakten, Rechten oder Linkzuständen neu berechnet. Auch der Versand eines inzwischen widerrufenen Links bleibt als historischer Nachweis erhalten. Kundenlink-Mails benötigen den gleichen Mandanten-/Angebotsbezug ihres Links, Folgebenachrichtigungen den gleichen Bezug des ursprünglichen Kundenversands. Unpassende oder fehlende verknüpfte Objekte werden ausgeschlossen. Alle Abfragen wiederholen die bestehenden aktuellen Angebots-, Akteurs- und Betriebsfreigabeprüfungen; niemand erhält dadurch zusätzliche Rechte.

Ein Nachweis mit `uncertain` bleibt ungeklärt; `sending` bedeutet keine Zustellbestätigung. Die drei Versandtabellen speichern keinen eigenen Fehlertext: die Projektion liefert dafür `NULL`, statt einen Fehler zu erfinden oder einen Klärungsgrund als Transportfehler auszugeben. Folgebenachrichtigungen behalten ihren gespeicherten Fehlertext. Bestehende Detailnachweise/Klärungsabläufe bleiben unverändert. Die Projektion liest keine Linktoken, Dokumentpfade oder Nachrichtentexte.

### Paket, Prüfung und verbleibende Abnahme

- **Geänderte Laufzeitdatei:** `app/Tenancy/TenantOfferApprovalReadService.php`. Benötigt die unveränderte, im vorherigen Paket bereitgestellte `app/Tenancy/TenantOfferApprovalHistory.php`; beim erstmaligen gemeinsamen Historienupload diese Klasse zuerst hochladen. Beide liegen im normalen Projektordner. Keine neue Migration, Aktivierung oder Assetänderung. Fehlende optionale Mailquellen lassen den bisherigen Bestand weiter lesen; vorhandene Quellen setzen ihr vollständig installiertes zugehöriges Schema voraus.
- **Vier Tests/Fixtures:** `tests/tenant_offer_approval_read_mariadb_test.php`, `tests/tenant_offer_workflow_mariadb_test.php`, `tests/support/tenant_offer_mail_history_cases.php`, `tests/support/tenant_offer_mail_history_workflow_cases.php`. Kein Webserverupload nötig.
- **Synthetische MariaDB:** alle sechs Quellen, korrekte Kontakte/Statuswerte, gleiche IDs/Zeitpunkte, gemeinsame neueste 20, Mikrosekunden, widerrufener Link, fremde/fehlende Bezugsobjekte, verborgene Angebote, keine Tokenausgabe und unveränderte Ausgangsdaten bestanden. Der Test beginnt weiterhin ohne neue optionale Tabellen und bestätigt den alten reinen Bestand. Bestehende Kontosperr-, Rechteentzugs-, Sysadmin- und Gatefälle bestehen.
- **Tatsächliche lokale Workflow-Daten:** vollständiger Angebotsworkflow bestanden; Leser in READ-ONLY-Transaktion gegen **54 erzeugte Versand-/Benachrichtigungsnachweise** geprüft, exakt die neuesten 20 mit unveränderten Empfängern, Betreff, Status und Fehlertext. Nachweise vor/nach Lesen unverändert. Vorherige Freigabehistorie weiterhin 197 Ereignisse / 213 Zeilen. Echte Transporte abgefangen, keine produktiven Nachrichten.
- PHP-Syntax und Controllerregression bestanden. Abgegrenzte Übernahme nach Hashabgleich der aktuellen Projektdateien, parallele Änderungen erhalten. Isolierte Arbeitskopie und Manifest: `/private/tmp/weconnect-offer-mail-history-7e7ptne7/`.

Der zuvor offene Punkt „weitere neue Mailquellen in den Datenvertrag integrieren“ ist damit **lokal erledigt**. Weiter offen: vollständige Bestandsansicht anschließen, Ergebnis-/Rücksprungmeldungen bestandskompatibel abbilden, historische Dokumentbindung und Mailvorlagen-/Empfängerparität abschließen. Dies ist weiterhin keine Aktivierung und keine visuelle oder produktive Abnahme. Kein neuer Serverdateiabgleich in diesem Teil nachgewiesen. Vor Nutzerupload aktuelle Dateien sichern und mit dem Serverstand vergleichen. Rückweg ausschließlich den abgegrenzten Leser-Diff zurücknehmen; vorherige Freigabehistorie und Rechteprüfungen erhalten, keine Datenbankrücknahme und kein Wiederholversand.


## Fortsetzung: vollständige Bestandsansicht angeschlossen

**02.10.2026 – im isolierten Mandantenpfad angeschlossen, lokal geprüft und im normalen Projektordner für den Nutzerupload bereitgestellt. Nicht hochgeladen, aktiviert oder produktiv abgenommen.** Produktive Freigabe 599 erneut ausschließlich lesend aufgenommen. Sie verwendet weiterhin den vorhandenen Prüfer-Picker und den global initialisierten Editor.js. Diese Komponenten, Textarea-Felder, CSS-/JavaScript-Blöcke, Karten, Tabellen, Reihenfolge und bisherigen Beschriftungen bleiben erhalten. Kein Editorwechsel und keine zusätzliche Assetdatei.

Der Mandanten-GET verwendet jetzt die vollständige vorhandene `offers/approval`-View statt der reduzierten Pilotansicht. `TenantOfferApprovalPageData` verbindet den aktuellen Lesedienst einschließlich alter/neuer Freigabe- und Mailhistorie, sämtliche aktiven freigegebenen internen Kontakte, Einzelrechte und signierte Formulare. Anzeige und Formularfingerprint entstehen in derselben lesenden Datenbanktransaktion. Reine Leser erhalten keine signierten Schreibaktionen; das Anforderungsfeldset ist `disabled` und `inert`, damit auch der global eingebettete Editor nicht bedienbar bleibt. Der bestätigte aktive globale Sysadmin erhält beide Entscheidungsaktionen ohne eigene Prüferzeile; Superadmin erbt diese Ausnahme nicht. Fehlende Leseautorität beendet den Aufruf vor der Erzeugung eines neuen Sitzungsschlüssels.

`TenantOfferApprovalResult` übernimmt die bisherigen Zielseiten und Meldungsparameter: Anforderung/Teilentscheidung zurück zur Freigabe, endgültige Zustimmung/Ablehnung zur Angebotsseite. Mandant bleibt in der URL. Nur bestätigter Benachrichtigungsversand setzt eine Versand-Erfolgsmeldung; `none`/`skipped` erfinden keine Zustellung, unklare/fehlgeschlagene Ausgänge verwenden den vorhandenen Mailfehlerhinweis. Bei erfolgreicher endgültiger Zustimmung ist der im Workflow atomar angelegte PDF-Nachweis maßgeblich. Fehlgeschlagene Fach-/Zugriffsprüfungen behalten die bisherigen HTTP-Schutzantworten des Mandantencontrollers.

Beim Anschluss erkannt und korrigiert: Der vorbereitete Mandantendienst speicherte den Editor-JSON-Text bisher unverarbeitet. `TenantOfferApproval` verwendet nun wie der produktive Legacy-Dienst `OfferApprovalService::notePlain()`; neue gespeicherte Rückmeldungen, Auditzeilen und Benachrichtigungen enthalten den vorhandenen Klartextvertrag statt JSON. Frühere Daten werden nicht umgeschrieben. Der gemeinsame Bootstrap lädt die dafür vorhandenen Editor-Helfer. Die vorbereitete Notizgrößenprüfung bleibt unverändert; eine vollständige Parität sehr langer historischer Eingaben ist damit nicht zusätzlich nachgewiesen.

### Upload und Rückweg

Fünf geänderte/neue Laufzeitdateien:

1. `app/Tenancy/TenantOfferApprovalPageData.php`
2. `app/Tenancy/TenantOfferApprovalResult.php`
3. `app/Tenancy/TenantOfferApproval.php`
4. `app/Views/offers/approval.php`
5. `app/Http/Controller/TenantOfferOperationController.php`

Drei unveränderte Abhängigkeiten der vorausgegangenen Pakete müssen ebenfalls auf dem passenden Stand liegen: `TenantOfferApprovalHistory.php`, `TenantOfferApprovalReadService.php`, `TenantOfferApprovalContacts.php`, jeweils unter `app/Tenancy/`. Das [Uploadmanifest](../../_manual/angebotsfreigabe-bestandsansicht-upload.json) enthält alle acht Dateien in Reihenfolge, Hashes und die elf mitgelieferten Tests/Fixtures. Neue Klassen/Abhängigkeiten zuerst, Controller zuletzt. **Keine neue Route, Migration, Einstellung oder Aktivierung.** Die getrennte Kontakt-Mail-Schemaerweiterung bleibt für spätere neue Kontaktversandaufträge erforderlich.

Vor Nutzerupload aktuellen Serverdateistand vergleichen und diese abgegrenzten Dateien sichern. Die tatsächliche Produktivansicht wurde gelesen; vollständiger aktueller Serverdatei-Hashabgleich nicht nachgewiesen. Das Paket wurde nach Vergleich sämtlicher betroffener Projekt-Ausgangshashes übernommen; parallele Routen-, Mailvorlagen- und Ausschreibungsänderungen bleiben erhalten. Keine alte Gesamt-Routendatei kopiert.

Rückweg: nur diese fünf abgegrenzten Änderungen gemeinsam zurücknehmen, vorherige Sysadmin-, Kontakt-, Zustands- und Historienkorrekturen erhalten. Unbenutzte neue Klassen können liegen bleiben. Keine Datenbankrücksicherung, keine Wiederholung von Freigaben oder Nachrichten. Während des Rollouts bleiben alle Pilotflags aus; die gemeinsame View erhält für den bisherigen Legacy-Aufruf identisches HTML.

### Prüfnachweise

- **24 bisherige Renderzustände byteidentisch** zur vor diesem Paket gespeicherten Bestandsview. Vorhandene Styles/Scripts nicht geändert. Einzelrechte, rein lesende Seite, Sysadmin ohne Zuordnung, historische Rückmeldungen, Escaping und getrennte Zustimmung/Ablehnung geprüft.
- **40 Ergebnis-/Benachrichtigungskombinationen** sowie **16 tatsächliche Controller-POST-Durchläufe** mit abgefangenem Workflow geprüft. Zielseiten und bestehende Meldungsparameter, 303, Mandant, originale Eingaben und äußeres Bestandsrecht korrekt. Falscher Mandant/Datensatz/Aktion/Arbeitskontext, manipulierte Signatur und CSRF enden vor der Workflowausführung.
- Bewachte synthetische MariaDB: Seitenadapter mit tatsächlichen Rechten, Konto-/Rollenentzug, eigenem/fremdem Angebot, Sysadmin-Ausnahme, rein lesender Transaktion und signiertem Inhaltsstand bestanden. Gesamter Angebotsworkflow einschließlich vorhandener PDF-/Archiv-/Versand-/Kundenlinkregression bestanden.
- Zusätzlicher echter Ablauf: Seitenkontext → Anfordern mit Editor-JSON → gespeicherter Klartext und abgefangene Mail → Neuladen → Entscheiden → unveränderte Historie und erneute Anforderung. Alter Formularschlüssel abgewiesen. Gesamtnachweis nun **199 Auditereignisse / 215 Historienzeilen und 57 Mailnachweise** (davon korrekte neueste 20). Kein externer Transport.
- Browser: normale produktive Bestandsansicht nur gelesen. Lokale synthetische Vorschau bei **1440×1000 und 390×844**, vollständig einschließlich Protokollen, langer Namen, Sysadmin-, Leser- und Leerzustand visuell geprüft. Suche, Mehrfachauswahl, Entfernen, Pflichtauswahl und Moduswechsel geprüft. Browser-POST an den ausschließlich lokalen Testempfänger bestätigt zwei Kontakt-IDs, Modus `any`, signierten Kontext und Editorinhalt. Die erste reine JSON-Nachweisseite wurde von Chrome blockiert; mit einer normalen HTML-Nachweisseite anschließend erfolgreich bestätigt. Kein Produktivformular abgesendet.
- PHP-Syntax, GET-/POST-Controller- und Strukturregression bestanden. Design-Audit vor/nach weiterhin dieselben zwei Altbefunde im Picker (direkte Farbe/Designwert); Grafikcheck des isolierten Quellumfangs Exit 0, 461 Bestandssignale, kein pauschaler Gesamtprojektvergleich behauptet.

Arbeitskopie, Vorstände, Uploadmanifest, Workflowprotokoll und lokaler Formularnachweis: `/private/tmp/weconnect-offer-approval-page-nd_qrhot/`.

### Weiterhin offene Abschlusskriterien

- **Historische Freigaben/PDF-Bindung (OP-005):** Bestehende Runden ohne neue Dokumentbindung dürfen keinen erzwungenen Neuanforderungsweg erhalten. Noch nicht gelöst; Pilot nicht aktivieren.
- **Übrige Angebotsansichten:** `/system/offers/show` zeigt im vorbereiteten Mandantenmodus noch die reduzierte Detailansicht. Die Zielroute ist nun bestandskompatibel, die vollständige dortige Ansicht und ihre Meldungsausgabe sind noch nicht angeschlossen. Ebenso bleiben interne Versand-/PDF-Nachfolgewege und ihre Bestandsparität separat abzugleichen. Keine vollständige Angebots-Gesamtabnahme.
- **Historische Prüferidentität und Mails:** Die bisherige zusätzliche Zuordnung über E-Mail gegenüber expliziter Benutzer-/Kontaktbindung, vollständige Vorlagen-/Empfängerparität, sehr lange Notizen sowie offene Formulare beim späteren Aktivierungswechsel bleiben zu klären/prüfen. Keine stillschweigende Aktivierung eines strengeren Ablaufs.
- **Mobile Bestandsgrenze:** Mit dem vorhandenen Editor wächst das Ablehnungsfeld bei 390 px wegen des langen Platzhalters um rund 12 px; die beiden 44-px-Buttons beginnen entsprechend versetzt. Enge Umbrüche in den vorhandenen horizontal scrollenden Historientabellen bleiben ebenfalls bestehen. Das CSS-/Layout ist unverändert; keine uneingeschränkte mobile Layoutkonformität behauptet. Korrektur nur als gesondert genehmigter Layoutumfang, in der offenen Liste festgehalten.
- **Auslieferung:** Nutzerupload, aktueller Dateiabgleich und anschließende vollständige Prüfung im Zielsystem nach normalem Neuladen stehen aus. Die synthetische Vorschau ersetzt keine produktive Vorher-/Nachher-Abnahme.
