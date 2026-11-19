# Translogica – Datenmodell für die Adresssynchronisation

Stand 16.11.2026. Die Struktur wurde lesend über den WeConnect-Host aus den Systemkatalogen ermittelt, die Mengen über Aggregatabfragen. Adress- oder Kontaktdatensätze wurden dabei nicht gelesen. Grundlage sind zwei SQL-Statements des Nutzers (Kundenstamm und Aufträge ab 2022).

## Verbindung

- Server `SASQLWLG001\TL` (extern `80.122.187.250\TL`, Port 51170), SQL Server 2019 Standard.
- Lesebenutzer `tl_reader`. Erreichbar nur vom WeConnect-Host. Zugangsdaten in `.env` unter `MSSQL_CONTACTS_*`.
- Die Daten liegen in der Datenbank **`TL_WEU`** (781 Tabellen, Schema `dbo`). In der `.env` steht derzeit `master`; Abfragen brauchen deshalb `TL_WEU` als Datenbank oder den Präfix `TL_WEU.dbo.`.
- PHP: nur `/opt/plesk/php/8.5/bin/php` hat `pdo_sqlsrv` (ODBC Driver 18).

## Mandanten: `dbo.CfgCompany`

Jede Translogica-Firma führt eigene Kunden- und Lieferantennummern. Stand 16.11.2026:

| CfgCompany.Title | Kunden | Lieferanten | Kunden mit Auftrag ab 2022 (nicht storniert) |
|---|---:|---:|---:|
| WENZEL logistics GmbH | 11.691 | 19.404 | 3.491 |
| WECOMBI Intermodal GmbH | 9.191 | 12.725 | 26 |
| Global Mind logistics GmbH | 11.688 | 19.401 | 378 |

Die Firmen entsprechen den WeConnect-Mandanten Wenzel, WeCombi und GlobalMind. Die Zuordnung ist noch festzulegen.

## Kerntabellen

Primärschlüssel sind durchgehend `uniqueidentifier` (GUID).

| Tabelle | Zeilen | Zweck | Wichtige Spalten |
|---|---:|---|---|
| `Address` | 58.833 | Adressstamm, firmenübergreifend | `AddressID`, `MatchCode` (Kurzname), `Name1`–`Name4`, `Street`, `District`, `PlaceID`→`Place`, `VATRegNo` (UID), `TaxNumber`, `EORINo`, `PhoneCenter`, `PhoneMobileCenter`, `FaxCenter`, `EmailCenter`, `EmailCenter2`, `Homepage`, `Latitude`/`Longitude`, `Mailing*` (abweichende Postanschrift, `IsDifferentPostAddress`), `VisitingAddress*`, `CarerCfgUserID` (Betreuer), `CfgTeamID`, `ClosedDate`, `MergeToAddressID`, `ValidFrom`/`ValidTo`, `InsertDateTime`/`UpdateDateTime` |
| `CfgCompanyAddress` | 96.737 | Rolle einer Adresse **je Firma** | `CfgCompanyID`, `AddressID`, `CustomerNo`, `SupplierNo`, `IsCustomer`, `IsSupplier`, `IsLockedCustomer`, `IsLockedSupplier`, `DefaultBillingToAddressID` (Rechnungsempfänger), `LastOrderDate`, `CustomerNoOwn`, `ExternalCustomerNo`, `UpdateDateTime` |
| `AddressContact` | 38.951 | Ansprechpartner | `AddressContactID`, `AddressID`, `CfgCompanyID` (optional), `SalutationID`, `AcademicTitleID`, `FirstName`, `LastName`, `Phone`, `PhoneMobile`, `Fax`, `EMail`, `ResponsibleFor`, `IsMainContact`, `IsActive`, `UpdateDateTime` |
| `Place` | 29.485 | Ort | `PlaceID`, `ZIP`, `Title` (Ortsname), `CountryID`→`Country`, `Latitude`/`Longitude` |
| `Country` | 105 | Land | `CountryID`, `ISOCode` (2-stellig), `ISOCode3`, `Title`, `IsCountryOfEU` |
| `CfgTeam` | – | Team (in Aufträgen) | `CfgTeamID`, `Title`, `CfgCompanyID` |
| `AddressGroup` | 12 | Kunden-/Lieferantengruppe | über `Address.CustomerAddressGroupID` bzw. `SupplierAddressGroupID` |
| `AddressCategory` | 84 | Kategorien je Adresse | `AddressID`, `CategoryID` |
| `Order` | – | Aufträge | `OrderID`, `OrderNo`, `OrderDate`, `CfgCompanyID`, `CustomerAddressID`→`Address`, `CfgTeamID`, `PriceOrderTotalEUR`, `IsCanceled` |
| `Sending` / `Tour` | – | Sendungen und Touren (Kosten) | aus dem Umsatz-Statement: `Sending.OrderID`, `SendingType`, `CostTotalEUR`, `PriceEUR`, `TourID`→`Tour.CfgCompanyID` |

## Befunde für die Synchronisation

- **Schlüssel:** `Address.AddressID` (GUID) ist stabil und firmenübergreifend. Die Kundennummer ist je Firma unterschiedlich (`CfgCompanyAddress.CustomerNo`); eine Adresse kann bei mehreren Firmen Kunde sein.
- **Änderungserkennung:** `UpdateDateTime` ist bei allen 58.833 Adressen gesetzt (letzte Änderung 16.11.2026 15:12). Damit ist ein Delta-Abgleich über `Address`, `CfgCompanyAddress` und `AddressContact` möglich.
- **Länder:** über `Place.CountryID` → `Country.ISOCode`. Das passt zum WeConnect-Grundsatz, Länder als ISO-Code zu speichern.
- **Telefonnummern:** In Translogica sind sie Freitext. Die globale WeConnect-Regel verlangt internationale Schreibweise mit `+`. Eine Umwandlung muss festgelegt werden; fehlende Landesvorwahlen werden nicht geraten.
- `MergeToAddressID` ist derzeit bei keiner Adresse gesetzt. `ClosedDate` ist bei 6 Adressen gesetzt.
- Es gibt eine Tabelle `BACKUP_11022026_CfgCompanyAddress`. Sie ist eine Sicherung und nicht zu verwenden.

## Nutzer-Statements (Referenz)

