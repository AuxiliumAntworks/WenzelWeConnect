# Dokumentdetail: gemeinsame Anzeige- und Formularmomentaufnahme

Stand 16.10.2026: lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Kein neuer HTTP-Pfad, kein Upload oder produktiver Schreibtest durch den Agenten, keine Aktivierung oder Zielsystemabnahme. Die allgemeinen Angebots-Mandantenpfade bleiben produktiv gesperrt.

## Umfang und Verhalten

`TenantOfferCustomerDocumentPage` liefert vollständige bestehende Dokumentdetails einschließlich historischer Prüfer, Ereignisse, Anlagen und Downloads zusammen mit zulässigen neuen Personen, zehn getrennten Schreibrechten, aktueller globaler Sysadmin-Rolle und signierten Formularbindungen. Alle Werte entstehen in derselben ausschließlich lesenden REPEATABLE-READ-Transaktion. Die drei bestehenden Dienste für Detail, Personen und Aktionsstand stellen dafür Methoden innerhalb einer vom Aufrufer verwalteten Momentaufnahme bereit; ihre bisherigen öffentlichen Aufrufe behalten eigene Transaktionen und Signaturen. Die eingebetteten Methoden prüfen ihren Zugriff selbst, benötigen eine laufende Transaktion und beenden sie nicht. Nur der Seitenservice stellt für den gemeinsamen Aufruf die erforderliche Isolation her.

Signierte Formulare werden vorerst ausschließlich für die vier implementierten Statusaktionen erzeugt: intern freigeben/ablehnen sowie öffentlich freigeben/widerrufen. Rechte und bestehender Status bestimmen deren Verfügbarkeit; Sysadmins benötigen für eine offene interne Entscheidung keine eigene Prüferzeile. Es wird keine solche Zeile erzeugt. Die Verfügbarkeitsdaten der übrigen Bestandsaktionen sind noch keine Betriebsfreigabe und kein fertiger HTTP-Anschluss. Bestehende Detailroute und Oberfläche verwenden diesen neuen Dienst noch nicht.

Zusätzlich wird eine fehlende Spalte `approval_mode` bei internen Entscheidungen ausdrücklich verweigert, entsprechend der Bestandsprüfung. Ohne optionale Migrationen bleibt die lesende Anzeige mit den bisherigen Warnungen möglich; es entstehen keine unbrauchbaren Entscheidungsformulare und keine automatische Schemaänderung.

Ein zukünftiger Controller muss tatsächlichen Akteur, Arbeitsmandant und Sitzungsschlüssel selbst etablieren sowie Anmeldung, Geräte-/Rollenansicht, CSRF und signierten Kontext prüfen. Beim Schreiben bleiben die aktuellen Rechte-/Mandanten-/Versionsprüfungen des Aktionsdienstes erforderlich. Eine alte Formularsignatur ersetzt keine aktuelle Berechtigung. Kandidatenlisten sind keine Versand- oder Prüfberechtigung; eingereichte Personen müssen vor ihrer späteren Verwendung erneut geprüft werden.

## Nachweise

`_docs/pruefnachweise/angebots-dokumentseitenkontext/` enthält:

- 119 neue native MariaDB-Prüfungen: Bestandsdetails für sechs Status und beide Freigabemodi, zulässige Personen getrennt von Historie, individuelle/zusammengesetzte Aktionsrechte, globale Sysadmins ohne Zuordnung, Kontosperre/Rollenentzug, Mandantengrenzen, technische Sperren, Fehlerbereinigung und fehlendes optionales Schema.
- Zweite Datenbankverbindung schreibt nach dem Lesen der Anzeige und vor Personen-/Formularbindung: Anzeige, Historie, Personen und Versionssignatur bleiben auf demselben alten Stand. Das anschließende Schreiben verweigert den Versionskonflikt. Getrennte Fälle prüfen parallel entzogene Aktionsrechte und globale Rolle; Folgeseite und Schreibzugriff beachten den Entzug.
- 48 bestehende Detail-, 30 Rechte-/Personen- und 253 Statusaktionsprüfungen bestanden. Insgesamt 450 native Prüfungen, sieben PHP-Syntaxprüfungen. Ausschließlich markierte lokale synthetische MariaDB mit eigenem Testschema; keine Echtmail oder operative Testdaten.
- Neun Serverdateien vor und nach der Arbeit ausschließlich lesend abgeglichen, alle projektgleich. Die drei bisherigen Dienste waren auf dem Server vorhanden. Das beweist keine Aktivierung oder fachliche Zielabnahme.

