# Ausschreibungen – Umsetzungs- und Abnahmenachweis

Stand: 23.09.2026. **Keine vollständige Fachabnahme und keine Produktionsfreigabe.**

Die bisherige mandantenbezogene Kundenvorschau belegt keinen durchgängigen Ausschreibungsablauf. Die bisherigen Detail-, Schreib-, Dokument-, Portal- und Versandwege arbeiten weitgehend über globale IDs. Das folgende Paket ersetzt deshalb zunächst das Register und die manuelle Bearbeitung im lokalen Mandantenpilot.

## Nachgewiesen

| Ablauf | Umsetzung / Nachweis |
| --- | --- |
| Register, Suche, Anzahl, Detail | `TenantTenderWorkspace`, exakte Mandantenbindung und aktuelles `tenders`-Leserecht; keine Portalgeheimnisse in der Projektion |
| Anlage | Gemeinsame Firmen, ausschließlich deren aktive Ansprechpartner; Mandant aus geprüftem Arbeitsbereich; Titel, Beschreibung, Priorität, Status, Einreichfrist |
| Bearbeitung | Signierter Formularbezug einschließlich Arbeitsbereichsrevision, CSRF, aktuelle Rechte, Versionskonflikt; Kundenzuordnung bleibt erhalten |
| Doppelte Übermittlung | Transaktionaler Beleg je Mandant, Benutzer und Request; identische Wiederholung liefert dieselbe ID, andere Nutzdaten ergeben Konflikt |
| Schreibnachweis | Daten und Audit in derselben Transaktion; Protokollfehler hinterlassen keine angelegte Ausschreibung |
| Status | Aktiver Statuskatalog; `approval`, `done`, `submitted` nicht manuell setzbar; bestehende Stände in diesen Phasen nicht über das Basisformular veränderbar |
| Oberfläche | Gemeinsame Design-System-Komponenten, Firmen-/Kontakt-Livesuche, Desktop und Mobil, Einstieg aus Unternehmensdetail |
| Ungeprüfte Wege | Lokale HTTP-Grenze für alte Ausschreibungs-, Portal-, öffentliche Token- und Cronrouten; zusätzliche Servicesperren für bisherige Schreib-/Detail-/Mail-/Reminder-Einstiege |

Rechte werden über die vorhandenen konfigurierbaren Datenrechte `tenders` ausgewertet: Lesen ab Stufe 2, Bearbeiten ab Stufe 3, zusätzlich bestehende HTTP-Berechtigungen `tenders.view`/`tenders.edit`. Keine festen Rollennamen, keine automatisch vergebenen Rechte. Die vollständige feinere Aktionsmatrix ist mit den nachfolgenden Fachabläufen zu verbinden.

## Noch offen vor Endabnahme

| Fachablauf | Erforderlicher Nachweis / betroffene Bereiche |
| --- | --- |
| Vollständiges Fachformular | Kategorie, interne Zuständigkeit/Vertrieb, Potential, Portalzuordnung und Zugangsdaten: gültige Mandantenressourcen, getrennte Rechte und vollständiges Speichern |
| Dokumente und Versionen | Gruppen-ZIP, Entfernen, fachliche Versionierung und Antwortanhänge; Mandant und Ausschreibung entlang jeder Verknüpfung, Dateipfade und Rollback (`TenderDocumentService`) |
| Notizen / Bilder | Anlage, Bearbeitung, Entfernen und eingebettete Dateien mit eindeutiger Ausschreibungsbindung (`TenderNoteService`) |
| Preisabfragen | Empfängerauswahl, Anlage/Änderung, Dokumentfreigabe, Antworten und Ergebnisübernahme (`TenderController`, `TenderPublicRequestActionService`) |
| Freigabe / Abgabe | Unveränderlicher Dokumentstand, berechtigte Entscheider, Ablehnung, erneute Freigabe und nachvollziehbare Portalabgabe |
| Versand / öffentliche Links | Mandanteneigener Absender, freigegebene Inhalte, idempotente Zustellung, Fehlerklärung, Ablauf/Widerruf und externe Rückmeldungen (`TenderMailService`, `TenderPublicService`) |
| Hintergrundjobs / Portale | Mandantenspezifische Aufträge, Empfänger und Einstellungen; Wiederholungs-/Widerrufstest (`TenderReminderService`, `TenderPortalReminderService`, `TenderPortalService`) |
| Auswertungen / Exporte | Potential, Statistik und Excel unter identischer Mandanten- und Rechteprüfung |

