# Translogica-Umsatzimport – Konzept

Stand 20.11.2026. Status: **Konzept freigegeben (20.11.2026); Paket U-A und Button „Umsätze einlesen“ lokal geprüft und bereitgestellt** (`_manual/translogica-umsatz-import.md`), nicht hochgeladen, nicht aktiviert. Grundlage: Nutzerentscheidungen vom 16.–20.11.2026 (unten), lesende Prüfungen in Translogica (`TL_WEU`) und WeConnect-Produktion am 20.11.2026. Ergänzt `translogica-datenmodell.md` und `translogica-import-konzept.md` (Adressimport).

## Ziel

Volumen je Kunde aus Translogica in WeConnect, auftragsgenau, täglich aktuell, für alle Mandanten. Eine Abstimmung mit der Buchhaltung ist ausdrücklich **nicht** Ziel (Nutzer 20.11.2026). Die Translogica-Struktur ist komplex und kann sich ändern, Zuordnungen ändern sich häufig: Alles, was WeConnect aus den Rohdaten ableitet, muss ohne erneutes Laden neu berechenbar sein.

## Entscheidungen

| Nr. | Thema | Entscheidung | Datum |
| --- | --- | --- | --- |
| U1 | Mandanten | alle drei; Mandant = Translogica-Firma des Auftrags (`translogica_company_tenants`, Migration 518) | 20.11. |
| U2 | Kunde | **Auftraggeber** (`Order.CustomerAddressID`), nicht Rechnungsempfänger | 20.11. |
| U3 | Volumen | **Auftragswert** (`Order.PriceOrderTotalEUR`, „AUFTRAGSWERT“ der TL-Auftragsliste) | 20.11. |
| U4 | Zusatz je Auftrag | verrechneter Betrag aus Belegen (Stornos/Gutschriften mit Vorzeichen) und Rechnungsnummern | 20.11. |
| U5 | Monat | **erstes Ladedatum** (`Order.FirstLoadingDateTime`) | 20.11. |
| U6 | Zeitraum | Aufträge ab 01.01.2022 | 17./20.11. |
| U7 | Details | Kosten + Deckungsbeitrag, km + Gewicht, Relation + Team/Disponent, Dieselzuschlag separat (im Volumen enthalten) | 20.11. |
| U8 | Takt | täglich 1:00 Uhr | 16.11. |
| U10 | Einlesen je Unternehmen | Button „Umsätze einlesen“ im Reiter „Umsätze“ der Unternehmensseite, in der vorhandenen Aktionsleiste rechts, Statuszeile unter dem Titel; Recht `revenue.manage`; alle TL-Adressen des Unternehmens, alle Mandanten | 20.11. |
| U11 | Schalter | `TRANSLOGICA_REVENUE_ENABLED` (Standard 0); Erstbefüllung startet automatisch nach dem Einschalten | 20.11. (Umsetzung) |
| U9 | Stornierte Aufträge | zählen nicht (`IsCanceled = 1`); wird ein Auftrag nachträglich storniert, fällt er beim nächsten Abgleich heraus | 20.11. (Vorgabe „Stornos berücksichtigen“) |

## Belegte Quellen in Translogica

Alle Angaben lesend geprüft am 20.11.2026, Stichprobe Kunde 210594 (11 Aufträge, Summe 13.545,42 € = TL-Auftragsliste).

