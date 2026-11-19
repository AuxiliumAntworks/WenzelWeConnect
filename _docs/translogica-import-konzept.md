# Translogica-Import (Schreiben) – Konzept

Stand 19.11.2026. Grundlage: Entscheidungen in `translogica-datenmodell.md` Nr. 1–34 und die Nutzerentscheidungen vom 19.11.2026 unten. Bisher gibt es nur den Testlauf (schreibt nichts). Dieses Konzept beschreibt den echten Import und den späteren täglichen Abgleich. Gilt für alle Mandanten.

## Ziel und Umfang

- Translogica → WeConnect, nur in diese Richtung. Gemeinsamer Kundenstamm: Ein Unternehmen (Name, Adressen, UID, Ansprechpartner) existiert einmal. Je Mandant gibt es nur die TL-Nummer und die kaufmännischen Daten (`customer_tenant_relations`: Zahlungsziel, Skonto, Status, Zuständigkeiten).
- Mengen Lauf 12 (19.11.2026 14:35, nur lesend): Neu 2.553 / 254 / 9, Unstrittig 118 / 13 / 1 (nach Erweiterung ca. 195 gesamt), Ändern 192 / 28 / 11, VIES abweichend 214 / 10 / 0, Prüffall 376 / 32 / 10 (Wenzel / GlobalMind / WeCombi). Bestand WeConnect: 823 Unternehmen, 504 Adressen, 512 Kontakte.

## Entscheidungen (19.11.2026)

| Thema | Entscheidung |
| --- | --- |
| Hauptkundennummer | WeConnect-Serie über `CustomerNumberService` (K + 5 Ziffern) |
| Kundenbetreuer | bleibt leer; Nachpflege über Kundenlisten-Filter „Ohne Zuordnung“ |
| Kundenart | Firma → Unternehmen, Privatperson → Privatperson, Intercompany → „Intercompany“ (Migration 526) |
| Feldhoheit | Name, Zahlungsziel/Skonto, Matchcode, Haupt-/Niederlassung aus TL; Hauptadresse täglich nach VIES-Regeln; Ansprechpartner nur ergänzen (Telefon 2 / E-Mail 2 / Notiz) |
| Unstrittig | Schreibweise VIES, Auffüllen, Name und Zahlung aus TL; Hinweis „Regel: ohne Prüfung (VIES-Schreibweise, Auffüllen, Name/Zahlung aus TL)“ |
| Neue Unternehmen | ungültige UID und Dubletten-Verdacht = Prüffall; gleiche UID in mehreren Mandanten = ein Unternehmen |
| Kontakte ohne Name und E-Mail | nicht importieren |
| Alte CAS-TL-Nummern | werden ersetzt (Nr. 12); Umsatztabelle leer |
| TL-Nummer je Mandant | Spalte `tenant_id` in `customer_external_ids`; Anzeige immer alle Mandanten als eigene Felder |
| Rechnungsadresse | Kennzeichen `is_billing` an Hauptadresse und Niederlassungen; Checkbox im Formular, Badge in der Adressliste |
| Start | Bereich „Import“ auf `/system/settings/translogica-sync` (nur aktive Sysadmins): Stufe, Mandant, Anzahl, „Trockenlauf“ / „Import starten“; Liste der Läufe mit „Zurücknehmen“ |
| Aktionen je Datensatz | in der Detailzeile: Freigeben, Ausschließen, Zuordnen (Livesuche), Sofort importieren; Status-Badge in der Übersichtszeile; gespeichert je Mandant + TL-Nummer bis zur Aufhebung |
| Probelauf | lokale Kopie der Echtdaten in der isolierten MariaDB (Zustimmung des Nutzers), danach löschen |

## Ablauf und Schutz

1. Stufen: Unstrittig → Neu (in Teilmengen) → Ändern/VIES abweichend nach Durchsicht oder Freigabe je Datensatz. Prüffälle nur über „Freigeben“ oder „Zuordnen“.
2. Jeder echte Lauf: Freigabe durch den Nutzer, Sicherung der betroffenen Tabellen vorher, Trockenlauf mit denselben Zahlen.
3. Beim Schreiben frisch vergleichen (TL lesen, WeConnect-Stand neu laden), nicht den gespeicherten Testlauf übernehmen. Seit dem Testlauf in WeConnect geänderte Felder werden nicht überschrieben, sondern als Abweichung protokolliert.
4. Idempotent über die TL-Adress-ID (`customer_external_ids.external_address_id`); kurze Transaktion je Unternehmen; Neuanlage über die bestehenden Dienste (Kundennummer, Anlageprotokoll mit Quelle „Translogica-Import“).
5. Zeilenprotokoll: jede angelegte/geänderte Zeile mit Tabelle, ID, Vorwerten und neuen Werten. „Zurücknehmen“ stellt je Lauf die Vorwerte wieder her bzw. entfernt angelegte Zeilen, sofern sie seitdem nicht geändert wurden (sonst Abweichung melden).
6. Ausführung im bestehenden Translogica-Worker (Plesk-PHP 8.5), nicht im HTTP-Request.

## Pakete

| Paket | Inhalt |
| --- | --- |
| A | Migration 527: `customer_external_ids.tenant_id`, `is_billing` an `customers`/`customer_addresses`, Tabellen für Import-Läufe, Zeilenprotokoll und Entscheidungen je Datensatz. Formulare/Anzeigen für TL-Nummer je Mandant und Rechnungsadresse; Eindeutigkeitsprüfung je Mandant; Umsatzzuordnung kompatibel |
| B | Import-Dienst (Trockenlauf, Schreiben, Protokoll, Rücknahme), Worker-Anbindung |
| C | Oberfläche: Bereich „Import“, Aktionen je Datensatz, Status-Badges; Hinweiszeile „Unstrittig“ |
| D | Probelauf mit Echtdatenkopie, dann erster echter Lauf „Unstrittig“ |

## Weitere Entscheidungen (19.11.2026)

- Vorhandene 734 TL-Einträge (aus CAS, ohne Mandant) erhalten per Migration den Mandanten Wenzel; der Import ersetzt sie danach je Mandant.
- TL-Nummern je Mandant im Formular: Benutzer ändern nur die ihres Mandanten im aktuellen Kontext, andere nur Anzeige; aktive Sysadmins alle.
- Eindeutigkeit „nur bei einer Adresse aktiv“ gilt je Mandant; gleiche Nummer bei verschiedenen Mandanten ist der Regelfall.
- Mandantenzuordnung (Nutzer 19.11.2026): Ein Kunde gehört zu einem Mandanten, wenn die zugehörige TL-Firma die Adresse seit 01.01.2022 verrechnet hat. Die GlobalMind-Zuordnungen in `CfgCompanyAddress` wurden am 11.02.2026 aus Wenzel kopiert (11.692 Kunden, gleiche Nummern, nur 399 mit Auftrag) und zählen allein nicht. Gilt ebenso für die Umsatzzuordnung: Mandant einer Umsatzbuchung ist die TL-Firma des Belegs; die Kundenzuordnung erfolgt über TL-Nummer **und** Mandant (`customer_external_ids.tenant_id`), nicht über die Nummer allein.
- `customer_system_numbers` (TL, 62 Einträge, 61 auch als TL-Eintrag vorhanden) wird nicht mehr geschrieben und bleibt lesbar; maßgeblich sind die TL-Einträge je Mandant.
