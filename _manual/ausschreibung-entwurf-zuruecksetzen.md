# Ausschreibung von „Fertig“ auf „Entwurf“ zurücksetzen

Stand: 13.10.2026. Nutzerauftrag zu Ausschreibung 4, Mandant 1. Ausdrücklich begrenzt auf einen irrtümlichen Status „Fertig“ **ohne aktuelle Freigabe oder Abgabe**. Eine Wiedereröffnung freigegebener/abgegebener Ausschreibungen ist nicht Bestandteil dieses Pakets.

## Bedienung und Schutz

In der bestehenden Übersicht → Status bei „Fertig“ den Wert „Entwurf“ wählen, den Grund im vorhandenen einzeiligen Begründungsfeld eintragen und speichern. Der ursprüngliche Status bleibt bis zum Speichern sichtbar. Der Statushinweis steht nach ausdrücklicher Nutzerzustimmung unmittelbar über dem gemeinsamen Feldraster; Status und Grund fluchten. Gemeinsame Komponenten `wc-form-grid`, `wc-field`, `wc-select`, `wc-input` und `wc-actions` sowie der vorhandene Rücksprung im Seitenkopf bleiben erhalten.

Der Server prüft innerhalb der vorhandenen serialisierbaren Transaktion das aktuelle Schreibrecht, Konto/Rolle, Mandant, Datensatz und Formularversion. Die vorhandenen CSRF-, Signatur-, Rollenansichts- und Arbeitsmandantenprüfungen bleiben erhalten. Aktive globale Sysadmins benötigen keine Mitgliedschaft oder Einzelgrants; gesperrte Konten und Rollenentzug bleiben wirksam.

Aktuelle offene/genehmigte/vorbereitete Freigaben, nicht zurückgenommene aktuelle Abgaben/Ergebnisse, nicht widerrufene Kundenlinks sowie laufender/ungeklärter Mailversand verhindern das Zurücksetzen. Historische, beendete oder ausdrücklich zurückgenommene Nachweise werden anhand der vorhandenen Protokolle eingeordnet. Es wird keine Freigabe zurückgenommen und kein Kundenlink widerrufen. Für solche Fälle bleibt der bisherige Rücknahmeablauf erforderlich.

Erfolgreiches Zurücksetzen schreibt `resume` mit vorherigem Status `done`, Akteur, Begründung und Zeitpunkt in `tenant_tender_write_audit` und setzt denselben Datensatz auf `draft`. Es erzeugt keinen künstlichen Status „Nicht angeboten“, keine Abgabe, keine E-Mail und keine neue Ausschreibung. Dokumente, Ansprechpartner, Fristen, Preisanfragen und historische Nachweise bleiben erhalten. Identische Formularwiederholung ist idempotent; abweichende Wiederholung/veraltete Formulare werden abgewiesen. Auditfehler rollen den gesamten Wechsel zurück. Die Originaldokumentpflicht für folgende fachliche Schritte bleibt unverändert.

## Upload und Rückweg

Die fünf Laufzeitdateien stehen im normalen Projektordner; genaue Pfade, Reihenfolge und SHA-256 enthält [ausschreibung-entwurf-zuruecksetzen-upload.json](ausschreibung-entwurf-zuruecksetzen-upload.json). **Nur der Nutzer startet den Upload.** Tests und Handbuch brauchen nicht auf den Webserver.

1. Serverdateien sichern und gegen die Ausgangshashes abgleichen; abweichende Zwischenänderungen zuerst zusammenführen.
2. Neue Klasse `app/Tenancy/TenantTenderDraftReset.php` zuerst, danach `TenantTenderParticipation.php`, `public/assets/admin/tender-status.js`, die Status-View und zuletzt `TenantTenderStatus.php` vollständig übertragen. Die Auswahl wird damit zuletzt eingeblendet. Vollständige Dateien nach Möglichkeit atomar ersetzen; aktive PHP-Dateien nicht als Teilstand bereitstellen.
3. Keine Migration, Konfiguration, Rechtevergabe, Composer-Änderung oder Jobaktivierung erforderlich. Die View versioniert `tender-status.js` weiterhin per Inhalts-Hash; kein Hard-Reload erforderlich.
4. Nach normalem Neuladen im Zielsystem neue Asset-URL, initialisiertes Begründungsfeld und Statusauswahl auf Desktop/Mobil lesend prüfen. Produktive Schreibprüfung nur mit ausdrücklich autorisiertem Testfall; Ausschreibung 4 wurde während der Entwicklung nicht geändert.

Der vorhandene Nutzer-Uploadbefehl „Upload Changed Files“ umfasst auch andere Git-Änderungen. Dieses Manifest filtert ihn nicht. Parallele Änderungen im Projektordner wurden erhalten.

Rückweg: Nach erneutem Abgleich nur die gesicherten vier geänderten Bestandsdateien zurücknehmen; die neue ungenutzte Prüfklasse kann verbleiben. Zwischenzeitliche Statuswechsel und Auditbelege bleiben erhalten und sind mit den bisherigen Lesern verständlich. **Keinen Datenbank-Restore und keine Rücksetzung fachlicher Datensätze durchführen.**

