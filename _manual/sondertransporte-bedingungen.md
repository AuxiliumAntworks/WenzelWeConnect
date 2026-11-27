# Ergänzende Offert- und Übernahmebedingungen für Projekt- u. Sondertransporte

Stand 26.11.2026

## Auftrag und Entscheidungen

Nutzerauftrag 26.11.2026: Eigene Offert- und Übernahmebedingungen für Projekt- u. Sondertransporte, **zusätzlich** zum bestehenden Baustein „Offert- und Übernahmebedingungen“ (`terms.conditions`). Dieser Baustein bleibt unverändert.

Quelle ist das Word-Angebot `Angebot Pontons.docx`, Abschnitt „Allgemeine Vereinbarungen / Service- und Auftragsbedingungen“ mit 28 Punkten.

Entscheidungen vom 26.11.2026:

- **Mandanten:** alle Mandanten. Bausteine sind global.
- **Inhalt:** nur die Ergänzungen. Die Word-Punkte 8, 21 und 24 entfallen, weil `terms.conditions` sie bereits regelt:
  - 8: Entgelt und Mehrkosten (Treibstoff, Maut)
  - 21: Auskünfte sind unverbindlich
  - 24: Versicherung nur nach schriftlichem Auftrag

  Es bleiben 25 nummerierte Punkte in der Reihenfolge des Word-Angebots.
- **Punkt „Ladungssicherung“** (Word-Punkt 19): Die Verantwortung liegt beim Auftraggeber, „sofern sie nicht ausdrücklich als inkludierte Leistung angeführt sind“. Der Grund ist ein Widerspruch im Word-Angebot: Dort ist „Sicherung (Befestigung) der Ware auf dem Auflieger“ als inkludiert aufgeführt. Das Wort „ausnahmslos“ entfällt, weil es dieser Ausnahme widerspricht.
- **Korrigierte Schreibfehler:**
  - „Offert Erstellung“ → „Offerterstellung“
  - „der 50 einer üblichen …“ → „der 50 % einer üblichen …“
  - „am jeden an Frachtbrief …“ → „an jede am Frachtbrief …“
  - fehlender erster Gedankenstrich in „der – ungestörte … vorausgesetzt – dem Frachtführer“
  - fehlende Klammer in „(AÖSp) in der …“

  Sonst ist der Text wörtlich übernommen.

## Umsetzung

Die Umsetzung besteht nur aus der Migration `563_offer_special_transport_terms_block.sql`. Code wurde nicht geändert.

Die Migration legt einen Freitext-Baustein an. Er ist aufgebaut wie die „Ergänzenden Offert- und Übernahmebedingungen für Seefracht“:

| Eigenschaft | Wert |
| --- | --- |
| Code | `custom.text.offert_uebernahmebedingungen_sondertransporte` |
| Name | „Ergänzende Offert- und Übernahmebedingungen für Projekt- u. Sondertransporte“ |
| Titel | „Offert- und Übernahmebedingungen Projekt- u. Sondertransporte“ |
| Kategorie und Bereich | Bedingungen, Strukturbereich `terms` |
| Sparte | Straße |
| Text | Blocksatz, nummerierte Liste |
| Leistungsart | `service_group_kinds = ["special_transport"]` |
| Bedingungsbaustein der Leistungsgruppe | `service_group_terms = 1` |

Wirkung über die vorhandene `OfferServiceGroupPolicy`: Der Baustein lässt sich nur Leistungsgruppen „Projekt- u. Sondertransporte“ zuordnen und erscheint dort als Bedingungsbaustein der Gruppe.

Bestehende Angebote erhalten den Baustein nicht automatisch. Er wird wie andere Bausteine im Angebot hinzugefügt.

## Prüfungen (lokal)

- `tests/offer_special_transport_terms_migration_mariadb_test.php` auf der isolierten MariaDB: grün. Geprüft werden:
  - Felder, Leistungsart und Bedingungskennzeichen über die Policy
  - Zuordnung zu Seefracht wird abgelehnt
  - 25 Punkte, die drei ausgelassenen Punkte und alle Korrekturen
  - Ausgabe als `<ol>`
  - `terms.conditions` bleibt unverändert
  - wiederholte Ausführung erzeugt keine Dubletten und erhält spätere Pflege
- `tests/special_transport_offer_test.php`: grün (Regression).
- PDF-Ausschnitt des Bausteintexts mit mPDF: `_manual/nachweise/sondertransporte-bedingungen-20261126/`. Das ist nur der Baustein, nicht das ganze Angebot.
- `php tools/migrate.php migrate --dry-run` wurde nicht ausgeführt. Die lokale `.env` zeigt auf die Produktion, und das produktive Register ist unvollständig.

Nicht geprüft:

- echter Angebots-PDF-Lauf mit Vorlage und Mandantenlayout
- Bausteinauswahl in der laufenden Anwendung

Beides ist Teil der Abnahme.

## Produktivstand (lesend geprüft am 26.11.2026)

Der Baustein ist in der Produktion **bereits vorhanden**:

- `offer_blocks.id = 69`, angelegt am 26.11.2026 um 16:25:43 UTC
- Sparte Straße
- noch in keinem Angebot verwendet

Der Feldvergleich mit dem Ergebnis der Migration ergab in 26 Feldern keine Abweichung. Verglichen wurden auch der Inhalt (MD5) und das Daten-JSON (MD5). Details: `_manual/nachweise/sondertransporte-bedingungen-20261126/abgleich-produktion.txt`.

**Herkunft ungeklärt:**

- Die Migrationsdatei liegt nicht auf dem Server.
- Sie steht nicht in `schema_migrations`.
- `change_logs` enthält keinen Eintrag.

Der Baustein wurde also direkt per SQL außerhalb der Anwendung angelegt. Das geschah 23 Sekunden, nachdem die Migrationsdatei lokal entstanden war. Diese Sitzung hat keinen Produktiv-Schreibzugriff ausgeführt. Ihr MariaDB-Test lief nur gegen die lokale Instanz.

Weil die Migration wiederholbar ist, würde eine Ausführung in der Produktion nichts ändern.

## Rückweg

Der Baustein ist additiv; bestehende Daten wurden nicht verändert, deshalb ist keine Datensicherung nötig. Wird der Baustein nicht mehr gewünscht, wird er in den Einstellungen unter Bausteine deaktiviert. Bereits eingefügte Angebotsbausteine bleiben davon unberührt.
