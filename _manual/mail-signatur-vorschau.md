# Signaturvorschau per „Aktualisieren“

Stand 06.10.2026: isoliert umgesetzt und lokal geprüft, für den Nutzerupload im normalen Projektordner bereitgestellt. Noch nicht hochgeladen oder produktiv abgenommen.

## Verhalten

Unter **Maileinstellungen → Allgemeine E-Mail-Signatur → Vorschau** steht rechts der Button **Aktualisieren**. Auf ausdrückliche Präzisierung des Nutzers wird ausschließlich beim Klick aktualisiert, nicht automatisch beim Tippen oder beim Öffnen. Der Button übernimmt den aktuellen Editorinhalt, Signaturstatus, Logo-URL/-Höhe, Standardschriftgröße und die gewählten Quellen. Editor.js-Formatierungen, Variablen und Logo-Breiten werden durch die bestehende Mailaufbereitung gerendert. Unternehmenslogo-Vorrang und Grundwertverhalten bleiben erhalten. Grundwerte haben wie bisher keinen eigenen Unternehmenskontext.

Der Button speichert keine Einstellungen und versendet keine Mail. Speichern und Mailtester behalten ihre bisherigen Abläufe. Während der Abfrage ist der Button deaktiviert. Bei einem Fehler bleibt die letzte Vorschau sichtbar, daneben erscheint ein Fehlerhinweis; ein weiterer Klick versucht die Aktualisierung erneut.

## Technik und Rechte

Neue POST-Route `/system/settings/mail/signature-preview` mit explizitem `settings.mail`-Zugriff; eigener Controller und Vorschau-Service. Anmeldung, bestehende Modulprüfung, CSRF, signierter Akteur-/Mandantenbezug und aktuelle Verwaltungsrechte bleiben erforderlich. Die Vorschau prüft Sysadmin, Kontoaktivität bzw. Mitgliedschaft auf dem vorhandenen gemeinsamen Weg. Gespeicherte Formularrevisionen bleiben beim Speichern maßgeblich; die lesende Vorschau schreibt keine Revision. Bei Grundwertquellen liest der Server die gültigen Grundwerte statt vom Client behauptete Erbwerte zu übernehmen. Vor der Mandantenaktivierung wird ausschließlich die bestehende globale Ansicht unterstützt.

JavaScript sendet nur die fünf Vorschaufelder, ihre Quellen und die Formular-/CSRF-Bindung. Technische Zugangsdaten, Testempfänger und andere Formularfelder werden nicht mitgeschickt. Antworten sind `no-store`. Asset-Version: SHA-256-Inhaltshash in der Script-URL. Bestehende Versandaufrufe des Signaturdienstes funktionieren ohne den neuen optionalen Vorschauparameter unverändert.

## Bereitstellung

Sieben Laufzeitdateien aus `mail-signatur-vorschau-upload.json` gemeinsam bereitstellen:

1. `app/Services/MailStyleService.php`
2. `app/Services/MailSignatureService.php`
3. `app/Services/MailSignaturePreviewService.php` (neu)
4. `app/Http/Controller/MailSignaturePreviewController.php` (neu)
5. `public/assets/admin/mail-signature-preview.js` (neu)
6. `app/Http/routes.php`
7. `app/Views/settings/mail.php`

Keine Migration oder zusätzliche Aktivierung. Vorhandene vier Serverdateien sichern. Vor Bereitstellung waren ihre SHA-256-Werte identisch zur Entwicklungsbasis; die drei neuen Pfade waren nicht vorhanden. Bei späterem Upload zwischenzeitliche Änderungen erneut abgleichen. Parallele Angebotsarbeiten wurden erhalten; deren neuere Variablenaufbereitung wurde zusätzlich in der isolierten Arbeitskopie mit den Vorschautests geprüft.

**Uploadverfahren:** Control–Option–U überträgt die gesamte aktuelle Git-Änderungsliste, nicht nur dieses Manifest. Die sieben Pfade beschreiben den Umfang dieses Auftrags; andere offene Pakete bleiben eigenständig. Tests und lokale Vorschauhilfen sind Entwicklungsdateien, keine Voraussetzung auf dem Produktivserver. Den Upload startet der Nutzer selbst.

Rückweg: die vier gesicherten Bestandsdateien gemeinsam wiederherstellen; die drei neuen, dann unbenutzten Dateien können verbleiben. Keine Datenbank zurücksetzen.

## Prüfung und Grenzen

- Synthetische SQLite-Prüfung: ungespeicherte Werte, Editor-/Logoausgabe, leere/deaktivierte Signatur, Grundwertvererbung, eigener Mandant, fremdes Logo ausgeschlossen, Gleichheit zum vorhandenen Versandrenderer, Sysadmin ohne Mitgliedschaft, normaler Benutzer, gesperrtes Konto, Rollenentzug, ungültiger/abgelaufener/fremder Formularbezug und CSRF. Vorschauabfragen führen im vorhandenen Schema keine Schreibbefehle aus.
- JavaScript-Verhaltenstest: kein automatischer Aufruf, aktueller Editorstand statt veralteter Textarea, begrenzte Nutzlast ohne Secrets/Empfänger, keine Formularänderung, Grundwertquelle, Fehler/erneuter Klick, deaktivierte Signatur und erneute Abfrage auch bei gleichen Eingaben.
- Bestehende Signatur-Logo-, Mail-Logo-, Unternehmenssignatur-, Signaturdienst- und Maileinstellungs-Controllerprüfungen bestanden. PHP-Syntax der sechs PHP-Dateien und JavaScript-Syntax bestanden.
- Echte View mit Editor.js lokal auf 1440 px Desktop und 390 px Mobil visuell vor/nach verglichen: vorhandene UIkit-/w-Komponenten, neutraler Standardbutton mit 44 px Höhe, fluchtende obere Eingabekanten auf Desktop, saubere mobile Reihenfolge. Lange Signaturtexte, Logo mit 320 px Wunschbreite, Grundwertwechsel, Wiederherstellen eigener Eingaben und leere Vorschau geprüft. Nach normalem Neuladen wieder gespeicherter Ausgangsstand; Vorschau hat nichts gespeichert.
- Design-System-Audit bestanden. Grafikrichtlinien-Scan enthält vorhandene Warnungen, darunter den bisherigen 12-px-Radius/Inline-Stil des Vorschaucontainers; diese Bestandsdarstellung wurde gemäß Bestandsschutz nicht umgestaltet. Keine neuen CSS-Regeln oder Farben.
- `tests/monolith_growth_guard_test.php` scheitert bereits im unveränderten Projekt an `app/Views/offers/show.php` („Die Angebotsansicht muss den vorbereiteten Kommentarbereich verwenden“). Dieser auftragsfremde Fehler wurde nicht geändert; keine vollständig grüne Gesamtsuite behauptet.

**Offene Abnahme:** Nutzerupload; anschließend normales Neuladen im Zielsystem und Prüfung der tatsächlichen Script-URL mit Inhaltsversion, Editorinitialisierung, Button und Vorschauergebnis auf Desktop/Mobil. Kein produktiver Signatur-Speichertest und kein Echtversand durchgeführt. Die Änderung am Speicherweg ist nicht Teil dieses Pakets.
