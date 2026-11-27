# Wenzel-Umschaltung Angebote

Stand 27.11.2026 (per Hash und lesender DB-Abfrage geprüft):
- Die 13 Dateien sind hochgeladen.
- Die Migration der Portal-Links ist ausgeführt: 1.060 aktive Wenzel-Tokens, alle gebunden.
- „Angebote“ ist für Wenzel nicht freigeschaltet.
- Offen: Auf dem Server liegt noch `563_tenant_offer_public_links.sql` statt `564_…`; die 3 PHP-Dateien mit geänderter Nummer im Kommentar sind nicht hochgeladen (funktional gleich).

**Nummernkollision:** Die Migration hieß zunächst `563_tenant_offer_public_links.sql`. Dieselbe Nummer hat eine parallele Sitzung für `563_offer_special_transport_terms_block.sql` vergeben. Weil die Tabelle-Migration nie ausgeführt wurde, ist sie in `564_tenant_offer_public_links.sql` umbenannt (Inhalt gleich). Die alte Datei auf dem Server löschen.

Entscheidungen und Befunde: `_docs/mandantenfaehigkeit/wenzel-umschaltung-vorbereitung-2026-11-26.md` (W8–W15).

## Inhalt

- **Freigabe:** „Angebote“ ist für den Bestandsmandanten freigebbar. Beim Freischalten passiert in derselben Transaktion:
  - **W9:** Die Angebots- und KV-Zähler (Grund- und Jahreszähler) werden auf den höheren Wert des bisherigen Zählers gesetzt.
  - **W10:** Portal-Links, die nach Migration 564 entstanden sind, werden gebunden.
  - Beides steht im Freigabeprotokoll.
- **Migration 564:** legt `tenant_offer_public_links` an und bindet die heute aktiven Wenzel-Portal-Links (live 1.059). Fehlt die Tabelle, gibt es keinen Link statt Fehler 500.
- **W11:** Neue Wenzel-Angebote nutzen danach den befristeten Kundenlink wie die anderen Mandanten.
- **Für alle Mandanten** (wirkt mit dem Upload auch für GlobalMind und WeCombi):
  - W12: Angebotsliste mit „Verwalten“ (Papierkorb, Einstellungen, Kundenbetreuer-Änderungsanforderungen) wie bisher.
  - W13: Im Angebotsformular „Umsatzplanung“ (Mandantenrecht „Umsatzpotenzial bearbeiten“) und „Besitzer“ (Superadmin, nur aktive Mitglieder des Mandanten).
  - W15: PDF-Archiv mit Titel „PDF-Originalstände <Nummer>“ und Knopf „Aktuelles PDF“.
- **W14:** Für „Intern senden“ übernimmt Wenzel die Mandantenmaske (Empfängerauswahl statt freier Felder).

## Lokal geprüft

- **PDF:** 32 Paare bisheriger Weg/Mandantenweg pixelgleich, Dokument-HTML-Parität für alle Bausteinarten der Paritätstests. Die seit Oktober roten Paritätstests sind dafür wieder lauffähig; fünf veraltete Vorab-Prüfungen wurden angepasst.
- **Seiten:** Detail, Versanddialoge, Liste, Bearbeiten, Neu und PDF-Archiv zeigen nach W12/W13/W15 dieselben Knöpfe, Links und Felder. Bewusste Unterschiede:
  - Mandanten-Abzeichen in der Liste
  - „Einstellungen“ verlinkt auf die mandantenfähige Adresse derselben Seite
  - interne Mail (W14)
- **Speichern:** Umsatzplanung und Besitzerwechsel im Mandantenweg in der Datenbank bestätigt.
- **Tests:**
  - Freigabe mit Zähler-Angleichung (eigener Test).
  - Regressionslauf über 562 Angebots-Tests: nichts schlechter, 24 besser (vorher rot am veralteten Paritätsstart).
- **Nicht lokal geprüft:**
  - Rechte-Negativfälle der neuen Formularfelder im Browser (lokal nur Sysadmin); abgedeckt durch die Rechteprüfung in der Schreibtransaktion.
  - „Hochladen“ bei Angebotsdokumenten (lokal fehlende Dokumenteinrichtung) – im Live-Test prüfen.

## Bekannte Änderungen für Wenzel nach der Freischaltung

- Liste und Statistik zeigen nur noch Wenzel-Angebote. Bisher erschienen dort auch die 27 Angebote von GlobalMind und WeCombi (Lücke im bisherigen Weg).
- Neue Angebote erhalten befristete Kundenlinks (W11); bestehende Portal-Links bleiben gültig.
- „Intern senden“ mit Empfängerauswahl (W14).
- Mandanten-Abzeichen „Wenzel Logistics GmbH“ über der Liste.

## Ablauf

