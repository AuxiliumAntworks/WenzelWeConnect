# Paket B-II – Umschaltung Kundendaten Wenzel: Konzept

Stand 03.11.2026. Grundlage: Code-Inventar vom 03.11.2026 (lesend, Fundstellen stichprobenartig nachgeprüft), Paket B-I (produktiv hochgeladen, Nachprüfung bestanden). Noch keine Umsetzung.

## Befunde

### 1. Freischalten bedeutet für Wenzel auch eine sichtbare Änderung

„Kundendaten freischalten“ setzt für Wenzel `CustomerReadMode` und damit den Mandantenkontext der Kundenseiten. `app/Views/customers/show.php` zeigt dann Mandanten-Varianten statt der bisherigen Wenzel-Darstellung:

| Stelle | Bisher | Mit Mandantenkontext |
| --- | --- | --- |
| :252 und :253 | Formular für die Standard-Angebotskontakte | Button „Betreuung bearbeiten“ |
| :426 | Button „Auswertung“ (Angebotsanalyse) | entfällt |
| :427 und :469 | Angebote und Ausschreibungen | Mandantenlisten |
| :495 | Dokumente | `tenant-documents.php` |
| :532 | Umsatz | `tenant-revenue.php` |
| :664 | Leads | `tenant-leads.php` |

Hinzu kommt: Beim Speichern im Mandantenweg (`TenantCustomerRelation::save`) gelten eigene Regeln.
- Status nur `active`, `inactive`, `blocked` oder `archived`.
- Betreuer nur aus den Kontakten des Mandanten.
- Potential nicht bearbeitbar.

Eine Umschaltung der Seiten wäre damit eine Änderung von Darstellung und Ablauf für Wenzel. Nach `AGENTS.md` (Echtbetriebsschutz) ist sie ohne ausdrückliche Entscheidung nicht zulässig.

### 2. Rund 30 weitere Leser und 12 Schreibwege nutzen die Wenzel-Spalten in `customers`

Betroffene Module und Programmteile:
- Dashboard, Adressbuch-Sync (M365), Benachrichtigungen an Kundenbetreuer;
- Zuweisungsanfragen Kundenbetreuer, Auswertung kommerzieller Status;
- Mailzuordnung (WeMail, Lead-Mail, Mail-zu-Angebot), Newsletter-Zielgruppe;
- Kundenportal, Transportaufträge, UID-Monatsprüfung, Abgleichsimport, Routentool, Benutzer-Neuzuordnung;
- ADDRESS0/BMD-Import und Anfrage-Eingang.

Schreibwege außerhalb des Kundenformulars:
- Zuweisung Kundenbetreuer (`SalesAssignmentService::saveCustomer`);
- Standard-Angebotskontakte (`CustomerOfferContactService`);
- Kontaktlöschung (`TenantContactEditor`, `ContactSettingsController`);
- Benutzer-Neuzuordnung (`UserReassignmentService`);
- Importe (`Address0ImportAnalysisService`, `PublicRequestRepository`).

Die Zahlungsdaten (Zahlungsziel, Fakturenlauf, Skontostaffeln) sind seit dem Zahlungs-Rollout bereits umgestellt (`CustomerPaymentRollout`, produktiv aktiv). Das ist das bewährte Muster: Übernahme wiederholbar und mit Prüfwert, danach liest und schreibt Wenzel nur noch aus den Mandantenwerten.

### 3. Fehler im bestehenden Mandantenweg (unabhängig von Wenzel)

Diese Stellen betreffen auch weitere Mandanten, sobald sie Kundendaten nutzen:
- `TenantContactEditor.php:74`: Das Löschen eines Kontakts leert die Betreuung nur in `customers`, nicht in `customer_tenant_relations`.
- `TenantCustomerDocumentLookup.php:30`: liest die Betreuung aus `customers`.
- `CustomerActivityNotificationService.php:20`: wird auch aus Mandantenwegen aufgerufen (`TenantOfferLeadFollowUp`, `TenantOfferRelatedDocumentDeleteController`) und benachrichtigt dann den Wenzel-Betreuer.

## Kernfolgerung

B-II lässt sich in zwei Stufen trennen:

- **B-II-a – Datenbasis ohne sichtbare Änderung:**
  - einmalige, wiederholbare Übernahme der Wenzel-Werte in `customer_tenant_relations`, mit Abgleich;
  - danach hält jeder Wenzel-Schreibweg beide Speicherorte gleich (Spiegelbetrieb);
  - Wenzel arbeitet weiter auf den bisherigen Seiten, alle Leser bleiben unverändert und korrekt;
  - die Vollständigkeitsprüfung auf der Freigabeseite wird grün;
  - zusätzlich die Fehler aus Befund 3 beheben.
