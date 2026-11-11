# Ansprechpartner-Kategorie „Lagerverwaltung“ (10.11.2026)

Nutzerauftrag 10.11.2026: Im Baustein Ansprechpartner gibt es eine neue Kategorie „Lagerverwaltung“, wie Innendienst, Kundenbetreuer und Disponent. Die zugeordneten Ansprechpartner werden im PDF ausgegeben.

## Entscheidungen (Nutzer, 10.11.2026)

| Punkt | Entscheidung |
| --- | --- |
| Stammdaten | Neue Rolle „Lagerverwaltung“ (Code `warehouse`) im Feld „Rolle“ der Ansprechpartner-Einstellungen. Eine Person hat genau eine Rolle. Die inaktive Rolle „Disposition Lagerlogistik“ bleibt unverändert. |
| Auswahl im Angebot | Eigener Abschnitt „Lagerverwaltung“ unter „Disponenten“ mit Livesuche und Mehrfachauswahl, optional. Bereichsleitung und Auftragsmail werden **nicht** aus der Lagerverwaltung abgeleitet, das bleibt bei den Disponenten. |
| PDF-Reihenfolge | Bereichsleitung → Kundenbetreuer → Innendienst → Disposition → **Lagerverwaltung**. Ist eine Person mehrfach zugeordnet, erscheint sie nur unter ihrer höheren Funktion. |
| Zusatz | PDF-Schalter „Lagerverwaltung“ unter „Ansprechpartner im PDF“, standardmäßig an. Nicht gewählt: Vorauswahl je PDF-Vorlage, Karte auf der Angebotsseite, Ausgabe bei reinen Tagespreisangeboten. Dort entfällt die Lagerverwaltung im PDF wie die Disposition. |

Folgeverhalten wie beim Disponenten: Beim Anlegen einer **Version** wird die ausdrücklich gewählte Lagerverwaltung übernommen. Beim Kopieren nicht. Der Mandantenpfad kopiert alle Zuordnungen wie bisher.

## Umsetzung

- Migration `499_offer_contact_warehouse_role.sql`: hängt den ENUM-Wert `warehouse` an `offer_contact_assignments.assignment_role` an. Das ist auf MariaDB 10.11 nachweislich `ALGORITHM=INSTANT`, also ohne Tabellenkopie. Danach legt sie die Rolle „Lagerverwaltung“ an (`INSERT IGNORE`, Sortierung 60). Bestandszeilen bleiben unverändert, auch Zeilen mit leerem ENUM-Wert.
- Freischaltung: `OfferContactRoleService::warehouseReady()` (aktive Rolle `warehouse`). Ohne Migration erscheinen weder Abschnitt noch PDF-Schalter, es wird nichts gespeichert, und der bisherige Ablauf bleibt unverändert. Zusätzlich verwirft `saveAssignments()` Rollen, die die Spalte nicht kennt.
- Formular: `OfferFormDataService` (Wenzel- und Mandantenpfad; im Mandantenpfad nur freigegebene interne Kontakte), Ansicht `offers/contact/internal-choices.php` (volle Breite wie „Disponenten“, gemeinsame Livesuche `company-picker.js`) und `offers/contact/pdf-controls.php`.
- Speichern: `OfferContactAssignmentService` (POST, Neuladen, Löschen und Neuanlegen inklusive `warehouse`, Tagespreis-Vorbelegung erhält Lagerverwaltung), `OfferContactPdfService` (Schalter), `OfferCreationTemplatePostback` und `MailOfferController` (Postback).
- PDF: `OfferContactDataService::groupPersons()` mit Gruppe „Lagerverwaltung“ (Sortierung 50), Wenzel-Pfad `personsForPdf()`, Mandantenpfad über `OfferContactPdfService::LABELS`.
- Version: `OfferDispatcherCloneService` übernimmt `dispatcher` und `warehouse`.
- Schutz des bestehenden Laufzeit-Reparaturpfads: `OfferContactSchemaService::ensureAssignments()` entfernt `warehouse` nicht mehr.

Unverändert: Angebotslisten (Spalten Inh./KB/D), Angebotsansicht, Filter, PDF-Vorlagen-Einstellungen, Bereichsleitungs- und Auftragsmail-Ableitung, Rechte.

## Betrieb

1. Dateien laut `ansprechpartner-lagerverwaltung-upload.json` hochladen. Danach `php tools/migrate.php migrate --dry-run`, dann `php tools/migrate.php migrate` ausführen (Migration 499).
2. In den Ansprechpartner-Einstellungen bei den betreffenden Personen die Rolle „Lagerverwaltung“ wählen.
3. Im Angebot unter „Interne Ansprechpartner“ → „Lagerverwaltung“ auswählen.