1. **Kundenstamm:** `Address` ⨝ `CfgCompanyAddress` (`IsCustomer = 1`) ⨝ `Place`, dazu der Rechnungsempfänger über `DefaultBillingToAddressID`. Gefiltert auf Kunden mit nicht storniertem Auftrag in derselben Firma ab 01.01.2022. Ausgabe: CFG, Kundennummer, MatchCode, Name1, Straße, PLZ, Ort, UID, Rechnungsempfänger-Nummer und -Name. Das Land fehlt im Statement.
2. **Aufträge/Deckungsbeitrag ab 2022:** `Order` ⨝ `CfgCompanyAddress` ⨝ `CfgTeam`, Kosten aus `Sending` (`SendingType IN (0, 2, 3)`, Tour derselben Firma).

## Kundennummern und Verrechnung (Befunde 16.11.2026)

- **Eine Nummernvergabe für alle drei Firmen:** Wenzel und GlobalMind haben für alle 11.686 gemeinsamen Adressen dieselbe Kundennummer. Bei WeCombi tragen 9.114 von 9.152 gemeinsamen Adressen dieselbe Nummer wie bei Wenzel. Ausnahmen: 38 Adressen haben bei WeCombi eine andere Nummer, und 20 Nummern gehören bei WeCombi zu einer Adresse mit anderer UID, also zu einem anderen Kunden.
- **Die Kundennummer kennzeichnet den Kunden, nicht die einzelne Adresse:** Dieselbe Nummer steht bei mehreren Adressen derselben Firma (Wenzel: 757 Nummern). Diese Adressen haben fast immer dieselbe UID (10.651 von 10.652 Paaren), aber unterschiedliche MatchCodes. Es sind also Standorte oder Niederlassungen desselben Kunden. Die einzelne Adresse kennzeichnet `Address.AddressID`.
- **Verrechnete Kunden:** Adressen mit Kundenrechnung, also `Document.CfgDocumentTypeID` 1 (Einzelrechnung), 2 (Sammelrechnung) oder 3 (manuelle Rechnung), ohne Entwürfe. Daten ab 06/2020.

  | Firma | verrechnete Adressen | Nummer mit weiterer Adresse geteilt | ohne UID |
  |---|---:|---:|---:|
  | WENZEL logistics GmbH | 5.110 | 1.200 | 139 |
  | Global Mind logistics GmbH | 355 | 80 | 52 |
  | WECOMBI Intermodal GmbH | 33 | 6 | 1 |

  Über alle Firmen sind es 5.329 verschiedene Adressen mit 16.401 aktiven Ansprechpartnern. 302 UIDs kommen bei mehreren verrechneten Adressen vor.
- Gutschriften und Stornos an Kunden sind die Typen 4, 5 und 6. Die Typen 8–15 betreffen Lieferanten bzw. Gutschriftsverfahren.
- Die bestehenden Translogica-Zuordnungen in WeConnect (`customer_external_ids`, Quelle `translogica`, 732 aktiv, aus dem früheren CAS-CRM) gelten laut Nutzer nicht als verlässlich. Sie dienen höchstens als Hinweis.

## Nutzerentscheidungen zur Synchronisation

16.11.2026:
1. WeConnect hat einen gemeinsamen Adressstand für alle Mandanten.
2. Nur Kunden, an die verrechnet wurde. Keine Liefer-, Lade- oder Lieferantenadressen.
3. Ansprechpartner in WeConnect anlegen, wenn sie noch nicht vorhanden sind.
4. Richtung nur Translogica → WeConnect.
5. Zuordnung zuerst über die TL-Nummer, dann über die UID. Die dritte Stufe ist offen.
6. Adress- und Umsatzdaten täglich um 1:00 Uhr.

17.11.2026:

7. Die TL-Nummer wird in WeConnect **getrennt je Mandant** erfasst. Zuordnung der Firmen: WENZEL logistics GmbH → `app_tenants` 1 (`wenzel`), Global Mind logistics GmbH → 2 (`globalmind`), WECOMBI Intermodal GmbH → 3 (`wecombi`).
8. In WeConnect kann eine Adresse **mehrere TL-Nummern** haben. In Translogica gibt es je Firma und Adresse höchstens eine Zeile in `CfgCompanyAddress`, also höchstens eine Nummer je Firma.

## Ist-Stand in WeConnect (geprüft 17.11.2026, produktiv lesend)

- `customer_system_numbers` (`system_code = 'TL'`, 62 Einträge) enthält **eine** TL-Nummer je Kunde. Der Unique-Schlüssel ist `customer_id` + `system_code`; einen Mandantenbezug gibt es nicht. Sichtbar im Kundenformular als „TL-Kundennummer“ mit dem Hinweis „Eindeutiger Umsatzschlüssel; darf nur bei einer Adresse aktiv sein.“, außerdem in der Kundenansicht und der Kundenliste.
- `customer_external_ids` (Quelle `translogica`, 732 aktiv, aus dem CAS-CRM) enthält Kundennummer und TL-Adress-ID. 348 Einträge sind einer Kundenadresse zugeordnet. Einen Mandantenbezug gibt es nicht. Laut Nutzer sind die Einträge nicht verlässlich.
- Beide Wege erfüllen die Entscheidungen 7 und 8 nicht. Nötig sind eine Schemaänderung (Migration) und eine Anpassung der Anzeige. Die Oberfläche ist davon betroffen, deshalb braucht es eine Designfreigabe.

17.11.2026, weitere Entscheidungen:

9. Import nur ab **01.01.2022**.
10. Ein WeConnect-Kunde kann mehrere TL-Nummern haben. Ist in Translogica zu einer Hauptadresse erkennbar, welche Adressen weitere Kundenadressen sind, werden diese als **Niederlassungsadressen** importiert.
11. Dritte Zuordnungsstufe: Extra-Prüfung. Ergebnis: Kein ab 2022 verrechneter Kunde ist ohne TL-Nummer, keiner ohne Nummer und ohne UID. Wenzel hat 3 verrechnete Adressen, die heute nicht als Kunde markiert sind.
12. Die WeCombi-Konflikte kommen auf die Prüfliste. Der Abgleich ersetzt die alten TL-Einträge; Abweichungen kommen vorher auf die Prüfliste.

18.11.2026:

