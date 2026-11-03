# Paket B – Kundendaten je Mandant: Konzept

Stand 02.11.2026. Grundlage: Code-Inventar (lesend) und Nutzerentscheidungen aus `../projektauftrag-mandantenfaehigkeit.md` (insbesondere 2 und 13) sowie Paket A (`mandantenfreigaben-konzept-2026-11-02.md`). Noch keine Umsetzung.

## Befunde (aus dem Code gelesen)

- **Routen:** Unter den Kundenpfaden ist nur `/system/customers/tender-originals` mandantenfähig markiert. Alle anderen Kundenseiten sind für andere Mandanten nach Regel 13 gesperrt.
- **Kopplung an Angebote:** Der vorbereitete Mandantenweg für Liste, Detail, Formular und Suche (`TenantCustomerRelation`, `TenantCustomerQuerySource`, `TenantCustomerSearch`) hängt an `OfferReadMode`, also an der Angebotsfreigabe. Die vorgesehene Reihenfolge „Kunden vor Angeboten“ lässt sich so nicht umsetzen.
- **Ohne Mandantenweg:** Kontakte, Adressen, Logo, Dublettenprüfung, Preislisten, Portal- und Bestellzugang.
- **Protokoll gemeinsamer Stammdaten:** Änderungen an Name, UID oder Adresse werden nur über `Audit::log('customer.updated')` protokolliert, ohne Mandant und ohne Vorher-/Nachher-Werte.
- **Kontakte:** speichern Ersteller und Zeitpunkt, aber **nicht den Mandanten** (Anforderung A18 offen).
- **Rechte:** nur globale Rechte (`customers.view/edit`). Es gibt keinen Aktions-Resolver und keinen Rollenstandard-Katalog für Kunden.
- **Produktive Beziehungsdaten:** `customer_tenant_relations` enthält für Wenzel nur Zahlungsziel, Fakturenlauf und Skontostaffeln, kopiert durch `CustomerPaymentRollout`. Status, Betreuung, Notizen, Finanzdaten und Potential stehen weiterhin in `customers`. Die Prüfung „Bestandskunden übernommen“ auf der Freigabeseite prüft nur die Existenz der Zeile und wird korrigiert.
- **Weitere Leser:** Rund 15 Stellen außerhalb der Kundenseiten lesen Status oder Betreuer direkt aus `customers`, darunter Dashboard, Adressbuch-Sync, Umsatzauswertung, Mail-Zuordnung und Zahlungsbedingungen im Angebot. Außerdem gibt es sechs fest codierte Wenzel-Rückfälle.

## Kernfolgerung

Für **andere Mandanten** (Global Mind usw.) brauchen nur die Kundenseiten selbst einen vollständigen Mandantenweg. Alle übrigen Module bleiben für sie nach Regel 13 gesperrt.

Der **Bestandsmandant** Wenzel bleibt auf dem bisherigen Weg (Entscheidung 1). Erst eine spätere, eigene Umschaltung von Wenzel braucht:
- die vollständige Übernahme der Wenzel-Werte;
- die Umstellung der rund 15 weiteren Leser;
- die Umstellung der bisherigen Schreibwege.

Paket B wird deshalb geteilt:

- **B-I (anderer Mandant arbeitsfähig):**
  - Kundenweg an die Freigabe `customers` binden statt an `offers`.
  - Rechte je Mandant mit Rollenstandards.
  - Mandantenweg für Liste, Detail, Formular, Suche, Kontakte, Adressen, Logo und Dublettenprüfung.
  - Protokoll gemeinsamer Stammdaten mit Mandant, Benutzer und Vorher-/Nachher-Werten.
  - Herkunft neuer Kontakte (Mandant, Benutzer, Zeitpunkt).
  - Fest codierte Rückfälle im Kundenbereich verallgemeinern.
  - Allgemeiner Einrichtungsdienst für Bereiche und Rollen je Mandant.
- **B-II (Wenzel-Umschaltung):** vollständige Datenübernahme mit Abgleich, Umstellung der weiteren Leser und Schreibwege, danach Freischaltung für Wenzel. Wird gesondert abgestimmt.

Preislisten, Portal-, Bestell- und Anfragezugang sind nach der Bestandsmatrix „M + F“. Sie sind in B-I nur enthalten, wenn der Nutzer das entscheidet (siehe offene Entscheidungen).

## Offene Nutzerentscheidungen

Beantwortet am 02.11.2026:

