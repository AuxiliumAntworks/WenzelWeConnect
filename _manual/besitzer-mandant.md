# Angebot: Besitzer nur aus dem Angebotsmandanten (10.11.2026)

## Auftrag und Entscheidungen

Nutzerauftrag 10.11.2026: „Dropdown Besitzer mit Angabe des Mandanten bzw. nur Benutzer des Mandanten zulassen.“
Entscheidungen des Nutzers (10.11.2026):

- Nur filtern; kein Mandantenzusatz je Option. Der Hinweistext unter dem Feld nennt den Mandanten.
- Nur aktive Mitglieder des Angebotsmandanten; globale Sysadmins ohne Mitgliedschaft werden nicht ergänzt.
- Nur der bestehende Wenzel-Pfad. Im Mandantenpfad bleibt das Feld ausgeblendet, der Besitzerwechsel bleibt dort gesperrt.

## Verhalten

- Angebot bearbeiten (`/system/offers/edit`, nur Superadmins): Das Dropdown „Besitzer“ listet aktive Benutzer mit aktiver
  Mitgliedschaft (`user_tenant_memberships.status='active'`) im Mandanten `offers.tenant_id`. Der bisherige Besitzer bleibt
  immer sichtbar, damit unverändertes Speichern den Wert erhält (wie bisher bei inaktiven Besitzern).
- Hinweis: „Nur Superadmins können den Datensatzinhaber ändern. Auswählbar sind aktive Benutzer des Mandanten <Name>.“
- Speichern prüft serverseitig dieselbe Regel (`OfferOwnerCandidates::allows`); sonst Fehler `owner_invalid`
  („… Bitte einen aktiven Benutzer des Mandanten auswählen.“). Audit `offer.owner_changed` unverändert.
- Ohne Mandantenschema bleibt das bisherige Verhalten (alle aktiven Benutzer). Angebot ohne Mandant bei vorhandenem
  Schema: nur der bisherige Besitzer, kein Wechsel (fail closed; produktiv 0 von 945 Angeboten ohne Mandant).

## Produktivstand (lesend, 10.11.2026)

- Angebot WEL26-00830 (id 855) gehört Mandant 1 (Wenzel Logistics GmbH).
- Bisher 27 aktive Benutzer im Dropdown; künftig 23 bei Wenzel-Angeboten, keiner der 4 WeCombi-Benutzer.
- Bei keinem Angebot liegt der Besitzer außerhalb des Angebotsmandanten.
- Abfrage: 2 Abfragen statt 1 beim Laden des Formulars (zusätzlich Mandantenname, nur für Superadmins); Tabellen 28/33 Zeilen.

## Prüfungen

- `php tests/offer_owner_tenant_candidates_test.php` (SQLite: Mandantenfilter, inaktive/gesperrte Mitgliedschaft, fremder
  Mandant, Benutzer ohne Mitgliedschaft, bisheriger Besitzer, Angebot ohne Mandant, Altschema) – grün.
- `offer_owner_change`, `offer_owner_initials`, `legacy_offer_company_tenant_filter`, `offer_contact_optional`, `composer check` – grün.
  `monolith_growth_guard` rot wegen `app/Views/offers/pdf/styles.php` (unabhängig, bekannter Ausgangszustand).
- Abfrage lesend gegen Produktions-MariaDB (Ergebnis 23, EXPLAIN).
- Visuell: Formularabschnitt „Angebot“ mit echtem CSS, Desktop 1400 px und Mobil 390 px, Feldkanten fluchten, kein Überlauf
  (`nachweise/besitzer-mandant-20261110/`). Nicht geprüft: vollständige Seite im Zielsystem nach Upload.

## Upload

Siehe `besitzer-mandant-upload.json`. Keine Migration. Sicherung: `/Users/wernermoritz/WeConnect-Sicherungen/20261110-besitzer-mandant/`.
Abnahme nach Upload: Angebot WEL26-00830 öffnen, Dropdown enthält keine WeCombi-Benutzer, Hinweis nennt „Wenzel Logistics GmbH“.