13. **Die Hauptadresse aus Translogica bleibt in WeConnect die Hauptadresse.** Das gilt auch, wenn sie seit 01.01.2022 keine Rechnung hatte, aber Niederlassungen mit derselben TL-Nummer verrechnet wurden. Sie wird dann als Hauptadresse importiert, die verrechneten Adressen als Niederlassungen. Betroffen: Wenzel 141, GlobalMind 25 und WeCombi 1 TL-Nummern. Entscheidung B (kein Import) gilt nur, wenn unter der TL-Nummer keine Adresse verrechnet wurde.
14. Translogica und WeConnect dürfen Hauptadresse und Niederlassungen nicht unterschiedlich festlegen. Der tägliche Abgleich übernimmt die Zuordnung aus Translogica, auch wenn sie sich dort ändert.
15. **Regel bestätigt:** Je Firma und TL-Nummer ist die für den FiBu-Export freigegebene Adresse (`Address.IsLockedForFIBUExport = 0`) die Hauptadresse. Die übrigen verrechneten Adressen derselben Nummer sind Niederlassungen.
16. Firmen ohne eindeutig bestimmbare Hauptadresse (heute 4 bei Wenzel mit 10 Adressen: TL-Nr. 251287, 254474, 254500, 252580) werden **markiert** und in einem **wöchentlichen Report per E-Mail an den Sysadmin** gemeldet, damit der dauerhafte Abgleich möglich bleibt. Festgelegt am 18.11.2026:
    - **Markierung:** Die Firmen werden trotzdem importiert (ohne Hauptadresse) und beim Kunden sichtbar als „Abgleich offen“ gekennzeichnet. Das ändert die Kundenansicht. Die konkrete Darstellung wird vor der Umsetzung zur Designfreigabe vorgelegt.
    - **Inhalt:** alle Prüffälle, die der Abgleich nicht automatisch lösen kann: Hauptadresse unklar, WeCombi-UID-Konflikte, Abweichungen gegenüber den alten TL-Einträgen, verrechnete Adressen mit fehlender UID.
    - **Empfänger:** alle aktiven globalen Sysadmins, live über `SysadminAccess` ermittelt. Ein gemeinsamer Report für alle Mandanten.
    - **Zeitpunkt:** montags 7:00 Uhr, nur wenn es offene Fälle gibt.
    - **Absender:** „versendet vom Sysadmin“ (Nutzer 18.11.2026). Festgelegt: Auf der Einstellungsseite wählt ein Sysadmin, über welches seiner eigenen Microsoft-Postfächer der Report an alle Sysadmins geht. Ohne gültige Verbindung wird nicht versendet; die Seite zeigt einen Hinweis.
17. Reihenfolge: Zuerst der Adressimport. Den Umsatzteil schauen wir uns an, wenn der Adressimport steht.
18. Vor dem echten Import gibt es einen **Testlauf als Seite(n) in den Einstellungen**, um die Werte WeConnect ↔ Translogica zu vergleichen. Festgelegt:
    - **Nur Vergleich:** zeigt je TL-Nummer und Mandant „neu anlegen“, „ändern“ (Feld alt → neu), „unverändert“, „Prüffall“. Schreibt nichts in die Kundendaten.
    - **Abruf per Button „Testlauf starten“:** Translogica wird einmal gelesen, das Ergebnis mit Zeitstempel gespeichert (Tabelle per Migration), danach filter- und blätterbar.
    - **Zugriff:** nur aktive globale Sysadmins (`SysadminAccess`), mandantenübergreifend; Eintrag in Einstellungsübersicht und beiden Menüs über `SettingsNavigationCatalog`.
    - Seitenaufbau wird vor der Umsetzung zur Designfreigabe vorgelegt.

## Hauptadresse und Niederlassungen (Analyse 17.11.2026, ab 2022)

- Verrechnete Adressen ab 2022: 4.247 Kombinationen aus Firma und Adresse (Wenzel 3.860, GlobalMind 355, WeCombi 32).
- Der Rechnungsempfänger (`DefaultBillingToAddressID`) zeigt bei keinem Kunden auf eine andere Adresse. `AddressRelatedAddress` ist leer, `AssociatedAddressDataMapping` hat 1 Zeile. Beide taugen nicht als Merkmal.
- Gruppen mit derselben TL-Nummer und mehreren verrechneten Adressen: 212 Gruppen mit 639 Adressen, bis zu 28 Adressen je Nummer. **Alle haben genau eine UID.**
- **Möglicher Hinweis auf die Hauptadresse:** `Address.IsLockedForFIBUExport = 0`, also die Adresse, die in die Buchhaltung exportiert wird. Vom Nutzer am 18.11.2026 als Regel für die Hauptadresse bestätigt (Entscheidung 15).
  - In 172 Gruppen ist genau eine verrechnete Adresse freigegeben.
  - In 40 Gruppen ist keine verrechnete Adresse freigegeben. Bei 36 davon gibt es genau eine freigegebene Adresse unter allen Kundenadressen dieser Nummer, also eine Hauptadresse ohne Rechnung seit 2022. Bei 4 Gruppen gibt es keine eindeutige Hauptadresse.
- UIDs mit mehreren TL-Nummern: 27 von 3.475 UIDs, zusammen 67 Nummern, höchstens 10 je UID.

## Privatkunden und Adressen ohne UID (Analyse 17.11.2026)

- Laut Nutzer gibt es Adressen, die als „Privat“ markiert sind und deshalb keine UID haben können.
- **Marker belegt (17.11.2026):** In der Translogica-Adressmaske unter „Bankverbindung / UID“ gibt es das Auswahlfeld „Adressart für aut. Kontenzuweisung“ mit den Optionen **Firma**, **Intercompany** und **Privatperson / Keine UID Prüfung**. Das Feld bestätigt der Nutzer, die Bezeichnungen stehen in `TL_Translation.dbo.Term`. Gespeichert wird es in **`Address.AccountAllocationType`**: 0 = Firma (58.239), 1 = Intercompany (25), 2 = Privatperson (586). Die Zuordnung der Werte folgt aus der Reihenfolge der Optionen und den Daten (Typ 2: nur 54 von 586 mit UID). Die 25 Intercompany-Adressen sind nicht die Adressen der drei CfgCompanys und haben seit 2022 keine Kundenrechnung.
- Alle 159 ab 2022 verrechneten Adressen ohne UID sind erklärt: 35 haben Kontierungstyp 2 (Privat), 124 liegen in Drittländern ohne EU-UID (46 davon in der Schweiz, teils mit `TaxNumber`). Keine Adresse ist ohne erkennbaren Grund ohne UID.

## Zahlungsbedingungen (Analyse 18.11.2026)

Auftrag des Nutzers (18.11.2026): Die Zahlungsmodalitäten aus Translogica sollen in den Abgleich.

