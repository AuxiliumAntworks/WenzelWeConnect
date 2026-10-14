# Angebote: bearbeitete PDF-Mail bis zum Transport

Stand 06.10.2026: lokal vollständig über den echten Kunden-PDF-Versanddienst geprüft und für Nutzerupload bereitgestellt. Neuer expliziter Einstieg `TenantOfferDelivery::sendComposed()`. Bestehender Einstieg `send()`, HTTP-Routen, Formulare, Designs und Betriebsfreigaben bleiben erhalten. Keine Aktivierung, kein Produktivversand und keine produktive Fachabnahme durch dieses Paket.

## Verhalten und Integrität

Der neue Einstieg übernimmt die bestehende HTML-/Editor-Aufbereitung für den tatsächlich eingereichten Betreff und Nachrichtentext. CC, BCC, Reply-To, persönlicher Absender, PDF-Dateiname und vorhandene Versandnebenwirkungen bleiben im bestehenden Dienst. Der Angebotsfingerabdruck entsteht im selben lesenden Stand wie die Nachricht und muss zum geöffneten Formular sowie zum archivierten PDF passen.

Vor dem Transport wird der dauerhafte Versandauftrag mit einem Nachrichten-Hash protokolliert. Der Hash bindet den vollständigen Umschlag, HTML-Inhalt und die Anhangsbytes; Nachrichtentext, PDF und Zugangsdaten werden dadurch nicht zusätzlich ins Audit geschrieben. Der Wiederholschlüssel bindet auch die gewählte Aufbereitungsart. Ein alter Klartextauftrag lässt sich nicht als bearbeitete HTML-Mail wiederverwenden.

Nach der Vorbereitung und dem Commit prüft `TenantOfferDispatchGuard` in einem neuen lesenden Datenbankstand: aktives Konto, aktuellen Mandanten-/Objektzugriff, Versand- und Kundenlinkrechte, technischen Betriebsstatus, Inhalts-/Freigabestand, gespeicherten Versandauftrag, unveränderliche PDF-Bindung, Nachrichten-Hash, Mailprofil und gegebenenfalls persönliche Microsoft-Zuordnung. Kein OAuth-Aufruf innerhalb dieser Prüfung. Die gemeinsame Freigaberegel erlaubt hierfür ausdrücklich Lesen ohne Sperren; bestehende Schreibaufrufe sperren weiterhin wie bisher.

Ein eindeutig vor dem Transport gestoppter Auftrag erhält `failed`; er verändert den Angebotsstatus nicht und wird bei Wiederholung nicht erneut versendet. Nach begonnenem Transport bleibt bei fehlender eindeutiger Bestätigung `uncertain` mit bestehender Ergebnisklärung. Es gibt keine automatische Wiederholung unklarer Sendungen.

Ein aktiver globaler Sysadmin benötigt weder Mitgliedschaft noch Einzelgrant für sein eigenes Microsoft-Postfach. Fremde persönliche Verbindungen bleiben gesperrt. Kontosperre und Rollenentzug werden aktuell geprüft.

## Nachweise

`tests/tenant_offer_mail_dispatch_mariadb_test.php` läuft mit synthetischen Daten auf einer isolierten nativen MariaDB ohne Netzwerkzugriff oder Events. Nur OAuth und externe Transporte werden durch lokale Testadapter ersetzt. Die Tests verwenden den echten Versanddienst, PDF-Bindung, Archive und Audit. Die PDF-Testbytes sind synthetisch; dies ist keine neue Prüfung des PDF-Layouts.

- Vollständige bestehende Workflow-/Freigabe-/Archiv-/Versandkette einschließlich Benutzerkopie und Benachrichtigungen erfolgreich.
- 39 Standardmails und 27 bearbeitete Mails weiterhin bytegleich zur Bestandsreferenz.
- Komponierter Kunden-PDF-Versand: exaktes HTML, Betreff, Umschlag, Anhang und Archiv; System- und persönlicher Absender; Wiederholschutz, geänderte Eingaben und Trennung vom Klartextauftrag.
- Nach dem Vorbereitungs-Commit über eine zweite Verbindung: Konto, Mitgliedschaft, Versand-/Linkrecht, Linkaktivität, Betriebsfreigabe, Freigabepflicht, Angebotsinhalt, Mailprofil, Nachrichtenbeleg und Postfachfreigabe entzogen/verändert. Kein Transport; gesicherter Fehlstatus und unveränderter Angebotsstatus.
- Änderung während PDF-Erzeugung und Microsoft-Tokenbeschaffung abgefangen. Sysadmin ohne Mitgliedschaft/Grant trotz Einzelverweigerung erfolgreich; Rollenentzug, Kontosperre und fremdes persönliches Konto abgefangen.
- Unklarer Transportausgang bleibt ungeklärt; keine zweite Transportübergabe beim Wiederholen.
- Acht PHP-Syntaxprüfungen und zwei Telefonvariablen-/Clear-Line-Testprogramme bestanden. Das parallele Clear-Line-Paket wurde in die isolierte Prüfung übernommen und bleibt erhalten.