| Wert | Quelle |
| --- | --- |
| Auftrag, Nummer, Firma, Kunde | `Order.OrderID`, `OrderNo`, `CfgCompanyID`, `CustomerAddressID`; Kundennummer über `CfgCompanyAddress (AddressID, CfgCompanyID).CustomerNo` |
| Volumen | `Order.PriceOrderTotalEUR` |
| Monat | `Order.FirstLoadingDateTime` (= Leistungsdatum der Rechnung) |
| Team, Disponent | `Order.CfgTeamID → CfgTeam.Title`, `Order.DispatcherCfgUserID → CfgUser` (bei 100 % gefüllt) |
| Sendungen | `Sending` je `OrderID`; `SendingType` 0 = Einzelsendung, 1 = Hauptsendung, 2 = Teilsendung (`ParentSendingID` → Typ 1); Typ 3 kommt nicht vor |
| Kosten | Summe `Sending.CostTotalEUR` der Typen 0/2/3 auf einer Tour derselben Firma (Regel des TL-Entwicklers; Typ 1 nicht, sonst doppelt) |
| Gewicht, Menge, Lademeter | `Sending.Weight` (kg), `Quantity` + `UnitID → Unit.Title`, `LoadingMeter` – Typ 0/1 |
| Relation | `Sending.LoadingPlaceID` / `UnloadingPlaceID → Place (ZIP, Title, CountryID → Country.ISOCode)`; erster Ladeort / letzter Entladeort nach `SequenceNoLoading` / `SequenceNoUnloading` |
| Kilometer | Tour: `Tour.KmFull`, `KmEmpty`, `KmTotal`; Sendung: `KmBillingWithToll + KmBillingWithoutToll`. Für Kennzahlen gilt die Tour (Bsp. A202669200: 2 Sendungen 693 km, Tour 383 km) |
| Beleg ↔ Auftrag | `Order → Sales (OrderID, SalesID = PricePositionID) → PricePositionDocumentPosition → DocumentPosition → Document`. 2025: Belegarten 1/2/13/14/15 zu 100 % zugeordnet, 4: 212/225, 5: 792/796, 6: 16/18, 3 (manuell ohne Auftrag): 0/19 |
| Vorzeichen Belege | Beträge sind positiv gespeichert, Vorzeichen aus der Belegart: + 1, 2, 3, 6, 14; − 4, 5, 15; 13 (Gutschriftsanforderung) zählt nicht |
| Dieselzuschlag | Preispositionen mit `PricePosition.CategoryID` = Kategorie „Treibstoffzuschlag“ über `Sales` je Auftrag; kann negativ sein |
| Änderungen | `Order`, `Sending`, `PricePosition` haben `UpdateDateTime`; Abfrage „geändert in den letzten 24 h“ ergab 780 Aufträge in 5,8 s |

Verrechneter Betrag je Auftrag = Summe der verknüpften Preispositionen (`PricePositionTotalEUR`) mit dem Vorzeichen der Belegart. Beispiel A202667431: Sammelrechnung + 1.330,22, Storno − 1.330,22, Neurechnung + 1.330,22 = 1.330,22 €.

Nicht genutzt: das Entwickler-Feld „Deckungsbeitrag_Prozent“ (Zähler Sendungspreis, Nenner Auftragswert – uneinheitlich); WeConnect rechnet DB = Volumen − Kosten.

## Aufbau in WeConnect

Zwei Schichten: **Rohdaten** (nur aus Translogica, unverändert) und **Ableitung** (Kunde, Mandant, Kennzahlen; jederzeit neu berechenbar).

### Rohdaten (neue Tabellen, Migration 528)

| Tabelle | Inhalt | Schlüssel |
| --- | --- | --- |
| `translogica_orders` | ein Datensatz je Auftrag: OrderID, Nummer, Firma, Kunde (AddressID, Nummer, Name), Rechnungsempfänger, Auftrags- und erstes Ladedatum, Storno-/Abrechnungskennzeichen, Auftragswert, Team, Disponent, TL-Änderungszeitpunkt, Inhalts-Hash, `synced_at`, `removed_at` | `order_id` (TL-GUID), Index Nummer, Firma + Ladedatum, Kunde |
| `translogica_order_sendings` | je Sendung: Typ, Hauptsendung, Tour, Firma der Tour, Kosten, Preis, km mit/ohne Maut, Gewicht, Menge, Einheit, Lademeter, Lade-/Entladeort (Land, PLZ, Ort), Reihenfolge | `sending_id`, Index `order_id` |
| `translogica_order_tours` | je Tour: Firma, km Last/Leer/gesamt, Anzahl Sendungen | `tour_id` |
| `translogica_order_prices` | je Auftrag und Preiskategorie: Summe Preispositionen (für Diesel und spätere Regeln) | `order_id` + Kategorie |
| `translogica_order_documents` | je Auftrag und Beleg: Belegnummer, Belegart, Datum, Betrag mit Vorzeichen | `order_id` + `document_id` |
| `translogica_revenue_runs` | Laufprotokoll: Art (Erstbefüllung, täglich, Vollabgleich, Neuberechnung), Zeitraum, Anzahl gelesen/neu/geändert/entfernt, Dauer, Fehler | `id` |

Migration additiv (`IF NOT EXISTS`), keine Änderung an Bestandsdaten.

### Ableitung

