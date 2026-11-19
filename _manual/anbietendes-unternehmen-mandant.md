# Anbietendes Unternehmen je Mandant anlegen (16.11.2026)

## Anlass und Entscheidungen

Die Freigabe des Bereichs „Angebote“ für GlobalMind scheiterte an „Anbietendes Unternehmen für den Mandanten“. Es gab keine
Oberfläche, um ein Unternehmen einem Mandanten zuzuordnen. Die frühere Firmenpflege unter Nummernkreise speichert keine Firmen
mehr. Die WeCombi-Zuordnung stammt aus Migration 350.

Nutzerentscheidungen 16.11.2026:

- Dauerhafte Einstellung statt einmaliger Migration.
- Ort: Mandanten → Firmendaten (`/system/settings/tenant-company-contact`), am Ende der Section „Signaturdaten je anbietendem Unternehmen“.
- Nur Eigentum: Das neue Unternehmen gehört genau einem Mandanten. Keine Mitnutzung, kein Entfernen, Umhängen oder Umbenennen.
- Gilt für alle Mandanten, ohne mandantenspezifische Logik.
- Leistungsumfang wählbar (Alle außer Intermodal / Nur Intermodal); Entwurf mit Auswahl freigegeben.
- GlobalMind erhält ein neues Unternehmen; Name und Präfix trägt der Nutzer selbst ein.

## Verhalten

- Neuer Bereich „Neues anbietendes Unternehmen“ mit Firmenname, Präfix und Leistungsumfang. Ohne zugeordnetes Unternehmen
  zeigt die Section zusätzlich „Diesem Mandanten ist noch kein anbietendes Unternehmen zugeordnet.“
- Angelegt wird mit dem bestehenden Button „Firmendaten speichern“, in derselben Transaktion und mit demselben Protokoll
  (`tenant_company_contact_audit`, Vorher/Nachher). Leerer Name und leeres Präfix: nichts wird angelegt.
- Geschrieben werden: `offer_companies` (aktiv, nicht Standard, Sortierung 100), `tenant_offer_resources` (Eigentum des Mandanten)
  und `tenant_company_identity_assignments`. Das Unternehmen erscheint danach als eigene Signaturkarte. Die Freigabe „Angebote“ wertet
  den Prüfpunkt „Anbietendes Unternehmen für den Mandanten“ dann als erfüllt. Im Wenzel-Weg wird es nicht angeboten (Unternehmen eines anderen Mandanten).
- Präfix: Großbuchstaben A–Z, Ziffern, „-“, „_“, höchstens 20 Zeichen, eindeutig über alle Mandanten (Eingabe wird in Großbuchstaben umgewandelt).
- Pflichtfeldfehler nach globalem Muster: Ist ein Name eingetragen, ist das Präfix Pflicht, und umgekehrt. Ein vergebenes Präfix
  wird vor dem Absenden am Feld angezeigt (rot, `aria-invalid`, Meldung, Sprung und Fokus). Serverseitig wird erneut geprüft.
  Bei einem Serverfehler bleibt die Seite mit HTTP 422 stehen: Feld markiert, Texteingaben erhalten. Nicht wiederhergestellt werden
  dann Dateiauswahl und Änderungen an Grafiken bzw. „bis auf Widerruf“.
- Zugriff wie bisher: aktive globale Sysadmins und Administratoren der Mandantenpflege, gesperrt im Ansichtswechsel. Keine Migration.

## Dateien

`app/Tenancy/TenantCompanyContacts.php`, `app/Http/Controller/TenantCompanyContactController.php`, `app/Views/settings/company-contact.php`,
neu `app/Tenancy/TenantCompanyFieldError.php` und `public/assets/admin/tenant-new-company.js` (Inhaltsversion über `hash_file`).
Tests: `tests/tenant_offer_company_create_mariadb_test.php`, `tests/tenant_new_company_browser_test.js` mit `tests/support/tenant_new_company_page.php`.

## Prüfungen (lokal)

- `tenant_offer_company_create_mariadb_test`: Validierung je Feld, fehlende Berechtigung, veraltetes Formular, Audit-Rollback,
  Eigentum und Identität, Mandantentrennung, Wenzel-Weg, AuditedPDO. Mutationsprobe (Eigentum weggelassen) wird erkannt.
- Regression grün: `tenant_company_contacts_mariadb`, `tenant_company_graphics_mariadb`, `offer_validity_revocation(_mariadb)`, `composer check`.
- Browser 1440 und 390 px: Hinweis, fluchtende Feldpaare, Fehler am Feld, vergebenes Präfix, Absenden, serverseitiger Fehler, Mandant
  mit Unternehmen, keine horizontale Überlaufbreite. Nachweise unter `_manual/nachweise/anbietendes-unternehmen-mandant-20261116/`.
- Vorher und nachher rot (nicht durch diese Änderung): `tenant_company_contacts_browser_test` (Testseite lädt keine Länderauswahl),
  `global_variables_tenant_catalog_test` (Zeile 28).
- Nicht geprüft: Darstellung im echten Layout (Seitenkopf mit Rücksprung, Mandantenleiste) auf dem Zielsystem; Kopfbereich und
  Rücksprung wurden nicht verändert.

## Offen

- Upload und produktive Abnahme: GlobalMind-Unternehmen anlegen, danach Bereich „Angebote“ unter Mandantenfreigaben freigeben.
- Ein Briefpapier je Unternehmen lässt sich nicht pflegen. Der Mandantenweg verwendet zuerst das Briefpapier der Angebotsvorlage.
