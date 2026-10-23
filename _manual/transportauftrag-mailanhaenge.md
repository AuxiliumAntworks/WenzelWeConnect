# Transportauftrag: PDF-Anhänge und Mailgliederung (22.10.2026)

## Verhalten und Umfang

Beim Absenden eines Dokument-Transportauftrags werden nach dem erfolgreichen Datenbank-Commit die unveränderlichen, zuvor kopierten und mit SHA-256 geprüften PDF-Dateien jedes Teilauftrags in Teilauftragsreihenfolge für die **interne** Benachrichtigung gelesen. Anhangnamen enthalten Teilauftragsnummer, CMR-Auftrag beziehungsweise Lieferschein und den ursprünglichen Dateinamen. Vor dem Mailversand werden Dateigröße und SHA-256 erneut geprüft. Ein fehlender oder veränderter Anhang führt nicht zu einer unvollständigen internen Mail. Die Kundenbestätigung erhält weiterhin keine PDF-Anhänge. Die bestehende Empfängerregel, Benachrichtigungseinstellung, Archiv-BCC und Mailprotokollierung bleiben bestehen; das Lead-Mailprotokoll nennt bei einem Anhangsversand die Dateinamen.

Beide Mails zeigen die Daten je Teilauftrag als Karte mit Referenz, Abholung, Zustellung, Termin, Waren und Zusatzinformationen. Die vollständigen Adressen werden mehrzeilig dargestellt; die zweite Firmenzeile bleibt erhalten. Der bereits vorhandene Buchungsbutton steht weiterhin unter der Zusammenfassung. Einfache öffentliche Anfragen und ältere Transportzusammenfassungen bleiben beim bisherigen Mailformat.

**Laufzeitdateien zum Nutzerupload, ohne Migration:**

- `app/Services/TransportOrderSubmission.php`
- `app/Services/TransportOrderService.php`
- `app/Services/PublicRequestMailService.php`
- `app/Views/TransportOrderMailSummary.php`

Lokale Prüffälle: `tests/transport_order_mariadb_test.php`, `tests/transport_order_mail_test.php`. Keine Änderung in `public/index.php`, keinem RouteHandler und keiner Webansicht. Daher betrifft der Rücksprung-Check keine Seite.

## Prüfnachweise und Grenzen

- Isolierte MariaDB mit synthetischem Kunden und drei Teilaufträgen: sechs PDFs vollständig, bytegleich zu den gespeicherten Kopien und geordnet an den internen Mailaufruf übergeben; die Kunden-Mail ohne Anhänge. Sowohl der kundenspezifische Empfänger als auch die bestehende Standardempfänger-Ersatzregel wurden geprüft. Atomarer Rollback, erneuter Aufruf, Zugangsprüfung, Buchungslink und gespeicherte Dokumente blieben erfolgreich. Gemessener Submit in diesen kleinen synthetischen Fällen: 53–85,2 ms, PHP-Spitzenspeicher 25 MiB; kein repräsentativer Vorher/Nachher-Vergleich für große Dateien.
- Maildarstellung und MIME mit synthetischen Texten/PDF-Bytes getestet. Browser-Vorschau der gesamten betroffenen Mailgliederung bei 900 px und 390 px visuell geprüft; bei 390 px `scrollWidth=innerWidth=390`. Lange Adressen und drei Teilaufträge geprüft. Die Vorschau war eine lokale HTML-Hülle; tatsächliche Mailclients und die produktiv ausgelieferte Nachricht wurden nicht geprüft.
- Relevante Bestandsprüfungen `tests/time_slot_booking_mail_test.php` und `tests/public_request_mail_delivery_test.php` bestanden. Kein echter Versand, kein produktiver Schreibzugriff, kein Upload und keine produktive Abnahme.

**Offene Transportgrenze:** Die vorhandene Systemverbindung fordert `Mail.Send`, aber kein `Mail.ReadWrite` an. Der gegenwärtige Graph-Versand verwendet `sendMail` mit `fileAttachment` im JSON. [Microsofts Dokumentation](https://learn.microsoft.com/en-us/graph/outlook-large-attachments) verlangt für Anhänge ab 3 MB einen Entwurf, `Mail.ReadWrite` und eine Upload-Session. Der Formular-Upload erlaubt derzeit bis 12 MiB je PDF und 64 MiB insgesamt. Daher ist die tatsächliche Zustellung einer internen Mail mit größeren PDFs über Microsoft Graph mit diesem Paket nicht nachgewiesen und voraussichtlich nicht möglich. Ein Umstieg auf Entwurf/Upload-Session samt erweiterter Microsoft-Berechtigung und erneuter Systemverbindung ist ein gesonderter, noch nicht genehmigter Teil; die Größenregel des Formulars wurde nicht verändert. Auch Mailbox-/Nachrichtengrößen sind produktiv nicht gemessen.

## Schutz und Betrieb

Die Änderung liest ausschließlich dem aktuellen Auftrag zugeordnete, nach dem Commit gespeicherte Kopien und überprüft deren Integrität vor dem Anhängen. Die Kunden-Mail bleibt ohne diese vertraulichen Dokumente. Eine fehlgeschlagene interne Benachrichtigung ändert den gespeicherten Auftrag nicht und wird serverseitig protokolliert; ein betrieblicher Wiederholungsweg ist für diesen Ablauf nicht vorhanden. Die Verfügbarkeit bei großen Anhängen und die allgemeine organisatorische Behandlung von Fehlversand bleiben offen. Keine neue Abhängigkeit oder Migration. Die [NIS2-Richtlinie, insbesondere Artikel 20, 21 und 23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) und das [österreichische NISG 2026](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065) wurden für Integrität, Zugriff und Verfügbarkeit im betroffenen Versandweg berücksichtigt; eine betriebliche oder rechtliche Konformität wird nicht behauptet.

Vor einer produktiven Abnahme nach Nutzerupload sind der tatsächliche Serverstand, die geladenen Mailvorlagen und ein ausdrücklich autorisierter synthetischer Versand an festgelegte Testempfänger zu prüfen. Die produktive Wirksamkeit dieser lokalen Dateien ist derzeit offen.
