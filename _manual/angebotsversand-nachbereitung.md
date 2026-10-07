# Angebote: bestätigter Versand und getrennte Nachbereitung

Stand 06.10.2026: lokal isoliert geprüft und im normalen Projektordner zum Nutzerupload bereitgestellt. Fünf Laufzeitdateien; kein Agenten-Upload, keine Migration, keine Betriebsaktivierung und keine echte Nachricht. Der bestehende produktive Controller, Ansichten, Layouts und Versandbedingungen werden nicht verändert.

## Verhalten entsprechend dem Serverbestand

Die gelesenen Serverfassungen von `OfferMailSendService` und `OfferMailConsequenceService` unterscheiden bereits zwischen erfolgreicher Transportübergabe und Fehlern bei Statuspflege, Lead, Archiv oder weiterer Verarbeitung. Das gilt nun auch für den zusammengesetzten Kunden-PDF-Versand im lokalen Mandantenmodus.

Nach erfolgreicher Transportantwort speichert `TenantOfferDeliveryCompletion::confirm()` den vorhandenen Versandversuch sofort als `sent`, einschließlich Zeitpunkt und weiterhin gebundenem unveränderlichem PDF. Dieser einzelne Schreibvorgang ist von der nachfolgenden Verarbeitung unabhängig. `sent` bedeutet bestätigte Übergabe an den Transport, nicht nachgewiesenes Lesen oder Eingang im Kundenpostfach.

Status/Erinnerungen, Lead-Ereignis, Versandarchiv und bisheriges `pdf.send`-Protokoll werden anschließend in dieser Reihenfolge jeweils separat verarbeitet und protokolliert. Jeder Schritt sperrt denselben mandanten-/angebotsbezogenen Versandversuch, prüft den gespeicherten PDF-Hash und speichert seine Wirkung samt Ergebnis atomar. Ein fehlerhafter Schritt wird zurückgenommen, die bestätigte Übergabe und erfolgreiche andere Schritte bleiben erhalten. Fehlerklassen werden gespeichert, keine Transport-Zugangsdaten oder vollständigen Fehlertexte. Benutzerkopie und Kontaktinformationen werden wie bisher danach behandelt.

Die ausdrücklich bestätigte Klärung eines zusammengesetzten Versands speichert zuerst die vorhandene Klärungsentscheidung und führt dieselbe getrennte Nachbereitung aus. Das bisherige Klärungsrecht, signierte Formular, Begründung, Angebots-/PDF-Prüfungen und tatsächlicher Akteur bleiben wirksam. Das Lead-Ereignis bleibt dem ursprünglichen Versender zugeordnet. Der alte einfache Backend-Versand und seine Klärung bleiben unverändert; dessen spätere Ablösung gehört zum offenen Gesamtauftrag.

## Wiederholschutz und Rückmeldung

Ein Replay desselben Versandauftrags liest ausschließlich das gespeicherte Ergebnis und versendet nicht erneut. Auch eine erneute interne Ausführung der Nachbereitung überspringt bereits protokollierte erfolgreiche **und fehlgeschlagene** Schritte. Es gibt keine neue automatische Reparatur, keinen neuen Worker und keinen zusätzlichen Bedienweg. Ein neuer, bewusst erstellter Mailauftrag bleibt ein neuer Versand.

`TenantOfferMailResult` verwendet die vorhandenen Rückleitungsparameter: `mail_sent`, `mail_followup_error`, `pdf_archived` beziehungsweise `pdf_archive_error`. Eine positive Archivmeldung setzt einen gespeicherten unveränderlichen Archivstand mit Ereignis `sent` voraus; ein vorbereitetes PDF reicht dafür nicht. Fehlende oder gescheiterte Ergebnisse der neuen Nachbereitung erzeugen die bestehende Folgefehler-Rückmeldung. Historische Versuche ohne Kennzeichnung der neuen Nachbereitung werden nicht nachträglich als unvollständig umgedeutet.

Die bestehende Klärungsansicht meldet weiterhin die bestätigte Versandentscheidung. Die vollständige Anzeige ihrer einzelnen Nachbereitungsfehler gehört zur noch offenen Zielansichts-/Abnahmeaufgabe; in diesem Paket wurde keine neue Oberfläche eingeführt. Die Ergebnisdaten liegen bereits getrennt im Workflow-Audit.

## Grenze bei ausgefallener Speicherung

Kann bereits die Bestätigung selbst nicht dauerhaft gespeichert werden, wird der bekannte Transporterfolg nicht in einen behaupteten Transportfehler umgewandelt. `TenantOfferConfirmationStorageFailed` führt im signierten Formular zur vorhandenen Rückmeldung `mail_sent` zusammen mit `mail_log_error`, `mail_followup_error` und fehlendem Versandarchiv. Dieser Antwortweg benötigt keinen weiteren Datenbankzugriff. Folgeaktionen und automatische Wiederholung werden in diesem Fall nicht ausgelöst.

Der dauerhaft vorhandene Versuch kann dabei weiterhin `sending` enthalten. Nach Neuladen oder Prozessabbruch gibt es ohne gespeicherten Nachweis keine belastbare automatische Erfolgsfeststellung. Der bestehende Klärungsweg anhand tatsächlicher Transportbelege bleibt erforderlich. Auch ein Prozessabbruch genau zwischen externem Transport und Speicherung kann nicht atomar mit einer externen Mailübertragung ausgeschlossen werden. Die Tests behaupten keine garantierte Zustellung oder vollständige Ausfallsicherheit eines nicht erreichbaren Datenbanksystems.

