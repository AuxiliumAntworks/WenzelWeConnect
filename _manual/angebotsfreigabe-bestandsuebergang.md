# Historische Angebotsfreigaben – PDF-/Versandübergang

Stand 05.10.2026: lokal implementiert und isoliert geprüft; für Nutzerupload vorbereitet. **Keine produktive Registrierung, kein Upload durch den Agenten, keine Aktivierung.** OP-005 ist insgesamt noch offen.

## Zweck und Grenze

Bereits freigegebene oder versendete Angebote dürfen beim Mandantenwechsel nicht allein wegen einer fehlenden neuen PDF-Bindung eine erneute Freigaberunde benötigen. Der am 05.10. lesend abgeglichene Echtbetrieb erzeugt beim Öffnen und Kundenversand das PDF aus dem aktuellen Angebotsstand. Alte Archiv-PDFs bleiben eigenständige historische Dokumente.

Der neue Übergang erfasst ausdrücklich den heutigen Angebots- und Entscheidungsstand in `tenant_offer_workflow_audit`, Aktion `legacy.approval.capture`. Der Eintrag ist **keine Freigabe**, kein nachträglicher Prüfernachweis und keine Zuordnung heutiger Inhalte zu einem alten PDF (`historical_pdf_content_verified=false`). Er erteilt keine Rechte. Er gilt ausschließlich für den unveränderten erfassten Stand und endet mit einer neuen protokollierten Mandanten-Freigaberunde. Eine fehlende Bindung allein aktiviert diesen Weg nie.

Nach gültiger Registrierung erzeugt der Mandantenweg für PDF-Öffnen und jeden neuen Versandauftrag den aktuellen PDF-Stand. Beim Versand werden neue `prepared`-/`sent`-Archive verwendet; alte Archive und Prüferentscheidungen bleiben unverändert. Neue Kundenlinks nutzen ebenfalls das ausdrücklich vorbereitete Paket. Bereits bestehende öffentliche Links werden durch dieses Paket nicht übernommen oder geändert. Neue Freigaberunden behalten ihre bisherigen Integritätsprüfungen.

## Bereitstellung

Vierzehn Laufzeitdateien gemäß `angebotsfreigabe-offene-runden-upload.json` gemeinsam bereitstellen; dies schließt das vorherige Vier-Dateien-Paket ein und ersetzt dessen einzelne Uploadliste. Die neue Prüferidentitätsklasse, Übergangsklasse und der Archivdienst vor ihren Aufrufern bereitstellen. Vor Nutzerupload alle vorhandenen betroffenen Laufzeitdateien sichern und bei zwischenzeitlichen Serveränderungen erneut abgleichen. Keine Schema-Migration, keine Änderung von `.env`, Rollen, Mitgliedschaften oder technischen Betriebsfreigaben. PHP CLI mindestens in der durch Composer geforderten Version verwenden, auf dem bekannten Server `/opt/plesk/php/8.5/bin/php`.

Die zwei ersetzten Dateien wurden am 05.10.2026 über den Plesk-Editor ausschließlich gelesen; SHA-256 des vollständig kopierten Editorinhalts stimmt mit der isolierten Ausgangsbasis überein. Dieser Vergleich ist keine produktive Abnahme des neuen Pakets.

## Einzelvorschau und spätere Registrierung

Das Werkzeug liest standardmäßig nur. Beispiel mit bewusst symbolischen IDs, die vor Ausführung zu ersetzen sind:

```text
/opt/plesk/php/8.5/bin/php tools/register-historical-offer-approval.php --actor=SYSADMIN_ID --tenant=MANDANT_ID --offer=ANGEBOT_ID
```

