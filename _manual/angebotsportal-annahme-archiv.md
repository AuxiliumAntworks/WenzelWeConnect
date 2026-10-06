**Fortschreibung 06.10.2026:** Reale mandantenbezogene Benachrichtigungen inzwischen ebenfalls lokal integriert und geprüft; öffentlicher POST/Portalansicht weiter nicht aktiviert. Aktueller Stand und Upload: [Kundenreaktionsmails](angebotsportal-benachrichtigungen.md).

# Angebotsportal: Archivierung nach Kundenannahme

Stand 06.10.2026: lokal geprüft und im normalen Projektordner für Nutzerupload bereitgestellt. Kein Agenten-Upload, keine Aktivierung, keine produktive Fachabnahme. Vier Laufzeitdateien, keine Migration. Der vollständige Kundenportalanschluss bleibt OP-009.

## Umsetzung und Bestandsschutz

`TenantOfferCustomerResponse::apply` verbindet die vorhandene gemeinsame Entscheidungstransaktion mit der realen Annahme-Archivierung. Die Benachrichtigung muss derzeit noch ausdrücklich als Adapter übergeben werden; es gibt keinen stillen Rückfall auf einen ungescopten Maildienst. Der HTTP-Controller bleibt unverändert und weist öffentliche POST-Anfragen im lokalen Pilot weiterhin ab.

Die bereits gesicherte Reihenfolge bleibt bestehen: Kundenentscheidung und Historie bestätigen; bei Annahme PDF archivieren; danach benachrichtigen. Ein Archivfehler lässt die Annahme bestehen und verhindert den Benachrichtigungsschritt nicht. Ablehnung und Änderungswunsch erzeugen kein PDF-Archiv. Eine bereits angenommene Antwort ruft weder Renderer/Archiv noch Benachrichtigung erneut auf.

Der neue interne Entscheidungsbeleg enthält die tatsächlich eingefügte Kundenaktions-ID und die vollständig gespeicherte Angebotszeile. Bei `AuditedPDO` wird ausdrücklich die tabellenbezogene ID verwendet, damit ein zusätzlicher Audit-Eintrag die Zuordnung nicht verfälscht. Dieser Beleg wird erst nach Commit an die Folgeadapter weitergegeben; keine neue Spalte oder Tabelle, keine Änderung des öffentlichen Rückgabeformats. Der bisherige Wenzel-Aufruf behält seine Standarddienste und Callback-Signatur.

`TenantOfferCustomerAcceptanceArchive` verwendet die gemeinsame öffentliche PDF-Erfassung und den vorhandenen Renderer. Die gespeicherte Angebotszeile muss mit dem Entscheidungsbeleg übereinstimmen; die zugehörige jüngste Kundenaktion muss eine Annahme desselben Angebots/Mandanten sein. PDF-Erzeugung außerhalb einer Schreibtransaktion. Nach dem Rendern werden vollständige PDF-Grundlagen erneut verglichen; unmittelbar vor dem Schreiben werden Bearerbindung, Mandant, Kundenentscheidung und gespeicherter Angebotsinhalt nochmals unter einer kurzen serialisierbaren Transaktion geprüft. Linkwiderruf oder Änderung währenddessen erzeugen keinen irreführenden Archivstand; die zuvor bestätigte Kundenentscheidung bleibt erhalten.

Der gemeinsame `TenantOfferArchiveWriter` ergänzt ausschließlich einen Annahmepfad mit leerem internen Akteur (`created_by=NULL`): Ein öffentlicher Kunde wird keinem angemeldeten internen Benutzer zugeschrieben. Bisherige interne Archivaufrufe und Dateinamen bleiben erhalten. Für Kundenannahmen bleibt das Bestandsmuster `<Angebotsnummer>_accepted_<Wiener Zeitstempel>_<Hashanfang>_<Zufall>.pdf` unter `storage/offer_pdf_archive/Jahr/Monat/Angebot/` erhalten. PDF-Bytes, SHA-256, Dateigröße, Ereignis, Status `accepted`, Unveränderlichkeitskennzeichen und Dateirechte `0440` werden gespeichert. Exklusives Anlegen und Rollback-Bereinigung erhalten ältere Dateien und entfernen bei einem Datenbankfehler nur die neu angelegte unreferenzierte Datei. Kein Überschreiben historischer Archive.

Der vorhandene `offer.pdf.archived`-Audit enthält zusätzlich Mandant und Kundenaktions-ID. Er bleibt wie bisher nachgelagert und bestmöglich; keine neue Garantie dauerhafter Zustellung/Archivierung bei Prozessabbruch nach bestätigter Kundenentscheidung. Wiederholschutz betrifft den Kundenentscheidungsweg; der interne Archivdienst ist kein eigenständiger Wiederholungs-/Reparaturjob. Kein automatischer Nachbau fehlgeschlagener historischer Annahmearchive aus heutigen Daten.

## Nachweise und Grenzen

Fünf Testprogramme erfolgreich: vollständige native Angebotsworkflow-/Download-/Annahmearchivprüfung, native Kundenrückmeldungsprüfung mit echten konkurrierenden Prozessen sowie bestehende Tests für Kundenaktionen, Shared-Mailbox-Benachrichtigungen und PDF-Archivierung. Acht PHP-Dateien syntaxgeprüft.

