# Grundmandant-Kontext für die globale Verwaltung – Konzept (Entwurf 30.11.2026)

**Nutzerentscheidung 30.11.2026 (GM-5 Schritt 3, Zugriffsmodell):** Die globale Verwaltung bekommt einen eigenen Kontext „Grundmandant“ in der Mandantenumschaltung, unabhängig von Wenzel. Eigenes Projektpaket; dieses Dokument ist die Grundlage. Es beauftragt noch keinen Umbau.

## Ist-Zustand (Code und Live-Daten, geprüft 30.11.2026)

- `TenantRequestContext::current()` liefert den Arbeitsmandanten aus `TenantWorkspace::state()` (Sitzung, je Domain). `legacy_owner` = Mandant aus `tenant_operation_primary` (live Wenzel, id 1).
- `TenantAreaBoundary::enforce()`: Im Bestandsmandanten und ohne Kontext ist alles offen. In anderen Mandanten nur Grundfunktionen und freigegebene Bereichsrouten mit `tenantReady`. `TenantNavigationFilter` blendet nach derselben Regel aus.
- Routeninventar (statisch aus `app/Http/routes.php`, 868 von 887 Registrierungen; die übrigen kommen aus Schleifen für Anmeldung und Ausschreibungen): Nachweis `_manual/nachweise/gm5-zugriffsmodell-20261130/routes.tsv`.

| Art | Routen | erreichbar |
|---|---|---|
| Grundfunktionen | 33 | alle Mandanten |
| Bereichsrouten mit `tenantReady` | 407 | Mandanten mit freigegebenem Bereich |
| Bereichsrouten ohne `tenantReady` | 31 | nur Wenzel (Alt-Wege, Rückweg der Umschaltung) |
| Global (kein Bereich) | 292 | nur Wenzel-Kontext |
| Öffentlich/sonstige | 104 | außerhalb der Bereichsgrenze |

- Zugriffsregeln der 292 globalen Routen: 61 `SUPERADMIN`, 81 `LOGIN`, 8 `PUBLIC` (Anmeldung, Gerätekopplung), der Rest Einzelrechte (u. a. `users.manage` 14, `offers.blocks` 13, `system.view` 12, `offers.templates` 12, `settings.mail` 10, `offers.tariffs` 10).
- Die `LOGIN`-Routen enthalten Alltagsfunktionen für alle Benutzer: Hilfe, Werkzeuge (Frachtumrechner, Wechselkurse, Lkw-Beladung, Excel-Vergleich, Feiertage, SMS, Treibstofftabelle), Signatur, Controlling, Impressum. Dazu kommen Mandantenverwaltungsseiten (Freigaben, Mitgliedschaften, Mandantendesign, Menü, Rechte), deren Controller selbst prüfen.
- Live-Nutzer (aktiv): 1 Sysadmin, 8 Superadmins (Vollzugriff auf Rechte), 2 Admins (u. a. Bausteine, Vorlagen, Mail, Signaturen, Budget, Protokolle), 18 Disponenten mit `offers.tariffs` und `customer_tags.manage`.

## Folgerungen

- Die 292 globalen Routen sind keine reine Administration. Ein Teil sind Alltagsfunktionen für alle Benutzer. Würden sie nur noch im Grundmandant-Kontext laufen, müssten Disponenten und Kundenbetreuer für Werkzeuge oder die Hilfe umschalten.
- Viele Seiten lesen den Arbeitsmandanten (30 Aufrufe von `TenantRequestContext::current()` in 24 Dateien, `TenantLegacyOwner::id` in 27 Dateien). Im Grundmandant-Kontext braucht jede verschobene Seite ein festgelegtes Verhalten ohne echten Mandanten (z. B. Grundwert = Bereich 0).
- Die Wenzel-Umschaltung (W1: niemand verliert Rechte) und der behaltene Rückweg gelten weiter.

## Offene Entscheidungen

Siehe Abschnitt „Entscheidungen“ (wird mit den Antworten fortgeschrieben).

