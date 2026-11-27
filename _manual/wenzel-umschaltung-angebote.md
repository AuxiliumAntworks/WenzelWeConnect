# Wenzel-Umschaltung Angebote

Stand 26.11.2026: lokal geprüft und im Projektordner bereitgestellt. Nicht hochgeladen, nicht ausgeführt, nicht freigeschaltet.

Entscheidungen und Befunde: `_docs/mandantenfaehigkeit/wenzel-umschaltung-vorbereitung-2026-11-26.md` (W8–W15).

## Inhalt

- **Freigabe:** „Angebote“ ist für den Bestandsmandanten freigebbar. Beim Freischalten passiert in derselben Transaktion:
  - **W9:** Die Angebots- und KV-Zähler (Grund- und Jahreszähler) werden auf den höheren Wert des bisherigen Zählers gesetzt.
  - **W10:** Portal-Links, die nach Migration 563 entstanden sind, werden gebunden.
  - Beides steht im Freigabeprotokoll.
- **Migration 563:** legt `tenant_offer_public_links` an und bindet die heute aktiven Wenzel-Portal-Links (live 1.059). Fehlt die Tabelle, gibt es keinen Link statt Fehler 500.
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

1. 13 Dateien laut `wenzel-umschaltung-angebote-upload.json` hochladen.
2. Migration 563 einzeln ausführen.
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
