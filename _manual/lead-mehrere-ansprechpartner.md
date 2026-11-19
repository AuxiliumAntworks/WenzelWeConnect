# Lead: mehrere Ansprechpartner (16.11.2026)

Nutzerauftrag 16.11.2026: Ein Lead kann mehrere Kunden-Ansprechpartner haben. Gilt für **alle Mandanten** (gemeinsamer Code; Wenzel-Pfad `LeadController` und Mandantenformular `TenantLeadFormController`).

## Entscheidungen (Nutzer, 16.11.2026)

| Punkt | Festlegung |
| --- | --- |
| Datenmodell | Hauptansprechpartner bleibt `leads.customer_contact_id`; weitere in neuer Tabelle `lead_contacts` (Migration 505) |
| Hauptansprechpartner | erster gewählter Kontakt; im Formular per Stern wechselbar; fehlt er, rückt der erste weitere nach |
| Folgefunktionen | Kundenmail, Unternehmenspräsentation, „Angebot anlegen“, Kalender, Lead-PDF und alle automatisch erzeugten Leads nutzen unverändert nur den Hauptansprechpartner |
| Mehrfachauswahl | Lead anlegen/bearbeiten (Wenzel und Mandantenformular), Stammdaten in der Detailansicht |
| Folgelead/Folgetermin | übernimmt alle weiteren Ansprechpartner (nur Kontakte desselben Unternehmens) |
| E-Mail-Zuordnung / Lead aus E-Mail | bleibt Einzelauswahl |
| Lead-Liste `/system/leads` | „Hauptansprechpartner +N“ (Tooltip mit allen Namen); Suche `q` findet Haupt- und weitere Ansprechpartner nach Name und E-Mail |
| Detailansicht | eigener Kontaktblock je Ansprechpartner (Haupt zuerst, Unterzeile „Hauptansprechpartner“); Kopfkachel „Name +N“ |
| Teilnehmer „Kundenkontakte“ | bleiben eine eigene Auswahl (`lead_attendees`) |

## Umsetzung

- `App\Services\LeadContactService`: Formularwerte (max. 20, Merkerfeld `additional_contacts_present`), Normalisierung, Kundenbezugsprüfung (eine Abfrage), Speichern nur bei Änderung mit Audit `lead.contacts.updated` (vorher/nachher), Folgelead-Übernahme, Namen je Liste in einer Abfrage, Suchbedingung. Ohne Tabelle `lead_contacts` bleibt alles wie bisher.
- Formulare ohne Merkerfeld (z. B. während des Deployments offene alte Formulare) lassen weitere Ansprechpartner unverändert.
- Anzeigen lesen nur Kontakte, die zum aktuellen Unternehmen des Leads gehören; Löschen von Lead oder Kontakt entfernt die Zuordnung (FK `ON DELETE CASCADE`).
- Mandantenpfad: `TenantLeadWriter::save(..., $additionalContacts)` prüft innerhalb der Transaktion aktive Kontakte des Unternehmens (`TenantLeadPeople::validateAdditional`); Wiederholschutz enthält die Kontaktliste. `tenant-lead-form.js` wird jetzt mit Inhaltshash ausgeliefert.
- `LeadChangeSnapshotService` berücksichtigt `lead_contacts` (Benachrichtigung des Verantwortlichen bei Änderung).
- Design: bestehende Auswahlkarten (`w-lead-selected-value`, `wc-company-picker__selected`) und `wc-button--ghost wc-button--icon` (44 px) für „Als Hauptansprechpartner festlegen“ und „Entfernen“; keine neuen Styles.

## Migration 505

`_database/migrations/505_lead_additional_contacts.sql`: rein additiv, `CREATE TABLE IF NOT EXISTS`, keine Bestandsdaten verändert, mit altem Code verträglich. Produktiv enthält `schema_migrations` nur 16 Einträge – 505 deshalb einzeln ausführen (kein globales `migrate` ohne Abstimmung).

## Prüfungen (lokal)

- `php tests/lead_additional_contacts_mariadb_test.php` und erweiterter `php tests/tenant_customer_leads_mariadb_test.php`: grün.
- Migration gegen Produktivstruktur von `leads`/`customer_contacts` zweimal, `tools/migrate.php status/--dry-run/migrate` isoliert: grün.
- 71 Lead-/Architekturtests im Vergleich mit dem Ausgangsstand: keine neuen Fehler (10 bereits vorher rot, identische Ausgabe). `composer check` grün.
- Browser (synthetische lokale Instanz, 1440 und 390 px): Wenzel-Formular, Stammdaten, Detail, Liste, Mandantenformular. Nachweise: `nachweise/lead-mehrere-ansprechpartner-20261116/`.

## Offen

- Mandanten-Liste/-Detail (`tenancy/leads.php`, `tenancy/lead-detail.php`, Mandanten 2/3) zeigen bisher keinen Ansprechpartner; ob dort Ansprechpartner angezeigt werden sollen, ist offene Nutzerentscheidung.
- Bestandsabweichung Mandantenformular: Personen-Livesuchen sind bei 390 px rechts abgeschnitten (nicht durch dieses Paket verursacht).
- Upload, Ausführung Migration 505 und produktive Abnahme.

Rücksicherung: `../WeConnect-Sicherungen/20261116-lead-mehrere-ansprechpartner/` (LIESMICH).
