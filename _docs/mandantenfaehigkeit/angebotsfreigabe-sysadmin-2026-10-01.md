# Sysadmin-Entscheidung bei Angebotsfreigaben – 01.10.2026

**Nutzerentscheidung bestätigt:** „Sysadmin darf alles.“ Für die zuvor gestellte konkrete Frage bedeutet dies: Ein aktiver globaler Sysadmin darf offene Angebotsfreigaben ohne eigene Prüfer-/Kontaktzuordnung und ohne Mandantenmitgliedschaft unmittelbar abschließen, unabhängig von „1 von X“ oder „X von X“. Sofortfreigabe und Ablehnung gelten für den Sysadmin. Superadmin und andere Rollen erhalten daraus keine zusätzlichen Rechte. Die verbindliche Ausnahme ist in `AGENTS.md`, Abschnitt „Globale Sysadmin-Berechtigung“, ergänzt. Keine weitere Rückfrage hierzu offen.

## Umsetzung und Status

**Lokal isoliert umgesetzt und getestet; nicht bereitgestellt oder aktiviert.** Einzige Laufzeitänderung dieses Teilpakets: `app/Tenancy/TenantOfferApproval.php`. Arbeitskopie `/private/tmp/weconnect-offer-approval-read-f8nqz1qr`; Teilpaket im Unterordner `sysadmin-approval`. Vorige Listen-/Lesepakete bleiben gesondert erhalten.

Die bestehende Entscheidungstransaktion prüft die globale Berechtigung über `SysadminAccess::allows(..., true)` erneut mit Sperre. Sysadmin benötigt keine Hilfsmitgliedschaft, kein Einzelrecht und keinen zugeordneten Prüferkontakt. Falls eine eigene offene Prüferzeile existiert, wird nur diese als eigene Entscheidung geschrieben; andere offene Prüfungen werden „nicht mehr erforderlich“. Ohne eigene Zeile wird keine künstliche Person oder fremde Zustimmung angelegt. Angebotsentscheidung und Audit nennen den tatsächlichen Benutzer; `decision_authority=global_sysadmin` kennzeichnet den Eingriff. Reguläre Entscheidungen werden als `assigned_approver` protokolliert und folgen weiterhin der bestehenden Regel.

Anmeldung, gewählte Rollenansicht/Impersonation, technische Freigaben, passender Mandant/Datensatz, offene Freigabe, aktuelle Inhaltsversion, gültige Regel, PDF-/Inhaltsintegrität, Wiederholschutz und atomare Protokollierung bleiben wirksam. Keine historische Freigabe, kein Archiv und kein gespeicherter Preis verändert. Keine UI-, Layout-, CSS- oder Routenänderung in diesem Paket.

## Prüfungen

Vollständige `tests/tenant_offer_workflow_mariadb_test.php` gegen die geschützte synthetische MariaDB bestanden, einschließlich aller bestehenden Angebots-, PDF-, Archiv-, Versand- und Kundenlinkfälle. Neue Fälle prüfen:

- Globale Sysadmin-Freigabe ohne Mitgliedschaft, Kontakt und Prüferzuordnung in beiden Modi; sofortige Ablehnung; tatsächlichen Akteur, Auditkennzeichnung und keine fingierten Zustimmungen.
- Eigene vorhandene Prüferzeile, persönliche Verweigerung, normaler Superadmin ohne Sonderrecht, gesperrtes Konto, entzogene globale Rolle, technische Gates und falsche/verborgene Angebote.
- Veraltete Formulardaten sowie erzwungenen Auditfehler: keine Teiländerungen; reguläre Regeln und andere Rollen bleiben wirksam.
- Echter Workflow mit synthetischen PDF-Bytes und ausschließlich In-Memory-Mailtransport: unverändertes Freigabe-PDF, Ablehnung veränderter Inhalte, vollständiger Rollback von Entscheidung/Archiv/Benachrichtigungsaufträgen, reguläre Benachrichtigungsplanung und keine doppelten Folgen bei Wiederholung.

Die alte Testfixture lud zunächst historische Akteurs-Fremdschlüssel. Für den Sysadmin-Gesamtweg wird die vorhandene, produktiv bereits bestätigte Migration 366 in der isolierten Testdatenbank angewendet. Die unveränderte Migration 369 wurde ebenfalls in die Testkopie übernommen, weil sie für bestehende Regressionen erforderlich ist. Keine neue Produktivmigration. Eine anfängliche Test-Archivabfrage wurde in den vom Dienst geforderten Transaktionskontext gesetzt. Abschließender Gesamtprüflauf: Exit 0. Simulierte Fehler-/Ungewissheitsmeldungen der Bestandstests sind erwartete Negativfälle; kein echter Versand. Syntax aller fünf Paketdateien bestanden.

## Grenzen / weitere Anbindung

Das bestätigt den Entscheidungsdienst und seinen Archiv-/Benachrichtigungsworkflow. Die vollständige bestehende Freigabeoberfläche, konsistente HTTP-Leserechte und Angebotsdetails sind weiterhin separat anzubinden und abzunehmen. Die reduzierte Pilotoberfläche bleibt aus; kein produktiver Freigabe- oder Versandtest und keine produktive Laufzeitänderung. Die bisher als offen geführte Sysadmin-Entscheidung ist abgeschlossen.

## Paket / Rückweg

`sysadmin-approval-reviewed.zip` enthält eine Laufzeitdatei und vier Testdateien, ergänzt um Baselines, Manifest und Patch. Vor späterer Übernahme aktuellen Projekt-/Serverstand abgleichen. Für die globale Benachrichtigungsakteursbindung ist der bereits dokumentierte Schema-Stand Voraussetzung. Aktuell liegt nichts davon im uploadfähigen Laufzeitordner. Rückweg: isolierte Änderungen verwerfen; keine Datenbank zurückspielen. Eine spätere Rücknahme darf bereits protokollierte Sysadmin-Entscheidungen, Archive und Nachrichten nicht rückgängig machen oder erneut auslösen.

Paket-SHA-256: `f7e1456a58d58b4c4a20a3a1d335be814dc2d761c75b1ed46261177a5bae4184`.
