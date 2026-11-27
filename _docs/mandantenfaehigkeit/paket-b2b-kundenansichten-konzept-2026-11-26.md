# Paket B-II-b neu – Kunden-Detailseite: Mandantenansicht auf vollen Funktionsumfang (26.11.2026)

## Anlass und Entscheidung

Für die Wenzel-Umschaltung der Angebote (Schritt 3) müssen die Kunden für Wenzel freigeschaltet sein (`TenantAreaReleases::REQUIRES offers ⇒ customers`). Die Kunden-Freischaltung zeigt heute auf der Detailseite reduzierte Mandantenvarianten. **Nutzerentscheidung 26.11.2026 (Option 2):** Die Mandantenansichten werden generisch für alle Mandanten auf den vollen Funktionsumfang der bisherigen Ansicht ausgebaut. Es gibt keinen Wenzel-Sonderweg. Damit ändern sich auch die Ansichten für GlobalMind und WeCombi. Damit sind B10 (Wenzel behält die bisherigen Ansichten über einen eigenen Weg) und B12 (Zurückstellung) überholt. B11 wird durch E1 ersetzt.

## Grundsatzentscheidungen (Nutzer, 26.11.2026)

- **E1 – Rechte:** Jede Aktion wird über das Mandantenrecht ihres Bereichs geprüft (Rollen je Mandant, Aktionsrechte). Ist der Bereich im Mandanten nicht freigegeben, erscheint ein Schloss mit Tooltip (D12). Sysadmins haben Vollzugriff. Für Wenzel ist vor der Umschaltung ein Rollenabgleich nötig: Wenzels Mandantenrollen müssen die heutigen globalen Rechte abdecken.
- **E2 – Zeilenaktionen der Angebotsliste:** PDF, Bearbeiten und Freigabe erscheinen auch im Mandantenweg, wenn der Benutzer das jeweilige Recht im Mandanten hat. Das gilt für `offers/list-table.php` in `/system/offers` und im Unternehmensbereich, also auch sichtbar für GlobalMind und WeCombi.
- **E3 – Umsätze:** voller bisheriger Umfang (Unternehmen und Konzern, Monatsverlauf, Teams, Quellenvergleich, externe Nummern, Einlesen), aber nur mit den Umsätzen des aktuellen Mandanten. Summen werden je Währung getrennt. Die Konzernstruktur bleibt gemeinsam.
- **E4 – Reihenfolge:** 1 Angebote, 2 Ausschreibungen, 3 Leads, 4 Zuständigkeit, 5 Dokumente, 6 Umsätze. Jedes Teilpaket wird einzeln geprüft und bereitgestellt. Detailfragen werden vor dem jeweiligen Abschnitt gestellt.

## Lückenanalyse (Code-Stand 26.11.2026, Kernaussagen nachgeprüft)

| Abschnitt | Bisherige Ansicht | Mandantenansicht heute | Hinweise |
|---|---|---|---|
| Angebote | Filter für Status und anbietendes Unternehmen, „Zurücksetzen“, „In Angebotsliste öffnen“, „Angebot anlegen“, „Auswertung“ | nur Livesuche und Liste | `list-table.php:68/73` blendet PDF, Bearbeiten und Freigabe bei Mandant aus. Die bisherige Abfrage (`CustomerDetailSections.php:52-60`) filtert nicht nach Mandant. `CustomerOfferAnalysisService` hat keinen Mandantenbezug. |
| Ausschreibungen | Listen-Link, Anlegen, Bearbeiten, Verantwortlich, Priorität, Fristfarben | Titel, Status, Frist | Die bisherige Abfrage (`CustomerDetailSections.php:83-87`) filtert nicht nach Mandant und verknüpft globale `wenzel_contacts`. |
| Leads | Erklärtext, Vorstellung, „Alle öffnen“, Filter, Spalten Art, Angebot, Verantwortlich | Anlegen, Suche, Datum, Betreff, Status | Die Firmenvorstellung (Newsletter) ist nicht `tenantReady`. |
| Zuständigkeit | Livesuche direkt auf der Seite, „Änderung anfordern“ | Button „Betreuung bearbeiten“ (Formular) | Der bisherige Speicherweg schreibt globale `customers`-Spalten. |
| Dokumente | Alle Dokumente, Anschreiben, Adresskarten, Upload, Details | im Dokumentmodus bisheriges Markup mit Mandantendaten | `/system/documents` gehört zu keinem Bereich (`TenantAreaBoundary`). Bisherige Abfragen ohne Mandantenfilter. |
| Umsätze | voller Umfang | je Währung, je Quelle | `customer_external_ids` ohne Mandantenfilter. TL-Einlesestatus global. |
| Finanzdaten | gleich | gleich | UID-Prüfung noch zu klären (Grundfunktion). |

Live-Datenlage 26.11.2026: Dokumente 39 (alle Wenzel), Adresskarten 2 ohne Mandant (→ GM-4), Ausschreibungen 313 Wenzel und 1 WeCombi, Leads 1.266 Wenzel, Umsatzzeilen 286.733 Wenzel, 2.768 GlobalMind, 29.232 WeCombi.