1. Auf dem Server `_database/migrations/563_tenant_offer_public_links.sql` löschen; `564_tenant_offer_public_links.sql` und die 3 PHP-Dateien mit geänderten Kommentaren hochladen (siehe Manifest).
2. Migration 564 einzeln ausführen, **vor** der Freischaltung von „Angebote“. Ohne sie bindet die Freigabe keine Portal-Links, und die Kundenlinks fehlen dann intern.
3. **Live-Test (W8)**, möglichst außerhalb der Arbeitszeit, weil während der Freischaltung alle Wenzel-Benutzer im Mandantenweg arbeiten:
   1. Vorher im bisherigen Weg die PDFs dieser Angebote öffnen und speichern:
      - 1054 (Jahresofferte, Frachtmatrix)
      - 1092 (Tagespreisofferte)
      - 1083 (Tagespreisofferte, angenommen)
      - 701 (Standardangebot)
      - 599 (ohne Vorlage)
      - 119 (mit KV)
      - 566 (Freigabe angefordert)
   2. „Mandantenfreigaben“ → Wenzel → „Angebote“ freischalten (Begründung z. B. „Test Umschaltung“).
   3. Dieselben Angebote öffnen (Detail, PDF, PDF-Archiv) und mit den gespeicherten PDFs vergleichen.
   4. Zusätzlich prüfen:
      - Angebotsliste „Verwalten“
      - Formular „Umsatzplanung“
      - „Dokumente → Hochladen“
      - Kundenlink-Anzeige
   5. Entscheiden: freigeschaltet lassen oder „Angebote“ wieder sperren.
4. Danach prüfe ich lesend: Zählerstände, Bindungen, Freigabeprotokoll und ob die Seiten fehlerfrei laufen.

**Rückweg:** „Angebote“ für Wenzel wieder sperren. Die angehobenen Mandantenzähler und die Bindungen können bleiben. Sicherung: `../WeConnect-Sicherungen/20261126-wenzel-umschaltung-angebote/`.

## Live-Test 27.11.2026

- 06:29: „Angebote“ für Wenzel freigeschaltet. Protokoll 24: Zähler 1038/5 (Grund- und Jahreszähler), 0 Links nachgebunden; alle 1.060 waren durch Migration 564 gebunden.
- **Befund:** Die PDF-Erstellung im Mandantenweg scheitert mit „Bildpfad entspricht keiner zulässigen gespeicherten Bilddatei.“, wenn ein Bestandsbild mit älterem Dateinamen (10 Hex-Zeichen) beteiligt ist:
  - Unterschriften der Kontakte 1, 2 und 4 (zusammen über 1.000 Angebotszuordnungen)
  - 25 Kundenlogos
- Korrektur bereitgestellt: `_manual/pdf-bildpfade-altformat-upload.json`.
- Die Serverfassung der Datei wich vom Projektordner ab (parallele SVG-Änderung); die Korrektur baut darauf auf.
- **Befund 2:** Beim Neuanlegen fehlte die Vorbelegung des eigenen Innendienst-Kontakts (Mandantenweg). Korrektur für alle Mandanten bereitgestellt: `_manual/angebot-vorbelegung-eigener-kontakt-upload.json`.
- Die Bildpfad-Korrektur ist hochgeladen (Hash gleich, 27.11.2026).
- **Befund 3:** Angebot 1093 – „PDF-Tabellenzeile passt nicht zu den Spalten.“ (SVS-Zeile mit 3 Zellen bei 2 Überschriften; live 3 Wenzel-Angebote). Korrektur bereitgestellt: `_manual/pdf-tabelle-ueberzaehlige-zellen-upload.json`.
- **Stand 27.11.2026 (Hash geprüft):** hochgeladen sind die Korrekturen Bildpfade (`TenantOfferPdfImages.php`), Vorbelegung (`OfferFormDataService.php`) und Tabellenzeilen (`TenantOfferPdfTable.php`) sowie `564_tenant_offer_public_links.sql`.
- Die systematische Suche nach weiteren zu strengen Datenprüfungen im PDF-Weg ist abgeschlossen (Nutzerentscheidung 27.11.2026). Sie fand sechs Altdatenfälle in 24 Angeboten. Korrektur bereitgestellt: `_manual/pdf-altdaten-toleranz-upload.json`, Details in `_manual/pdf-altdaten-toleranz.md`. Offen bleibt die Prüfung der Bilddateien.
- **Befund 4:** Ersatzpfeile ↗/↘ vor den Destinationsadressen statt der Design-Symbole. Korrektur bereitgestellt: `_manual/destinations-symbole-upload.json`.
- **Befund 5:** Duplizieren bricht bei Altverweisen ab (8 kopierte Angebote, Angebot 1). Korrektur bereitgestellt: `_manual/duplizieren-altverweise-upload.json`.
- Das Paket `pdf-altdaten-toleranz` ist hochgeladen (Hash geprüft 27.11.2026). Die PDFs der betroffenen Angebote sind live noch nicht geöffnet.

