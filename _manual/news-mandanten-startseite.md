# System-News auf der Mandanten-Startseite (25.11.2026)

## Auftrag und Entscheidungen

- Nutzerauftrag 25.11.2026: „News auf Dashboard für Global Mind freischalten“.
- Mandantenumfang: alle Mandanten (gemeinsamer Code, generisch, keine Mandantenzweige). Betroffen sind damit GlobalMind und WeCombi; Wenzel bleibt unverändert.
- Inhalt: globale News (Geltungsbereich „Alle Mandanten“) und News des eigenen Mandanten. Die Leseregel `NewsService::readerSql` bleibt unverändert, also auch Mitgliedschaft, Workspace-Freigabe und `access_enabled`.
- Darstellung (Designfreigabe 25.11.2026): rechte Spalte wie auf dem Wenzel-Dashboard, mit der gemeinsamen Komponente `news/sidebar.php` (2/3 Inhalt, 1/3 „System-News“, mobil darunter).

## Ursache

Benutzer weiterer Mandanten werden von `/system` auf `/system/tenant-home` umgeleitet (`TenantAreaBoundary::enforce`). Diese Startseite hatte keine News. Außerdem gehörte `/system/news*` weder zu einem Fachbereich noch zu den Grundfunktionen, war dort also gesperrt (403).

## Umsetzung

- `app/Http/TenantAreaBoundary.php`: `/system/news`, `/system/news/show` und `/system/news/image` in `NEUTRAL` aufgenommen (Lesen als Grundfunktion). Die Pflege (`manage`, `edit`, `save`, `image-upload`) bleibt beim Bestandsmandanten.
- `app/Services/NewsContextService.php`: `dashboard()` nimmt optional den bereits ermittelten Mandanten entgegen (keine zweite Workspace-Abfrage). Neu ist `canManageHere()`: Die Buttons „News verwalten“/„Bearbeiten“ erscheinen nur, wenn die Verwaltungsroute im aktuellen Mandanten geöffnet ist (`TenantAreaBoundary::opens`). Für Wenzel und ohne Mandantenkontext ändert sich nichts.
- `app/Http/Controller/NewsController.php`: nutzt `canManageHere()`.
- `app/Http/Controller/TenantWorkspaceController.php` und `app/Views/tenancy/workspace-home.php`: News-Spalte, sobald ein Arbeitsmandant gewählt ist. Ohne News-Tabellen oder ohne Arbeitsmandanten bleibt die Seite unverändert.
- Rücksprung: „Alle News“ → `/system/news` mit dem bestehenden `page_back_action('/system', …)`. In weiteren Mandanten leitet `/system` wie bisher auf die Mandanten-Startseite weiter.
- Keine Migration, keine Datenänderung, keine neue Route, keine neuen Assets.

## Sicherheit und Performance

- Nur angemeldete Benutzer erreichen die Leserouten (`Router::LOGIN`, durch Test abgesichert). Sichtbarkeit und Bildzugriff prüfen wie bisher Konto, Mitgliedschaft und Mandantenfreigabe in derselben Abfrage. Die Pflege bleibt Sysadmin-only und in weiteren Mandanten zusätzlich gesperrt.
- Mehraufwand der Startseite: dieselben News-Abfragen wie auf dem Wenzel-Dashboard (Bereitschaft, Zählung, Seite mit 5 Einträgen, Bilder gebündelt, Sysadmin-Prüfung). Keine Schleifenabfragen.

## Prüfungen (lokal)

- `tests/tenant_area_boundary_test.php` um News ergänzt: Lesen in weiteren Mandanten offen, Pflege gesperrt. Grün.
- `tenant_route_policy_test`: grün (gegen eine eigene, leere MariaDB-Instanz, ohne `.env`). `news_structure_test`, `news_content_test`, `news_link_test`, `improvement_suggestion_tenant_access_test`, `tenant_backend_design_test` und `composer check`: grün.
- `TenantAreaBoundary::opens('/system/news/manage')`: Wenzel und kein Kontext `true`, GlobalMind `false`. `/system/news` bei GlobalMind `true`.
- Im Ausgangsstand bereits rot und unverändert: `router_declarative_permissions_test` (`/system/login/device-request`) und `monolith_growth_guard_test` (Angebots-Status-/Sperrdienste).
- Visuell: echte Views und Komponenten mit synthetischen Daten und den echten Stylesheets in Chromium gerendert, bei 1440 px und 390 px. Ergebnis: News rechts bzw. darunter, kein horizontales Scrollen, lange Titel brechen um, Modal öffnet sich, ohne News volle Breite. Nachweise: `_manual/nachweise/news-mandanten-startseite-20261125/`.

## Nicht geprüft / offen

- Keine Prüfung mit vollständigem Seitenlayout (Navigation/Kopf) in einer lokalen Webkopie. Die gemeinsame lokale Webkopie ist nicht vorbereitet.
- Produktive Prüfung nach dem Upload: Als GlobalMind-Benutzer die Startseite, „Alle News“ und eine News mit Bild öffnen, auf Desktop und Mobil.

## Sicherung

`../WeConnect-Sicherungen/20261125-news-mandanten-startseite/` (Serverstand der fünf Dateien, SHA-256, Rücksicherungsanleitung).
