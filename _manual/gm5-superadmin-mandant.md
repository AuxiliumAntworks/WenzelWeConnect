# Superadmins auf den Arbeitsmandanten begrenzt (28.11.2026)

**Anlass:** Bei der Leck-Prüfung der nur für Wenzel offenen Seiten (`_docs/mandantenfaehigkeit/grundmandant-konzept-2026-11-25.md`, Abschnitt 11.1) zeigte sich: Superadmins sahen und änderten Daten aller Mandanten. Live betrifft das 8 aktive Superadmins ohne Sysadmin-Recht. Nach der Projektregel hat nur der Sysadmin Vollzugriff auf alle Mandanten.

**Nutzerentscheidung 28.11.2026:** Superadmins ohne Sysadmin-Recht werden auf den Arbeitsmandanten begrenzt; der Sysadmin sieht weiterhin alles. Das gilt für alle Mandanten.

| Funktion | Vorher | Jetzt (ohne Sysadmin) |
|---|---|---|
| Mail-Protokoll (Liste, Anzeige, Anhang) | Mails aller Mandanten samt Inhalt und Anhängen | nur Mails des Arbeitsmandanten. Das Feld „Mandanten-ID“ bleibt und filtert zusätzlich. |
| Datensätze umhängen | Datensätze aller Mandanten | siehe Liste unter der Tabelle |
| Benutzer übernehmen | jeder aktive Nicht-Sysadmin | nur aktive Mitglieder des Arbeitsmandanten |
| Änderungsprotokoll | Einträge aller Mandanten (Rollen admin und superadmin) | nur Einträge des Arbeitsmandanten. Einträge vor Migration 568 haben keinen Mandanten und sind nur für den Sysadmin sichtbar. |

Datensätze umhängen, nur im Arbeitsmandanten:
- Tabellen mit Mandantenspalte werden direkt gefiltert.
- Lead-Historie und -Dokumente, Angebotsnotizen und -mailprotokoll, Ausschreibungsdokumente und -aktivität sowie Tagespreis-Disponenten werden über ihren Hauptdatensatz gefiltert.
- Der Kundenverantwortliche wird in der Kundenbeziehung des Mandanten umgehängt. Für Wenzel überträgt der Rückspiegel den Wert in den Kundenstamm.
- Ziele ohne Mandantenbezug entfallen.

**Migration 568:**
- Ergänzt `change_logs.tenant_id` (NULL-fähig) und den Index (`tenant_id`, `id`). Bestandsdaten bleiben unverändert.
- Auf der Live-Struktur geprüft: Die Spalte kommt ohne Tabellenumbau hinzu (INSTANT), der Index ohne Schreibsperre (INPLACE, LOCK=NONE).
- Neue Einträge tragen den Arbeitsmandanten; ohne Kontext (CLI, Cron) bleibt das Feld leer.

**Für Wenzel sichtbar:**
- Superadmins sehen im Mail-Protokoll keine GlobalMind- und WeCombi-Mails mehr.
- Im Änderungsprotokoll sehen sie bis zu neuen Einträgen vorerst nichts.
- Beim Umhängen fallen Ziele ohne Mandantenbezug weg.
- Übernehmen können sie nur noch Wenzel-Mitglieder.

**Prüfung lokal:**
- Neue Tests für Umhängen, Übernahme und Änderungsprotokoll (Migration zweimal, Schreiber, Indexnutzung) sowie erweiterte Mail-Protokoll-Fälle.
- Gegen den alten Code schlagen sie fehl.
- Regression über 103 Tests gleich dem Ausgangsstand, nach Anpassung einer Textprüfung und einer Prüfreihenfolge.
- `composer check` ist bestanden.
- Nicht geprüft: Darstellung im Zielsystem (Layout unverändert, nur die Datenmenge ändert sich).

**Ablauf:** Migration 568 hochladen und einzeln ausführen, dann die 7 PHP-Dateien hochladen (`_manual/gm5-superadmin-mandant-upload.json`). **Sicherung:** `../WeConnect-Sicherungen/20261128-gm5-superadmin-mandant/`. **Status:** hochgeladen, Migration 568 ausgeführt (28.11.2026, Spalte und Index lesend bestätigt). Kontrolle 29.11.2026: Neue Einträge aus Browser-Aktionen tragen den Mandanten.