**Translogica**
- Die Zahlungsbedingung hängt je Firma und Adresse an `CfgCompanyAddress.CustomerPayingConditionID` und zeigt auf `dbo.PayingCondition`.
- Spalten von `PayingCondition`: `Title`, `FIBUCode`, `NetDays`, `NetMonths`, `IsEndOfMonth`, `DaysAddedToEndOfMonth`, `Discount1Days`/`Discount1Rate`, `Discount2Days`/`Discount2Rate`, `IsPayingImmediately`.
- Stammdaten: 147 Bedingungen. Alle 4.246 seit 2022 verrechneten Kundenadressen haben eine Bedingung.
- Häufigste Bedingungen:

  | Bedingung | Adressen |
  |---|---:|
  | 30 Tage netto | 1.368 |
  | 45 Tage netto | 1.033 |
  | 10 Tage netto | 638 |
  | 60 Tage netto | 375 |
  | 14 Tage netto | 304 |

- Skonto ist selten. Eine zweite Skontostufe ist bei keiner Bedingung belegt.
- Einige Titel passen nicht zu den Zahlenwerten. Beispiele:
  - FIBU 41 „30 Tage netto“ hat Skontotage 14, aber 0 %.
  - FIBU 82 „20 Tage 2,5% Skonto“ hat 45 Netto-Tage.
  - FIBU 162 heißt „Am 15. des Folgemonats“ (`IsEndOfMonth`).
- Ungeklärt ist, ob für den Abgleich der Titel oder die Zahlenwerte maßgeblich sind.

**WeConnect**
- Die Zahlungsbedingungen liegen je Mandant in `customer_tenant_relations`: `payment_terms_days` (Netto-Zahlungsziel) und `invoice_cycle` (Fakturenlauf). Die Skontostufen liegen in `customer_tenant_discount_tiers` (`days`, `discount_percent`); beide Tabellen kommen aus Migration 396.
- Daneben gibt es die alten Felder `customers.payment_terms_days` und `customer_payment_discount_tiers`.
- Produktiver Stand am 18.11.2026:
  - `tenant_customer_payment_rollout` ist aktiv.
  - Es gibt 822 Kunden.
  - Wenzel hat 822 Mandantenbeziehungen, 179 davon mit Zahlungsziel; WeCombi hat 2 ohne Zahlungsziel.
  - Skontostufen sind keine erfasst.

## Prüfansicht „Translogica-Abgleich“ – Entscheidungen 18.11.2026

1. **Layout (Designfreigabe zum vorgelegten Entwurf):** Einstellungsseite „Translogica-Abgleich“, nur für aktive globale Sysadmins. Eintrag in der Einstellungsübersicht und in beiden Menüs neben „Shipping.net-Unternehmensabgleich“. Aufbau von oben nach unten:
   - Seitenkopf mit Rücksprung über `page_back_action()` und Hauptaktion „Testlauf starten“,
   - Karten „Verbindung“ und „Letzter Testlauf“,
   - Mandantenreiter Wenzel / Global Mind / WeCombi (`wc-tenant-switcher`),
   - Kategorien mit Zählern: Neu, Ändern, Unverändert, Prüffall, Kein Import,
   - Suche nach Name, TL-Nr., UID und Ort,
   - Paginierung,
   - Liste mit den Spalten Unternehmen/TL-Nr., Rolle, Zuordnung, Abweichungen (alt → neu); mobil als Karten,
   - Bereich „Wochenreport“ mit Absenderwahl.
2. **Zahlungsbedingungen:** Verglichen werden die Zahlenwerte aus Translogica, also Netto-Tage sowie Skontotage und -prozent. Diese Fälle kommen auf die Prüfliste:
   - Bedingungen mit Monatsende, Folgemonat oder Netto-Monaten, die WeConnect nicht abbilden kann,
   - Bedingungen, deren Titel den Zahlenwerten widerspricht.
3. **Ansprechpartner im Testlauf:** Der Testlauf zeigt je Unternehmen nur die Translogica-Ansprechpartner, die in WeConnect fehlen. Zugeordnet wird über die E-Mail, sonst über Vor- und Nachname. Bestehende Kontakte bleiben unverändert.
4. **Ablauf:** Warteschlange mit Worker wie beim Shipping.net-Abgleich. Der Button stellt einen Job ein, ein minütlicher Worker arbeitet ihn ab, die Seite zeigt den Fortschritt. Dafür ist eine neue Plesk-Aufgabe nötig, die der Nutzer anlegt.

Bezüge in WeConnect, belegt im Code am 18.11.2026:
- Die Hauptadresse ist die Zeile in `customers`, Niederlassungen sind `customer_addresses` mit `address_type='branch'`. „Name 2“ entspricht `name_addition`.
- Die UID steht nur in `customers.uid_number`. Die Kundenart Privat ergibt sich aus `customer_type_code='private_person'` bzw. `uid_absence_reason='private_person'`.
- Die bisherige TL-Nr. steht in `customer_external_ids` (`source='translogica'`, nicht je Mandant, Eindeutigkeit nur im Code) und in `customer_system_numbers` (`'TL'`).
- Ansprechpartner liegen in `customer_contacts`; `customer_address_id IS NULL` bedeutet Hauptadresse.
- Die Stammdaten sind für alle Mandanten gemeinsam. Je Mandant gibt es nur die Erweiterung `customer_tenant_relations`.
- Vorlage für Ablauf, Ergebnis und Feldvergleich: der Shipping.net-Abgleich (`ShippingnetAddress*`, Migration 311, `_manual/21-shippingnet-unternehmen.md`).

## Befund Länderkürzel in WeConnect (18.11.2026, produktiv lesend)

**Bestehende Vorgaben**
- Migration 201 (`201_normalize_legacy_country_values.sql`) hält fest: Alte MSSQL-/CAS-Länderwerte wurden teilweise nicht als ISO-Code übernommen. WeConnect speichert Länder intern als ISO-3166-Alpha-2-Code.
- Migration 201 korrigierte aber nur die Österreich-Schreibweisen `Ö`, `O`, `OE` und `A`.
- AGENTS.md „Globale Länderanzeige in Adressen“: Gespeicherte Werte behalten ISO-Codes.

**Ist-Stand `customers.country_code`:** keine ISO-Codes bzw. Altkürzel.

