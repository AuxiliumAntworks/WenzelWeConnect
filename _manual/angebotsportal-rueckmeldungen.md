**Fortschreibung 06.10.2026:** Reale mandantenbezogene Benachrichtigungen inzwischen ebenfalls lokal integriert und geprüft; öffentlicher POST/Portalansicht weiter nicht aktiviert. Aktueller Stand und Upload: [Kundenreaktionsmails](angebotsportal-benachrichtigungen.md).

# Angebotsportal: Kundenrückmeldungen – gemeinsame Speicherlogik

Stand 06.10.2026: lokal geprüft und im normalen Projektordner für Nutzerupload bereitgestellt. Kein Agenten-Upload, keine Aktivierung und keine produktive Fachabnahme. Dies ist die gemeinsame Entscheidungslogik; der vollständige öffentliche Rückmeldungsablauf bleibt OP-009.

## Fortschreibung: Annahme-Archivierung

Die reale PDF-Archivierung ist inzwischen über `TenantOfferCustomerResponse` angeschlossen und lokal geprüft. Details und neuer Uploadumfang: `_manual/angebotsportal-annahme-archiv.md`. Die folgenden ursprünglichen Nachweise beschreiben das vorausgehende Speicherlogik-Paket; dessen Aussage zu noch fehlenden Archiv-Adaptern ist damit überholt. Benachrichtigung und öffentlicher POST-Anschluss bleiben offen. Der interne Callback erhält zusätzlich als sechstes Argument den bestätigten Entscheidungsbeleg.

## Geprüfter Umfang

`OfferPortalActionService` verwendet für Bestandsweg und vorbereiteten Mandantenweg dieselbe Transaktion. Der neue interne Aufruf `applyPublic` löst den Kundenlink ausschließlich über `TenantPublicOfferAccess::offer(..., lock: true)` auf. Mandant und Angebot stammen aus der ausdrücklich freigegebenen Tokenbindung, nicht aus Formularwerten, Benutzersitzung oder Sysadmin-Status. Domain, aktiver Wenzel-Mandant/Arbeitsbereich, sichtbares Angebot und beide Linkfreigaben werden beim Schreiben gesperrt geprüft. Die Statusänderung erhält zusätzlich eine ausdrückliche Mandantenbedingung. Der Pfad bleibt auf den lokalen Pilot beschränkt.

Bestehendes Fachverhalten bleibt erhalten: `accepted`, `rejected`, `change_requested`; Begründung für Ablehnung/Änderungswunsch; Änderungswunsch setzt den Angebotsstatus auf `review`. Kundenname/-mail, Begründung, IP, begrenzter User-Agent, Zeitstempel und Historie werden wie bisher gespeichert. Annahme ist endgültig, auch wenn nur eines der beiden bisherigen Statusfelder bereits `accepted` enthält. Wiederholte Annahmen erzeugen keine weiteren Einträge oder Folgeaufrufe. Ablehnung und Änderungswunsch werden nicht zu neuen endgültigen Zuständen gemacht.

Entscheidung und Historie werden gemeinsam bestätigt oder vollständig zurückgenommen. Erst nach erfolgreichem Commit folgt bei Annahme die Archivierung und anschließend die Benachrichtigung. Fehler dort nehmen eine bestätigte Kundenentscheidung nicht zurück; Archivfehler verhindern die Benachrichtigung nicht. Im neuen Pfad werden Fehler ohne Bearer-/Fehlermeldungsinhalt protokolliert; der Archivfehlerbeleg enthält den Mandanten.

Der Bestandsaufruf `apply` behält seine bisherigen Archiv-/Maildienste und Rückgaben. Für `applyPublic` sind beide nachgelagerten Adapter ausdrücklich erforderlich; keine implizite Verwendung der ungescopten Bestandsdienste. Die Adapter erhalten das geprüfte Angebot vor der Entscheidung sowie Aktion, Begründung, Kundenname und E-Mail. Sie müssen ihren eigenen mandantenbezogenen Zugriff, den übernommenen Angebotsstand und ihre Nebenwirkungen absichern. Die Entscheidungstransaktion allein belegt das noch nicht.

## Nachweise und Grenzen

