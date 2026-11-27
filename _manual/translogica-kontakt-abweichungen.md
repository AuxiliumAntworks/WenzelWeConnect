# Translogica: TL korrigiert Unternehmen immer, Kontakt-Abweichungen mit „Übernehmen / Ablehnen“, Feldsperre (20.11.2026)

Nutzeraufträge vom 20.11.2026:
- „Unternehmen sollen immer von TL korrigiert werden. Ansprechpartner: Abweichung von TL in ein Info-Feld im Ansprechpartner schreiben mit manueller Korrekturmöglichkeit > Button ‚Übernehmen / Ablehnen‘“
- „Die Felder, die mit TL synchronisiert werden, als deaktiviert in WeConnect formatieren, nur bei verknüpften Unternehmen“

Alle Mandanten, gemeinsamer Code.

## Entscheidungen (Nutzer 20.11.2026)

- **Unternehmen:**
  - Translogica überschreibt Unternehmen, Niederlassungen und Zahlungsziel/Skonto immer, auch wenn das Feld seit dem Vergleich in WeConnect geändert wurde.
  - Der bisherige Hinweis „… wurde inzwischen geändert und bleibt“ entfällt. Die UID ändert der Import weiterhin nie.
- **Ansprechpartner:**
  - Leere Felder werden weiter automatisch gefüllt.
  - Jede Abweichung eines belegten Felds kommt mit WeConnect- und TL-Wert in das Info-Feld: Anrede, Titel, Vor- und Nachname, Abteilung, Sprache, Niederlassung, E-Mail, Telefon, Mobil, Privattelefon.
  - Das ersetzt die bisherige Ablage in Telefon 2 / E-Mail 2 bzw. als Notizzeile. Bereits so geschriebene Bestandsdaten bleiben unverändert.
- **„Ablehnen“** gilt, bis sich der TL-Wert ändert; dann erscheint die Abweichung wieder.
- **Darstellung (freigegeben):**
  - Karte „Abweichungen aus Translogica“ auf der Bearbeiten-Seite des Ansprechpartners, oberhalb von „Person“, nur bei offenen Abweichungen.
  - Badge „TL-Abweichung“ neben dem Namen in der Ansprechpartnerliste des Unternehmens.
- **Rechte:** Berechtigt ist, wer den Ansprechpartner bearbeiten darf (Route `customers.edit` + Kundenaktion im Mandanten).
  - Sichtbar sind die Abweichungen des aktuellen Mandanten, auf dem Bestandsweg die des Grundmandanten.
  - Aktive globale Sysadmins sehen alle Mandanten. Die Sysadmin-Prüfung wird beim Speichern in der Transaktion wiederholt.
- **Feldsperre:**
  - Gilt bei verknüpften Unternehmen, also mit aktiver TL-Nummer in irgendeinem Mandanten.
  - Im Unternehmensformular deaktiviert, mit Hinweis „aus Translogica“: Kundenbezeichnung, Ergänzender Firmenname, Straße, PLZ, Ort, Land. Der TL-Matchcode war schon nur lesbar.
  - Zahlungsziel und Skontostaffel sind nur im Mandanten mit TL-Nummer gesperrt; der Mandantenreiter schaltet die Sperre mit um. Fakturenlauf, Rechtlicher Name, UID und alle übrigen Felder bleiben bearbeitbar.
  - Gilt für alle Benutzer einschließlich Sysadmins. Der Server übernimmt die gespeicherten Werte unverändert, auch bei manipulierten Anfragen.
  - Niederlassungen und Ansprechpartner sind nicht gesperrt.

## Bedienung

- **Ansprechpartner bearbeiten:**
  - Die Karte zeigt je Abweichung Feld, WeConnect-Wert, Translogica-Wert mit Mandant und TL-Nummer sowie „Übernehmen“ und „Ablehnen“.
  - Nach der Aktion lädt die Seite neu und meldet das Ergebnis.
  - Sind im Formular ungespeicherte Eingaben vorhanden, fragt die Seite vorher nach.
  - „Übernehmen“ schreibt in den Ansprechpartner, ins Stammdatenprotokoll, ins Audit-Log (`customer_contact.translogica_difference_accepted`/`_rejected`) und stößt die Adressbuch-Synchronisierung an wie beim Speichern.
- **Import-Ergebnis:** neue Aktion „Abweichung zur Prüfung beim Ansprechpartner …“.
- **Testlauf (Detailzeile Ansprechpartner):** „Abweichung zur Prüfung (Übernehmen / Ablehnen)“ statt „in Notiz“.

## Technik

- **Migration 529** `customer_contact_tl_differences`:
  - je Ansprechpartner, Mandant und Feld eine Zeile mit WeConnect- und TL-Wert und Status `open`/`accepted`/`rejected`/`resolved`
  - Fremdschlüssel auf `customer_contacts` mit `ON DELETE CASCADE`
  - nur neue Tabelle, keine Bestandsdaten
