# Angebote: kontaktbezogene Kundenbetreuerinformation vorbereiten

Stand 06.10.2026: isoliert umgesetzt und lokal geprüft; eine neue Laufzeitdatei samt Tests und Dokumentation im normalen Projektordner zum Nutzerupload bereitgestellt. 14 aktuelle Serverreferenzen über SFTP mit strikter Hostschlüsselprüfung ausschließlich lesend verglichen und identisch bestätigt; neue Klasse auf dem Server noch nicht vorhanden. Kein Upload, keine Aktivierung und kein Echtversand durch den Agenten. Bestehender Versand, Controller, Schema und produktive Daten unverändert.

## Umfang

`TenantOfferSalesNoticePreparation` bereitet die bestehende Kundenbetreuerinformation in einem autorisierten, zusammenhängenden, lesenden Datenbankstand auf:

- Aktive interne Kontakte aus `offer_contact_assignments`, Rolle `sales`; ein Benutzerkonto oder eine Benutzer-Mandantenmitgliedschaft ist dafür nicht erforderlich. Die Freigabe des internen Kontakts für den Angebotsmandanten bleibt erforderlich.
- Bestehende Reihenfolge und Deduplizierung nach Mailadresse; Empfänger in An, CC oder BCC gelten bereits als informiert. Ungültige/fehlende Adressen und deaktivierte Benachrichtigungen werden wie bisher gezählt. Die gemeinsame Kontakt-/Benutzer-Präferenzprüfung bleibt maßgeblich.
- Bisherige Standard-/Sondervorlagen, Behandlung eines leeren Angebotstitels, Namensrückfall „Kundenbetreuer“, Signatur, Badge, Fußzeile und Mailrahmen über die vorhandenen gemeinsamen Renderer. Keine neue Gestaltung.
- Absendername, Absenderadresse und Antwortadresse stammen unverändert aus der vorbereiteten Kundenmail. Die Kundenbetreuerinformation erhält wie bisher keine Kunden-CC/BCC oder PDF-Anhänge.
- Betroffene Kundenlinkvariablen beziehungsweise ausgeschriebene Links benötigen zusätzlich das bestehende Offenlegungsrecht. Ungenutzte Kundenvorlagen erzwingen dieses Recht nicht.

Das Ergebnis ist ausdrücklich **keine Versandberechtigung und kein gespeicherter Versandauftrag**. Die Zähler `sent` und `failed` stehen bei der Vorbereitung auf null. Der spätere Versand muss die Nachrichten an den belegten Kundenversand binden, Kontakte/Präferenzen/Rechte frisch prüfen und den ursprünglichen Transport einschließlich persönlichem Microsoft-Absender erhalten. Zugangstokens werden hier weder gelesen noch gespeichert.

## Anschlussstand – OP-008

**Fortschreibung 06.10.2026:** Die folgenden Backend-Punkte 1 und 2 sowie Wiederaufnahme und Kundenversandklärung sind inzwischen lokal umgesetzt und geprüft. Sechs zusätzliche Uploaddateien samt Migration 393 bereitgestellt; HTTP-Anschluss, Betriebsanbindung und Produktivabnahme bleiben offen. Maßgeblicher aktueller Stand: [Dauerhafte Versandbindung](angebotsversand-aussendienst-versand.md). Die nachstehende Liste beschreibt die ursprüngliche Übergabe dieses Vorbereitungsbausteins.

1. Kontaktbezogene Nachrichten dauerhaft und wiederholungssicher dem bestätigten Kundenversand zuordnen. Alte benutzerbezogene Benachrichtigungen erhalten; keine historischen Empfänger aus heutigen Kontakten rekonstruieren.
2. Versand mit ursprünglichem Transport, frischer Mandanten-/Absenderprüfung, getrennten Fehlern, Protokoll und konkreten Ergebniszählern integrieren. Unklaren Transportausgang gegen Doppelversand schützen.
3. Wiederaufnahme und Versandklärung nachweisen; anschließend bestehendes HTTP-Formular anschließen und GET/POST/Weiterleitung/Fehlerzustände sowie tatsächlich ausgelieferte Darstellung prüfen.

