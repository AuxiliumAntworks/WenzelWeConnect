# Versandbestätigung für Ausschreibungen (30.11.2026)

Nutzerauftrag 30.11.2026: Bestätigungsdokument (PDF mit Briefpapier) für den Versand von Ausschreibungen in Schritt 7 „Abgabe“.

## Entscheidungen (Nutzer, 30.11.2026)
- Alle Mandanten; Briefpapier je Mandant aus dem Mandanten-Design. Nachtrag 30.11.2026: statt Angebotsbriefpapier („ANGEBOT“) das Kundendokument-Briefpapier auf Seite 1 und die Kundendokument-Folgeseite ab Seite 2, Ränder wie bei Briefen (Design → Kundendokument). Seite 1 beginnt auf Höhe des Folgeseiten-Rands; Titel und QR stehen links neben dem Absenderblock (Variante B). Fehlt das Kundendokument-Briefpapier, PDF mit Logo und Firmenkopf.
- Automatisch bei erfolgreichem Versand erzeugen und unveränderlich archivieren; Download im Versandverlauf. Nicht an die Kundenmail anhängen.
- „Bearbeiter“ = Versender (bei manueller Abgabe: wer die Abgabe dokumentiert hat).
- Inhalt: Kunde, Ansprechpartner, E-Mail, Bearbeiter, Dokumentliste, QR-Code zur Ausschreibung in WeConnect; dazu Ausschreibungsdaten (Nr., Titel, Frist), Versanddaten (Zeitpunkt, Betreff, Versandnummer, Absenderpostfach), Dokumentdetails (Größe, SHA-256), Downloadlink-Gültigkeit.
- Altversände (z. B. #327): Button „Versandbestätigung erzeugen“, einmalig, Vermerk „nachträglich erstellt“.
- Fehler bei der PDF-Erzeugung: Versand bleibt gültig, Nachholen per Button.
- Manuell erfasste Abgaben (Portal/Sonstiges) erhalten ebenfalls eine Bestätigung, gekennzeichnet „Manuell erfasste Abgabe“.

## Datenherkunft
- WeConnect-Versand: `tenant_tender_deliveries` (Status `sent`). Die Dokumentliste wird aus dem archivierten Kundenpaket (`storage/tender_public_packages`, Zuordnung über den Anfrageschlüssel) gelesen; Dateinamen und Versionen über die SHA-256 der Dokumente. Versand ohne Dateien: „nur die Nachricht“.
- Manuelle Abgabe: `tenant_tender_submissions` ohne WeConnect-Versand; Dokumente aus dem Manifest der Freigaberunde.
- Absenderpostfach (Nutzerentscheidung 30.11.2026: generell erfassen): wird ab Migration 571 bei jedem Versand in `tenant_tender_delivery_senders` gespeichert (eigene Tabelle, damit die Schema-Signatur von `tenant_tender_deliveries` unverändert bleibt) und gilt damit auch für nachträglich erzeugte Bestätigungen. Für die 13 Versände vor dem Upload ist es nicht belegt (weder in der Versandtabelle noch in `mail_logs`); dort steht „Nicht erfasst“.
- QR-Code ohne Begleittext (Nutzerentscheidung 30.11.2026): `https://<Einstiegsdomain des Mandanten>/system/tenders/show?tenant=…&id=…` (Anmeldung erforderlich).

## Technik
- Migration 571: Tabellen `tenant_tender_submission_confirmations` (je Quelle höchstens eine Zeile) und `tenant_tender_delivery_senders`. PDFs unter `storage/tender_submission_confirmations/<Mandant>/<Ausschreibung>/` mit Rechten 0440; Download prüft Größe und SHA-256.
- Routen: `GET /system/tenders/submission-confirmation` (`tenders.view`), `POST` (`tenders.edit`, signiertes Formular, Schreibrecht im Mandanten, nicht im Ansichtswechsel).
- Ohne Migration: Buttons ausgeblendet, Erzeugung wird übersprungen (Log), Versand unverändert.

## Prüfung (lokal)
- `tests/tenant_tender_submission_confirmation_mariadb_test.php` (neu, isolierte MariaDB): Archiv, Idempotenz, Paketdokumente, nachträglich/geklärt, manuelle Abgabe mit Briefpapier, Mandantentrennung, Manipulationsschutz. Migration zweimal ausgeführt.
- Angepasst: `tests/tender_optional_metadata_controller_test.php` (Platzhalter für die neue Abhängigkeit, prüft den Aufruf nach manueller Abgabe).
- Grün: Übersichts-, Tab- und Listentests. Nicht ausgeführt: `tenant_tender_write_browser_test.js` (gemeinsame Instanz 8088). Router-Tests sind schon im Ausgangsstand rot (`routes.php:634` lädt DB).
- Sichtprüfung: Muster-PDFs und Schritt-7-Aufnahmen (Desktop/Mobil) unter `_manual/nachweise/ausschreibung-versandbestaetigung-20261130/`. Produktiv noch nicht geprüft.

## Offen
- Das Speichern des Absenders im Versandablauf selbst ist nur per Codeprüfung abgesichert; der Ende-zu-Ende-Versandtest (Instanz 8088) lief nicht. Nach dem Upload beim ersten echten Versand prüfen, ob das Postfach in der Bestätigung steht.
- WeCombi hat kein eigenes Angebotsbriefpapier und erbt laut Design-Vererbung das Grundwert-Briefpapier (live = Wenzel-Briefpapier), wie bei den Adresskarten.
- Wenzel-Altpfad (`/system/tenders` ohne Mandantenmodus) nicht betroffen; Schritt 7 gibt es nur im Mandantenpfad.

## Stand 30.11.2026
- Paket „ausschreibung-versandbestaetigung“ hochgeladen, Migration 571 (beide Tabellen) ausgeführt – per Hash/Tabellenabfrage geprüft.
- Erste echte Bestätigung #317 (Versand #12) entstand noch mit Angebotsbriefpapier; Migration 573 entfernt sie zur Neuerzeugung (Folgepaket `versandbestaetigung-briefpapier`).
- Hinweis: Das Kundendokument-Briefpapier enthält im Absenderblock einen eigenen kleinen Kontakt-QR-Code neben dem Ausschreibungs-QR.

## Nachtrag 30.11.2026 – kompakt, ohne QR (Paket `versandbestaetigung-kompakt`)
- QR-Code entfernt (Nutzerentscheidung); der Link zur Ausschreibung entfällt damit im PDF.
- Kompakt: 9 pt Grundschrift, engere Abstände; mit Wenzel-Kundendokument-Briefpapier und Brief-Rändern (35/45 mm) passen 5 Dokumente auf eine Seite (geprüft bis 6; Test `tests/tender_submission_confirmation_pdf_test.php`).
- E-Mail steht in derselben Zeile nach dem Namen (Ansprechpartner, Bearbeiter); die Zeile „E-Mail“ entfällt.
- Ist-Stand vorher: Paket `versandbestaetigung-briefpapier` hochgeladen, Migration 573 ausgeführt; #317 noch nicht neu erzeugt; Bestätigung #327 (id 2) im Zwischenlayout → Migration 574 entfernt sie zur Neuerzeugung.

## Nachtrag 30.11.2026 – bei jedem Download neu (Paket `versandbestaetigung-download`, ersetzt `versandbestaetigung-kompakt`)
- Nutzerentscheidung: Die Bestätigung kann immer wieder neu erzeugt werden, da die Angaben gleich bleiben. Kein PDF-Archiv mehr; „Versandbestätigung (PDF)“ erzeugt bei jedem Klick frisch (aktuelles Layout/Briefpapier, „Erstellt am“ = Abrufzeit). Kein Button „erzeugen“, keine Erzeugung nach Versand/Abgabe, Migration 574 verworfen.
- Aktuell gelesen werden Namen (Ansprechpartner, Bearbeiter, Kunde), Widerruf des Downloadlinks und Briefpapier; Versanddaten, Absenderpostfach, Dokumentliste und Prüfsummen stammen aus gespeicherten Daten.
- Tabelle `tenant_tender_submission_confirmations` (Migration 571) und `storage/tender_submission_confirmations/` werden nicht mehr verwendet; online leer. Keine Lösch-Migration ohne gesonderten Auftrag.
- Nutzerentscheidung 30.11.2026: „Versandbestätigung (PDF)“ öffnet in einem neuen Fenster (inline ausgeliefert), kein Download.