`actor` muss ein aktiver globaler Sysadmin sein. Die Vorschau liefert Mandant/Angebot, einen `expected`-Hash des vollständigen gespeicherten Inhalts-/Entscheidungsstands und den ausdrücklich heutigen Übergangsnachweis. Sie erzeugt weder PDF noch Mail und schreibt keine Daten. Eindeutige offene historische Runden werden mit `pending_round=true` erfasst. Versteckte Angebote, widersprüchliche Status-/Teilentscheidungsdaten, fehlende offene Prüfer, vorhandene neue Bindungen und bereits neu protokollierte Freigaberunden sind keine Kandidaten; diese Fälle gesondert klären.

**Registrierung erst im späteren, vollständig geprüften Aktivierungsablauf; jetzt nicht pauschal ausführen.** Vorschau zeitnah davor erneut erstellen. Bestehende Angebots-/Entscheidungsdaten und Audit sichern; neue Änderungen anderer Benutzer bleiben geschützt. Geprüften Einzelstand mit genau seinem Vorschau-Hash und einem einmalig erzeugten 32-stelligen hexadezimalen Auftragsschlüssel registrieren:

```text
/opt/plesk/php/8.5/bin/php tools/register-historical-offer-approval.php --actor=SYSADMIN_ID --tenant=MANDANT_ID --offer=ANGEBOT_ID --apply --expected=VORSCHAU_HASH --request=AUFTRAGSSCHLUESSEL
```

Das Werkzeug registriert genau einen Stand, keine automatische Sammelübernahme. Es prüft die Sysadmin-Rolle innerhalb der Schreibtransaktion erneut und begrenzt InnoDB-Sperrwartezeiten auf fünf Sekunden. Seit der Vorschau geänderte Daten führen zum Abbruch. Gleicher unveränderter Auftrag vor Verwendung des Übergangs erzeugt keinen zweiten Eintrag; nach weiterem Versand/Freigabe können erneute Registrierungsversuche bewusst mit einem Zustandskonflikt enden. Keine manuelle Korrektur von Prüfern, Status oder Hashes als Umgehung.

Ausgabe JSON; Exit 0 bedeutet ausschließlich erfolgreiche Vorschau/Registrierung, **keine Aktivierungsfreigabe**. Fehler beenden mit Exit 1. Für reine Bestandsinventur weiterhin `tools/check-historical-offer-approvals.php` benutzen; dessen Klassifikationen werden durch dieses Paket nicht erweitert.

## Rückweg und Parallelbetrieb

Solange der Mandantenpilot ausgeschaltet ist, bleibt der vorhandene Angebotsweg unverändert. Dieses Paket führt keine Registrierung automatisch aus. Vor einer späteren Aktivierung Schema/Dateien/Schalter und vollständige PDF-/Versandparität gemeinsam prüfen. Keine allgemeine Schreibsperre oder erzwungene Abmeldung.

Vor produktiver Verwendung können die vorhandenen Paketdateien gemeinsam aus der Sicherung zurückgenommen werden; neue Hilfsdateien sind ohne Aufruf passiv. Bereits erfasste Auditnachweise, Archive und Versandversuche nicht löschen. Nach operativer Verwendung keinen pauschalen Code-/Datenbank-Restore und keine Umschaltung zur Umgehung der Mandantentrennung durchführen: zwischenzeitliche Versandversuche, insbesondere `sending`/`uncertain`, Links und Dokumentbindungen zuerst lesend abgleichen. Keine automatische Wiederholung einer Nachricht.

## Nachweise und noch offen