## Entscheidungen
- **Zutritt (30.11.2026):** Den Grundmandant-Kontext wählen darf, wer Verwaltungsrechte hat: Sysadmin, Superadmin und jeder mit mindestens einem Recht einer verschobenen Verwaltungsseite. Niemand verliert Zugriff (W1).
- **Umfang (30.11.2026):** Nur Verwaltung zieht um (Benutzer, Rollen, Mandanten, System, Einstellungen, Mail, Backups, Protokolle). Alltagsfunktionen (Hilfe, Werkzeuge, Signatur, Controlling, Impressum) werden Grundfunktionen in jedem Mandanten. Die Einteilung der 292 Routen wird als Liste zur Freigabe vorgelegt.
- **Übergang (30.11.2026):** Parallel bis Stichtag. Der Grundmandant-Kontext kommt dazu; der Wenzel-Kontext bleibt als Rückweg erreichbar. Die Abschaltung folgt später mit festgelegtem Stichtag.
- **Domain (30.11.2026):** Nur auf der Bestandsdomain wählbar. Mandantendomains bleiben unverändert.

## Befund bei der Bestandsaufnahme

- Die einzigen gesperrten Ziele aus Mandantenansichten waren Kunden- und Personensuche des Leadformulars (`/system/tenant-leads/*`). Sie sind als Fehler zulasten anderer Mandanten korrigiert und bereitgestellt (`_manual/gm5-leadformular-suche-upload.json`). Alle übrigen Treffer verweisen auf Verwaltungsseiten im Wenzel-Kontext.

## Vorschlag Routeneinteilung (30.11.2026, zur Freigabe)

| Gruppe | Routen | Inhalt | Vorschlag |
|---|---|---|---|
| A Verwaltung | 213 | Benutzer, Rollen, alle `/system/settings/*`, `/system/system/*` (Cron, Build-Check, Übernahme, Rollenansicht …), Mandantenverwaltung (`/system/tenant-*`), Netzwerke, UID-Prüfungen, News-Pflege, Strukturprüfung | zieht in den Grundmandant-Kontext (parallel Wenzel bis Stichtag) |
| B Grundfunktion | 14 | Hilfe, Impressum, Assets, eigene Signatur, Wechselkurse, Europäische Feiertage, Excel-Vergleich, Lkw-Beladung | in jedem Mandanten erreichbar |
| C Fachfunktion ohne Bereich | 56 | Budget/Controlling, Frachtumrechner, Treibstofftabelle, SMS, Routendistanz, Transportfahrzeuge, Kundenabgleich, Transportanfragen, Kundenquelle, Adressbuch-Abgleich, Verlauf | bleibt vorerst im Wenzel-Kontext; je Funktion eigene Prüfung der Daten (z. B. Budget = Wenzel-Daten) und Entscheidung |
| D außerhalb | 9 | Anmeldung, Gerätekopplung, Kontoverknüpfung, `/system` (→ Startseite) | unverändert |

Zuordnung reproduzierbar aus `_manual/nachweise/gm5-zugriffsmodell-20261130/routes.tsv`.

**Freigabe Routeneinteilung (Nutzerentscheidung 30.11.2026):** A wie vorgeschlagen (213 Routen ziehen um, parallel Wenzel bis Stichtag). B alle 14 als Grundfunktion in jedem Mandanten, nach Prüfung je Seite auf Wenzel-Daten. C bleibt vorerst im Wenzel-Kontext; Entscheidung später je Funktion.

**Pakete:** ZM-1 Grundfunktionen (B). ZM-2 technischer Grundmandant-Kontext (Umschaltung, Kontext ohne echten Mandanten, Grenze und Navigation für A). ZM-3 Stichtag/Abschaltung im Wenzel-Kontext. C-Funktionen einzeln.

**ZM-1 bereitgestellt 30.11.2026** (`_manual/gm5-zugriff-zm1-upload.json`, zusammen mit der Leadformular-Korrektur): 11 Routen als Grundfunktion. Nutzerentscheidung: Signatur (Layout/Logo aus Wenzel-Einstellungen) und `/system/asset` (Wenzel-Markendateien) zurückgestellt; Signatur je Mandant später als eigenes Paket. Browser-Sichtprüfung offen (keine lokale Webkopie); Menüvergleich als Nachweis.