Keine neue Route, Migration, Betriebsfreigabe oder Aktivierung gehört zu dieser Vorbereitung. Uploadumfang dieses Schritts: ausschließlich `app/Tenancy/TenantOfferSalesNoticePreparation.php`, gemeinsam mit den vorausgehenden Abhängigkeiten aus `angebotsversand-backend-upload.json` (jetzt 86 Laufzeitdateien kumulativ). Der Nutzer startet den Upload. Keine Migration oder Aktivierung. Die neue Klasse hat noch keinen produktiven Aufrufer; ein Upload schaltet den Versandweg nicht um. Rückweg: solange unbenutzt kann sie verbleiben oder gezielt entfernt werden. Keine Datenbankrücksicherung und keine Veränderung gespeicherter Versanddaten.

## Nachweise

Der bisherige `OfferSalesNotificationService` und 13 betroffene Abhängigkeiten wurden vor Übernahme aktuell per SFTP gelesen und sind zur geprüften Basis identisch. Der neue Klassenname wurde im Serververzeichnis ausgeschlossen. Nachweis: `evidence/server-comparison.json`. SFTP nach aktueller Betriebsanleitung; keine Plesk-Anmeldung erforderlich. Referenztest ändert gegenüber der Serverquelle ausschließlich Klassennamen zur isolierten Vergleichsausführung.

Test: `tests/tenant_offer_sales_notice_mariadb_test.php`; ausschließlich markierte, separate MariaDB ohne Netzwerk und synthetische Daten. Der Referenzdienst erhält einen reinen Speichertransport; der neue Baustein besitzt selbst keinen Transport. Testausgaben und visuelle Nachweise liegen im Unterordner `evidence` der isolierten Arbeitskopie. Endlauf `evidence/native-sales.log` erfolgreich:

- 94 bytegleiche vollständige Kundenbetreuermails gegen den bestehenden Dienst über einen Speichertransport: Kontakte ohne Konto, gültige/fehlende/ungültige/Doppeladressen, inaktive Kontakte, An/CC/BCC, explizite Kontaktpräferenzen, alter Mailadressenabgleich, gesperrte verknüpfte Benutzer, Standard-/Sondervorlagen, leerer Titel, HTML/Editor.js, Signatur-, Badge-, Fußzeilen- und Rahmenvarianten.
- Identische Absender-/Antwortangaben, keine übernommenen CC/BCC/PDF-Anhänge; ursprüngliche Zähler und Auswahlreihenfolge erhalten. Vorbereitung selbst sendet nicht und verändert weder Tabellen noch Daten.
- Fremder Mandant/Datensatz, fehlende Kontaktfreigabe, Rechte- und Kontoentzug sowie Sysadmin ohne Mitgliedschaft geprüft. Zweiter Mandant mit eigenen Kontakten, Vorlagen und Gestaltung isoliert nachgewiesen. Bestehende Kundenlinks nur mit zusätzlichem Offenlegungsrecht; unpassende/alte Aufrufertransaktionen abgewiesen.
- Gemeinsame Workflowkette und 39 bisherige HTML-Vergleiche ebenfalls erfolgreich. Fünf PHP-Syntaxprüfungen bestanden.
- Synthetische Gesamtmail auf Desktop (1440 × 1000 CSS-Pixel) und Mobil (390 × 844) visuell verglichen; Vorher-/Nachher-Bilder pixelgleich. Vorhandene gemeinsame Signatur-/Badge-/Fußzeilen-/Rahmenrenderer verwendet. Browservergleich ist keine Outlook-/Mobil-Mailclient- oder Produktivabnahme.

Bekannte unveränderte Grenze: Die Standardnachricht gibt die interne Angebotsadresse als Klartext aus; die Bildalternativtexte stammen aus dem bestehenden gemeinsamen Renderer. Die bereits unter `_manual/angebotsversand-html.md` erfassten Abweichungen zur globalen Mail-Linkdarstellung bleiben offen. Dieses Paket nimmt keine zusätzliche Designänderung vor.
