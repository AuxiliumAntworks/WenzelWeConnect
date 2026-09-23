# Leads: Fachabläufe und Endabnahme

Stand: 23.09.2026. **Gesamtendabnahme offen.** Die folgenden Nachweise betreffen ausschließlich das isolierte synthetische Testsystem. Keine produktive Bereitstellung, kein Mailversand und keine Microsoft-Synchronisation durchgeführt.

## Lokal umgesetzt und geprüft

| Ablauf | Ergebnis / Nachweis |
| --- | --- |
| Unternehmen auswählen, Lead anlegen | Gemeinsame Unternehmens-Livesuche; Vorgang gehört ausschließlich zum Arbeitsmandanten. MariaDB und echter Browser. |
| Manuelle Arten | Telefonat, Termin, Mail, Anfrage, Kommentar und Vorstellung anlegbar und bearbeitbar; Mail ist hier eine manuelle Dokumentation, kein Versand/Import. MariaDB. |
| Terminplanung | Beginn, Ende, Ort und Wiedervorlage; Termin benötigt Beginn, späteres Ende und Ort. Strenge Datumsprüfung einschließlich ungültiger Kalendertage und nicht existierender Sommerzeit-Uhrzeit. Speicherung als lokale Zeit Europe/Vienna. MariaDB und Browser. |
| Status und Ergebnis | Aktive Status aus bestehendem Statuskatalog. Abschluss setzt completed_at, spätere Bearbeitung erhält den Zeitpunkt; Wiederöffnung löscht ihn. Auch konfigurierter eigener Abschlussstatus geprüft. MariaDB und Browser. |
| Zuständigkeit | Livesuche in aktiven, berechtigten Lead-Lesern des Arbeitsmandanten; keine festen Rollenprivilegien. Erneute Prüfung innerhalb der Schreibtransaktion. MariaDB und Browser-Suche. |
| Kundenkontakt | Livesuche nach Namen, E-Mail, Telefon/Mobilnummer; aktive Kontakte des ausgewählten gemeinsamen Unternehmens. Fremder Kundenkontakt beim Schreiben abgewiesen. MariaDB. |
| Verlaufsnotizen | Neue Notiz zusammen mit Fachdaten und Audit atomar speichern; Wiederholung erzeugt keine zweite Notiz. Gefilterter Verlauf und escaped Darstellung. MariaDB und Browser. |
| Schreibkonflikte und Mandantengrenze | Signierter Formular-/Arbeitsbereichsbezug, Versionskonflikt, Mitgliedschaft/Schreibrechte, abweichende Nutzdaten bei Wiederholung und fremde IDs. Fehler im Audit rollt Fachdaten zurück. MariaDB und Browser. |
| Darstellung | Bestehende wc-Komponenten und gemeinsame Livesuche; Browserprüfungen auf Desktop und 390px Breite. |

Betroffene Implementierung: `TenantLeadWriter`, `TenantLeadWorkflow`, `TenantLeadPeople`, `TenantLeadReader`, Lead-Controller/-Views und `tenant-lead-form.js`. Neuer deklarativer Personen-Suchpfad: `/system/tenant-leads/people-search`. Bestehende Datenbankfelder und `lead_entries` werden verwendet; keine neue Migration erforderlich. Vorausgesetzt wird das bereits installierte vollständige Lead-Schema.

Berechtigung bleibt `customers.edit` plus konfiguriertes Mandantenrecht `leads / Schreiben`; Kandidaten für Zuständigkeit benötigen mindestens `leads / Lesen`. Einzelne Aktionsrechte sind damit noch nicht separat administrierbar.

## Noch nicht abgenommen

- Bestands-, importierte und angebundene Leads: die neue Bearbeitung bleibt auf `source=tenant_manual` ohne Integrations-/Folgekontakt-Metadaten begrenzt.
- Nachträgliche Angebots-/Ausschreibungszuordnung, Adresszuordnung, Potential und Berichtsoptionen im neuen Formular; bestehende Angebotsbindung bleibt unveränderlich.
- Folgekontakte/Folgetermine, Eintragsbearbeitung und Kommentare zu einzelnen Einträgen, Papierkorb/Wiederherstellung.
- Dokumente hochladen, öffnen, herunterladen und entfernen; Lead-PDF mit Anlagen.
- Interner/externer Versand, Benachrichtigungen, Mailimport, Outlook-/Teams-Termine und Teilnehmer; Wiederholungs-/Fehlerfälle externer Integrationen.
- Mandantengefilterter eigenständiger Kalender, Berichte/Exporte und gesonderte Aktionsrechte.
- Gemeinsame abschließende fachliche Abnahme aller Wege und produktive Migration/Bereitstellung.

## Wiederholbare Prüfungen

- `php tests/tenant_customer_leads_mariadb_test.php` – ausschließlich bewachte lokale MariaDB, zufällige Wegwerfdatenbank; schließt `tests/support/tenant_lead_workflow_cases.php` ein.
- `PLAYWRIGHT_CHANNEL=chrome NODE_PATH=/private/tmp/weconnect-ui-tests/node_modules node tests/tenant_lead_write_browser_test.js` – lokaler HTTP-/Browserablauf, temporäre synthetische Daten werden entfernt.
- `php tests/tenant_lead_detail_view_test.php`
- `php tests/tenant_lead_list_view_test.php`
- `php tests/lead_foundation_service_test.php`

Die erfolgreichen Tests sind eine Teilabnahme der oben genannten manuellen Abläufe, keine Freigabe des vollständigen Leadmoduls.