| Wert | Einträge | wahrscheinlich gemeint |
|---|---:|---|
| `D` | 75 | DE |
| `I` | 5 | IT |
| `B` | 2 | BE |
| `F` | 1 | FR |
| `S` | 1 | SE |
| `SC` | 4 | nicht eindeutig |
| `SL` | 3 | SI? |
| `PO` | 1 | PL? |
| `UN` | 1 | HU? |
| `NI` | 1 | NL? |
| `GL` | 1 | nicht eindeutig |

- Die geprüften Einträge wurden am 09.07.2026 angelegt; die letzte Änderung war am 15.09.2026. Das passt zum CAS-Import.

**Ist-Stand `customer_addresses`:** 60 Einträge mit leerem Land.

**Offen**
- Die mehrdeutigen Kürzel nicht raten. Sie lassen sich über den Translogica-Abgleich klären, denn Translogica liefert `Country.ISOCode`.
- Eine Korrektur ist eine Datenänderung: Migration mit vorheriger Sicherung. Sie ist noch nicht beauftragt.

19. (18.11.2026) Die Kategorie „Kein Import“ entfällt in der Prüfansicht; nach den geltenden Regeln gibt es dafür keine Fälle.
20. (18.11.2026) Länder-Altkürzel werden mit Migration 519 korrigiert (siehe `_manual/laender-iso-korrektur.md`). Die 56 Niederlassungen ohne Land ohne Beleg bleiben offen.
21. (18.11.2026) **Firmensitz und Translogica-Hauptadresse (Lösung B, alle Mandanten):** Ist die UID gleich, aber die Translogica-Hauptadresse liegt an einem anderen Ort als die Hauptadresse in WeConnect, dann bleibt der Sitz in WeConnect die Hauptadresse. Die Translogica-Adresse wird als „Rechnungsadresse“ (`address_type = 'billing'`) übernommen. Damit ist Entscheidung 14 für diesen Fall eingeschränkt. Beispiel: TL 203233 Agrana Stärke GmbH. Der Sitz laut UID ist 1020 Wien, verrechnet wird an Conrathstrasse 7, 3950 Gmünd.
    - Auszählung aus dem Testlauf vom 18.11.2026 (Lauf 1, produktiv lesend): 75 Zeilen (Mandant × TL-Nummer) mit 70 TL-Nummern bei 57 WeConnect-Kunden. Davon Wenzel 63, GlobalMind 6, WeCombi 6. Unterschiede nur in der Schreibweise (Groß-/Kleinschreibung, „straße/strasse“, PLZ mit Zusatz) sind nicht mitgezählt. Bei 9 Zeilen ist auch die UID verschieden. Für sie gilt Lösung B nicht, sie bleiben Prüffall. Liste: `WeConnect-Auswertungen/sitz-vs-tl-hauptadresse-20261118.xlsx`.
    - Noch offen: Wie werden mehrere TL-Nummern derselben UID an einem Kunden behandelt (z. B. Hofer: 13 TL-Nummern mit eigenen Orten, verteilt auf die WeConnect-Kunden 1705 und 15690)? Wohin kommen Niederlassungen, Ansprechpartner und Zahlungsziel? Wie wird die Kategorie in der Prüfansicht dargestellt?
22. (18.11.2026) Zu Nr. 21: Die TL-Nummer hängt an der Rechnungsadresse. Niederlassungen bleiben Niederlassungen beim Kunden. Ansprechpartner und Zahlungsziel kommen wie bisher an den Kunden. Mehrere TL-Nummern zu einer UID können laut Nutzer Rechnungs- oder Projektadressen sein. Die Art ist nicht immer klar, auch eine Niederlassung ist möglich.
    - Befund (Wenzel, verrechnet ab 2022, lesend): 14 UIDs mit 41 TL-Nummern und 46 Adressen. Kein Translogica-Feld trennt die Arten. `IsLoadingPlace` ist bei 45 von 46 Adressen gesetzt. `IsDirectCustomer` (12 von 46) streut auch innerhalb einer UID, z. B. bei mehreren Hofer-Lagern. `CustomerAddressGroupID` und `AddressCategory` sind fast leer. `IsLockedForFIBUExport = 0` haben 31 von 46 Adressen, das ist also nicht eindeutig je UID.
    - Offen: Wie wird die Adressart festgelegt, wenn Translogica sie nicht liefert?
23. (18.11.2026) **Adressart bei mehreren TL-Nummern je UID:** Eine Adresse kann mehrere Kennzeichen haben. (1) Sie ist immer eine Niederlassung. (2) Ist sie in Translogica für den FiBu-Export freigegeben (`IsLockedForFIBUExport = 0`), wird sie zusätzlich als Rechnungsadresse gekennzeichnet.
    - Ist-Stand WeConnect: `customer_addresses.address_type` ist ein einzelner ENUM-Wert. Für mehrere Kennzeichen braucht es eine Migration, z. B. ein zusätzliches Kennzeichen „Rechnungsadresse“ neben dem Typ `branch`. Heute gibt es produktiv keine Adresse vom Typ `billing`.
    - Testlauf 1: 17 UIDs mit mehreren TL-Nummern (47 Nummern). Wenzel 14, GlobalMind 2, WeCombi 1. 11 davon haben noch keinen WeConnect-Kunden. Nach heutiger Logik würde jede TL-Nummer ein eigenes Unternehmen. Hofer 1705/15690 haben verschiedene UIDs (ATU24963706 / ATU78172745), sind also keine Dubletten.
24. (19.11.2026) **Hauptadresse mit VIES abgleichen:** Hat eine Firma in Translogica nur eine Adresse und ist diese für die FiBu freigegeben, ist sie die Translogica-Hauptadresse. Sie muss aber nicht die Firmenanschrift laut VIES sein. In Ländern, in denen VIES eine Adresse liefert, wird deshalb geprüft:
    - Adresse TL = Adresse VIES → als Hauptadresse importieren.
    - Adresse TL ≠ Adresse VIES → das Unternehmen mit der VIES-Adresse anlegen, die TL-Adresse wird Niederlassung (bei FiBu-Freigabe zusätzlich Rechnungsadresse, Nr. 23).
    - Befund aus den gespeicherten VIES-Prüfungen (`customer_vat_checks`, produktiv lesend): DE (348 gültig) und ES (2) liefern keine Adresse. AT, NL, SI, IT, HU, BE, PL, RO, HR, CZ, FR, IE, SE und EL liefern sie bei allen gültigen Prüfungen.
    - Testlauf 1 gegen die letzte gespeicherte VIES-Prüfung je UID (grob verglichen über PLZ und Straße): gleich 297, gleicher Ort mit anderer Straße 39 (oft nur Schreibweise, z. B. Ł/L oder Đ/D), anderer Ort 39 (z. B. Agrana Gmünd/Wien, Hofer-Lager/Zentrale, Postfach statt Straße). Ohne gespeicherte VIES-Prüfung 2.286, DE/ES 967, ohne UID 163, Drittland 25. Für einen vollständigen Abgleich sind also rund 2.300 VIES-Abfragen nötig.
    - Vorhanden: `ViesVatService` (Abfrage), `VatComparisonService` (Ähnlichkeit, ok ≥ 92 / Warnung ≥ 72), `ShippingnetAddressFormatService::text` (zerlegt den VIES-Text in Straße, PLZ und Ort).