- **B1 – Kundenliste:** Jeder Mandant sieht den gesamten gemeinsamen Kundenstamm. Mandanteneigene Werte (Status, Betreuung, Konditionen, Notizen, Potential) sind beim jeweiligen Mandanten leer, bis er sie pflegt. Es werden keine Wenzel-Werte kopiert.
- **B2 – Rollenstandards wie bei Ausschreibungen:**
  - Admin, Innendienst (`sales_internal`) und Kundenbetreuer (`sales_external`) lesen und bearbeiten, einschließlich gemeinsamer Stammdaten, Kontakte und Adressen.
  - Disponent und Leser lesen nur.
  - Löschen darf nur Admin.
  - Je Benutzer übersteuerbar über die bestehende Rechteverwaltung.
- **B3 – Zugänge und Preislisten später:** Preislisten, Portal-, Bestell- und Anfragezugang bleiben für weitere Mandanten gesperrt (Hinweisseite) und folgen in einem eigenen Paket.
- **B4 – Aufteilung:** Zuerst B-I (weitere Mandanten arbeitsfähig, Wenzel unverändert), danach B-II (Wenzel-Umschaltung) gesondert.

## Arbeitsschritte B-I

1. **Kundenmodus:** eigener Modus `CustomerReadMode` (Notabschaltung über die `.env`, im lokalen Pilot wie bisher; sonst Freigabe `customers` des aktuellen Mandanten). `TenantCustomerRelation` liest diesen statt `OfferReadMode`. `OfferReadMode` setzt den Kundenmodus voraus.
2. **Rechte:** Kunden-Aktionskatalog mit Resolver für den Scope `customers` und Rollenstandards nach B2.
3. **Einrichtungsdienst je Mandant:** legt für jeden Mandanten allgemein Scopes (deaktiviert), die fünf Rollen und die Rollenstandards für Kunden und Ausschreibungen an. Er arbeitet idempotent und protokolliert. Die Seite „Mandantenfreigaben“ bekommt dafür eine Aktion „Grundausstattung einrichten“; das ist eine Ergänzung des freigegebenen Entwurfs und wird vor der Umsetzung vorgelegt.
4. **Mandantenweg Kundenpflege:** Liste, Detail, Formular, Suche, Kontakte, Adressen, Logo und Dublettenprüfung werden mandantenfähig (`tenantReady`), mit den Rechten aus Schritt 2.
5. **Protokoll gemeinsamer Stammdaten:** Mandant, Benutzer und Vorher-/Nachher-Werte für Kunde, Kontakt und Adresse. Neue Kontakte speichern ihren Mandanten (A18).
6. **Fest codierte Rückfälle im Kundenbereich:** Umstellung auf `tenant_operation_primary` bzw. den Anfragekontext.
7. **Freigabeprüfung:** korrekte Bestandsprüfung für den Bestandsmandanten (Vollständigkeit statt Existenz) und `IMPLEMENTED['customers']` erst nach vollständigen Tests.

Wenzel bleibt in B-I unverändert auf dem bisherigen Weg.

## Weitere Entscheidungen und Festlegungen (02.11.2026)

- **B5 – Notabschaltung Kunden:** eigener globaler Schalter `TENANT_CUSTOMER_READS`. Vor der ersten Kunden-Freischaltung muss er in der Live-`.env` gesetzt werden; das ist ein Online-Eingriff mit gesonderter Freigabe und lokal identisch. Der Schalter je Bereich ist auf der Freigabeseite Voraussetzung, einheitlich für alle drei Bereiche.
- **B6 – Abschnitt „Grundausstattung“** auf der Seite „Mandantenfreigaben“ freigegeben.
  - Er richtet die fünf Rollen, die Bereiche sowie die Rollenstandards für Kunden (B2) und Ausschreibungen (wie Wenzel) ein.
  - Er legt nur Fehlendes an und überschreibt bestehende Werte nie.
  - Bestätigung mit Begründung und Protokoll; Benutzer werden nicht zugeordnet.
- **Abgeleitete Festlegung (aus dem Code):**
  - Die Grundausstattung legt Bereiche und Richtlinien **geschlossen** an.
  - Das Freischalten eines Fachbereichs öffnet dessen Bereiche, das Sperren schließt sie wieder.
  - Die Mailbereiche der Ausschreibungen (`tenders.delivery`, `tenders.delivery.reconcile`) bleiben von der Freigabe unberührt.
  - Migration 479 erweitert die Protokolltabelle um die Grundausstattung.
