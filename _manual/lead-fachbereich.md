# Fachbereich „Leads“ für weitere Mandanten (25.11.2026)

**Status:** lokal geprüft, im Projektordner bereitgestellt; nicht hochgeladen, Migration 547 nicht ausgeführt,
nicht freigeschaltet, nicht produktiv abgenommen.

## Anlass und Entscheidungen (Nutzer, 25.11.2026)

Global Mind sah keinen Menüpunkt „Leads“: Weitere Mandanten erreichen nur freigegebene Fachbereiche
(`TenantAreaBoundary`); „Leads“ war keiner und keine Lead-Route war `tenantReady`. Das galt unabhängig vom
Schalter `TENANT_LEAD_WORKFLOWS`.
- „Leads“ wird eigener Fachbereich: Freischaltung je Mandant durch aktiven globalen Sysadmin unter
  Einstellungen → Mandantenfreigaben; Voraussetzungen Kundendaten freigeschaltet, `TENANT_LEAD_WORKFLOWS=1`,
  Rollen mit Lead-Rechten. Wenzel (Bestandsmandant) ist von Bereichsfreigaben nicht betroffen.
- Alle Lead-Funktionen öffnen, soweit die Mandantentrennung je Route belegt ist.
- Lead-Bericht weiterer Mandanten im Design des Mandanten (Schrift, Lead-PDF-Werte, Listensymbol,
  Adresskarten-Briefpapier); Wenzel unverändert; nur Lead-Bericht, keine anderen PDF-Vorlagen.
- Grundwert neuer Mandanten: Lead-Stufe je Rolle wie Angebote (Leser 2, sonst 3), Bereich geschlossen angelegt.

## Routenprüfung und Korrekturen

46 Lead-Pfade einzeln geprüft (statische Analyse der Verarbeitungsketten). Korrigiert:
- `LeadRequestContext`: in weiteren Mandanten jede Lead-Anfrage an den Arbeitsmandanten gebunden (`?tenant=` und
  signierte Formulare aus anderem Tab werden mit Meldung abgewiesen); unsigniertes POST fällt dort nicht mehr auf
  Wenzel zurück. Beim Bestandsmandanten unverändert.
- Benutzerlisten (Liste, Kalender, Detail/Folgetermin, Anlage/Bearbeitung) nur Benutzer mit Lead-Zugriff im
  Mandanten (eine Abfrage: `TenantScopeReadFilter::userIds`, gleiche Regel wie Einzelprüfung); in der Listenfilterung
  zusätzlich Verantwortliche vorhandener Leads, in Formularen der gespeicherte Verantwortliche.
- Verantwortlicher (Anlage/Bearbeitung, Stammdaten, Folgetermin): neu gewählt nur mit Lead-Zugriff im Mandanten
  (`LeadRecordAccess::requireResponsible`, in der Schreibtransaktion); unveränderter gespeicherter Wert bleibt.
- Stammdaten: Vorabprüfung Angebot/Ausschreibung im Mandantenbetrieb nur noch über `validateReferences`.
- Adresskarten: nur Karten des Lead-Mandanten; Karten ohne Mandant nur für Wenzel (Liste, Zuordnung, PDF).
- Wenzel-Adressen (Kunde 1424) als Terminorte nur bei Wenzel-Leads.
- Mail-Eingang: im weiteren Mandanten nur Postfächer, die diesem Mandanten zugeordnet sind.
- Outlook-Termin neu anlegen: Fehlerstatus nur für Leads des berechtigten Anfragemandanten.
- Lead-PDF: Designkontext des Mandanten, Listensymbol aus dessen Design-Medien, Adresskarten über
  `TenantLeadPdfMaps` (Mandantenprüfung, erfasstes Kartenbriefpapier).

Nicht freigegeben (bleiben für weitere Mandanten gesperrt): Kalender-Sammelaktionen `calendar/pull-all`,
`calendar/sync-all`, `calendar/resync-appointments` (Bedienung nur über gesperrte Systemseite),
`microsoft/disconnect`, `introduction` (für Global Mind keine Newsletter-Bindung; Folgeseite gesperrt).
Mailkonten (`mail-accounts*`, `microsoft/connect|callback`) bleiben Grundfunktion.

Bewusste Änderung gegenüber 06.10.2026: Ein offenes Formular eines anderen Mandanten wird im Arbeitsbereich eines
weiteren Mandanten nicht mehr gespeichert (Meldung „Bitte zuerst den Mandanten wechseln“).

## Prüfungen (lokal, isolierte MariaDB 10.11, Arbeitskopie)

- `tests/tenant_customer_leads_mariadb_test.php` (gesamte Lead-Mandantensuite) grün, inkl. neuer
  `tests/support/lead_tenant_area_cases.php` und erweiterter `lead_report_tenant_cases.php` (Mandantenschrift im
  PDF eingebettet, Wenzel nicht; Listensymbol verwendet; Temp-Dateien aufgeräumt). PDFs visuell geprüft.
- `tests/tenant_area_releases_mariadb_test.php`: Leads-Voraussetzungen, Grundausstattung; vorbestehender Fehler
  „All offer action values per role“ unverändert (auch ohne Änderung rot).
- `tests/lead_activation_migrations_mariadb_test.php`: 547 zweifach, Bestand erhalten, unbekannte Bereiche abgewiesen.
- Strukturtests der Lead-Routen angepasst (neuer Parameter `true`).
- Vergleichslauf 383 Lead-/Mandantentests Ausgangsstand gegen Änderung: keine neue Abweichung (217 bzw. 216 rot,
  vorbestehend/umgebungsbedingt; einziger Unterschied ein Paralleltest-Konflikt im Ausgangsstand, einzeln grün).
- `tenant_route_policy_test` grün; `router_declarative_permissions_test` vorbestehender Fehler unverändert;
  `composer check`, Migrationsinventar/-runner grün.
- Nicht geprüft: Browser-/Mobilansicht im Zielsystem, echtes Outlook/Graph, Mailversand.

## Upload und Aktivierung

Upload: 13 Laufzeitdateien + `_database/migrations/547_lead_tenant_area.sql` (Liste: `lead-fachbereich-upload.json`).
Danach Inhalt von 547 einzeln ausführen (kein `migrate`). Aktivierungsreihenfolge siehe
`leads-globalmind-aktivierungspruefung.md`. Sicherung: `../WeConnect-Sicherungen/20261125-lead-fachbereich/`.