25. (19.11.2026) Zu Nr. 24, Antworten des Nutzers:
    1. Die Schwellen für „gleich“ werden erst nach einem Testlauf festgelegt. Der Testlauf zeigt dafür je Fall den Ähnlichkeitswert TL ↔ VIES.
    2. Länder ohne VIES-Adresse (DE, ES, Drittland, ohne UID): Die TL-Adresse wird Hauptadresse.
    3. VIES nicht erreichbar oder Adresse nicht zerlegbar: über eine Warteschlange erneut prüfen.
    4. Die VIES-Regel gilt nur für neu anzulegende Unternehmen. Bei Bestandskunden bleibt die WeConnect-Hauptadresse (Nr. 21).
    5. Schreibweise: Weicht die TL-Adresse nur in Groß-/Kleinschreibung von VIES ab, wird die TL-Schreibweise übernommen, sonst die VIES-Schreibweise. VIES schreibt oft alles groß.
    6. VIES-Abfragen gedrosselt im Translogica-Worker, die Ergebnisse werden in `customer_vat_checks` gespeichert.
26. (19.11.2026) Zu Nr. 24/25:
    1. Solange eine UID in der VIES-Warteschlange steht, wird das Unternehmen vorläufig mit der TL-Adresse angelegt. Nach der VIES-Prüfung wird es korrigiert (Variante a).
    2. Länder ohne VIES-Adresse mit mehreren TL-Nummern zur selben UID: Hauptadresse wird die FiBu-Adresse mit den meisten Rechnungen seit 2022. Ist das nicht eindeutig, wird der Kunde mit „Abgleich offen“ markiert und kommt in den Wochenreport.
    3. Darstellung im Testlauf freigegeben: zusätzliche VIES-Zeile in „Abweichungen und Hinweise“ (Adresse, Übereinstimmung in %, Schreibweise), Rolle „Hauptadresse aus VIES“ bzw. „TL-Adresse: Niederlassung + Rechnungsadresse“, Zustände „VIES-Prüfung ausstehend“ und „keine VIES-Adresse“, Kategorie-Button „VIES abweichend“. Keine neue Spalte.
27. (19.11.2026) **Bestandskunden: VIES zieht.** Liefert VIES eine Adresse und weicht die bisherige WeConnect-Hauptadresse davon ab, wird die VIES-Adresse Hauptadresse. Die bisherige Adresse wird Niederlassung. Das gilt nach der Antwort des Nutzers allgemein, wenn VIES eine Adresse liefert. Anlass war die Nachfrage zu Fällen, in denen TL = VIES und WeConnect ≠ VIES ist. Bestandskunden-Vergleich: `WeConnect-Auswertungen/translogica-bestandskunden-vergleich-20261119.xlsx`.
    - Umgesetzt im Testlauf (nur Anzeige), Paket `_manual/translogica-vies-abgleich.md`, Migration 520. Vorläufige Schwelle für „gleich“: gleiche PLZ und Straße normalisiert gleich oder Ähnlichkeit ab 92 %. Endgültig legt sie der Nutzer nach dem Testlauf fest.
28. (19.11.2026) Die Schwellwerte sind in den Einstellungen pflegbar, die Startwerte werden übernommen: ab 92 % gleich, ab 72 % Prüffall, darunter verschieden. Abweichende Hausnummern gelten nie als gleich. Die Hauptadresse trägt zusätzlich „Rechnungsadresse“, wenn sie die FiBu-freigegebene TL-Adresse ist. Die Zeile „VIES-Prüfungen: N offen“ bleibt.
29. (19.11.2026) **Ansprechpartner-Felder** (alle Mandanten, Migration 521, Paket `_manual/ansprechpartner-zusatzfelder.md`):
    - Übernommen aus `AddressContact`: Vor-/Nachname, E-Mail, Telefon, Mobil wie bisher. Neu: Anrede (`Salutation.Title` Herr/Frau/Firma → `salutation`), Titel (`AcademicTitle` → `title`), `ResponsibleFor` → Abteilung (`department`), Hauptkontakt (`IsMainContact` → `is_primary`), FiBu-Standard (`IsDefaultForFIBU` → Zuständigkeit „Rechnungen“), Mahnung (`IsDefaultForDunning` → neue Zuständigkeit „Mahnung“), CMR-Anfrage (`IsForCMRRequest` → neu), Zahlungsavis (`IsDefaultForPaymentAdvice` → neu), Privattelefon (`PhonePrivate` → neu), Sprache (`DefaultCfgLanguageID` → `CfgLanguage.CultureName` → ISO-639-1 → neu `language_code`; in WeConnect Auswahl aller Sprachen).
    - Nicht übernommen: Fax, `Comment` (nicht entschieden), Palettensaldo und Rundschreiben gesperrt (in TL leer).
    - Niederlassung: Hängt der Kontakt in TL an einer Adresse, die in WeConnect als Niederlassung verknüpft ist (`customer_external_ids`), wird `customer_contacts.customer_address_id` gesetzt. TL-Niederlassungen, die in WeConnect noch nicht angelegt sind, bekommen erst nach ihrer Anlage eine Zuordnung.
    - Telefonnummern: 95 % beginnen mit `+` oder `00` (11.099 befüllt im Importumfang). Die TL-Gliederung bleibt, sicher geändert wird nur `00` → `+`, `(0)` nach der Landesvorwahl, Leerzeichen. Nicht sicher umwandelbare Nummern (national, ohne Kennung, mehrere, mit Text, rund 577) werden unverändert übernommen und als „nicht international“ gekennzeichnet. Das ist eine ausdrückliche Ausnahme von der globalen Telefonregel.
    - Vorhandene WeConnect-Kontakte auffüllen: leere Felder füllen; abweichendes Telefon/Mobil/Privattelefon → „Telefon 2“, abweichende E-Mail → „E-Mail 2“, jeweils wenn leer; sonst und bei anderen Abweichungen (Anrede, Titel, Name, Abteilung, Sprache, Niederlassung) bleibt WeConnect, die Abweichung kommt in die Notiz. Zuständigkeiten werden nur ergänzt. Der Testlauf zeigt das je Kontakt („wird angelegt mit“, „wird ergänzt“, „in Notiz“); geschrieben wird erst im späteren Importschritt.