Festgestellte Nebenbefunde:
- Der Wenzel-Nummernkreis im Mandantenweg steht bei 608, der Bestandsweg vergibt als Nächstes 1032. Vor der Angebots-Umschaltung angleichen.
- Die gemerkte Jahresauswahl im Umsatz-Reiter wirkt nicht: `$state` wird in `CustomerDetailSections::revenue()` nicht übergeben. Das betrifft auch Wenzel; Behebung im Teilpaket Umsätze.

## Prüfgrenzen

- Die Lückenanalyse ist aus dem Code abgeleitet. Die Vorher/Nachher-Aufnahme im Browser erfolgt je Teilpaket in einer Testumgebung mit Live-Schema (Schema-Abbild vom 26.11.2026, nur DDL) und synthetischen Daten.

## Teilpaket 1 – Angebote: Entscheidungen (Nutzer, 26.11.2026)

- **A1 – Kunden-Angebotsauswertung:** wird für alle Mandanten mandantengefiltert gebaut. Es zählen nur Angebote des aktuellen Mandanten im Rahmen der Leserechte; gesteuert über das Mandantenrecht „Auswertungen ansehen“ (`analytics.view`).
- **A2 – Umsatzpotenzial:** neue Mandanten-Aktionsrechte „Umsatzpotenzial ansehen“ und „Umsatzpotenzial bearbeiten“. Startwert in allen Mandanten: Rollen „Kundenbetreuer“ und „Administrator“. Sysadmins haben immer Zugriff. Live 26.11.2026: Jeder Mandant hat die Rollen Administrator, Innendienst, Kundenbetreuer, Lesender Zugriff und Disponent. Global haben heute die Rollen „Kundenbetreuer“ (7 aktive Benutzer) und „Angebots-Umsatzplanung“ (0) das Recht.
- Umfang aus E2: Zeilenaktionen sowie Freigabe-, Download-, Widerrufs- und Potenzialangaben der Angebotsliste im Mandantenweg wie im Bestandsweg, nach Mandantenrecht.

## Stand

- **Teilpaket 1 Angebote:** lokal geprüft und bereitgestellt am 26.11.2026 (`_manual/kundenansichten-angebote.md`, Migration 557). Nicht hochgeladen.
- Befund: Der Wenzel-Bestandsweg zeigte auf der Kundenseite Angebote aller Mandanten (live 22 Angebote bei 20 Kunden). **Nutzerentscheidung 26.11.2026: gesonderte Korrektur**, im selben Paket bereitgestellt. Bei Ausschreibungen dasselbe Muster (live 1 WeCombi-Ausschreibung): Nutzerentscheidung mitkorrigieren, bereitgestellt (`kundenseite-ausschreibungen-upload.json`). Teilpaket 1 hochgeladen (26.11.2026 per Hash bestätigt).
- **Teilpaket 2 Ausschreibungen:** lokal geprüft und bereitgestellt am 26.11.2026 (`kundenansichten-ausschreibungen-upload.json`, ersetzt `kundenseite-ausschreibungen-upload.json`). Rechte wie in der Ausschreibungsliste des Mandantenwegs (E1). Nicht hochgeladen.
- **Teilpaket 2:** hochgeladen (26.11.2026 per Hash bestätigt).
- **Teilpaket 3 Leads:** bereitgestellt am 26.11.2026 (`kundenansichten-leads-upload.json`).
- **Nutzerentscheidungen 26.11.2026:** Firmenvorstellung mandantenfähig, über ein eigenes Paket „Newsletter-Mandantenmodus“ (betrifft auch Wenzels Newsletter und den zurückgestellten GM-3b-1-Teil). Bis dahin Button gesperrt.
- **Befund:** Die Lead-Detailseite scheiterte bei weiteren Mandanten ohne Newsletter-Mandantenmodus (`LeadController.php:810`). Nutzerentscheidung: beheben, bereitgestellt (`lead-detail-newsletter-upload.json`).
- **Teilpaket 3:** hochgeladen (show.php per Hash bestätigt).
- **Teilpaket 4 Zuständigkeit:** bereitgestellt am 26.11.2026 (`kundenansichten-zustaendigkeit-upload.json`, Migration 559; 558 war parallel vergeben).
- **Teilpaket 4:** hochgeladen, Migration 559 ausgeführt (per Hash und Spalte bestätigt).
- **Teilpaket 5a Dokumente:** bereitgestellt am 26.11.2026 (`kundenansichten-dokumente-upload.json`).
- **Teilpaket 5b Adresskarten-Werkzeug:** bereitgestellt am 26.11.2026, gemeinsam mit 5a (`kundenansichten-dokumente-upload.json`, 7 Dateien).
- **Befund:** WeCombi erbt als Kartenbriefpapier den Grundwert, der Wenzels Angebotsbriefpapier ist. Nutzerentscheidung 26.11.2026: eigenes Briefpapier für WeCombi im Mandanten-Design hinterlegen, keine Codeänderung.
- **Teilpaket 6 Umsätze – Detailentscheidungen 26.11.2026:**
  - U1: Block je Währung. Bei einer Währung entspricht der Reiter dem Bestandsweg; jede weitere Währung erhält einen eigenen Block (Kennzahlen, Diagramme, Tabellen). Keine Summen über Währungen hinweg.
  - U2: „Externe Nummern“ und „Umsätze einlesen“ erscheinen auch im Mandantenweg, nur mit dem globalen Recht revenue.manage (Schlüsselpflege bleibt global).
  - U3: Bestehenden Fehler mitkorrigieren: Die Jahresauswahl wird je Unternehmen in der Sitzung gemerkt, in beiden Wegen, im Mandantenweg zusätzlich je Mandant.
  - Ist live 26.11.2026: Bereich „Umsätze“ ist bei keinem Mandanten freigeschaltet; Buchungen Wenzel 286.733 / GlobalMind 2.768 / WeCombi 29.232, alle Translogica, alle EUR.
