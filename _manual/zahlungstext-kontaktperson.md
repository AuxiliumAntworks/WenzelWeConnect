# Zusatztext Zahlungsbedingungen je Mandant und „Kontaktperson für dieses Angebot“ (25.11.2026)

Status: hochgeladen, Migrationen 547/548 ausgeführt (Ist-Prüfung 25.11.2026); PDF-Ausgabe produktiv nicht abgenommen.

## Auftrag und Entscheidungen (Nutzer 25.11.2026)

1. Zahlungsbedingungen in der Einleitung: vordefinierter Text je Mandant, Beispiel WeCombi
   „Rechnungsversand: ausschließlich elektronisch per Mail“.
   - Pflege bei Zahlungsziel und Fakturenlauf: Grundeinstellungen → Unternehmen (`/system/settings/customer-defaults`).
   - Alle Mandanten bekommen das Feld, nur WeCombi ist vorbelegt (per Migration 547). Kein Grundwert.
   - Der Text gilt immer je Mandant, unabhängig von „Grundwert verwenden / Eigene Werte“. WeCombi erbt
     Zahlungsziel/Fakturenlauf weiter vom Grundwert.
   - Ausgabe: zusätzliche Zeile unter „Fakturenlauf“ im Block „Zahlungsbedingungen:“ rechts neben der Gültigkeit
     (nur Jahresofferte mit „Rechts neben Gültigkeit“; produktiv bei allen drei Jahresofferten so eingestellt).
   - Einzeiliges Feld (max. 255 Zeichen, kein Zeilenumbruch); leer = keine Zusatzzeile.
2. „Zuständige Kontaktperson für dieses Angebot“ → „Kontaktperson für dieses Angebot“, alle Mandanten, an beiden Stellen:
   - feste Überschrift in der Einleitung der Jahresofferte (`OfferPdfIntroContacts`),
   - Vorlagenwert „Innendienst-Bezeichnung im Ansprechpartner-Baustein“ (Migration 548; nur wo exakt der alte Text steht,
     produktiv Vorlagen 2, 6, 9).

## Technik

- `tenant_customer_defaults.intro_payment_note` (Migration 547). `TenantCustomerDefaults` liest/speichert (Revision, Audit,
  aktuelle Mandantenberechtigung in der Schreibtransaktion wie bisher). Formulare ohne Feld (alter Stand) lassen den Text unverändert.
- Mandanten-PDF: Text wird beim Erfassen des PDF-Stands mit den Zahlungsbedingungen festgehalten (`TenantOfferPdfPaymentTerms`);
  bereits erfasste Stände/versendete PDFs bleiben ohne Zusatzzeile. Wenzel-Pfad liest beim Erzeugen eine Abfrage (Angebot → Mandant).
- Performance: eine zusätzliche Primärschlüsselabfrage je Wenzel-Jahresofferte-PDF; im Mandantenpfad keine (selbe `load()`-Abfrage).

## Prüfungen (lokal, Arbeitskopie, isolierte MariaDB 10.11)

- Neu `tests/tenant_intro_payment_note_mariadb_test.php` (Laufzeit über `WC_TEST_MARIADB_RUNTIME`): Migration 547/548 je zweifach,
  Bestandszeilen unverändert, WeCombi-Vorbelegung mit Vererbung, kein Überschreiben eigener Texte, Speichern/Validierung/Konflikt/
  Berechtigung/Audit, Live- und erfasster Pfad, alte Stände ohne Zeile, feste Überschrift.
- Angepasst (neue Überschrift): `annual_intro_contacts_pdf_test.php`, `annual_intro_revision_pdf_test.php`,
  `offer_contact_function_pdf_render_test.php` – grün. Vorher/Nachher-Vergleich weiterer 13 bzw. 4 MariaDB-Tests: identisch;
  bereits im Ausgangsstand rot: `tenant_offer_pdf_payment_terms_test`, `annual_offer_processor_label_test`, `monolith_growth_guard_test`,
  `router_declarative_permissions_test`, `tenant_route_policy_test`, `tenant_customer_payment_mariadb_test`.
- PDF visuell (mPDF-Mandantenpfad und nativer Pfad, kurzer und 255-Zeichen-Text) und Formular Desktop 1280/Mobil 390 (leer, befüllt,
  Grundwert/Eigene Werte) in einer Testhülle mit echten Stylesheets geprüft. Nicht geprüft: ausgelieferte Seite im Zielsystem,
  `tests/annual_intro_revision_geometry_test.py` (prüft alte Nachweis-PDFs, enthält noch den alten Text).

## Upload / Aktivierung

Siehe `zahlungstext-kontaktperson-upload.json`. Reihenfolge: erst Migration 547 und 548 **einzeln** ausführen (Inhalt der Dateien,
nicht `migrate.php migrate`), dann die sechs Dateien hochladen. Der Code läuft auch vor Migration 547 (Feld ausgeblendet).
Sicherung: `../WeConnect-Sicherungen/20261125-zahlungstext-kontaktperson/` (Dateien hashgleich Server, Vorlagen- und Defaultszeilen vorher).
