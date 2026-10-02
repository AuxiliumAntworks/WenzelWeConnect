# Mailvorlagen je Mandant

Stand: 02.10.2026. Lokal geprüft und im normalen Projektordner für den Nutzerupload bereitgestellt; noch nicht hochgeladen, aktiviert oder produktiv abgenommen.

## Umfang und Bedienung

Die 56 Einstellungen der bisherigen Seite `/system/settings/mail-templates` erhalten einen eigenen Mandantenbezug. Gruppen, Feldbezeichnungen, Speicheraktionen und der vorhandene Editor.js bleiben erhalten. Gemeinsame `wc-tenant-switcher`-Reiter zeigen Grundwert und zugängliche Mandanten. Je Feld kann „Grundwert verwenden“ oder „Eigene Werte“ gespeichert werden. Grundwerte sind neutrale Texte; vorhandene Wenzel-Inhalte werden niemals zu gemeinsamen Grundwerten.

Hinzu kommen Betreff und Nachricht **Ergebnisdokumente einreichen** für den bestehenden ZIP-Versand. Die bisherige Ergebnisdokumente-Vorlage mit Downloadlink bleibt getrennt und unverändert. Im Einreichungsformular wird die Vorlage des Ausschreibungsmandanten vorbelegt; eigene Änderungen und Variablen werden erst beim bestätigten Senden aufgelöst. Die Auswahl von Empfängern, ZIP-Inhalten, Versandfreigaben und Abgabenachweisen bleibt im bisherigen Ablauf.

Editor.js wurde für die Einreichung vom Nutzer am 02.10.2026 ausdrücklich bestätigt. Die vorhandenen Editoren der Vorlagenseite werden weiterverwendet.

Der Umfang ist der zentrale Vorlagenkatalog, einschließlich seiner Badges und der dort vorhandenen externen Formularoptionen. Newsletter-Vorlagen und bislang fest programmierte Benachrichtigungstexte außerhalb dieses Katalogs werden damit nicht umgebaut. Technische Versandprofile und Zugangsdaten bleiben in ihren bisherigen, getrennten Einstellungen.

## Rechte, Auflösung und Bestand

- Aktiver globaler Sysadmin: Grundwerte und sämtliche Mandanten ohne Mitgliedschaft oder Einzelgrant; Live-Prüfung über `SysadminAccess`, beim Schreiben erneut in der Transaktion.
- Andere Benutzer: bestehendes `settings.mail`-Recht und aktive Mitgliedschaft im zugänglichen Mandanten. Die vorhandene globale Superadmin-Berechtigung ersetzt das Seitenrecht, aber keine Mitgliedschaft. Grundwerte bleiben dem Sysadmin vorbehalten.
- Signierter Formularbezug enthält Akteur, Zielmandant und Versionen von Grundwert/Einzelwerten. Alte, abgelaufene oder parallel überholte Formulare überschreiben keinen aktuellen Stand; eingegebener Text bleibt auf der Fehlerseite sichtbar.
- Angebots-, Lead-, Reminder-, Preisanfrage- und Ergebnisdokument-Vorlagen werden anhand des Datensatzmandanten gelesen. Reminder lesen ihre Vorlage pro Angebot. Einladungsvorlagen verwenden den bei der Einladung aktiven, freigegebenen Arbeitsmandanten. Legacy-Systempfade ohne Vorgangsmandant, insbesondere das bestehende öffentliche Formular, sind an den einmalig importierten Wenzel-Eigentümer gebunden; sie verwenden keine zufällige Browsersitzung eines Cronjobs.
- Bereits erzeugte Nachrichten, Entwürfe, Warteschlangeneinträge, Mailprotokolle und historische Versandnachweise werden nicht rückwirkend geändert. Die Vorlage wird nicht unmittelbar vor dem Versand erneut über einen bearbeiteten Formulartext gelegt.
- JSON-Inhalte bestehender Vorlagen werden beim Import unverändert übernommen. Nicht konfigurierte bzw. bisher leere Wenzel-Werte behalten bis zur nächsten bewussten Bearbeitung den bisherigen Fallback des jeweiligen Verbrauchers.

## Bereitstellung und Aktivierung

Den gesamten Laufzeitumfang aus `mailvorlagen-upload.json` gemeinsam bereitstellen. Testdateien dienen der lokalen Regression und müssen nicht auf den Webserver. Keine Datei aus dem Paket einzeln als funktionsfähige Gesamtumstellung betrachten.

