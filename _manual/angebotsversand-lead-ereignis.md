# Angebote: Lead-Ereignis und bestehende Folgeaktionen

Stand 06.10.2026: isoliert implementiert und geprüft; sechs Laufzeitdateien im normalen Projektordner zum Nutzerupload bereitgestellt. Kein Agenten-Upload, keine Aktivierung, keine echte Nachricht und kein Microsoft-Graph-Aufruf. Design, Layout, PDF-Inhalte und vorhandene Bedienabläufe bleiben unverändert.

## Umfang

Nach bestätigtem zusammengesetztem Kunden-PDF-Versand entsteht der Lead mit dem tatsächlichen Mailbetreff, der bestehenden Beschreibung und den bisherigen Metadaten. Quelle ist wie im produktiven Bestandsweg `offer_mail`. Eine eindeutige Referenz bindet den neuen Eintrag an Mandant und Versandversuch. Der bei Vorbereitung festgehaltene Unternehmens-/Kontaktbezug wird geprüft; eine zwischenzeitliche Unternehmensänderung führt nicht zu einer unbemerkten Neuzuordnung. Der ursprüngliche Versender bleibt Verantwortlicher, auch bei späterer Versandklärung durch einen anderen Benutzer.

Historische Einträge mit Quelle `tenant_offer_delivery` werden unverändert erkannt und nicht umgeschrieben oder nachträglich synchronisiert. Die Angebots-Historie ergänzt nur die eindeutig zugeordneten neuen Ereignisse. Der bisherige einfache Backend-Versand bleibt unverändert; Link- und Internversand sind weiterhin gesondert abzugleichen.

Nach dem Commit des Leads und vor Archiv/Hauptprotokoll werden die vorhandenen Dienste für Kundenaktivitätsinformation und persönlichen Kalenderabgleich aufgerufen. Jeder Adapter erhält einen eigenen atomar reservierten Audit-Schritt. Vor der Ausführung werden Betriebsmodus und aktueller Zugriff erneut geprüft; Mandant, Angebot, ursprünglicher Akteur und Lead müssen zusammenpassen. Globale Sysadmin-Regeln und Kontosperren bleiben wirksam. Kein externer Aufruf erfolgt innerhalb der Datenbanktransaktion.

## Wiederholschutz und Nachweisgrenzen

Die Audit-Aktionen `pdf.send.lead.activity` und `pdf.send.lead.calendar` unterscheiden `processing`, `processed` und `failed`. Ein vorhandener Anspruch wird von diesem Dispatcher nicht erneut ausgeführt, auch nicht nach Fehler oder ausgefallener Ergebnisspeicherung. Dadurch wird kein unklarer externer Ausgang automatisch wiederholt. Fehler ändern den bestätigten Kundenversand nicht zurück; die vorhandene Folgefehler-Rückmeldung wird für die ausdrücklich markierten neuen Versuche verwendet.

`processed` bedeutet Übergabe an den bestehenden Adapter, nicht nachgewiesene Zustellung oder tatsächliche Kalenderanlage. Der Kundenaktivitätsdienst kann bei fehlenden Empfängern oder intern abgefangenen Fehlern ohne Queue-Eintrag zurückkehren. Kalenderabgleich berücksichtigt die bestehende persönliche Einstellung. Der bestehende Kalender-Cron arbeitet unabhängig; Verhalten bei unklarem Graph-Ausgang, Nachholung und konkurrierendem Cronlauf muss noch im vollständigen Betriebsablauf geprüft werden. Dieses Paket garantiert keine globale Exactly-once-Zustellung und installiert oder aktiviert keinen Worker.

Solange der mandantenfähige Leadbetrieb ausgeschaltet ist, sind neue Ereignisse dieser Art nur für den bestehenden Wenzel-Mandanten zulässig. Fremde Mandanten gelangen dadurch nicht in den ungetrennten Legacy-Kalenderweg. Ein späteres Abschalten des Mandantenbetriebs nach Anlage fremder Ereignisse ist kein zulässiger Rückweg: mandantengebundene Leser und Worker müssen erhalten bleiben.

## Prüfungen