**Nächster Schritt ZM-2:** technischer Entwurf des Grundmandant-Kontexts (Umschaltung, Kontext ohne echten Mandanten, Grenze/Navigation für Gruppe A, Verhalten der Seiten, die den Arbeitsmandanten lesen).

## ZM-2 Technischer Entwurf (30.11.2026, Entwurf)

**Darstellung:** Die Sitzung (`tenant_workspace`) erhält neben der Mandanten-ID die Wahl „Grundmandant“. `TenantRequestContext::current()` liefert dann `tenant=0`, `name='Grundmandant'`, `legacy_owner=false`, `base=true` und keine Fachbereiche. Eine neue Hilfsfunktion `tenantId(): ?int` gibt für den Grundmandanten `null` zurück. Leser, die heute `['tenant'] ?? 0` verwenden, werden darauf umgestellt, damit nicht versehentlich ID 0 geschrieben wird (z. B. `CompactChangeLog`, Verbesserungsvorschläge).

**Umschaltung:** Der Eintrag „Grundmandant“ erscheint nur auf der Bestandsdomain und nur für Benutzer mit Verwaltungsrechten (Sysadmin, Superadmin oder ein Recht einer Route aus Gruppe A). Die Auswahl wird beim Wählen und bei jedem Aufruf erneut geprüft (Kontoaktivität, Rollenentzug).

**Grenze und Navigation:** Im Grundmandant-Kontext sind die Grundfunktionen und die Routen der Gruppe A offen (Liste als Katalog in `app/`, abgesichert per Test gegen `routes.php`). Fachbereiche und Gruppe C sind geschlossen. `TenantNavigationFilter` folgt derselben Regel. `/system` führt auf eine Verwaltungsstartseite (Entscheidung offen). Im Wenzel-Kontext bleibt bis zum Stichtag alles wie heute.

**Verhalten der Seiten ohne echten Mandanten:**
- Seiten mit Bereichswahl (Design, Mandantendesign, Zentrale Variablen): Standardbereich „Grundwert“.
- Mandantenverwaltung (Freigaben, Mitgliedschaften, Firmendaten …): unverändert, die Seiten wählen den Zielmandanten selbst.
- Auf den Arbeitsmandanten begrenzte Superadmin-Seiten (Mail-Protokoll, Änderungsprotokoll, Umhängen, Übernahme): Entscheidung offen.
- Mails aus Verwaltungsseiten (z. B. Einladung): Entscheidung offen; heute Wenzel-Mailkonfiguration ohne Kontext.
- Aussehen des Backends: Entscheidung offen.

**Nutzerentscheidungen ZM-2 (30.11.2026):**
- Superadmin-Seiten (Mail-Protokoll, Änderungsprotokoll, Umhängen, Übernahme) zeigen im Grundmandant-Kontext eine Mandantenwahl auf der Seite. Die Reiterleiste ist wie auf der Design-Seite und enthält die Mandanten, in denen der Superadmin aktives Mitglied ist. Der Sysadmin sieht wie bisher alles.
- Mails aus Verwaltungsseiten im Grundmandant-Kontext laufen wie heute über die Wenzel-Mailkonfiguration, bis ein Grundwert für Mails eigens entschieden wird.
- Aussehen: Backend im Design des Grundwerts (scope 0). Startseite: `/system` führt auf die Einstellungsübersicht `/system/settings/offers`.

