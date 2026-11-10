# Benutzerliste: Filter „Mandant“ (09.11.2026)

Nutzerauftrag 09.11.2026: In der Filterleiste von `/system/users` den Filter „Mandant“ ergänzen.

## Verhalten
- Neues Auswahlfeld „Mandant“ nach „Rolle“ mit „Alle Mandanten“ (Standard) und allen Mandanten, sortiert nach Namen.
  URL-Parameter `tenant` (Mandanten-ID); unbekannte oder ungültige Werte gelten als „Alle Mandanten“.
- Ein Konto gehört zu dem Mandanten, in dem es eine **aktive** Mitgliedschaft hat (`user_tenant_memberships`).
  Stand Produktion 09.11.2026 (lesend geprüft): alle 27 Konten haben genau eine aktive Mitgliedschaft
  (Wenzel 24, WeCombi 3, GlobalMind 0).
- Der Filter grenzt nur die bisher sichtbare Liste ein. Wer die Benutzerliste sieht und welche Konten sichtbar sind,
  bleibt unverändert (`users.manage`). Kennzahl „Gesamt“ unverändert, „Angezeigt“ zählt nach Filter.
- Ohne Mandantentabellen wird das Feld nicht angezeigt; Filterleiste dann wie bisher.

## Technik
- `App\Services\UserTenantFilter` (Optionen, Prüfung des Parameters, Benutzer-IDs je Mandant; Schemaprüfung über
  `DatabaseSchema`). Je Aufruf eine Abfrage auf `app_tenants`, bei aktivem Filter eine weitere auf
  `user_tenant_memberships` (Index `idx_membership_tenant`, EXPLAIN geprüft). Keine Abfrage je Datensatz.
- Layout: bestehende Filterleiste `w-users-filter-grid` mit Zusatzklasse `has-tenant` (5 Spalten); ab 1100 px
  zweispaltig, ab 760 px einspaltig wie bisher. Keine Datenbankänderung.

## Prüfung
- `tests/user_list_tenant_filter_test.php` (neu), `tests/user_controller_access_test.php`, `composer check`: grün.
  `tests/monolith_growth_guard_test.php` ist im Ausgangsstand rot (`app/Views/offers/pdf/styles.php`), unverändert.
- Darstellung: tatsächlicher View-Ausschnitt mit echten CSS-Dateien im `uk-container` per Chromium gemessen
  (1440, 1180, 1101, 1100, 961, 960, 760, 390 px): Beschriftungen und Feldoberkanten fluchten, kein Überlauf.
  Screenshots und Positionen unter `_manual/nachweise/benutzerliste-mandantenfilter-20261109/`.
- Nicht geprüft: vollständige Seite in einer lokalen Webinstanz und Zielsystem (nach Upload).

## Upload und Rückweg
Uploadliste `benutzerliste-mandantenfilter-upload.json` (4 Dateien, keine Migration).
Sicherung: `../WeConnect-Sicherungen/20261109-benutzerliste-mandantenfilter/`.
