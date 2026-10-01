# Freigabeseite: geschütztes Lesen – 01.10.2026

**Aktualisierung:** Die Rückfrage wurde mit „Sysadmin darf alles“ beantwortet. Die globale Sysadmin-Sofortentscheidung ist isoliert umgesetzt und geprüft; siehe [Folgepaket](angebotsfreigabe-sysadmin-2026-10-01.md). Die unten beschriebene offene Entscheidung ist der historische Stand dieses Lesepakets.

**Status: isoliert umgesetzt und geprüft, nicht bereitgestellt oder aktiviert.** Arbeitskopie `/private/tmp/weconnect-offer-approval-read-f8nqz1qr` baut auf dem vorigen isolierten Listenstand auf. Dieses Paket enthält ausschließlich zwei neue/geänderte Laufzeitdateien und zwei Tests. Laufzeitdateien im uploadfähigen Projektordner unverändert.

## Abgeschlossener Umfang

`TenantOfferApprovalReadService` lädt Angebot, historische Einzelentscheidungen, Freigabeprotokoll und die letzten 20 Mailprotokolle. Angebotsleserecht und `approval.view` sind beide erforderlich, zusätzlich aktueller Mandant, Konto, Objektumfang und technische Betriebsfreigabe. Gemeinsame `OfferReadFilter`-/Resolver-/Sysadmin-Prüfung verwenden; keine duplizierte Rollenlogik. Jede Kindabfrage enthält erneut den vollständigen Angebotsfilter. Fremde, versteckte oder nicht freigegebene Angebote werden nicht ausgegeben.

Der lesende Mandantenaufruf in `TenantOfferOperationController` verwendet diesen Dienst; die bisher nur allgemeine Angebotsleseprüfung genügt dort nicht mehr. Bestehende Zeilenreihenfolge und der Datenvertrag der vorhandenen Pilotansicht bleiben erhalten. Die vollständigen historischen Felder und Zähler stehen für die anschließende Anbindung der unveränderten Bestandsseite bereit. Keine Freigabeentscheidung, Schemawartung, historische Ergänzung, PDF-Erzeugung oder Nachricht im neuen Lesedienst.

Der bisherige `OfferApprovalPageService` bleibt unverändert: seine Legacy-Schemawartung und historischen Ergänzungen werden nicht nebenbei aus dem Echtbetrieb entfernt. Im neuen Mandanten-Lesedienst werden sie ausdrücklich nicht aufgerufen. Fehlende historische Einzelzeilen bleiben fehlend; keine Rekonstruktion aus einem alten Hauptkontakt. Die vorhandene fachliche Entscheidung 1 von X/X von X und alle gespeicherten Angaben bleiben unverändert.

## Prüfungen

- Echte synthetische MariaDB, geschützt durch lokalen Instanzmarker/Socketprüfung und eigene temporäre Datenbank; jede Lesefunktion in einer READ-ONLY-Transaktion.
- Normales Leserecht allein reicht nicht; Freigabeleserecht allein ebenfalls nicht. Eigene/alle Angebote, persönliche Verweigerung, falscher Mandant, verborgene/unzugeordnete/fehlende Datensätze, Kontosperre, Mitgliedschaftsentzug und ausgeschaltete Policy geprüft.
- Globaler Sysadmin ohne Mitgliedschaft/Einzelgrant erlaubt; gesperrter Sysadmin, Rollenentzug und deaktivierter Arbeitsbereich verweigert.
- Historische Freigabereihenfolge, Rückmeldungen, Zähler/Modus, Protokollumfang und Begrenzung auf 20 Mails geprüft. Vorher-/Nachherhash aller Angebots-/Freigabe-/Mailtabellen unverändert. Zwei falsche Bezeichnungen der anfänglichen Testfixture an das vorhandene SQL-Schema angeglichen; keine Anwendungsmigration.
- Separater Request-Dispatchtest: explizite Akteur-/Mandanten-/Angebotsübergabe, fehlendes Recht führt vor Formularaufbau zu 403; deaktivierter Pilot delegiert weiterhin an den bestehenden Controller. Dieser Test verwendet Stubs, die Berechtigungsprüfung selbst ist durch die MariaDB-Suite belegt.
- Bestehende `offer_approval_controller_test.php` und `offer_approval_page_new_structure_test.php` sowie Syntax der vier Paketdateien bestanden.
- Bestehende Freigabe-View, Pilot-View, Legacy-Seitendienst und Routen bytegleich zum Projektbestand. Keine Markup-/CSS-/Layoutänderung; keine neue visuelle oder produktive Endabnahme in diesem Paket.

## Verbleibende Arbeit / konkrete Rückfrage

Die Bestandsfreigabeseite und Angebotsdetails sind weiterhin nicht vollständig an den Mandantenbetrieb angebunden. Insbesondere verlangt der äußere Freigabe-GET noch das alte `offers.edit`; der alleinige `approval.view`-Zugriff ist daher auf Dienstebene geprüft, aber noch nicht durchgängig im HTTP-Einstieg freigegeben. Keine Aktivierung der reduzierten Pilotansicht. Historische Formulare/Entscheidungs-/PDF-/Versandabläufe und alle bisherigen Sichtinformationen müssen beim Anschluss erhalten bleiben.

Dem Nutzer wurde die konkrete Workflowabweichung zur Entscheidung vorgelegt: Die bestehende Superadmin-Sonderfreigabe kann ohne eigene Prüferzuordnung sofort freigeben, unabhängig von 1 von X/X von X. Der vorbereitete Mandantenablauf bietet diese Ausnahme bisher nicht. **Antwort offen; keine Änderung dieser Sonderfreigabe vorgenommen.** Die unabhängige Leseabsicherung ist abgeschlossen. Nächster Schritt nach Klärung: vorhandene Freigabeseite mit konsistentem Lesezugang und den bestätigten Entscheidungsregeln anbinden; danach die Angebotsdetails.

## Bereitstellung und Rückweg

Paket `approval-read-reviewed.zip`, `baseline.json`, `manifest.json` und `approval-read.patch` im Arbeitsordner. Vor Übernahme den aktuellen Projekt-/Serverstand vergleichen; Paralleländerungen erhalten. Kein Aktivierungspaket, keine Migration und keine Produktivdatenänderung. Derzeitiger Rückweg ist das Verwerfen der isolierten Änderungen; kein Datenbank-Restore. Voriges Listenpaket bleibt gesondert dokumentiert.

Paket-SHA-256: `5be61779fa4d11d9183b9729127fb1897237acc74d55ebf2acaf5223c06b1799`.