1. **Kennzahlen je Auftrag** aus den Rohdaten nach den Regeln einer einzigen Klasse (`TranslogicaRevenueRules`): Kosten, DB, Diesel, verrechneter Betrag, Rechnungsnummern, Gewicht/Menge/Lademeter, km der Tour (bei mehreren Aufträgen auf einer Tour anteilig nach Sendungen – Aufteilungsregel siehe offene Punkte), erster Ladeort/letzter Entladeort.
2. **Umsatzbuchung** in der bestehenden Tabelle `revenue_facts`, damit Umsatzmodul, Kundenseite, Rechte (`TenantRevenueAccess`, Bereich „Umsätze“, `TENANT_REVENUE_READS`) unverändert weiterarbeiten: ein Datensatz je Auftrag, `source = 'translogica'`, `external_revenue_id` = Auftragsnummer (in Translogica eindeutig, im Umsatzmodul suchbar), `tenant_id` aus der Firma, `period_month`/`service_date` aus dem ersten Ladedatum, `revenue` = Auftragswert, `costs`, `contribution_margin`, `source_team`, `source_dispatcher`, `source_customer_number`, `external_address_id` = TL-AddressID des Auftraggebers.
3. **Kundenzuordnung** bei jeder Ableitung neu: `customer_external_ids` mit `source = 'translogica'`, gleicher `tenant_id` und `external_address_id` = Auftraggeber-AddressID (Bestand prod 20.11.: 3.844 Einträge, 3.831 mit TL-GUID; Bsp. 210594 → Kunde 22). Ohne Treffer bleibt die Buchung „nicht zugeordnet“ und erscheint auf der vorhandenen Zuordnungsseite.
4. `revenue_facts.import_file_id` ist Pflicht: je Lauf ein Eintrag in `revenue_import_files` („Translogica-Abgleich <Datum>“, Hash aus Lauf-ID), damit die Herkunft jeder Buchung nachvollziehbar bleibt.

Neu berechnen ohne Translogica-Zugriff: nach Änderung einer Kundenzuordnung (TL-Import, Formular TL-Nummer, Zuordnungsseite), nach Regeländerung, per Sysadmin-Aktion. Set-basiert in Blöcken je Monat, nicht je Datensatz.

### Abgleich

| Lauf | Wann | Umfang |
| --- | --- | --- |
| Erstbefüllung | einmalig nach Freigabe | alle Aufträge ab 01.01.2022 (ca. 317.000), in Blöcken nach Auftragsnummer (z. B. 2.000 je Worker-Aufruf), fortsetzbar |
| täglich | 1:00 Uhr | Aufträge mit Änderung an Auftrag, Sendung oder Preisposition seit dem letzten Lauf (mit 1 Tag Überlappung) plus neue Belege; ca. 800 Aufträge/Tag |
| Vollabgleich | wöchentlich (Vorschlag Sonntag) | Liste aller Auftrags-IDs ab 2022 mit Änderungszeitpunkt; gelöschte Aufträge → `removed_at`, Buchung entfernt; Abweichungen nachladen |

Ausführung im bestehenden Translogica-Worker (`public/cron/translogica-sync-worker`, Plesk-PHP 8.5, minütlich), mit eigener Sperre und nur, wenn kein Testlauf/Import läuft. Kein HTTP-Request liest Translogica. Je Block eine kurze Transaktion; `INSERT … ON DUPLICATE KEY UPDATE` nur bei geändertem Hash.

## Oberfläche (Designfreigabe vor Umsetzung)

Vorschlag, noch nicht freigegeben:

1. **Einstellungsseite Translogica-Abgleich** (`/system/settings/translogica-sync`): Bereich „Umsatz“ (Laufübersicht, „Neu berechnen“) – **noch nicht umgesetzt**, eigene Designfreigabe (Paket U-B). Bis dahin startet die Erstbefüllung automatisch über den Schalter; Läufe stehen in `translogica_revenue_runs` und im Cron-Status.
2. **Buchungsdetail** (`/system/revenue/bookings/show`): Auftragsdetails erscheinen in der vorhandenen Karte „Quelldaten“ (Schlüssel/Wert aus `raw_json`) – keine Layoutänderung, Paket U-C damit erledigt.
3. **Unternehmensseite:** Button „Umsätze einlesen“ (U10, Skizze am 20.11.2026 freigegeben). Übersicht, Diagramme und Kundenseite sonst unverändert.