Rückweg: Dateien aus `../WeConnect-Sicherungen/20261110-ansprechpartner-lagerverwaltung/` zurückspielen (siehe LIESMICH dort). Die Datenbank braucht keinen Rückbau. Zum Ausblenden die Rolle „Lagerverwaltung“ deaktivieren.

## Nachweise (lokal, `_manual/nachweise/ansprechpartner-lagerverwaltung-20261110/`)

- `tests/offer_contact_warehouse_role_mariadb_test.php` (isolierte MariaDB 10.11): Migration doppelt ausgeführt, Bestandszeilen unverändert, inaktiv vor der Migration, Optionen und Validierung, Speichern/Neuladen/erneutes Speichern, PDF-Reihenfolge, Mehrfachrolle, PDF-Schalter, Tagespreisregel, Versionskopie, Formularschalter. Gegenprobe gegen den alten Code: rot.
- `migration-runner.txt`: `MigrationRunner` mit Dry-Run, Ausführung, zweitem Lauf (0 offen), direkter Wiederholung und 3000 Bestandszeilen; INSTANT nachgewiesen.
- `tests/offer_contact_warehouse_browser_test.js` mit Screenshots `lagerverwaltung-*-1400.png` und `-390.png`: Reihenfolge, Breite und Flucht unter „Disponenten“, leer, befüllt und lange Namen, Livesuche, Mehrfachauswahl, Entfernen, Speichern und Neuladen, keine horizontale Scrollleiste.
- `kontaktbaustein.pdf` und `-1.png`: echte mPDF-Ausgabe des Kontaktbausteins.
- `regression-vorher-nachher.txt`: 45 betroffene Bestandstests, Status vorher und nachher identisch. Die roten Tests sind schon in der Basis rot (fehlende Testinstanzen bzw. bekannte Basisfehler).

Serverstand (lesend, 10.11.2026 15:21 UTC): Die Wirkung von Migration 499 war etwa eine Minute nach der Übernahme in den Projektordner produktiv vorhanden (Rolle `warehouse`, ENUM erweitert), ohne Upload oder Ausführung durch den Agenten. Die Migrationsdatei und alle PHP-Dateien waren dagegen noch im alten Stand. Der alte Code ist damit verträglich: Die Rolle ist im Feld „Rolle“ schon auswählbar, im Angebot hat sie keine Wirkung. Die Ursache ist ungeklärt.

Offen: Upload der Dateien, `php tools/migrate.php migrate` (Protokolleintrag; die Migration ist wiederholbar) und die Prüfung im Zielsystem (Formular nach normalem Neuladen, erzeugtes PDF).

## Nachtrag 10.11.2026: Gruppierung nach dem Bereich der Abteilung

Rückmeldung zu Angebot 658: Martina Zwath wurde nicht unter „Lagerlogistik“ angedruckt. Ursache, mit Produktivdaten lesend belegt: Am Kontakt war noch der alte eigene Bereich „Stückgut“ gespeichert (`area_id=1`). Der Editor zeigt dagegen den „Bereich der Abteilung“ (Lagerlogistik → Lagerlogistik) und lässt das alte Feld nicht mehr bearbeiten. Der Kontaktbaustein gruppierte die Lagerverwaltung nach dem alten Feld, also unter „Stückgut“. Ales Podgorelec hat keinen eigenen Bereich und landete unter einer zweiten Überschrift „Lagerlogistik“, die aus der Abteilung kam.

Korrektur in `OfferContactDepartmentService::contextualRows()`: Zuordnungen der Lagerverwaltung erhalten Abteilung und Bereich aus der Hauptabteilung des Kontakts. Disponenten und Innendienst werden schon bisher über ihre Zuordnungsabteilung gruppiert. Existiert die Abteilung nicht mehr, bleibt die bisherige Ausgabe. Andere Rollen, Daten und historische PDFs bleiben unverändert. Die Nachstellung mit den Produktivdaten von Angebot 658 ergibt danach eine gemeinsame Überschrift „Lagerlogistik“ mit Kundenbetreuer Michael Pink und Lagerverwaltung Martina Zwath und Ales Podgorelec. Der Test `offer_contact_warehouse_role_mariadb_test.php`, Abschnitt 10, ist grün; die Gegenprobe gegen den Stand ohne Korrektur ist rot. Upload: `app/Services/OfferContactDepartmentService.php`, keine Migration.

Bekannt, nicht geändert: In der Auswahlliste des Formulars zeigt die Zusatzzeile einer Person weiterhin den gespeicherten eigenen Bereich, z. B. „Lagerlogistik · Stückgut“.