- **B-II-b – Umschaltung der Wenzel-Kundenseiten:**
  - erst nach einem Vorher/Nachher-Vergleich aller Unterschiede aus Befund 1;
  - jede Abweichung wird einzeln entschieden oder an den Bestand angeglichen;
  - offen ist außerdem, welche Rechte Wenzel-Benutzer im Mandantenweg erhalten (Rollenstandard B2 wäre strenger als die heutigen globalen Rechte).

## Offene Nutzerentscheidungen

Beantwortet am 03.11.2026:
- **B7 – Umfang:** zuerst B-II-a (Datenbasis ohne sichtbare Änderung). B-II-b folgt gesondert nach einem Vorher/Nachher-Vergleich.
- **B8 – Datenhaltung:** Spiegelbetrieb. Jeder Wenzel-Schreibweg hält `customers` und `customer_tenant_relations` in derselben Transaktion gleich. Die Leser bleiben unverändert und werden später modulweise umgestellt; die Altspalten werden erst am Ende entfernt.
- **B9 – Übernahme:** über eine Aktion auf der Seite „Mandantenfreigaben“. Den Entwurf lege ich vor der Umsetzung vor.

## Technische Festlegungen B-II-a (aus dem Code abgeleitet)

- **Gespiegelte Felder:** die Felder aus `TenantCustomerRelation::FIELDS` ohne `payment_terms_days` und `invoice_cycle`, soweit sie in beiden Tabellen existieren. Lokal sind das 11, weil `potential_*` in `customers` fehlt; der Live-Stand wird vor dem Upload lesend geprüft. Die Zahlungsdaten sind seit dem Zahlungs-Rollout führend in den Mandantenwerten. `CustomerFormService` schreibt sie dann nicht mehr nach `customers` (:323–324); die Altspalten veralten dort.
- **Vollständigkeitsprüfung:** Sie lässt die Zahlungsfelder aus, solange der Zahlungs-Rollout aktiv ist; sonst bliebe sie dauerhaft rot.
- **Spiegeldienst:** ein zentraler, mengenbasierter Abgleich `customers` → Beziehungszeile des Bestandsmandanten (`INSERT … SELECT … ON DUPLICATE KEY UPDATE`).
  - Er wird für die betroffenen Kunden-IDs aufgerufen, bei Massenänderungen für alle abweichenden Zeilen.
  - `revision` bleibt unverändert. Sie ist Teil des Prüfwerts im Zahlungsformular; eine Erhöhung würde offene Wenzel-Formulare mit einer Konfliktmeldung abweisen.
  - Der Spiegel wirkt nur bei aktivem Zahlungs-Rollout. Sonst würde `CustomerPaymentRollout` an vorhandenen Zeilen ohne Übernahmevermerk abbrechen.
  - Zahlungsfelder und Zeilen anderer Mandanten bleiben unberührt.
  - Das Protokoll liefert weiterhin `customer_master_audit` des auslösenden Schreibwegs.
  - Ohne Bestandsmandant oder Tabelle gibt es keine Wirkung.
- **Kein Datenbank-Trigger:** Die Logik bleibt sichtbar im Anwendungscode. Abweichungen durch direkte Datenbankeingriffe zeigt die Vollständigkeitsprüfung; die Übernahme lässt sich jederzeit wiederholen.
- **Schreibwege mit Spiegelaufruf:**
  - Kundenformular (Anlegen und Bearbeiten);
  - Standard-Angebotskontakte, Kundenbetreuer-Zuweisung, `fillUnassignedSales`;
  - Kontaktlöschung (Einstellungen und Mandantenweg), Benutzer-Neuzuordnung;
  - ADDRESS0/BMD-Import, Anfrage-Eingang.
- **Kunden werden nicht hart gelöscht:** Es gibt keinen Löschweg für `customers`. Die Fremdschlüssel der Beziehungstabelle (`ON DELETE RESTRICT`) bestehen bereits für die Zahlungszeilen.

## Umsetzung B-II-a (03.11.2026)

- Lokal umgesetzt und geprüft. Übergabe und Nachweise: `_manual/kundendaten-wenzel-spiegel.md`.
- **Zusätzliche Schutzmaßnahme:** Beim Bestandsmandanten bleibt die bestehende Prüfzeile „Mandantenweg für alle Funktionen umgesetzt“ für Kundendaten unerfüllt, bis B-II-b umgesetzt ist. Ohne diese Sperre ließe sich Wenzel nach der Übernahme umschalten, mit den sichtbaren Änderungen aus Befund 1.
- **Befund bei der Prüfung:** Der B-I-Ablauftest lief am 02.11.2026 ohne aktiven Zahlungs-Rollout. Unter Live-Bedingungen wurde er am 03.11.2026 wiederholt und ist grün.