## Schutz, Rechte, NIS2

- Translogica nur lesend (`tl_reader`), Zugangsdaten aus `TRANSLOGICA_*` der Server-`.env`, nie im Code oder in Protokollen.
- Mandantentrennung über `revenue_facts.tenant_id` und die bestehenden Lesefilter; Rohdatentabellen tragen die Firma/den Mandanten und sind nur für aktive Sysadmins sichtbar.
- Protokoll je Lauf in `translogica_revenue_runs` und `CronStatusService`; Fehler ohne Abbruch der übrigen Worker-Aufgaben.
- Rückweg: Funktion per Schalter abschaltbar; Rohdaten und `revenue_facts` mit `source = 'translogica'` lassen sich vollständig entfernen und neu aufbauen (keine Fremddaten betroffen).

## Prüfung vor Übergabe

- Migration 528 gegen isolierte MariaDB, zweimal ausführen, `migrate --dry-run`.
- Regeltests mit synthetischen Daten: Storno/Neurechnung, Sammelrechnung, Teilsendungen (Typ 1/2), Tour mit mehreren Sendungen, Diesel negativ, Auftrag nachträglich storniert/gelöscht, Zuordnung geändert → neu berechnet, Mandantentrennung, Sysadmin/normaler Benutzer/gesperrtes Konto.
- Abgleich an Echtdaten (lesend): Kunde 210594 (13.545,42 €, 11 Aufträge) und Monatssummen je Firma gegen TL-Abfrage.
- Messung: Laufzeit und Speicher je Block, Abfragezahl der Ableitung, Ausführungspläne der Monatsabfragen.

## Pakete

| Paket | Inhalt |
| --- | --- |
| U-A | **bereitgestellt 20.11.2026:** Migration 528, `TranslogicaRevenueSource`, `TranslogicaRevenueRules`, `TranslogicaRevenueSync`, Worker-Anbindung, Button „Umsätze einlesen“, Tests |
| U-B | Einstellungsbereich „Umsatz“ (nach Designfreigabe) |
| U-C | Buchungsdetail: erledigt über vorhandene Karte „Quelldaten“ |
| U-D | Erstbefüllung produktiv nach Freigabe, Prüfung 210594 und Monatssummen |

## Offene Punkte

1. ~~km bei mehreren Aufträgen auf einer Tour~~ – **entschieden 20.11.2026:** Aufteilung der Tour-km nach den km der Sendungen (`KmBillingWithToll + KmBillingWithoutToll`); Anteil eines Auftrags = seine Sendungs-km / Sendungs-km aller Sendungen der Tour.
2. ~~Bisheriger CSV-Import für Translogica~~ – **entschieden 20.11.2026: abschalten. Befund bei der Umsetzung:** Der generische CSV-Importer samt Profilverwaltung und Import-Cron ist bereits entfernt (Handbuch Kapitel 22; `public/cron/revenue-import` lokal leer und auf dem Server nicht vorhanden, Hashabgleich 20.11.2026). Die Profilzeilen in `revenue_import_profiles` sind ohne Wirkung. Keine Änderung nötig.
3. ~~Vollabgleich-Tag~~ – **entschieden 20.11.2026: Sonntag 1:00 Uhr.**
4. **Diesel-Pauschalen auf manuellen Gutschriften** (Belegart 4, 2025: 44 Positionen, 408 T€): laut Nutzer (20.11.2026) manuelle Nachverrechnung u. a., derzeit nicht abschließend beantwortbar – **offen**. Ohne Einfluss auf das Volumen. Die Rohdaten (`translogica_order_prices`, `translogica_order_documents`) werden vollständig gespeichert; die Diesel-Regel liegt in `TranslogicaRevenueRules` und kann nach der Klärung ohne neues Laden geändert und neu berechnet werden. **Vorläufige Regel (Nutzer 20.11.2026, Variante a):** Dieselzuschlag je Auftrag = nur die dem Kunden mit dem Auftrag berechneten Preispositionen „Treibstoffzuschlag“; Diesel-Gutschriften nicht abgezogen, sie sind im verrechneten Betrag mit Minus enthalten.
5. ~~Plausibilität Gewicht~~ – **entschieden 20.11.2026: nur anzeigen**, Werte wie in Translogica, keine Kennzeichnung (laut Nutzer können hohe Gewichte aus Intermodal-Verkehren stammen).