**Teilpakete:** ZM-2a Kern (Sitzung, Kontext, `tenantId()`, Umschalteintrag, Zutrittsprüfung, Grenze, Navigation, Startseite, Grundwert-Design). ZM-2b Superadmin-Seiten mit Mandantenwahl. ZM-2c Durchsicht aller Seiten der Gruppe A im Grundmandant-Kontext (Desktop/Mobil).
- **Aktivierung (30.11.2026):** neuer Schalter `TENANT_BASE_CONTEXT`, zunächst `0`. Der Upload bleibt ohne sichtbare Wirkung; die Aktivierung erfolgt getrennt nach der Abnahme. Dokumentation im Betriebshandbuch.
- **Bezeichnung (30.11.2026):** Im Umschalter heißt der Grundmandant-Kontext „Verwaltung“, Kurzzeichen „ADM“. Wählbar ist er auf jeder Domain, auf der der Bestandsmandant wählbar ist.

**ZM-2a bereitgestellt 30.11.2026** (`_manual/gm5-zm2a-verwaltung-upload.json`, Schalter aus): `TenantBaseContext` (Katalog, Zutritt, Rechteliste per Test an `routes.php` gebunden), Sitzungswert −1 in `TenantWorkspace`, `TenantRequestContext::tenantId()/base()`, Grenze/Navigation, Umschaltmenü „Verwaltung“ (ADM), Startseite, Grundwert-Design (vorhandener Weg über Bereich 0). Offen vor Aktivierung: ZM-2b, ZM-2c (u. a. wer Grundwerte pflegt; globale Kataloge mit „G“ liegen in Fachbereichen und sind in der Verwaltung noch nicht erreichbar).
- **ZM-2b bereitgestellt 30.11.2026** im selben Paket (`_manual/gm5-zm2a-verwaltung-upload.json`): `TenantBaseContext::pageTenant()` und die gemeinsame Teilansicht `tenancy/page-tenant-tabs.php` sind an Mail-Protokoll, Änderungsprotokoll, Umhängen und Übernahme angeschlossen. Nicht im Browser geprüft (keine lokale Webkopie); das Reitermuster ist dasselbe wie auf der Seite „Zentrale Variablen“. Nächster Schritt: ZM-2c.

**Nutzerentscheidungen ZM-2c (30.11.2026):**
- Grundwerte pflegt ausschließlich der Sysadmin.
- Die globalen Kataloge mit Kennzeichen „G“ sind auch in der Verwaltung erreichbar.
- Umsetzung: `TenantBaseContext::adminPath()` öffnet die Kataloge aus `TenantBaseCatalog`. Sie werden nicht verschoben und bleiben in den Mandanten erreichbar. Ihre Rechte (z. B. `offers.edit`) machen deshalb niemanden zutrittsberechtigt; die Zutrittsliste bleibt bei den Rechten der verschobenen Verwaltungsseiten. Wer die Verwaltung betreten darf, sieht einen Katalog nur mit dem jeweiligen Katalogrecht.
- **ZM-2c bereitgestellt 30.11.2026** im selben Paket. Durchsicht der Grundwert-Speicherrechte: Mailkonfiguration, Mailvorlagen, Unternehmensvorgaben, Livesuche, Bereichsfreigaben und Zentrale Variablen waren bereits nur für den Sysadmin speicherbar. Angebots-Nummernkreise haben keinen Grundwert. Design-Parameter und Mandantendesign ließen bisher auch Benutzer mit Designberechtigung für Bereich 0 speichern (live keine solche Berechtigung); jetzt nur noch der Sysadmin.
- **Weitere Befunde (nicht geändert, zur Entscheidung):** (1) Ist der Schalter `TENANT_DESIGN_PARAMETERS` aus, schreiben die alten Designseiten globale Werte mit `settings.design`, die Projektfarben mit `offers.templates`. Beim einmaligen Import werden diese Werte zum Grundwert. (2) Jedes Speichern der Design-Parameterseite schreibt außerdem globale Werte (Suchmaschinen-Sperre, PDF-Besitzerpasswort für Kundendokumente), geprüft wird nur `settings.design`.
  - Lesend geprüft am 30.11.2026: Live ist `TENANT_DESIGN_PARAMETERS=1` gesetzt. Befund (1) greift im Betrieb deshalb nicht. Befund (2) gilt live: `settings.design` haben Superadmins und Sysadmin, kein Benutzer ohne eine dieser Rollen.