## B-II-b – Bestandsaufnahme Vorher/Nachher (03.11.2026, lokal)

Methode: Dieselben Wenzel-Seiten wurden in der synthetischen Webinstanz einmal auf dem bisherigen Weg und einmal mit vorübergehend freigeschalteten Kundendaten für Wenzel erfasst, jeweils Text, Bedienelemente und Bildschirmfotos. Auf der Detailseite wurde jeder Reiter einzeln angeklickt. Die Testfreigabe ist danach wieder entfernt. Nachweise: `_manual/nachweise/kundendaten-wenzel-umschaltung-bestand-20261103/`.

**Ohne Unterschied:** Kundenliste, Kontakte (Übersicht und Anlage), Adressen.

**Mit Unterschied:**

| Stelle | Bisher | Mandantenweg |
| --- | --- | --- |
| Formular und Neuanlage | – | zusätzlicher Hinweis „Kunde und Mandantenbeziehung – Stammdaten gelten gemeinsam …“ |
| Detail: Standardkontakte | Livesuche „Innendienst Standard“/„Kundenbetreuer Standard“ mit „Zuständigkeit speichern“ | nur Button „Betreuung bearbeiten“ (Formular) |
| Detail: Reiter Umsätze | vorhanden (Unternehmen/Konzern, Monatsverlauf, Teams, Quellenvergleich, externe Nummern) | entfällt; Kennzahl „Umsatzmodul nicht geladen“ |
| Detail: Angebote | Auswertung, Filter Status und anbietendes Unternehmen, „In Angebotsliste öffnen“, „Angebot anlegen“, Tabelle | einfache Liste nach Angebotsrechten ohne Filter und Aktionen; nur Angebote mit Mandant (lokal 1 → 0) |
| Detail: Ausschreibungen | „In Ausschreibungsliste öffnen“, „Ausschreibung anlegen“ | nur Liste |
| Detail: Dokumente | Alle Dokumente, Neues Anschreiben, Adresskarten, Hochladen | nur Leseliste des Mandanten |
| Detail: Leads | Erklärtext, Vorstellungsvorlage, „Alle öffnen“, „Lead erfassen“ | nur Liste des Mandanten |
| Detail: Finanzdaten | Umschaltung der Zahlungsdaten je Mandant (Links GlobalMind, WeCombi) | entfällt |

**Nicht sichtbare Unterschiede (aus dem Code):**
- **Speichern:** Im Mandantenweg werden die Mandantenfelder nur in `customer_tenant_relations` geschrieben (`CustomerFormService` entfernt sie aus `customers`). Ohne Rückrichtung des Spiegels veralten die rund 30 Leser von `customers`.
- **Rechte:** Die Kundenaktionsrechte gelten je Mandant (Rollenstandard B2); dazu kommt der Grundsatz „gemeinsame Stammdaten bearbeiten“.
- **Grundausstattung Wenzel live** (Bildschirmfoto 03.11.2026): „Bereich und Richtlinie Kunden“ 1 von 2, „Rollenstandards Kunden“ 5 von 31.

### Entscheidungen B-II-b (03.11.2026)

- **B10 – Darstellung:** „Nur Datenquelle“. Wenzel liest und schreibt die Mandantenfelder aus den Mandantenwerten und behält alle bisherigen Abschnitte und Bedienelemente unverändert. Der Spiegel arbeitet in Rückrichtung weiter (Mandantenwerte → `customers`), damit die übrigen Leser stimmen. Die Mandanten-Varianten der Detailseite werden für Wenzel nicht verwendet.
- **B11 – Rechte:** wie heute. Für Wenzel bleiben die globalen Rechte `customers.view` und `customers.edit` maßgeblich; niemand verliert eine Möglichkeit.
- **B12 – B-II-b zurückgestellt (03.11.2026):** Mit B10 und B11 würde die Umschaltung für Wenzel nichts Sichtbares oder fachlich Unterscheidbares ändern, denn beide Speicherorte sind durch den Spiegel gleich. Wieder aufgenommen wird B-II-b mit der modulweisen Umstellung der Leser oder dem Ausbau der Mandantenansichten. Der Spiegel und die Sperre der Wenzel-Freischaltung bleiben bis dahin wirksam.


## Nachtrag 26.11.2026

B-II-b wird nach Nutzerentscheidung 26.11.2026 neu aufgenommen: Die Mandantenansichten werden generisch auf vollen Umfang ausgebaut (Option 2). B10 und B12 sind damit überholt, B11 ist durch E1 ersetzt. Konzept: `paket-b2b-kundenansichten-konzept-2026-11-26.md`.