- Eigene netzwerklose MariaDB-Testinstanz mit Schutzmarker, geprüftem Datenverzeichnis und ausgeschaltetem Event-Scheduler. Nur zufällig benannte synthetische Testdatenbanken; Mailtransport im Speicher abgefangen.
- Übergangsregistrierung: Sysadmin/Superadmin/gesperrtes Konto/Rollenentzug, Mandantenbezug, Vorschaukonflikte, Wiederholung, Auditfehler, unveränderte Angebote/Entscheidungen/Archive, neue Runde ohne Bindung und fehlerhafter Nachweis geprüft.
- Vollständige bestehende Angebots-Workflowregression plus neue Übergangsfälle bestanden: mit/ohne historischem Archiv, erneuter Versand, kein Doppelversand, aktuelle PDF-Bytes, neue Kundenlinks, beschädigte Bindung/Datei, Audit-/Outbox-Abbruch und Dateirücknahme, geänderte Inhalte, Sysadmin ohne Mitgliedschaft und Entzug des Übergangs während PDF-Erstellung. PDF-Erzeugung in den neuen Übergangsfällen gezielt durch eine synthetische Fabrik ersetzt; keine visuelle oder vollständige Renderer-Parität daraus ableiten.
- CLI-Hilfe und elf ungültige/unvollständige Aufrufe vor Datenbankzugriff geprüft; Syntax der jeweiligen PHP-Paketdateien bestanden.
- **Offen:** produktive Abnahme der lokal ergänzten E-Mail-Prüferzuordnung; vollständige aktuelle PDF-Inhalts-/Layout- und Versandparität; Bestandspfade/Ansichten, Altlinks, Formularkompatibilität und Aktivierung. Geänderte erfasste Bestandsstände benötigen einen geklärten kompatiblen Umgang, nicht pauschal neue Freigabe. Keine produktive Neuzählung der historischen Fälle in diesem Paket.

Tests: `tests/tenant_offer_legacy_transition_mariadb_test.php`, `tests/tenant_offer_workflow_mariadb_test.php` mit `tests/support/tenant_offer_legacy_delivery_cases.php`, `tests/tenant_offer_legacy_transition_cli_test.php`.

Für diese Prüfung wurde eine eigene Instanz unter `/private/tmp/weconnect-mariadb-501-offer-transition-y2aorh2b` verwendet, weil die bisherige lokale Instanz wegen fehlender Systemtabellen nicht startete. Diese wurde nicht neu initialisiert. Die beiden MariaDB-Tests unterstützen hierfür das streng pfad-/eigentümer-/marker-/servergeprüfte `WECONNECT_TRANSITION_TEST_RUNTIME`; es ist kein Produktions-Konfigurationsschlüssel.


## Erweiterung 05.10.2026: offene historische Runden

**Lokal geprüft und bereitgestellt; keine produktive Registrierung/Aktivierung.** Die fortgesetzte Runde verwendet dieselben Prüferzeilen, ursprünglichen Anforderungsdaten, Teilentscheidungen und die gespeicherte Regel `all`/`any`. Sie wird nicht neu angefordert. Tatsächliche neue Entscheidungen bleiben im normalen Freigabeaudit und erhalten zusätzlich einen verketteten `legacy_transition`-Nachweis mit Bezug auf den Übergangseintrag. Eine neue ausdrückliche Anforderung beendet diesen Altbestandsweg; eine anschließend fehlende Bindung schaltet ihn nicht wieder frei. Manipulierte oder unterbrochene Fortsetzungsnachweise werden abgewiesen.

Teilentscheidungen und Ablehnungen erzeugen kein PDF. Bei endgültiger Zustimmung wird die Entscheidung zuerst zusammen mit ihrem Audit und Benachrichtigungsauftrag gespeichert. Anschließend wird ein aktuelles PDF erzeugt und in einer separaten Transaktion archiviert. Der zugehörige echte Entscheidungsauftrag und Akteur, aktueller Inhalt, Mandant und Rechte werden erneut geprüft. Schlägt dieser zweite Schritt fehl, bleibt die bestätigte Entscheidung erhalten; der Controller verwendet den bestehenden Hinweis `pdf_archive_error`, nicht fälschlich `pdf_archived`. Keine automatische Neuanforderung oder erneute Entscheidung als Reparatur. Nach einem gültigen Abschluss bleibt aktueller PDF-Versand möglich.

Neue Runden behalten den bisherigen verbindlichen angeforderten PDF-Stand und ihre atomaren Dokumentprüfungen. Der globale Sysadmin kann eine erfasste offene Runde ohne Prüfer-/Mandantenmitgliedschaft abschließen oder ablehnen; vorhandene Entscheidungen anderer Personen werden nicht fingiert/umgeschrieben. Gesperrte oder entzogene Rollen haben keinen Zugriff. Normale Benutzer benötigen weiterhin die tatsächliche Prüferzuordnung und aktuelle Rechte.