30. (19.11.2026) **Funktionspostfach** (alle Mandanten, Migration 522, Paket `_manual/funktionspostfach.md`):
    - Befund (TL_WEU, Importumfang, lesend): 15.315 aktive Kontakte, 6.308 ohne Vor- und Nachnamen. 6.288 davon haben eine E-Mail, 5.984 eine Zuständigkeit (FiBu, Mahnung, Avis oder CMR). Kombinationen: nur Mahnung 3.035, nur FiBu 1.444, FiBu + Mahnung 1.427, weitere mit CMR/Avis ca. 50, ohne Zuständigkeit 323. Davon sind 1.527 in TL Hauptkontakt.
    - Neues Kennzeichen „Funktionspostfach“ (`is_function_mailbox`) mit Bezeichnung (`function_label`). Anrede und Name sind dann nicht nötig, angezeigt wird die Bezeichnung.
    - Import: Jeder TL-Kontakt ohne Vor- und Nachnamen wird Funktionspostfach. Die Bezeichnung entsteht aus den Zuständigkeiten in der Reihenfolge „Rechnungen, Mahnung, CMR-Anfrage, Zahlungsavis“, ohne Zuständigkeit „Allgemein“. Anrede und Titel werden nicht übernommen, Hauptkontakt unverändert. Bestehende Personen werden nicht umgewandelt.
    - Nicht in den Kontaktauswahlen bei Leads (inkl. Termin-Teilnehmer und Mail-Zuordnung) und Angeboten, nicht in Kooperationsvereinbarung und Preisanfrage. Keine automatische Zuordnung als Ansprechpartner über die Absenderadresse. Als Mail-Empfänger bleibt es auswählbar, mit der Anrede „Sehr geehrte Damen und Herren“. In der Angebotsmail nur durch Eintippen, weil sie keine Kontaktauswahl hat. Übrige Bereiche (Ausschreibungen, Newsletter, SMS, Telefonsuche, Adressbuch, Portal, Kundenlink-Mail) unverändert.
    - TL-Kontakte ohne Namen und ohne E-Mail werden nicht importiert (Nutzer 19.11.2026; laut Auswertung vom 19.11.2026 20 Kontakte). Testlauf und Auffüllplan überspringen sie bereits (`contactKey()` leer).
31. (19.11.2026) **Regel „Schreibweise VIES + Auffüllen“ und Matchcode** (alle Mandanten, Migration 525, Paket `_manual/translogica-vies-schreibweise.md`). Anlass: Fall TL 210414 (VIES-Adresse vorhanden, gleiche Adresse, andere Schreibweise).
    - „Nur Schreibweise anders“ wird über den Schreibvergleich festgestellt (`TranslogicaViesMatch::keysEqual`: Straße/Str./strasse, Bindestrich, Leerzeichen, Umlaut, Akzent, Groß-/Kleinschreibung), nicht über den VIES-Wert 100 %. Befund Lauf 5: 44 Fälle mit 100 % waren inhaltlich anders (VIES kürzt „Krems/Donau“, „Hart b.Graz“, „O-Kernstock-G“, nennt andere Orte „Edt b.Lambach“, „Bad Aussee“).
    - Dann gilt die VIES-Schreibweise. Ausnahmen: Unterscheidet sich der WeConnect-Wert nur in der Groß-/Kleinschreibung, bleibt WeConnect („Oberwart“ nicht „OBERWART“; ersetzt für bestehende Unternehmen die Schreibweisenregel aus Nr. 25). Italien: Hängt VIES die Provinz an den Ort an („Milano Mi“, „Ora .Auer. Bz“), bleibt der WeConnect-Ort.
    - Regelfälle werden beim späteren Import ohne Prüfung übernommen. Voraussetzungen: VIES-Adresse vorhanden, WeConnect-Hauptadresse gleich VIES, Adressfelder nur Schreibweise, alle übrigen Abweichungen füllen leere WeConnect-Felder (Zahlungsziel, Skonto, Name 2, UID, TL-Nummer, neue Ansprechpartner, Auffüllen vorhandener Ansprechpartner). Ansprechpartner-Abweichungen, die als Notiz festgehalten werden, gehören dazu (Nutzer 19.11.2026). Nicht unter der Regel: Überschreiben (Name, Zahlungsziel, Kundenart), neue oder geänderte Niederlassungen. Fälle nur mit Auffüllen (ohne Schreibweise) gehören dazu. Hausnummern-Schreibweisen aus VIES („10a“ → „10 a“, „2a“ → „2/a“) werden übernommen (Nutzer 19.11.2026).
    - Testlauf: eigene Rubrik „Unstrittig“ nach „Ändern“ (Kategorie `rule`, grünes Badge, Nutzer 19.11.2026), Zeile „Regel: Schreibweise VIES + Auffüllen – ohne Prüfung“ statt „Schreibweise: VIES“ (Kennzeichen `plan.rule = spelling_fill`). Diese Fälle zählen nicht mehr unter „Ändern“.
    - Matchcode (`Address.MatchCode`, je Adresse, firmenübergreifend, nvarchar(150), bei allen Adressen befüllt) wird je Adresse übernommen: `customers.tl_match_code` und `customer_addresses.tl_match_code`. Translogica ist führend, der Abgleich übernimmt jede Änderung. Nur lesend in WeConnect: Kundenformular „Stammdaten“ neben „Rechtlicher Name“ (nur bestehende Unternehmen), Niederlassung „Translogica“ neben „TL-/BMD-Nummer“, Kundenübersicht „Systemnummern“. Durchsuchbar in Firmen-Livesuche (Wenzel- und Mandantenpfad), Kundenliste und Adresssuche; nicht in der Dubletten-Suche der Lead-Erfassung.
    - Datenprüfung Lauf 5 (prod, lesend, nachgespielt): 132 von 363 „Ändern“-Fällen fallen unter die Regel (36 Schreibweise + Auffüllen, 96 nur Auffüllen); alle 36 Schreibweisen-Änderungen sind reine Schreibweisen. Nicht unter der Regel: 231 (Name überschreiben 90, keine VIES-Adresse 88, Adresse inhaltlich anders 61, Niederlassung geändert 49 / neu 22, Zahlungsziel überschreiben 30, UID 3; Mehrfachnennung).