- Fünf Testprogramme erfolgreich: neuer nativer MariaDB-Test einschließlich bestehender Linkprüfungen sowie vier vorhandene Tests für Kundenentscheidungen, Shared-Mailbox-Benachrichtigung, Betreff und Portalbilder/Benachrichtigungen. Fünf PHP-Dateien syntaxgeprüft.
- Derselbe synthetische Eingabeverlauf wird durch Bestands- und neuen Mandantenweg ausgeführt; Rückgaben, gespeicherte Status-/Begründungswerte, gesetzte Zeitstempel, Historie und Adapterreihenfolge stimmen überein. Zeitstempel werden auf Vorhandensein, nicht zufällige identische Sekunden verglichen.
- Falsche Domain, fehlender/ungültiger/fremder Token, Widerruf, Papierkorb, abgeschalteter Mandant/Arbeitsbereich/Pilot sowie Produktionsmodus abgewiesen. Manipulierte IDs und eine fremde angemeldete Sitzung erweitern den Bearer nicht. Fremdes Angebot bleibt unverändert.
- Erzwungener Speicherfehler nimmt den Historieneintrag zurück. Eine fremde offene Transaktion wird nicht übernommen. Separate Datenbankverbindung bestätigt, dass Adapter erst nach Commit laufen. Simulierte Archiv-/Mailfehler ändern das erfolgreiche Entscheidungsergebnis nicht.
- Zwei echte PHP-Prozesse mit getrennten PDO-Verbindungen konkurrieren auf einer InnoDB-Sperre: nur eine Annahme, ein Historieneintrag und je ein Archiv-/Benachrichtigungsaufruf. Widerruf während der Wartezeit verhindert die Speicherung. MariaDB kann die zweite Anfrage bereits während der Abfragevorbereitung zurückhalten; der Test beobachtet beide laufenden Sperrabfragen und mindestens eine InnoDB-Sperrwartebeziehung.
- Tatsächliche PDF-Archivierung und mandantenbezogener Mailversand sind in diesem Paket **noch nicht angeschlossen**. Im neuen Pfad werden ausschließlich kontrollierte Adapter getestet, keine echten Mails gesendet. Kein Nachweis einer vollständigen Archiv-/Versandkette und keine Zusage dauerhafter Zustellung bei Prozessabbruch nach Commit.
- Der tatsächliche vorhandene Controller weist POST weiterhin mit 403 ab. Keine View, Route, Assets, PDF-Inhalte, Layouts oder Bedienabläufe geändert; deshalb keine neue visuelle oder vollständige HTTP-Abnahme behauptet.
- Drei Produktionsreferenzen in Plesk vollständig gelesen und hashgleich abgeglichen. Die einzige geänderte Laufzeitdatei direkt vor Bereitstellung nochmals gelesen und unverändert vorgefunden; Editor jeweils ohne Speichern verlassen. Wissensgraph nicht erreichbar, direkte Quellprüfung verwendet.
- Anfängliche Testprobleme betrafen ausschließlich die Beobachtung des MariaDB-Metadaten-Caches und eine fehlende SQL-Fixture in der isolierten Kopie; nach Korrektur bestanden die Endläufe. Bestehende SQLite-Tests melden weiterhin ihre bekannte, abgefangene `SHOW`-Schemawarnung. Keine daraus abgeleitete Änderung fremder Fachbereiche.

Nachweise: `/private/tmp/weconnect-offer-responses-rkmb39s0/evidence/`, insbesondere `native-responses-final.json`, `regressions.json`, `lint.txt`, `server-readonly.json` und `handoff-result.json`. Synthetische Datenbanken wurden entfernt und die eigene Testinstanz nach den Prüfungen beendet.

## Nutzerupload und Rückweg

Dieses Delta enthält **eine Laufzeitdatei**: `app/Services/OfferPortalActionService.php`. Vier Testdateien und diese Dokumentation liegen ebenfalls an ihren normalen Projektpfaden. Das kumulative Manifest `_manual/angebotsversand-backend-upload.json` enthält den exakten Umfang und SHA-256; die vorhandene `TenantPublicOfferAccess::offer`-Voraussetzung aus dem Downloadpaket bleibt erforderlich.

Vor Upload die bisherige Laufzeitdatei sichern und spätere Serveränderungen vergleichen. Der Nutzer startet den Upload. Kein SQL-/Migrationsschritt, keine neue Einstellung, kein Cronjob und keine Aktivierung. Testdateien nicht als produktive Servertools aufrufen. Bei Bedarf nur die gesicherte Laufzeitdatei zurücknehmen; keine Datenbank, Historien oder Archive zurückspielen.

## Nächster vollständiger Schritt

Mandantenbezogene Annahme-Archivierung mit realer PDF-Erfassung und unveränderter Archivsemantik anschließen; anschließend Benachrichtigungen mit bisherigen Empfänger-/Präferenzregeln, explizitem Mandantenabsender und bestehenden Vorlagen/Links. Erst nach diesen Nachweisen den vorhandenen öffentlichen POST-Ablauf und die vollständige Bestandsansicht anbinden. OP-009 und die Aktivierungssperre bleiben bestehen.