Diese offenen Funktionen werden im lokalen Pilot nicht über die bisherigen ungescopten Routen freigegeben. Das ist eine Schutzgrenze, kein positiver Fachnachweis. Produktion bleibt unverändert; die bisherigen produktiven Abläufe sind durch dieses Paket nicht als mandantenfähig bestätigt.

## Ausgeführte Prüfungen

- `php tests/tenant_customer_tenders_mariadb_test.php`: isolierte synthetische MariaDB, zwei Mandanten mit gemeinsamer Firma; Lesen/Schreiben, unzugeordnete/fremde Datensätze, Rechtewiderruf, Kontaktzugehörigkeit, ungültige Termine/Statuswerte, Suche, Replay, Konflikte, Audit-Rollback.
- `tests/tenant_tender_write_browser_test.js`: tatsächlicher lokaler Login, Firmen-Livesuche, Anlage → Detail → Bearbeitung → Suche; Datum, HTML-Escaping, signierte Formulare, alte URLs, Desktop/Mobil. Lokaler Cron-Schutz antwortet bereits vor dem Anwendungsrouter mit 503.
- `tests/tenant_route_policy_test.php`: freigegebene Controller, geschlossene Standardrouten, öffentliche Aliaswege und Cron sowie direkte Legacy-Servicegrenze.
- Bestehende Portalregistrierungs-, Portalreminder-, Edit-Fehler- und Statuskonsistenztests: Regression für den unveränderten Legacy-Modus; **keine** Mandantenendabnahme dieser Bereiche.

Keine produktiven Daten, keine externen E-Mails und keine produktive Bereitstellung.


## Ergänzung: Dokumente (23.09.2026)

Lokaler Pilot jetzt mit Dokumentliste, Einzelupload und Einzel-Download über `TenantTenderDocuments` und `TenantTenderDocumentController`. Einstieg über „Dokumente“ an der Ausschreibung. Voraussetzung neben dem Ausschreibungsrecht: `tenders.documents` ab Stufe 2 für Liste/Download, Stufe 3 für Upload; Upload zusätzlich Ausschreibungs-Schreibrecht. Keine automatischen Rollenfreigaben.

- Arbeitsmandant, Ausschreibung und Dokument werden gemeinsam geprüft. Signierte Uploadformulare binden Benutzer, Mandant, Arbeitsbereichsrevision, Ausschreibung und Version.
- Neue Dateien werden unter zufälligem Namen im vorhandenen privaten Dokumentenspeicher geschrieben. Uploadbeleg enthält Mandant, Ausschreibung, Dokument, Benutzer, Request- und Inhaltsprüfsumme. Identische Wiederholungen erzeugen keine Duplikate; abweichende Wiederholung endet mit Konflikt.
- Nur bekannte Dokumentgruppen und serverseitig erkannte Dateitypen; maximal 20 MiB je Datei. Downloads immer als Anhang mit `nosniff`. Verzeichnisausbruch und Symlinks werden abgewiesen. Neue Dateien werden zusätzlich über SHA-256 geprüft; bei bestehenden Dateien ohne Uploadbeleg sind nur Pfadbindung und Größe nachweisbar.
- Freigabe-/Abgabestände erlauben keine Uploads. Scheitert die Speicherung des Belegs, werden Datenbankänderung und unreferenzierte neue Datei zurückgenommen; bei unklarer Commit-Bestätigung bleibt eine eventuell referenzierte Datei erhalten.
- Jeder Upload ist ein eigener Eintrag. Keine automatische Ersetzung oder fachliche Versionsfolge. ZIP-Gruppendownload, Entfernen, Antwortanhänge und weiterführende Freigabe-/Versandabläufe bleiben offen und gesperrt.