- Acht Serverdateien vor und nach Umsetzung ausschließlich lesend per SFTP mit strikter Hostschlüsselprüfung abgeglichen; während der Arbeit unverändert. Die fünf Bestandsdienste stimmen mit der Testreferenz überein.
- Sechs native MariaDB-Vergleiche der gespeicherten Lead-Felder gegen die gelesene Bestandsimplementierung, einschließlich Betreff/Fallback, Beschreibung, Metadaten, Unternehmen, Ansprechpartner und Akteur.
- Tatsächlicher zusammengesetzter Versand mit Speichertransport: Commit durch zweite Datenbankverbindung nachgewiesen, Folgeaktionen vor Archiv, ursprünglicher Versender, unabhängige Adapterfehler, Wiederholung ohne weitere Wirkung, verlorene Ergebnisspeicherung ohne erneuten Adapteraufruf.
- Mandanten-/Akteursabweichung, Kontosperre, Rollenentzug, Berechtigungsentzug zwischen Adaptern und Sysadmin ohne Mitgliedschaft/mit Einzelverweigerung geprüft. Historische Pilotereignisse bleiben unverändert.
- Bestehende Kundenaktivitäts- und Kalenderdienste mit synthetischer SQLite-Datenbank und Speicher-Graph geprüft: vorgesehener interner Empfänger, ursprünglicher Mailbetreff, persönlicher Kalender, keine Kundeneinladungen, Kalender-Synchronisationsdaten und ausgeschalteter Kalenderabgleich.
- Vollständige native Angebots-Mail-Regression einschließlich vorheriger Status-/Nachbereitungsfälle bestanden; bestehende Kundenisolations-, Kalender- und Mailcontroller-Tests bestanden. Der bestehende Kalender-Fixture-Test meldet eine abgefangene fehlende Testspalte; daraus wird kein zusätzlicher Versandnachweis abgeleitet. Elf PHP-Dateien syntaktisch geprüft.

Prüfeinstieg: `tests/tenant_offer_lead_event_mariadb_test.php` und `tests/offer_sent_lead_adapters_test.php`. Isolierte MariaDB ausschließlich über lokalen Socket, mit synthetischen Daten und deaktivierten Ereignisjobs. Zusammenfassung dauerhaft in `_docs/mandantenfaehigkeit/angebotsversand-lead-ereignis-2026-10-06.json`; temporäre Nachweise unter `/private/tmp/weconnect-offer-lead-event-bjhhr2xi/evidence/`. Wissensgraph nicht erreichbar; gezielte Dateilesung als Rückfallweg verwendet. Keine Darstellung geändert, daher keine neue visuelle Abnahme behauptet.

## Nutzerupload und Rückweg

Delta in Abhängigkeitsreihenfolge:

1. `app/Tenancy/TenantOfferLeadEvent.php` (neu)
2. `app/Tenancy/TenantOfferLeadFollowUp.php` (neu)
3. `app/Tenancy/TenantOfferSentLead.php`
4. `app/Tenancy/TenantOfferDeliveryCompletion.php`
5. `app/Tenancy/TenantOfferMailResult.php`
6. `app/Tenancy/TenantOfferDelivery.php`

**Das vorherige Nachbereitungspaket ist auf dem gelesenen Server noch nicht vollständig vorhanden.** Insbesondere fehlt dort `TenantOfferDeliveryCompletion.php`; Delivery und MailResult haben noch die vorherige Serverfassung. Deshalb kumulative Abhängigkeiten gemäß `angebotsversand-backend-upload.json` berücksichtigen, nicht lediglich diese sechs Dateien isoliert hochladen. Vor Upload betroffene Serverdateien sichern und zwischenzeitliche Änderungen abgleichen. Der Nutzer führt den Upload durch. Keine Migration in diesem Delta; Migration 393 bleibt eine kumulative Voraussetzung. Keine Einstellungen, Freigaben oder Jobs ändern; neue Angebotswege bleiben bis zur Gesamtfreigabe ausgeschaltet.

Vor erster Nutzung kann das zusammengehörige Delta auf die gesicherte kompatible Basis zurückgenommen werden; ungenutzte Klassen können verbleiben. Nach Nutzung neue `offer_mail`-Referenzen, Versandnachweise und Audit-Ergebnisse erhalten und bei Problemen einen kompatiblen Codefix einsetzen. Keine Datenbankrücksicherung, keine Löschung von Leads/Audits/PDFs, kein pauschales Abschalten mandantengebundener Leser und kein automatischer Neuversand.

## Offen vor Aktivierung – OP-008

Lokal sind Lead-Inhalt und Anbindung der bestehenden Folgeadapter nachgewiesen. Offen bleiben volle produktive Angebotsdetail-/Klärungsansicht mit Folgefehlermeldungen, Browser-/Editor-/POST-Kette und offene Formulare, autorisierter echter Transport-/Empfangs-/Archiv-/Queue-/Kalendernachweis sowie Cron-Nachholung und Konkurrenz bei unklarem Graph-Ausgang. Außerdem Kontakt-Worker und dessen Reihenfolge bei noch laufender Nachbereitung sowie Link-/Internversand vollständig abgleichen. Diese Punkte stehen weiter in der offenen Projektliste; weder Gesamtfertigstellung noch Aktivierung ist erklärt.