Die vier geänderten produktiven Bestandsdateien wurden vor der Änderung und vor der Übergabe ausschließlich lesend über Plesk verglichen: jeweils unveränderte Basis. Nachweise: `/private/tmp/weconnect-mail-dispatch-b32pb9d0/evidence/`, vollständiger Endlauf `native-dispatch-final.log`.

Keine Ansicht, kein Asset und kein Renderer wird in diesem Delta geändert; die visuellen Vergleiche des vorherigen Pakets gelten nur für dessen belegte Zustände. Keine neue Desktop-/Mobil-/Outlook- oder Zielsystemabnahme behauptet.

## Upload und Rückweg

Fünf Laufzeitdateien bilden dieses Delta; in dieser Reihenfolge zusammen mit den bisherigen Voraussetzungen bereitstellen:

1. `app/Services/ApprovalRequirementService.php`
2. `app/Services/OfferApprovalService.php`
3. `app/Tenancy/TenantOfferDispatchGuard.php` (neu)
4. `app/Tenancy/TenantOfferMailHtml.php`
5. `app/Tenancy/TenantOfferDelivery.php`

Die vollständige kumulative Liste steht in `angebotsversand-backend-upload.json`. Zusätzlich das parallele `user-telefonvariablen-clear-line-upload.json` beachten; dessen gemeinsame Dienste sind Bestandteil des geprüften Standes. Keine älteren Kopien gemeinsamer Dateien darüberkopieren. Upload startet der Nutzer. Dieses Delta benötigt keine Migration und schaltet keinen HTTP-Pfad oder Mandanten frei.

Vor Upload aktuelle vier Bestandsdateien sichern. Solange der neue Einstieg unbenutzt bleibt, können diese vier Dateien gemeinsam zur aktuellen Sicherung zurückgenommen werden; dabei inzwischen entstandene Änderungen abgleichen. Der unbenutzte neue Prüfservice kann verbleiben. Keine Datenbank-Rücksicherung, keine Angebots-/Archivbereinigung. Eine spätere Aktivierung braucht ihren eigenen kompatiblen Rückweg.

## Offen – OP-008/OP-009

Die bestehende HTTP-Formularanbindung ruft den neuen Einstieg noch nicht auf. Linkversand und interner Versand sind noch nicht an diese Komposition/Transportprüfung angeschlossen. Die bekannten Textlink-/Editor-/Logo-Grenzen und die Portalabnahme bleiben in der offenen Liste. Abschlusskriterium: alle bestehenden Formulare und Versandarten samt Nebenwirkungen ohne Workflow-/Designabweichung anbinden, isoliert nachweisen und anschließend konkret autorisiert im Zielsystem abnehmen.

Die letzte Datenbankprüfung endet vor der externen Transportübergabe. Eine Änderung in diesem unvermeidbaren Zwischenraum oder während einer externen Mailannahme ist nicht datenbankübergreifend atomar verhinderbar. Der gespeicherte Auftrag und `uncertain` ermöglichen die bestehende Klärung; dieses Paket behauptet keine globale Exactly-once-Garantie.

## Ergänzung 06.10.2026 – bestehendes Versandformular

Formulardaten, signierte Übernahme und Historie gemeinsam lokal geprüft und bereitgestellt. Die normale Bestandsausgabe bleibt unverändert; „ungeklärt“/Klärungslink wurden ausdrücklich genehmigt. HTTP-Anschluss ist wegen belegter Abweichungen der Kundenbetreuerinformation weiterhin offen. Aktuelle Nachweise und nächster Schritt: `angebotsversand-formularbindung.md`.