1. Vor Upload aktuellen Serverstand gegen den vorbereiteten Ausgangsstand vergleichen und nur den abgegrenzten Patch übernehmen. Der automatische FTPS-Leseversuch am 02.10.2026 scheiterte am Datenkanal-Timeout; der Serverabgleich ist daher noch offen.
2. Betroffene Dateien und `offer_settings` sowie vorhandene Vorlagentabellen privat sichern. Während des Uploads keine globale Wartungssperre oder Abmeldung einführen.
3. Migration `373_tenant_mail_templates.sql` mit dem normalen Migrationsweg ausführen. Sie legt ausschließlich additive Tabellen an. Die bisherige globale Verwaltung bleibt bis zur expliziten Aktivierung funktionsfähig.
4. Lesende Prüfung: `php tools/activate-tenant-mail-templates.php`.
5. Nach vollständigem Dateiupload und Bestandsabgleich aktivieren: `php tools/activate-tenant-mail-templates.php --apply --actor=<aktive-Sysadmin-ID> --confirm=ACTIVATE_TENANT_MAIL_TEMPLATES_V1`.
6. Das Werkzeug bestätigt den primären Mandanten mit Code `wenzel`, importiert einmalig, schreibt neutrale Grundwerte und schaltet innerhalb einer Transaktion um. Wiederholung überschreibt keine Änderungen. Ein bereits abweichend befülltes Ziel wird abgewiesen. Die Aktivierung versendet keine Mail.
7. Nach normalem Neuladen tatsächliche Vorlagenseite und Ausschreibungseinreichung prüfen, einschließlich Asset-URLs mit Inhaltsversion, Mandantenwahl, Editorinitialisierung, Desktop und Mobil. Fachliche Schreib-/Versandabnahme ausschließlich mit einem separat autorisierten synthetischen Testfall und festgelegten Empfängern.

`offer_settings` bleibt als Ausgangsnachweis erhalten. Keine Datenbank zurückspielen. Bei einem Problem nach Aktivierung die mandantengebundene Verwaltung erhalten und den betroffenen Code korrigieren; `is_active` nicht pauschal zurücksetzen, da das neuere Mandantentexte ausblenden und wieder globale Werte verwenden würde. Vor Aktivierung kann das unveränderte globale Verfahren weiterlaufen.

## Prüfstand und offene Abnahme

Bestanden: PHP-Syntax der Paketdateien, JavaScript-Syntax, synthetische MariaDB-Tests für wiederholbare Migration und Aktivierung, Wenzel-Import, Mandantentrennung bei warmem Einstellungscache, Vererbung, Versionskonflikte, Sysadmin ohne Mitgliedschaft, gesperrte Konten und Rollenentzug; komplette synthetische Ausschreibungsregression einschließlich Editor-/Variablenversand über Testtransport. Bestehende Regressionen für Mailvorlagen, Reminder, Angebotsvorbelegung und -versand, Lead-Mails, Preisanfrageformat und Mailtransport bestanden.

Browser lokal: 1440 × 900 und 390 × 900; gemeinsame Mandantenreiter, eigene/geerbte/gesperrte Texte, lange Bezeichnungen, Variableneditor und vollständige Formularübermittlung geprüft. 56 Quellenfelder übertragen, geerbte Eingaben ausgelassen und eigener Editorinhalt als JSON erhalten. Bestehende Feldpaare fluchten; kein horizontaler Seitenüberlauf. Neuer parallel entstandener Zweispaltenaufbau der Einreichung übernommen. Design-System-Audit erfolgreich; Grafikcheck meldet wie der aktuelle Projektbestand 466 Risikosignale, keine neuen Befunde.

Offen: Serverabgleich, Nutzerupload, Migration/Aktivierung und Prüfung des tatsächlich ausgelieferten Zielstands. Das vollständige abgegrenzte Paket ist im normalen Projektordner bereitgestellt; die Uploadliste nennt 32 zusammengehörige Laufzeit-/Migrations-/Werkzeugdateien. Es gab keinen produktiven Daten- oder Mailtest und keinen Upload durch den Agenten.

## Ergänzung 02.10.2026 – Kundenlink im Einreichungsmail

Die Vorlage `tender_submission_mail_body` unterstützt jetzt `{download.url}` und `{download.expires_at}`. Beide stehen im bestehenden Variablenkatalog zur Auswahl. Der Standardtext enthält den Link; gespeicherte eigene/Grundwerttexte bleiben unverändert. Der Link wird im Versandaufruf erstellt, Empfänger und Freigabepaket kommen aus dem Mail. Die hinterlegte Dauer beginnt mit dem Versand, nicht mit der Vorlagenbearbeitung. Separate Linkanlage in Schritt 7 entfällt. Dieses Folgepaket ist lokal geprüft und für den Nutzerupload bereitgestellt; keine neue Migration. Umfang und offene Zielsystemabnahme siehe `ausschreibungsworkflow.md` und `kundenlink-upload.json`.