- `TranslogicaContactFill::plan()` liefert `differences` statt `notes`.
- `TranslogicaImportWriter`:
  - Die Schutzprüfung „seit dem Vergleich geändert“ entfällt für Unternehmen, Niederlassungen und Zahlungsziel.
  - `recordDifferences()`: neu → offen; neuer Wert → wieder offen; abgelehnt mit gleichem TL-Wert → bleibt; nicht mehr bestehend → erledigt. Alles im Importprotokoll und damit zurücknehmbar.
- `TranslogicaContactDifferences`: Sicht, offene Abweichungen (nur solange der WeConnect-Wert noch abweicht), Badge-Zähler, Übernehmen/Ablehnen mit Zeilensperre.
- `TranslogicaFieldLock` (Verknüpfung, Mandanten mit TL-Nummer); `CustomerFormService` erzwingt die Sperre; Views `customers/form.php`, `finance.php`, `customer-payment-terms.js`.
- Neue Route `POST /system/customer-contact/tl-difference` (`customers.edit`, Mandantenpfad). Assets `customer-contact-tl-differences.css/.js` mit Inhalts-Hash.

## Prüfung (lokal)

- `tests/translogica_contact_differences_mariadb_test.php` (neu, isolierte MariaDB, produktive Struktur):
  - TL korrigiert Straße und Zahlungsziel trotz Änderung nach dem Vergleich
  - Abweichungen offen, keine Doppelung
  - Sicht je Mandant; fremder Mandant, falsches Unternehmen und Alle-Sicht ohne Sysadmin werden abgewiesen
  - Ablehnen, doppelte Entscheidung, Übernehmen mit Stammdatenprotokoll
  - Wiederöffnen bei neuem TL-Wert, Erledigen
  - Rücknahme mit Vorwerten; entschiedene Abweichungen bleiben und werden gemeldet
  - Feldsperre-Logik
  - Gegenprobe: Mit dem alten Writer schlägt der Test fehl.
- `tenant_customer_payment_form_test.php` erweitert (echtes Formular-Speichern):
  - Stammdaten und Zahlungsziel/Skonto bleiben bei manipulierter Anfrage unverändert, der Fakturenlauf bleibt änderbar.
  - Ein anderer Mandant ohne TL-Nummer bleibt bearbeitbar.
  - Ohne aktive TL-Nummer ist das Formular wieder frei.
- Angepasst und grün: `translogica_import_mariadb_test`, `customer_contact_additional_fields_test`, `translogica_sync_comparison_test`, `translogica_vies_spelling_rule_test`; dazu weitere Translogica-, Kunden- und Zahlungsziel-Tests, `composer check`.
- Rot schon im Ausgangsstand, mit gleichen Meldungen: `router_declarative_permissions_test`, `monolith_growth_guard_test`, `customer_form_new_structure_test`, `customer_show_new_structure_test` u. a.
- Migration 529 auf der isolierten MariaDB doppelt ausgeführt; `migrate.php migrate --dry-run` listet sie.
- **Sichtprüfung** gerenderter Views (synthetische Daten), 320–1440 px:
  - Karte, Buttons 44 px, kein Überlauf, keine JS-Fehler
  - Rückfrage bei ungespeicherten Eingaben, Absenden an die neue Route
  - Formular: gesperrte Felder und Hinweise, Mandantenreiter schaltet die Sperre
  - Badge
- **Nicht geprüft:**
  - Zielsystem
  - Lauf gegen echte Daten
  - Unternehmensseite als Ganzes im Browser (Badge nur als Listenzeile gerendert)

## Hinweise und offene Punkte

- **Monatliche VIES-Prüfung:** „VIES-Adresse übernehmen“ (`MonthlyVatCheckService`) kann die Hauptadresse weiterhin ändern; nicht Teil dieses Auftrags. Entscheidung offen, ob diese Aktion bei verknüpften Unternehmen gesperrt werden soll.
- **TL-Nummer:** Wer die TL-Nummer im Formular ändern darf, kann sie leeren; danach ist das Unternehmen nicht mehr verknüpft. Das ist bestehendes Verhalten.
- **Rücksprung auf der Ansprechpartner-Seite:** Sie nutzt den bestehenden Button „Zum Unternehmen“ im Kontextbereich statt `page_back_action()`. Das ist eine bestehende Abweichung, unverändert gelassen.

## Upload

Siehe `translogica-kontakt-abweichungen-upload.json`:
1. Migration 529 einzeln ausführen.
2. Danach die 18 Code- und Asset-Dateien hochladen.

## Sicherung

`../WeConnect-Sicherungen/20261120-translogica-kontakt-abweichungen/`: überschriebene Dateien, Serverstand = lokaler Stand laut Hashabgleich.