## Prüfnachweise und Grenzen

- Produktive Ausgangsansicht von Ausschreibung 4 lesend aufgenommen: „Fertig“; Statusauswahl nur „Fertig“/„Nicht angeboten“; keine Originaldokumente und gesperrte Folgeschritte. Desktop und Mobil gelesen/visuell geprüft, Rücksprung genau einmal im Kopf. Keine produktive Schreibaktion.
- Alle vier vorhandenen Laufzeitdateien vor Bereitstellung per SFTP mit strikter Hostschlüsselprüfung heruntergeladen und bytegleich zur Ausgangsbasis bestätigt. Private Kopie: `/private/tmp/weconnect-tender-draft-20261013/server-before/`.
- Vollständige synthetische MariaDB-10.11-Ausschreibungsregression bestanden, einschließlich neuem Rückweg, Speichern/Neuladen, Gründe, Nachweiserhalt, aktive Freigabe/Abgabe/Ergebnis/Links, laufendem Versand, Mandantengrenzen, normalem Bearbeiter/Leser, globalem Sysadmin ohne Mitgliedschaft, Konto-/Rollenentzug, Replay, veralteten Formularen und atomarem Audit-Rollback. Ausschließlich markierte lokale Socket-Instanz, synthetische Daten, simulierte Transporte. Aufruf: `php -d output_buffering=16777216 -d memory_limit=512M tests/tenant_customer_tenders_mariadb_test.php`.
- PHP-Syntax, Status-/Übersichts-/Controllerregression und `node tests/tender_draft_reset_form_test.js` bestanden. Design-System-Audit bestanden; Grafikprüfung bytegleich zur Ausgangsprüfung mit 468 bestehenden projektweiten Hinweisen, kein neuer Treffer.
- Synthetische vollständige Detailansicht bei 1440 × 1000 und 390 × 844 visuell geprüft: langer Titel, leerer/gefüllter Grund, Leerzeichenvalidierung und Rückwechsel. Desktop-Eingabekanten identisch, beide Felder 44 px hoch; mobil eine Spalte, kein horizontaler Seitenüberlauf. Vorhandener Rücksprung im Kopf erhalten. Browser-Viewport anschließend zurückgestellt.
- Sicherheits-/Testnachweis: `_docs/pruefnachweise/ausschreibung-entwurf-2026-10-13.json`. Isolierte Arbeitskopie und Laufprotokolle: `/private/tmp/weconnect-tender-draft-20261013/`.

**Status:** lokal geprüft und im Projektordner bereitgestellt. Zwischenzeitlich extern übertragen, **kein Upload durch den Agenten**. Am 13.10.2026 gegen 09:28 Europe/Vienna alle fünf produktiven Dateien per SFTP bytegleich zum geprüften Paket bestätigt. Produktive vollständige Ansicht bei 1800 px und 390 px nach normalem Neuladen visuell geprüft: neue Auswahl, initialisiertes Pflichtfeld, 44-px-Felder mit identischen Desktop-Eingabekanten, kein horizontaler Überlauf, Kopf-Rücksprung erhalten. Geladenes Asset: `tender-status.js?v=7cf048a215658201`. Auswahl nach Prüfung ungespeichert auf „Fertig“ zurückgestellt und Viewport zurückgesetzt. **Produktiver fachlicher Schreibtest bleibt offen**; Abschlusskriterium ist ein ausdrücklich autorisierter gespeicherter Wechsel im Zielsystem. Die reine Anzeige ohne Originale beweist für Ausschreibung 4 nicht die Abwesenheit sämtlicher Freigabe-/Abgabenachweise; darüber entscheidet die neue transaktionale Prüfung beim Speichern.

## NIS2 im betroffenen Umfang

NIS2 Art. 21 wird durch Erhalt der Zugriffskontrollen/Mandantengrenzen, transaktionale Integrität, unveränderliche Nachweise, begrenzte Änderungen, Regressionen und einen datenverträglichen Rückweg berücksichtigt. Keine neuen Abhängigkeiten, Secrets, externen Runtime-URLs oder Versand-/Meldeprozesse. Bestehende Anmeldung/MFA/Geräteprüfung bleibt unverändert. Betriebsverantwortung, Backups, Monitoring und Vorfallmeldungen verbleiben beim Betrieb gemäß `_manual/07-sicherheit-und-notfall.md`.

Offizielle zeitliche Einordnung am 13.10.2026: Laut [Bundesamt für Cybersicherheit – Gesetzgebung](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html) gilt das österreichische NISG 2026 vollständig seit 01.10.2026; die geforderten Maßnahmen sind ab diesem Zeitpunkt zu erfüllen. Grundlage bleibt die [Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de). Die rechtliche Unternehmensbetroffenheit und besondere Übergangsregelungen werden durch diese Fehlerkorrektur nicht festgestellt; keine NIS2-Konformitätsbehauptung. Die technische Korrektur hängt von keiner neuen rechtlichen Einordnung ab.