Das neue Archiv ist der **heutige Stand nach der tatsächlichen Abschlussentscheidung**, kein rückwirkender PDF-Nachweis alter Teilzustimmungen. Alte Archive bleiben unverändert. Das Archiv wird nicht als angebliches Anforderungs-PDF in `tenant_offer_approval_documents` eingetragen. Ein wiederholter Archivauftrag erzeugt kein zweites Dokument; nachgelagerte Inhaltsänderungen verhindern ein unzutreffendes Archiv, ohne die bereits gespeicherte Entscheidung umzudeuten.

Ergänzende Nachweise: `tests/support/tenant_offer_legacy_pending_cases.php` innerhalb der vollständigen Workflowregression; all/any, vorhandene Teilzustimmung/-ablehnung, Sysadmin-Abschluss/-Ablehnung, Widerruf/gesperrtes Konto, fremder Mandant, PDF-Lesen offener Runden, neue Runde ohne Bindung, beschädigte Fortsetzung, Entscheidungs-/Archiv-Auditfehler, Dateirücknahme, endgültige Zustimmung bei PDF-Ausfall, konkurrierende Inhaltsänderung nach Entscheidung, Wiederholung und Kundenversand nach Archivfehler. Test-PDFs und Mailtransport bleiben synthetisch. 17 PHP-Dateien syntaxgeprüft; Redirect-/Controllerprüfungen bestätigen bestehende Ziele, Signaturen/CSRF und korrekte Archivfehler-Meldung.

Produktiv am 05.10. über Plesk lesend abgeglichen: zehn vorhandene Laufzeitdateien hashgleich zur Entwicklungsbasis; `OfferApprovalActionService` erneut als fachliche Referenz bestätigt (Entscheidung vor Archivierung, Teilentscheidung/Ablehnung ohne PDF, Archivfehler widerruft Zustimmung nicht). Keine Serverdatei gespeichert. Paketnachweise unter `/private/tmp/weconnect-offer-pending-3wxgu38d`.

Für Upload/Rückweg gilt jetzt das zusammengehörige Zwölf-Dateien-Paket. Bestehende Produktionsdateien vorher sichern; vorige Freigabe-Bestandsansicht samt Abhängigkeiten muss vollständig bereitgestellt sein. Keine Datenbankmigration, keine Aktivierung, keine automatische Registrierung. Vor produktiver Nutzung können die gesicherten Laufzeitdateien gemeinsam zurückgenommen werden; nach Fortsetzungsentscheidungen/Versand nur einen nachweislich kompatiblen Stand verwenden und sämtliche neuen Audits/Archive erhalten. Kein Datenbank-Restore und keine Rückkehr zur ungeschützten Mandantenabfrage. Offene Gesamtabnahme und geänderte Bestandsstände bleiben OP-005.

Lesender Nachabgleich am 05.10.: Die drei Klassen des vorigen Übergangspakets sind inzwischen auch auf dem Server vorhanden und entsprechen exakt der Entwicklungsbasis. Dies belegt nur deren Dateibestand; produktive Registrierung und Betriebsfreigabe wurden dabei nicht geprüft oder geändert. Die neue Erweiterung für offene Runden wurde durch den Agenten nicht hochgeladen.


## Erweiterung 05.10.2026: Prüferidentität aus dem bestehenden Ablauf