Keine View, Assets, Texteingabefelder oder PDFs geändert. Deshalb keine neue visuelle Abnahme in diesem Paket. Die gemeinsame Momentaufnahme umfasst Datenbankwerte, keine unveränderlichen PDF-Bytes: externe Dateiersetzungen und außerhalb der erfassten Version liegende Adress-/Vorlagen-/Renderereinstellungen bleiben gesondert abzusichern. Frühere Nachweisgrenzen aus `angebotsdetail-dokumentfreigabe-widerruf.md` gelten weiter.

## Konkreter Nutzerupload

Genau vier PHP-Dateien gemäß `angebotsdetail-dokumentseitenkontext-upload.json` gemeinsam bereitstellen:

- `app/Tenancy/TenantOfferCustomerDocumentDetail.php`
- `app/Tenancy/TenantOfferCustomerDocumentPeople.php`
- `app/Tenancy/TenantOfferCustomerDocumentActions.php`
- `app/Tenancy/TenantOfferCustomerDocumentPage.php`

Keine Migration und kein Aktivierungsschritt für dieses Paket. Vorausgesetzt sind die bereits vorbereiteten Dokumentkataloge, Formularbindung, gemeinsame Angebots-/Sysadminberechtigung und Dokumentdienste der vorherigen Pakete. Migration 453 betrifft weiterhin die separate Rechteverwaltung, nicht diesen Lesedienst. Die Prüfsummen dieses Manifests ersetzen für die drei gemeinsam geänderten Dienste die älteren Paketprüfsummen; andere Voraussetzungen bleiben unverändert.

Vor einem späteren Upload zwischenzeitliche Serveränderungen erneut vergleichen und die vier Dateien sichern. Der Nutzer startet den Upload. Rückweg vor Anschluss ist der vorherige gemeinsame Codezustand und Entfernen der unbenutzten neuen Seitenklasse; nach zukünftigem Anschluss muss das gesamte angeschlossene Paket berücksichtigt werden. Keine Datenbankrücksicherung, Status-/Token-/Auditdaten bleiben erhalten.

## Bestätigte nächste Oberflächenarbeit und Abschlusskriterien

Nutzerentscheidung 16.10.2026: Nur die doppelte Aktion „Zur Übersicht“ unter „Ablage“ darf entfallen; vorhandener Rücksprung über `page_back_action()` im gemeinsamen Kopf mit gleichem Ziel bleibt. Kommentar und Nachrichten erhalten den bestehenden Angebots-E-Mail-Editor mit Variablenauswahl; bisherige Textspeicherung und Textausgabe bleiben erhalten. Beide Entscheidungen sind geklärt und nicht erneut abzufragen. Umsetzung und Desktop-/Mobilvergleich dieser Änderungen sind noch offen.

OP-008 bleibt offen: vollständige bestehende Detailansicht und alle benötigten Aktionen anschließen, keine reduzierte Ersatzansicht. Prüfanforderung, Bearbeiten/Wiederherstellen und interne/externe Nachrichten benötigen vollständige transaktionale Prüfung, Versand dauerhaftes Wiederholungsverhalten. Anschließend echter HTTP-/CSRF-/Sitzungsablauf, öffentliche Links/Dateien/PDFs, gesamte Desktop-/Mobilansicht und tatsächlicher Zielstand abnehmen. Bestehender Wenzel-Weg bleibt aktiv.

## Betrieb und Sicherheit

Zugriffsschutz, Mandantentrennung, Integrität bei Parallelbearbeitung und sichere Fehlerbereinigung sind durch die genannten Tests belegt. Kein neuer externer Dienst, keine Abhängigkeit, kein Secret, kein Job und keine Schema-/Datenmigration. Audit und Backup/Restore aus dem Statusaktionspaket bleiben unverändert. Die offizielle NIS2-/RIS-Quellenprüfung vom 16.10.2026 und deren Einordnungsgrenzen stehen in `angebotsdetail-dokumentfreigabe-widerruf.md`; betriebliche Zuständigkeiten und Vorfall-/Meldeprozesse in `07-sicherheit-und-notfall.md`. Keine neue rechtliche Einstufung und keine NIS2-Konformitätsbehauptung.