32. (19.11.2026) **WeConnect-Niederlassung an der VIES-Adresse wird Hauptadresse** (alle Mandanten, Anlass TL 209367 CF Austria: WeConnect-Hauptadresse Bruck falsch, TL und VIES St. Michael richtig, St. Michael war in WeConnect Niederlassung).
    - Weicht die WeConnect-Hauptadresse von VIES ab und gibt es eine WeConnect-Niederlassung an der VIES-Adresse (Einstufung „gleich“), wird diese Niederlassung Hauptadresse. Ihre Zuordnungen (Ansprechpartner, SN-/TL-Nummern, Ladezeiten, Notiz) gehen beim Import an die Hauptadresse; der Niederlassungsdatensatz entfällt. Eine TL-Niederlassung, die mit dieser Niederlassung verknüpft ist, wird keine eigene Niederlassung.
    - Die bisherige WeConnect-Hauptadresse wird Niederlassung. Hat sie dieselbe Adresse wie eine neue TL-Niederlassung oder die TL-Hauptadresse, die Niederlassung wird, entsteht nur eine Niederlassung, verknüpft mit der TL-Adresse (vorher doppelt).
    - „Niederlassungen können keine abweichende UID haben“ (Prüfregel): Eine TL-Adresse mit anderer UID unter derselben TL-Nummer wird keine Niederlassung. Das ist bereits Prüffall („Mehrere UIDs unter derselben TL-Nummer“); Lauf 6: 0 Fälle.
    - Testlauf: Kategorie bleibt „VIES abweichend“; Spalte „Rolle“ zeigt „WeConnect-Niederlassung wird Hauptadresse: <Name, PLZ Ort>“ (`plan.promote_branch_id`).
    - Buchstabe an der Hausnummer: Eine Niederlassung „Hauptstraße 1a“ gilt als gleich mit VIES „Hauptstraße 1“ und geht in der Hauptadresse auf (Nutzer 19.11.2026, Bsp. 201958 Essity).
    - Ort aus VIES gilt auch bei übernommener Niederlassung (Nutzer 19.11.2026, Bsp. 209367: „St.Michael/Stmk.“ für St. Michael in Obersteiermark ist richtig).
    - Lauf 6 (lesend nachgespielt): 8 Fälle mit Niederlassung an der VIES-Adresse (209367, 209678, 202110, 201958; Prüffall: 257057, 203595, 210260, 203663), 15 weitere Fälle ohne doppelte Niederlassung. Sonst keine Änderung.
33. (19.11.2026) **Neue Unternehmen: Prüffälle vor dem Anlegen** (alle Mandanten). Befund Lauf 9 (lesend): 2.997 „Neu“.
    - UID laut VIES ungültig (110) → Prüffall „UID laut VIES ungültig.“
    - Dubletten-Verdacht (58): gleicher Name ohne Rechtsform (`TranslogicaSyncComparison::companyKey`) oder gleiche Straße + PLZ wie ein WeConnect-Kunde mit anderer UID → Prüffall mit Hinweis „Ähnlich (gleicher Name / gleiche Adresse)“ und Link zum Kunden; Entscheidung je Fall (neu anlegen oder zuordnen). Meist Konzerngesellschaften (DSV, Kühne + Nagel, Gebrüder Weiss, PORR), einzelne evtl. veraltete UID (Silkem, Bertschi, Jeka).
    - Danach bleiben 2.831 „Neu“: Hauptadresse aus TL; VIES ausstehend/nicht zerlegbar vorläufig nach TL (Nr. 26); ohne UID nur Privat (35) und Drittland.
    - Vorgabe für den Import: 100 UIDs sind in mehreren Mandanten neu. Der gemeinsame Kundenstamm (Nr. 1) verlangt, das Unternehmen (Name, Adresse, UID, Niederlassungen, Ansprechpartner) nur einmal anzulegen. Je Mandant entstehen nur die mandantenbezogenen Daten: TL-Nummer dieser Firma (Nr. 7) und eine Zeile in `customer_tenant_relations` (Zahlungsziel, Skonto, Status, Zuständigkeiten). Sichtbarkeit hängt nicht daran (Suche über LEFT JOIN).
    - Keine eigene Rubrik für unauffällige Neuanlagen (Nutzer 19.11.2026).
34. (19.11.2026) **Echter Import – Entscheidungen** (alle Mandanten; Details `_manual/translogica-import-vorbereitung-upload.json`):
    - Hauptkundennummer neuer Unternehmen aus der WeConnect-Serie (`CustomerNumberService`, K + 5 Ziffern); TL-Nummer bleibt je Mandant getrennt.
    - Kundenbetreuer bleibt leer (TL-Betreuer bei 5.028 von 5.049 Adressen leer); Nachpflege über Kundenlisten-Filter „Kundenbetreuer: Ohne Zuordnung“.
    - Kundenart: Firma → Unternehmen, Privatperson → Privatperson, Intercompany → neue Kundenart „Intercompany“ (Migration 526).
    - Feldhoheit Import und täglicher Abgleich: Firmenname und Zahlungsziel/Skonto (je Mandant) aus TL überschreiben; Hauptadresse täglich nach den VIES-Regeln; Matchcode und Haupt-/Niederlassung aus TL; Ansprechpartner nur ergänzen.
    - „Unstrittig“ umfasst damit auch Name- und Zahlungsänderungen aus TL (Lauf 12: 195 statt 132).
    - Alte CAS-TL-Nummern werden nach Nr. 12 ersetzt; Umsatztabelle leer, keine Fehlzuordnung.
    - Probelauf mit lokaler Kopie der Echtdaten in der isolierten MariaDB (Nutzerzustimmung), danach löschen.
    - Ablauf: Stufen (Unstrittig → Neu in Teilmengen → Ändern/VIES nach Durchsicht; Prüffälle nie automatisch), Freigabe je Schreiblauf, Sicherung vorher, Zeilenprotokoll mit Vorwerten zur Rücknahme, frischer Vergleich beim Schreiben, idempotent über TL-Adress-ID, Hintergrund-Worker.