- **Teilpaket 6 Umsätze:** bereitgestellt am 26.11.2026 (`kundenansichten-umsaetze-upload.json`, 7 Dateien, `tenant-revenue.php` löschen). Damit sind alle Abschnitte aus E4 umgesetzt.
- **Paket Newsletter-Mandantenmodus – Ist-Stand 26.11.2026:**
  - Der Code von 06.10. liegt live vollständig (33/33 Dateien = lokal), ist aber nie aktiviert.
  - Die Bindungstabelle ist leer; von Migration 384 fehlt der ALTER-Teil.
  - Die Newsletter-Routen sind keinem Bereich zugeordnet und nicht `tenantReady`.
  - Bestand: 37 Kampagnen, keine offen; 5 Vorlagen, 3 Listen.
- **Nutzerentscheidungen 26.11.2026:**
  - N1: Aktivierung über eine Migration (fehlender 384-Teil, Bindung an den Bestandsmandanten, Versandarten, Einschalten). Das tools-Skript entfällt als Ausspielweg.
  - N2: Wenzel alle vier Versandarten, GlobalMind und WeCombi nur Firmenvorstellung; weitere später über die Sysadmin-Seite.
  - N3: Die Newsletter-Seiten gehören für weitere Mandanten zum Bereich „Leads“.
- **Newsletter-Mandantenmodus:** bereitgestellt am 26.11.2026 (Migration 561, `newsletter-mandantenmodus-upload.json`).
- **Newsletter-Mandantenmodus:** hochgeladen und Migration 561 ausgeführt (live geprüft 26.11.2026).
- **Lead-Zuordnung aus dem Kartenwerkzeug:** bereitgestellt am 26.11.2026 (`lead-kartenzuordnung-upload.json`).
- **Wenzel-Umschaltung Kunden:** bereitgestellt am 26.11.2026 (`wenzel-umschaltung-kunden-upload.json`, Migration 562). Danach folgt das Paket Angebote (Nummernkreis, PDF, KV-Einleitung).

## Teilpaket 4 – Zuständigkeit: Entscheidungen (Nutzer, 26.11.2026)

- **Z1 – Pflege direkt auf der Seite:** Im Mandantenweg gibt es dieselbe Auswahl „Innendienst Standard“ und „Kundenbetreuer Standard“ mit „Zuständigkeit speichern“ wie bei Wenzel. Ein neuer mandantenfähiger Speicherweg ändert nur diese zwei Felder des Mandanten (`customer_tenant_relations`). Zur Auswahl stehen nur Ansprechpartner des Mandanten; protokolliert wird je Mandant. Recht wie heute: `customers.edit`. Den Kundenbetreuer darf nur ändern, wer das Zuordnungsrecht hat, oder wenn er leer ist.
- **Z2 – „Änderung anfordern“ mandantenfähig:** Anfragen erhalten einen Mandantenbezug. Die Genehmigung schreibt den Kundenbetreuer des jeweiligen Mandanten. Prüfliste und Prüfseite zeigen nur Anfragen, die der Prüfer im Mandanten sehen darf. Bestehende Anfragen werden Wenzel zugeordnet (Migration 559). Live 26.11.2026: 4 offene Anfragen.

## Teilpaket 5 – Dokumente und Adresskarten: Entscheidungen (Nutzer, 26.11.2026)

- **D1 – Dokumentseiten folgen dem Bereich „Kunden“:** `/system/documents*` sind im Dokumentmodus schon mandantenfähig (`tenantReady`), waren für weitere Mandanten aber gesperrt, weil kein Fachbereich zugeordnet war. Danach erscheinen auf der Kundenseite „Neues Anschreiben“, Upload und Liste wie bei Wenzel; die Rechte bleiben wie umgesetzt (Dokumentrechte je Mandant).
- **D2 – Adresskarten-Werkzeug mandantenfähig:** `/system/tools/address-map` (erstellen, speichern, löschen, PDF) je Mandant, auf Basis der vorhandenen Mandanten-Kartenbausteine. Umsetzung als Teilpaket 5b.