`TenantOfferApproverIdentity` wird gemeinsam von Freigabeanzeige und Entscheidung verwendet. Neben der direkten Benutzer-Kontaktverknüpfung werden die gültige Benutzer-E-Mail und ein Benutzername im E-Mail-Format wie produktiv abgeglichen: Benutzerwerte trimmen, Groß-/Kleinschreibung ignorieren, keine Alias-, Namens- oder Domainähnlichkeit. Nur bereits ausgewählte offene Prüferzeilen aktiver interner Kontakte desselben Mandanten kommen infrage. Mehrere passende Kontakte werden wie bisher einzeln nach aufsteigender Prüferzeilen-ID verarbeitet, nicht nach der Namenssortierung der Anzeige. Das gilt für neue und ausdrücklich erfasste historische Runden. Keine Benutzer-, Mitgliedschafts-, Rechte- oder dauerhafte Kontaktzuordnung wird angelegt.

Aktionsrecht, Objektumfang, aktive Mitgliedschaft und technische Freigaben gelten zusätzlich. Beim Schreiben werden Benutzeridentität und passende Prüferzeile innerhalb der bestehenden Transaktion erneut gelesen und gesperrt. Entzug nach Öffnen des Formulars führt zur Ablehnung ohne Entscheidung/Audit/Benachrichtigung. Der aktive globale Sysadmin behält seinen gesondert geprüften Direktentscheid; ein E-Mail-Treffer lässt ihn nicht stellvertretend für einen anderen Prüfer abstimmen. Die bestehende direkte eigene Kontaktzeile und tatsächliche Akteursprotokollierung bleiben erhalten. Diese Erweiterung betrifft ausschließlich Freigabeprüfer, nicht die Angebotsinhaberschaft oder Erstellerzuordnung.

Produktivreferenz am 05.10.2026 über Plesk nur gelesen: `OfferApprovalDataService::userContactIds` sowie `OfferApprovalActionService` bestätigen E-Mail/Benutzername und genau eine offene Zeile nach ID. Beide zu ersetzenden Mandantendateien stimmen mit der isolierten Ausgangsbasis überein; Prüfsummen im Manifest unter `reviewer_identity_production_comparison`. `TenantOfferApproval.php` enthält dort bereits die vorherige Erweiterung für offene Runden; daraus folgt kein Nachweis über alle übrigen Dateien oder aktivierte Schalter.

Upload: Das konsolidierte Manifest enthält jetzt **14 Laufzeitdateien**. Ist das vorherige vollständige Zwölf-Dateien-Paket bereits nachgewiesen vorhanden, ist die Ergänzung auf die drei Einträge `reviewer_identity_delta` begrenzt: neue Klasse zuerst, danach Entscheidung und Seitendaten. Vorherige Dateien sichern; bei zwischenzeitlichen Änderungen erneut vergleichen. Keine Migration, Aktivierung oder Bestandsregistrierung erforderlich bzw. durch dieses Paket freigegeben. Vor operativer Verwendung ist der Rückweg die gemeinsame Rücknahme der beiden Aufrufer auf ihre Sicherungen; die neue unaufgerufene Klasse ist passiv. Nach tatsächlichen Entscheidungen gelten die oben dokumentierten Grenzen, insbesondere kein Datenbank-Restore und keine Rücknahme von Entscheidungen/Audits.

Nachweis: vollständige synthetische MariaDB-Workflow- und Freigabe-Leseregression, echte Seitendaten/signierte Formulare bis zur Entscheidung, all/any, gemeinsame Postfächer, E-Mail-Benutzername, Reihenfolge gegenüber Namenssortierung, Alias-/ungültige Werte, Konto-/Mitgliedschafts-/Aktions-/Kontaktentzug, fremde Kontaktmandanten, tatsächlicher Akteur und Sysadmin ohne fingierte Prüferstimme. Eine erfasste historische Runde mit vorhandener Teilzustimmung wird ausschließlich über E-Mail abgeschlossen; alte Zustimmung und Archive bleiben erhalten. Neue Fachfälle in `tests/support/tenant_offer_approver_identity_cases.php`; PHP-Syntax bestanden. Nur synthetische PDFs und abgefangener Mailtransport. Keine View-, CSS-, JS- oder Layoutänderung; vorhandene Ansichtskomponenten bleiben unverändert. Neue visuelle Zielsystemabnahme und vollständige reale PDF-/Versandparität stehen weiterhin aus.