## Nachweise

- Sieben produktive Quellen vor Umsetzung und vor Übergabe ausschließlich per SFTP GET mit strikter Hostschlüsselprüfung verglichen. Serverbasis identisch; neue Klassennamen nicht vorhanden.
- `tests/tenant_offer_completion_mariadb_test.php`: vollständige native isolierte MariaDB-Kette mit synthetischen Daten, Speichertransport und Test-OAuth. Fünf gezielte Fehlerfälle: Statusänderung, Lead-Anlage, Versandarchiv, Hauptprotokoll und Speicherung aller Schrittergebnisse. Bestätigter Versand bleibt erhalten, andere Schritte laufen weiter, fehlendes Archiv wird korrekt erkannt.
- Replay prüft Transportanzahl und gesamten gespeicherten Datenzustand. Erneute interne Nachbereitung protokollierter Schritte bleibt ohne Wirkung. Falscher Mandant, falsches Angebot und abweichendes PDF schreiben keine Folgeergebnisse.
- Echter signierter Formulareingang mit gezielt abgewiesener Bestätigung: vorhandene Erfolgs-/Speicherfehlermeldungen, kein erfundener Datenbankerfolg und kein erneuter Transport bei Wiederholung.
- Bestätigte Klärung mit scheiterndem Archiv bleibt bestätigt, Lead wird unabhängig angelegt; Klärungsreplay verändert nichts.
- Vorherige 48 Status-/Erinnerungs-Referenzfälle sowie vollständige Mail-, Absender-, Rechte-, Formular-, Kontaktversand-, Archiv- und Wiederholregressionen weiterhin erfolgreich. Bestehender Router-/Controller-/Legacy-Test erfolgreich; acht geänderte/neue PHP-Dateien syntaktisch geprüft.
- Keine View-, CSS-, JavaScript- oder PDF-Rendereränderung, daher keine neue visuelle Abnahme. Die vollständige Zielansicht und echten Transport-/Empfangswege bleiben vor Aktivierung zu prüfen.

Prüflauf: `WECONNECT_TRANSITION_TEST_RUNTIME=/private/tmp/weconnect-mariadb-501-offer-transition-consequences /opt/homebrew/bin/php tests/tenant_offer_completion_mariadb_test.php` in der isolierten Kopie. Eigene Instanz ohne Netzwerkzugriff und Ereignisjobs; Testdatenbank nach Lauf entfernt. Nachweise: `/private/tmp/weconnect-send-consequences-4uqg175c/evidence/native-completion.log`, `lint.json`, `server-comparison-final.json`. Zusammenfassung dauerhaft unter `_docs/mandantenfaehigkeit/angebotsversand-nachbereitung-2026-10-06.json`. Wissensgraph nicht erreichbar; gezielte Dateilesung verwendet.

## Nutzerupload und Rückweg

Zusammengehöriges Delta in dieser Reihenfolge, einschließlich der bisherigen Paketabhängigkeiten:

1. `app/Tenancy/TenantOfferConfirmationStorageFailed.php` (neu)
2. `app/Tenancy/TenantOfferDeliveryCompletion.php` (neu)
3. `app/Tenancy/TenantOfferMailResult.php`
4. `app/Tenancy/TenantOfferMailSubmission.php`
5. `app/Tenancy/TenantOfferDelivery.php`

Kumulative Hashliste: `angebotsversand-backend-upload.json`. Der Nutzer startet den Upload. Keine neue Migration in diesem Delta; Migration 393 aus dem bisherigen Paket bleibt kumulative Voraussetzung. Keine `.env`-, Job- oder Freigabeänderung; neuer Angebotsmodus bleibt ausgeschaltet. Geänderte Serverdateien vorher sichern und parallele Änderungen abgleichen.

Vor Nutzung können die drei bestehenden Dateien gemeinsam auf ihre gesicherte kompatible Basis zurückgenommen werden. Die zwei unbenutzten Klassen dürfen verbleiben. Nach tatsächlicher Nutzung müssen neue `sent`-Versuche auch mit unvollständiger Nachbereitung lesbar bleiben; dann einen kompatiblen Codefix verwenden. Keine Datenbankrücksicherung, keine Löschung von Versuchen, PDFs oder Folgeergebnissen und kein automatischer Neuversand.

## Offen vor Aktivierung – OP-008

Die Backendtrennung von bestätigtem Transport und Nachbereitungsfehlern ist lokal geprüft. Fortschreibung 06.10.2026: Lead-Inhalt und bestehende Kundenaktivitäts-/Kalenderadapter sind inzwischen lokal mit Wiederholschutz geprüft; historische Ereignisse bleiben unverändert. Übergabe und verbleibende Kalender-/Queue-Betriebsabnahme siehe `angebotsversand-lead-ereignis.md`.

Weitere Abschlusskriterien: volle produktive Angebotsdetail-/Klärungsansicht mit tatsächlichen Folgefehlermeldungen; echte Browser-/Editor-/POST-Kette und Übergang offener Formulare; autorisierter Transport-/Empfangs-/Archivnachweis; Kontakt-Worker einschließlich Reihenfolge bei bereits bestätigtem, noch nachbereitetem Kundenversand und Umgang mit unklaren Kontaktinformationen; vollständiger Link-/Internversand. Kein Worker wird durch dieses Paket aktiviert. Der nächste UI-Schritt unterliegt weiterhin dem ausdrücklichen Bestandsschutz.