Nachweis: erweiterter isolierter MariaDB-Test einschließlich Rechteentzug, fremdem/abweichendem Elternobjekt, Replay, Pfadmanipulation, Symlink, Inhaltsveränderung, Audit-Rollback und Abgabesperre. Browser: echter Multipart-Upload, bytegleicher Download, Replay ohne Duplikat, Mandantengrenze und responsive Dokumentseite; Desktop/Mobil zusätzlich visuell geprüft. Lokale Migration 039, kein Produktionsrollout.


## Ergänzung: ZIP-Gruppendownload (23.09.2026)

Der zuvor offene Gruppendownload ist im lokalen Mandantenpilot jetzt freigegeben. Auf der Dokumentseite erscheint je vorhandener Gruppe eine ZIP-Schaltfläche. Es gelten dieselben aktuellen Ausschreibungs- und Dokumentleserechte wie beim Einzel-Download, ohne feste Rollenfreigaben. Alle Dokumente stammen aus genau einer Ausschreibung und der ausdrücklich gewählten Gruppe.

Die gemeinsame Dateiprüfung kontrolliert Pfadzuordnung, Symlinks, Größe und vorhandene Inhaltsprüfsumme. Fehler führen zum vollständigen Abbruch statt zu unvollständigen Archiven. Dokument-IDs vor den bereinigten Originalnamen verhindern Überschreiben bei Namensgleichheit. Grenzen: 100 Dateien, 32 MiB unkomprimierter Inhalt; Einzellimit weiterhin 20 MiB. ZIP-Ausgabe zusätzlich auf 33 MiB begrenzt. Temporäre ZIP-Dateien werden auch bei Fehlern entfernt; kein öffentlich erreichbarer Archivpfad.

Nachweise: MariaDB-Test prüft entpackte Inhalte, doppelte Namen, Gruppentrennung, fremde Mandanten, Rechtewiderruf und reinen Lesezugriff, leere/ungültige Gruppen, Mengen-/Größenlimits, beschädigte Dateien und Aufräumen. Browser prüft echten ZIP-Download samt Content-Type, Mandantengrenze, ungültiger Gruppe und Desktop-/Mobilansicht. Keine neue Migration. Löschen, fachliche Versionierung, Antwortanhänge sowie Freigabe und Versand bleiben offen.


## Ergänzung: Dokumente entfernen (23.09.2026)

Im lokalen Pilot können ungenutzte, mit dem neuen Uploadbeleg angelegte Dokumente aus der aktiven Ablage entfernt werden. Die Datei und der ursprüngliche Datensatz werden nicht gelöscht. Ein transaktionaler Entfernungsbeleg bindet Mandant, Ausschreibung, Dokument, Benutzer, Formularschlüssel und Dokumentstand. Die Dokumentliste, Einzel-Downloads und ZIP-Gruppen schließen entfernte Einträge aus.

Voraussetzung sind weiterhin Ausschreibungs-Schreibrecht und `tenders.documents` Stufe 3 sowie das bisherige HTTP-Bearbeitungsrecht. Signierter Formularbezug und CSRF sichern den POST; die Arbeitsbereichsrevision verhindert Speichern nach Mandantenwechsel. Gleiche Wiederholung bleibt idempotent, eine andere Ziel-ID mit demselben Schlüssel wird abgewiesen. Versionsvergleich verhindert Entfernen nach zwischenzeitlicher Änderung.

Geschützt bleiben Ergebnis-/Archivdokumente, Quellen aus Antwortanhängen, Dokumentverknüpfungen in Preisabfragen, Nachrichtenanhängen und Notizen sowie Ausschreibungen in Freigabe-/Abgabephasen. Altbestände ohne neuen Uploadbeleg bleiben von diesem Entfernungsablauf ausgeschlossen. Verknüpfungen werden niemals automatisch gelöst. Physische Löschung, Wiederherstellungsoberfläche und fachliche Versionierung sind nicht Bestandteil dieses Pakets.

Nachweis: isolierte MariaDB prüft Rechte, fremde Ausschreibungen, Versionskonflikt, Verwendungen, Auditfehler/Rollback, Replay, Erhalt der Datei sowie Ausschluss aus Einzel-/ZIP-Download. Browser prüft Entfernen, leere aktive Liste, gesperrten Direktdownload, Replay und ungültige Signatur. Lokale Migration 040; keine Produktivbereitstellung.
