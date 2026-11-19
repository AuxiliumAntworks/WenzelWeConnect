# Angebote C-II-d, Teilpaket d1: Dokumente, „Meine Freigaben“, Schloss statt Fehlerseite

Stand 12.11.2026: **lokal geprüft und im Projektordner bereitgestellt.** Lesend um 10:54 UTC geprüft: alle 12 Dateien sind auf dem Server hashgleich angekommen (Änderungszeit 10:33:54 UTC = Übernahme in den Projektordner), ohne Upload durch den Agenten; Übertragungsweg ungeklärt. Produktiv abgenommen ist noch nichts. Grundlage: Konzept `_docs/mandantenfaehigkeit/paket-c2d-uebriges-konzept-2026-11-12.md`, Entscheidungen D1, D9, D11, D12 (Nutzer, 12.11.2026).

## Wirkung

Gilt generisch für alle Mandanten mit freigegebenem Angebotsbereich (D1). Live betrifft das derzeit nur WeCombi. Wenzel ohne Angebotsmodus bleibt unverändert.

- **D9 – Dokumente:** `/system/offers/documents` ist `tenantReady`. Im Angebotsmodus liest die Seite über den vorbereiteten `TenantOfferDocumentPage`: eine lesende Momentaufnahme mit aktuellen Mandantenrechten. Damit gilt:
  - Das Schloss am Button „Dokumente“ in der Angebotsdetailansicht entfällt.
  - Nach „Originalmail anhängen“, „Adresskarte“ und „Dokument entfernen“ landet der Benutzer wieder auf der Dokumentseite statt auf 403.
  - Herunterladen und Löschen folgen den Mandantenrechten `documents.download`, `archives.download` und `documents.remove`.
  - Kundendokumente öffnen bei weiteren Mandanten über die bestehenden angebotsgebundenen Routen.
- **D11 – „Meine Freigaben“:** Der Listenfilter funktioniert im Angebotsmodus.
  - Er zeigt Angebote mit Status „angefragt“ und einer offenen Prüfzeile des Benutzers.
  - Als Prüfer erkannt wird der Benutzer über seinen verknüpften internen Kontakt oder über einen E-Mail-Treffer. Berücksichtigt werden nur aktive interne Kontakte des Arbeitsmandanten, nach derselben Regel wie `TenantOfferApproverIdentity`.
  - Der Button in der Mandantenliste und der Menüeintrag funktionieren damit; die bisherige 422-Antwort entfällt.
  - Im Mandantenmodus lautet der Hinweis bei fehlender Verknüpfung „Kein interner Ansprechpartner verknüpft“. Der Wenzel-Text bleibt unverändert.
- **D12 – Schloss statt Fehlerseite:** `TenantAreaBoundary::opens()` berücksichtigt jetzt auch `TenantOfferRouteBoundary`. Nicht freigegebene Ziele erscheinen deaktiviert mit Schloss und dem Tooltip „Im aktuellen Mandanten noch nicht freigegeben“. Betroffen:
  - Dokumentseite: „Kundenmail hinzufügen“ (Mailauswahl gehört zum Lead-Bereich), „Hochladen“ und „Details“ (`/system/documents/*` gehört keinem Bereich an), Lead-Link, Kartenwerkzeug;
  - Bausteineditor: „Zentrale Leistungen pflegen“;
  - Leistungshinweis: „Angebote → Leistungen“;
  - Statistikseite: „Statusauswertung“ und „Ausschreibungen nach Kategorie“.

## Prüfung (lokal, isolierte Arbeitskopie, synthetische Daten)

- **Neue Tests:**
  - `tests/tenant_offer_c2d1_links_test.php` prüft die Linkregeln für Wenzel ohne und mit Angebotsmodus sowie für WeCombi, außerdem die gerenderte Dokumentseite mit und ohne Rechte. Er ist vorher rot und nachher grün.
  - `tests/tenant_offer_approval_list_scope_mariadb_test.php` läuft in einer eigenen Datenbank der isolierten MariaDB mit nativen Prepares; die Datenbank wird danach entfernt.
- **Regression:** 24 betroffene PHP-Tests sowie 5 zusätzliche Tests (Dokument-Lesemodell, Listen, Schema-Cache) wurden im Ausgangsstand und im neuen Stand ausgeführt und liefern dieselben Ergebnisse.
  - Bereits im Ausgangsstand rot: `customer_show_new_structure_test`, `monolith_growth_guard_test` (matrix-pdf.php), `router_declarative_permissions_test` (device-request), `tenant_offer_approval_read_controller_test` und `tenant_offer_source_mail_view_test` (Autoload ohne Bootstrap).
- **Wenzel-Gleichheit:** Die Dokumentseite und die beiden Leistungsansichten sind im alten und im neuen Stand mit gleichen Daten gerendert und verglichen. Sie sind bis auf das zufällige CSRF-Token bytegleich.
- **Sichtprüfung:** Dokumentseite WeCombi und Wenzel, jeweils alt und neu, bei 1440 px und 390 px.
  - Kein Querscrollen der Seite.
  - Die gesperrten Schaltflächen haben Schloss und Tooltip, die Hauptschaltflächen sind 44 px hoch.
  - Der Rücksprung steht im Seitenkopf über `page_back_action()`.

## Prüfgrenzen

- `tests/tenant_offer_existing_http_test.py`: Die Erwartung für `scope=approvals` ist von 422 auf 200 angepasst. Der Test wurde nicht ausgeführt, weil er die `.env` der gemeinsam genutzten lokalen Webinstanz umschreibt.
- Die Statistikseite und der Button „Meine Freigaben“ in der Liste wurden nicht gerendert. Belegt ist das über den Quelltextvergleich: Bei offenem Ziel wird das bisherige Markup unverändert ausgegeben. Dazu kommt der `opens()`-Test.
- D3 (Preiswartung) und D8 (Kundenbetreuer-Sammelzuordnung) sind noch offen. Beide wirken weiterhin auf Angebote aller Mandanten.
- Die produktive Abnahme bei WeCombi steht aus.

## Upload und Rückweg

- **Uploadumfang:** 12 Laufzeitdateien laut `angebote-c2d1-upload.json`, davon 2 neu.
- **Reihenfolge:** neue Dateien zuerst, `routes.php` zuletzt.
- Keine Migration, keine `.env`-Änderung.
- **Sicherung:** `../WeConnect-Sicherungen/20261112-c2d1-dokumente-freigaben/`. Sie enthält die 10 bestehenden Dateien; Server und Ausgangsstand waren vorher hashgleich. Der Rückweg steht im README.

## Sicherheit (NIS2-Bezug)

- Zugriffe laufen weiter über aktuelle Mandantenrechte. Es gibt keine neuen Rechte und keinen requestübergreifenden Cache. Die Dokumentseite liest in einer lesenden Momentaufnahme.
- Der Freigabefilter schränkt die Liste nur weiter ein; er erteilt keine Rechte.
- Keine Secrets, keine neuen externen Aufrufe.
- Eine NIS2-Konformität wird damit nicht behauptet.