- Reale öffentliche PDF-Erfassung, vorhandener mPDF-Renderer und tatsächliches Dateischreiben einschließlich Standardrenderer ohne injizierten Renderer erfolgreich. Archivierte Bytes stimmen exakt mit dem Renderergebnis überein. Derselbe PDF-Inhalt wurde zusätzlich mit dem Bestandsarchivdienst gespeichert; gemeinsame Metadaten und Dateiinhalt sind identisch, Zufallsnamen bleiben unabhängig.
- Synthetisches einseitiges A4-PDF mit Poppler gerendert und visuell kontrolliert; Endlauf ist pixelidentisch mit der zuerst geprüften Fassung. Dies ist eine Speicher-/Integrationsprüfung mit einfachem Testangebot, keine neue Gesamtabnahme historischer Kalkulationsbausteine oder des produktiven PDF-Layouts. Renderer und PDF-Views wurden nicht geändert.
- Annahme-Replay erzeugt kein weiteres Archiv; Ablehnung/Änderungswunsch rendern und archivieren nicht. PDF-Fehler, ungültige PDF-Bytes, parallele Inhaltsänderung, Linkwiderruf und erzwungener Datenbankfehler hinterlassen keinen neuen Archivbeleg/Dateirest. Annahme bleibt gespeichert und Benachrichtigungsadapter wird erreicht. Ein Mailfehler nach erfolgreicher Archivierung erhält Annahme und Archiv.
- Ungültige/alte/fremde Entscheidungsbelege und fremde Domain werden abgewiesen. Historische Archivmetadaten und vorhandene Dateibytes bleiben unverändert. Tatsächlicher Audit-PDO-Pfad liefert die richtige Kundenaktions-ID und gespeicherte Angebotszeile.
- Die vollständige native Workflowregression prüft weiterhin Freigaben, bestehende Archiv-/Versandpfade und öffentlichen PDF-Download einschließlich tatsächlichem HTTP-Controller. Der Rückmeldungscontroller bleibt unverändert gesperrt; kein öffentlicher Annahme-HTTP-Test und keine produktive Kundenannahme ausgelöst.
- Benachrichtigung im neuen Rückmeldungsweg nur kontrollierter Adapter. Kein echter Versand, keine fertige mandantenbezogene Empfängerauswahl oder Vorlagenabnahme behauptet. Desktop/Mobil des vollständigen Kundenportals nicht erneut abgenommen; keine Oberfläche verändert.
- Drei Produktionsreferenzen in Plesk vollständig gelesen und mit der lokalen Ausgangsbasis hashgleich verglichen. Beide geänderten vorhandenen Laufzeitdateien vor Übergabe nochmals unverändert vorgefunden; Editor ohne Speichern verlassen. Wissensgraph nicht erreichbar, direkte Quellprüfung verwendet.

Nachweise: `/private/tmp/weconnect-acceptance-archive-xaij6u8g/evidence/`: `native-archive-final.log`, `native-responses.log`, `regressions.json`, `lint-final.txt`, `pdf-comparison.json`, `server-readonly.json` und `handoff-result.json`. Native Tests ausschließlich in eigener markierter MariaDB 10.11 über lokalen Socket, ohne Netz und Ereignisplaner. Zufällige Testdatenbanken entfernt; nur die eigene Instanz anschließend beendet, eine zuvor bereits laufende andere Testinstanz nicht verändert.

## Nutzerupload und Rückweg

Vier Laufzeitdateien dieses Deltas, in dieser Reihenfolge:

1. `app/Tenancy/TenantOfferArchiveWriter.php`
2. `app/Services/OfferPortalActionService.php`
3. `app/Tenancy/TenantOfferCustomerAcceptanceArchive.php`
4. `app/Tenancy/TenantOfferCustomerResponse.php`

Exakte SHA-256 und kumulative Voraussetzungen stehen in `_manual/angebotsversand-backend-upload.json`. Vor Upload die beiden vorhandenen Dateien sichern und spätere Serveränderungen abgleichen. Der Nutzer startet den Upload. Vier Testdateien und Dokumentation liegen ebenfalls an ihren normalen Projektpfaden; Tests sind keine produktiven Web-/Servertools.

Kein SQL, keine neue Einstellung, kein Cronjob und keine Aktivierung. Bestehende Pilotfreigaben nicht wegen dieses Pakets einschalten. Rückweg für diesen noch nicht öffentlich angeschlossenen Stand: die beiden bestehenden Dateien aus ihrer Sicherung wiederherstellen; neue ungenutzte Klassen können liegen bleiben. Keine Datenbank, Kundenentscheidung oder Archive zurücksetzen.

Als Nächstes die mandantenbezogene Benachrichtigung mit bestehenden Empfänger-/Präferenzregeln, Absendern und Vorlagen anschließen. Danach den vollständigen bisherigen Portalinhalt und POST-Weg integrieren und abnehmen; keine Aktivierung einer reduzierten Ersatzansicht.
