# Wenzel Kalkulation – Startpaket

Dieses Paket enthält den technischen Start für das Angebots- und Kalkulationstool.

## Enthalten

- PHP-Backend-Grundstruktur
- `.env`-Konfiguration für `wenzel_db` / `wenzel_u`
- Login mit Benutzername/E-Mail + Passwort + TOTP-2FA
- Rollen/Rechte-Grundstruktur
- Audit-Log
- Standort-IP-Tabelle vorbereitet
- globale Designwerte
- Branding-Assets: `WENZEL_LOGO.svg`, `WENZEL_ICON.svg`
- Admin-Dashboard mit UIKIT-Navigation
- interne Kundenverwaltung mit Hauptnummer, SN, TL, Ansprechpartnern und Adressen
- Benutzerverwaltung mit Rollen, Passwort-Reset und 2FA-Secret
- Standort-IP-Verwaltung für Geräte ohne Passkey-Möglichkeit
- Branding-/Designverwaltung inklusive Logo- und Icon-Upload
- Systemstatus mit Audit-Log-Auszug
- Vorbereitung für Passkeys/WebAuthn

## Installation

1. Projekt hochladen.
2. Webroot auf `/public` setzen.
3. `.env.example` nach `.env` kopieren und DB-Passwort eintragen.
4. Composer ist für dieses Startpaket nicht zwingend erforderlich. Ein interner Autoloader ist enthalten. Composer kann später für QR-Code/WebAuthn-Libraries genutzt werden.

5. Datenbank `wenzel_db` anlegen und Benutzer `wenzel_u` berechtigen.
6. SQL importieren:

```bash
mysql -u wenzel_u -p wenzel_db < database/migrations/001_core.sql
mysql -u wenzel_u -p wenzel_db < database/migrations/002_customers.sql
mysql -u wenzel_u -p wenzel_db < database/migrations/003_admin_area.sql
mysql -u wenzel_u -p wenzel_db < database/seeds/001_seed.sql
```

7. Admin-Benutzer anlegen. Das Script erzeugt den TOTP-Secret und gibt ihn aus:

```bash
php database/seeds/002_create_admin_example.php admin admin@example.com "Admin" "SicheresPasswort"
```

Den ausgegebenen TOTP-Secret oder die URI in der Authenticator-App eintragen.

8. Installationsprüfung aufrufen:

```text
https://domain.at/install_check.php
```

Nach erfolgreicher Prüfung `public/install_check.php` löschen.

## Hinweis

Das ist ein Startpaket. Für den produktiven Einsatz sind noch zu ergänzen:

- vollständiges 2FA-Setup mit QR-Code im UI
- Recovery-Codes
- Login-Rate-Limit
- Standort-IP-Policy im Login erzwingen
- Angebotsmodul
- PDF-Modul
- Baustein-/Vorlagenverwaltung

## Web-Link zum initialen Admin

Falls kein SSH/CLI-Zugriff möglich ist, kann der initiale Admin einmalig über den Browser angelegt werden:

```text
/public/work/create_admin.php?confirm=1
```

Das entspricht dem CLI-Aufruf:

```bash
php database/seeds/002_create_admin_example.php admin admin@example.com "Admin" "SicheresPasswort"
```

Nach erfolgreicher Ausführung den Ordner `/public/work` am Server löschen.


## Admin-Verzeichnis / Rewrite

Dieses Paket enthält jetzt ein physisches Verzeichnis:

```text
/public/admin/index.php
```

Damit funktioniert der direkte Aufruf:

```text
https://deine-domain.at/admin
```

Zusätzlich liegt unter `/public/.htaccess` eine Rewrite-Regel, damit auch Unterseiten wie `/admin/customers` funktionieren. In Plesk/Apache muss `AllowOverride` bzw. `.htaccess`-Verarbeitung aktiv sein.


## Update v5 – Admin-Bereich

Neu ergänzt:

- `/admin` Dashboard
- `/admin/customers` inklusive Detailseite, Ansprechpartner und Adressen
- `/admin/users` Benutzerverwaltung
- `/admin/networks` Standort-IP-Verwaltung
- `/admin/settings/design` globale Designwerte und Branding-Upload
- `/admin/system` Systemstatus und Audit-Auszug

Bei bestehender Datenbank zusätzlich ausführen:

```bash
mysql -u wenzel_u -p wenzel_db < database/migrations/003_admin_area.sql
```

## Fehlerbehebung: /admin/ zeigt „Seite nicht gefunden“

Ab Version v6 wird `/admin/` zusätzlich mit Trailing-Slash unterstützt. Außerdem enthält das Paket einen Fallback für Hosting-Setups, bei denen die Domain nicht auf `/public`, sondern auf das Projektverzeichnis zeigt.

Empfohlene Plesk-Einstellung bleibt trotzdem:

```text
Document Root: /public
```

Wenn `/admin/` vorher „Seite nicht gefunden“ angezeigt hat, lag die Ursache sehr wahrscheinlich an einem der beiden Punkte:

1. `/admin/` wurde mit abschließendem Slash aufgerufen, die Route war aber nur als `/admin` definiert.
2. Die Domain zeigte nicht auf den Ordner `/public`, sondern auf das Projekt-Hauptverzeichnis.

Nach Upload dieses Pakets funktionieren beide Varianten robuster.

## Fix v7 – Error 500 bei `/admin/login`

In dieser Version wurden die `Options -Indexes`-Direktiven aus allen `.htaccess`-Dateien entfernt. Manche Plesk-/Apache-Konfigurationen erlauben diese Direktive nicht in `.htaccess`; das führt direkt zu HTTP 500, bevor PHP überhaupt ausgeführt wird.

Prüfen nach Upload:

```text
https://wenzel.auxilium.at/admin/login
https://wenzel.auxilium.at/debug_500.php
```

`debug_500.php` bitte nur kurzfristig zur Fehlerprüfung verwenden und danach wieder löschen.

## Hotfix v8

- Physische Fallback-Routen unter `public/admin/*/index.php` ergänzt.
- `public/admin/.htaccess` entfernt, damit Plesk/Apache-Unterordner-Regeln keinen HTTP 500 mehr auslösen.
- `/admin/login`, `/admin/2fa`, `/admin/customers`, `/admin/users`, `/admin/networks`, `/admin/settings/design`, `/admin/system` funktionieren dadurch auch ohne Unterordner-Rewrite.
- `debug_500.php` erweitert um Prüfung von `audit_logs`, `user_roles`, `role_permissions`, Kontakt- und Adresstabellen.

## Version v9 - Login-Fix

- `/admin/login/` läuft jetzt als direkte physische Route und ist nicht mehr vom Frontcontroller abhängig.
- `/admin/2fa/` läuft ebenfalls als direkte physische Route.
- Zusätzlicher Bootstrap: `public/admin/_direct_bootstrap.php`.
- `debug_500.php` prüft zusätzlich die direkte Login-/2FA-Route.

Empfohlener Test nach Upload:

```text
https://wenzel.auxilium.at/admin/login/
```

Wichtig: Bitte mit abschließendem Slash testen, weil Apache physische Verzeichnisse standardmäßig auf die Slash-Variante normalisiert.

## Version v12 - Routing-Fix für physische Admin-Verzeichnisse

Die Datei `public/.htaccess` wurde korrigiert. Reale Verzeichnisse wie `/admin/login/` werden nun direkt ausgeliefert und nicht mehr durch den Frontcontroller `/public/index.php` abgefangen.

Test:
- `/admin/rewrite-test.php` muss `Admin rewrite physical file: OK` anzeigen.
- Danach `/admin/login/` öffnen.


## Update v15 – Einheitlicher Header

Neu in dieser Version:
- einheitlicher Admin-Header mit Logo links
- eigenes Logo für dunklen Hintergrund (`main_logo_dark`)
- Upload-Feld dafür in `Design / Branding`
- Fallback auf `main_logo`, falls noch kein dunkles Logo hinterlegt ist

Bei bestehender Installation zusätzlich ausführen:

```bash
mysql -u wenzel_u -p wenzel_db < database/migrations/004_header_branding.sql
```


## Update v16 – Professionelles Admin-Layout & Designsystem

Neu in dieser Version:
- zentrale Admin-Layout-Klasse: `app/Admin/Layout.php`
- zentrale UI-Helfer: `app/Admin/Ui.php`
- lokale UIkit-Version 3.25.16 unter `public/vendor/uikit/`
- kein CDN für UIkit mehr erforderlich
- einheitlicher Header mit Logo links
- eigenes Header-Logo für dunklen Hintergrund: `main_logo_dark`
- aktive Menüpunkte im Header
- Benutzeranzeige im Header
- hochwertigere Page-Header, Cards, Formulare, Tabellen und Login/2FA-Ansichten
- konsistente Schatten, Radien, Abstände und Button-Stile

Bei bestehender Installation weiterhin notwendig, falls v15/004 noch nicht ausgeführt wurde:

```bash
mysql -u wenzel_u -p wenzel_db < database/migrations/004_header_branding.sql
```


## Update v17 – High-End Admin UI

Schwerpunkt dieser Version:
- ein konsequentes Premium-Designsystem für den Admin-Bereich
- einheitliche, durchgehende Navigation über `App\Admin\Layout::nav()`
- einheitlicher Header für Frontcontroller- und physische Admin-Routen
- hochwertiger Dashboard-Aufbau mit KPI-Cards
- Premium-CSS ausgelagert nach `public/assets/admin/admin-pro.css`
- lokale UIkit-Basis bleibt unter `public/vendor/uikit/`
- optimierte Buttons, Cards, Tabellen, Formularfelder, Badges und Alerts
- Login/2FA, Dashboard und Page-Header visuell auf SaaS-Niveau angehoben

Technischer Grundsatz:
- Navigation, Layout und UI-Grundelemente werden nicht mehr seitenweise dupliziert.
- Neue Admin-Seiten sollen immer `Layout::pageStart()`, `Layout::pageEnd()` und die globalen UI-Klassen verwenden.


## Update v18 – Navbar korrekt dunkel + Logo steuerbar

Geändert:
- Die Navbar verwendet jetzt exakt die Backend-Farbe `color_background_dark`.
- Keine Verlauf-/Effektfarbe mehr in der Navbar.
- Die Logohöhe der Navbar ist im Backend steuerbar.
- Neue Einstellung: `header_logo_height`.
- Design-Seite: Feld `Navbar-Logohöhe in px`.
- Die Bezeichnung wurde von Header-Logos auf Navbar-Logos korrigiert.

Bei bestehender Installation zusätzlich ausführen:

```bash
mysql -u wenzel_u -p wenzel_db < database/migrations/005_navbar_logo_size.sql
```


## Update v19 – Navbar-Fix mit Cache-Busting

Korrigiert:
- CSS-Version von `?v=17` auf `?v=19` erhöht, damit alte Browser-/Server-Caches nicht weitergreifen.
- Navbar-Hintergrund wird zusätzlich direkt im Layout hart gesetzt:
  - `background`
  - `background-color`
  - jeweils mit `!important`
- UIkit kann die Navbar-Farbe dadurch nicht mehr überschreiben.
- Navbar-Logohöhe wird zusätzlich direkt im Layout als Inline-CSS gesetzt.
- Offcanvas-Hintergrund ebenfalls auf `color_background_dark` fixiert.

Wichtig:
- Nach Upload Browsercache hart neu laden.
- Falls OPcache aktiv ist, PHP-FPM/OPcache in Plesk neu laden oder kurz PHP-Version umstellen und zurückstellen.


## Update v20 – Einheitliche Admin-Seitenstruktur

Schwerpunkt:
- durchgehende Navigation bleibt zentral über `App\Admin\Layout::nav()`
- Kundenliste auf Actionbar + Tablecard umgestellt
- Benutzerverwaltung auf Actionbar + Tablecard umgestellt
- IP-Absicherung auf Formularpanel + Tablecard umgestellt
- Design/Branding-Seite neu strukturiert:
  - Farben
  - Schrift & Navbar
  - Navbar-Logos
  - Logo-Vorschauen
- Systemstatus auf hochwertige Status-Cards + Audit-Tablecard umgestellt
- globale UI-Helfer erweitert:
  - `.w-actionbar`
  - `.w-table-card`
  - `.w-table-actions`
  - `.w-form-panel`
  - `.w-form-section`
  - `.w-logo-preview`
  - `.w-empty`

Qualitätsregel:
Neue Admin-Seiten sollen ab jetzt immer mit Actionbar, Tablecard/Formpanel und globalen Button-Klassen aufgebaut werden.


## Update v21 – Vorbereitung Angebotstool

Diese Version bereitet das Angebots- und Kalkulationstool strukturell vor.

Neu:
- Navigation um `Angebote` erweitert
- neue Rechte:
  - `offers.view`
  - `offers.edit`
  - `offers.calculate`
  - `offers.templates`
- neue Migration:
  - `database/migrations/006_offer_tool_preparation.sql`

Neue Datenbanktabellen:
- `offer_settings`
- `offer_templates`
- `offers`
- `offer_sections`
- `offer_items`
- `offer_documents`

Neue Admin-Bereiche:
- `/admin/offers`
- `/admin/offers/create`
- `/admin/offers/edit`
- `/admin/offers/show`
- `/admin/offers/settings`

Vorbereitet für:
- Angebotsnummern
- Angebotsstatus
- Kundenverknüpfung
- Angebotsvorlagen
- Positionen
- Abschnitte
- interne Kalkulationsdaten als JSON
- spätere PDF-/Dokumentenablage

Bei bestehender Installation zusätzlich ausführen:

```bash
mysql -u wenzel_u -p wenzel_db < database/migrations/006_offer_tool_preparation.sql
```

Empfohlener nächster Ausbau:
- Positionsverwaltung
- Kalkulationslogik
- Angebots-PDF
- Angebotsvorlagen im Backend


## Update v22 – Fix `/admin/offers/create`

Korrigiert:
- Angebotsbereich prüft jetzt vor Nutzung, ob alle Angebots-Tabellen vorhanden sind.
- Wenn die Migration fehlt, erscheint eine verständliche Admin-Meldung statt HTTP 500.
- PDO-Platzhalterfehler beim Speichern neuer Angebote korrigiert:
  - `created_by` und `updated_by` verwenden jetzt getrennte Platzhalter.
- Direkte Fallback-Routen ergänzt:
  - `public/admin/offers/index.php`
  - `public/admin/offers/create/index.php`
  - `public/admin/offers/edit/index.php`
  - `public/admin/offers/show/index.php`
  - `public/admin/offers/settings/index.php`

Wichtig bei bestehender Installation:
```bash
mysql -u wenzel_u -p wenzel_db < database/migrations/006_offer_tool_preparation.sql
```


## Update v23 – Menüpunkt Einstellungen

Geändert:
- Neuer Hauptmenüpunkt `Einstellungen` in der Navbar.
- Untermenü in der Desktop-Navigation:
  - Benutzer
  - Sicherheit
  - System
  - Design
- `IP-Absicherung` wurde im Menü in `Sicherheit` umbenannt.
- Offcanvas-Mobile-Menü enthält ebenfalls den Bereich `Einstellungen`.
- Aktiver Menüpunkt funktioniert auch für Unterpunkte.
- Dropdown optisch an das Premium-Design angepasst.

Routen bleiben technisch unverändert:
- `/admin/users`
- `/admin/networks`
- `/admin/system`
- `/admin/settings/design`


## Update v24 – Angebotsdokumente als Baustein-System

Diese Version bereitet die von Werner beschriebene Angebotsdokument-Struktur vor.

Dokumentlogik:
- Seite 1: Deckblatt mit Kunde, Titel, Adresse und Kundenlogo
- Seite 2: Einleitungstext mit Unterschrift Bearbeiter und/oder Außendienst
- Seite 3 ff.: Frachtkosten in Tabellenform
- Baustein-Bibliothek mit Plus-Logik vorbereitet
- Pflichtprüfung im Angebotsdetail

Neue Migration:
```bash
mysql -u wenzel_u -p wenzel_db < database/migrations/007_offer_document_blocks.sql
```

Neue Tabellen:
- `offer_block_categories`
- `offer_blocks`
- `offer_block_instances`
- `offer_locations`
- `offer_surcharge_types`
- `offer_fuel_surcharge_table`
- `wenzel_contact_departments`
- `wenzel_contacts`
- `offer_contact_assignments`

Neue Admin-Bereiche:
- `/admin/offers/blocks`
- `/admin/offers/surcharges`
- `/admin/offers/contacts`

Vorbereitet:
- Frachtkosten-Tabellen
- Definition von wo nach wo
- mehrere Aufnahmestellen/Abladestellen
- Lieferzeiten
- Laufzeiten
- Mehrkosten
- Mautzuschläge
- Zusatzleistungen
- Tauschgebühren
- Längenzuschläge
- Gefahrgutzuschläge
- SVS-Versicherung
- Treibstoffzuschläge mit zentraler Tabelle
- Benzinpreismonitor-Link als zentrale Einstellung
- Zeitpunkt der Preisanpassung
- Wenzel-Ansprechpartner nach Abteilungen
- Angebotsgültigkeit
- weitere Hinweise
- Offert- und Übernahmebedingungen zentral verwaltet


## Update v25 – Bausteine im Angebot laden & prüfen

Neu:
- Im Angebotsdetail gibt es jetzt eine echte Baustein-Arbeitsfläche.
- Button `+ Baustein laden` öffnet eine Auswahl aus der zentralen Baustein-Bibliothek.
- Button `Pflichtbausteine laden` lädt automatisch alle Pflichtbausteine:
  - Deckblatt
  - Einleitung
  - Frachtkosten-Tabelle
  - Offert- und Übernahmebedingungen
- Bausteine werden in `offer_block_instances` je Angebot gespeichert.
- Bausteine können wieder entfernt/deaktiviert werden.
- Angebotsprüfung zeigt:
  - fehlende Pflichtbausteine
  - fehlende Ansprechpartner
  - fehlende Treibstoffzuschlagstabelle
- Fallback-Routen für neue Angebotsfunktionen ergänzt.

Neue/aktive Routen:
- `/admin/offers/show?id=...`
- `/admin/offers/load-block`
- `/admin/offers/ensure-default-blocks?offer_id=...`
- `/admin/offers/remove-block?offer_id=...&id=...`

Wichtig:
Vor Nutzung müssen diese Migrationen ausgeführt sein:
```bash
mysql -u wenzel_u -p wenzel_db < database/migrations/006_offer_tool_preparation.sql
mysql -u wenzel_u -p wenzel_db < database/migrations/007_offer_document_blocks.sql
```

Nächster sinnvoller Schritt:
- v26: Frachtkosten-Baustein als echte Tabellenlogik mit Relationen, Lade-/Abladestellen, Zonen, Mengen, Preisen und Zuschlägen.


## Update v26 – Länderabhängige Tarifmatrix als wiederholbarer Baustein

Korrektur zur Frachtkostenlogik:
- Die Tarifmatrix ist kein Von/Nach-Relationsformular.
- Die Tarifmatrix ist ein wiederholbarer Angebotsbaustein.
- Sie basiert auf:
  - Zielland
  - Zone
  - PLZ-/Postleitzahlbereiche
  - Anzahl Paletten
  - Preis

Neue Migration:
```bash
mysql -u wenzel_u -p wenzel_db < database/migrations/008_freight_tariff_matrix.sql
```

Neue Tabellen:
- `freight_tariff_sets`
- `freight_tariff_zones`
- `freight_tariff_zone_plz_ranges`
- `freight_tariff_price_rows`
- `freight_tariff_prices`
- `offer_freight_tariff_lines`

Neu vorbereitet:
- eigene Tarifmatrix je Zielland
- Österreich-Tarif aus der bereitgestellten Matrix als Seed
- Zonen mit PLZ-Bereichen
- Palettenanzahl 1–5
- Preise je Zone × Palettenanzahl
- Angebotspositionen aus Tarifmatrix
- Tarifmatrix als wiederholbarer Baustein `freight.tariff_matrix`

Neue Admin-Routen:
- `/admin/offers/tariffs`
- `/admin/offers/freight?offer_id=...&block_instance_id=...`

Wichtig:
Die Punkte Von/Nach, Relation, Aufnahmestelle, Abladestelle und Hinweise sind Felder der daraus erzeugten Angebotsposition, nicht die Definition der Tarifmatrix.


## Update v27 – Rechtefix für Tarifmatrizen

Korrigiert:
- Superadmin erhält nun automatisch Vollzugriff auf alle Permissions.
- Neue Module blockieren Superadmin künftig nicht mehr, wenn eine Permission noch nicht explizit zugewiesen wurde.
- Migration `009_fix_offer_tariff_permissions.sql` ergänzt.

Bei bestehender Installation ausführen:
```bash
mysql -u wenzel_u -p wenzel_db < database/migrations/009_fix_offer_tariff_permissions.sql
```

Sofort-SQL falls nur der Tarifmatrix-Zugriff fehlt:
```sql
INSERT IGNORE INTO permissions (code, name, category, created_at, updated_at)
VALUES ('offers.tariffs', 'Frachttarife verwalten', 'offers', NOW(), NOW());

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.code = 'offers.tariffs'
WHERE r.code = 'superadmin' OR r.name = 'Superadmin';
```


## Update v28 – Tarifländer, Zonen und mehrdimensionale Tarifmatrix

Fachliche Korrektur:
- Es gibt viele Tarifmatrizen.
- Tarifmatrizen unterscheiden sich nach:
  - Land / Zielland
  - Palettengröße
  - Gewichtsklasse
  - Zone
  - Anzahl Paletten
- Jedes Land hat eigene Zonen.
- Länder und Zonen werden in den Einstellungen gepflegt.

Neue Migration:
```bash
mysql -u wenzel_u -p wenzel_db < database/migrations/010_tariff_matrix_dimensions.sql
```

Neue Tabellen:
- `freight_countries`
- `freight_pallet_types`
- `freight_weight_classes`

Erweiterung:
- `freight_tariff_sets` erhält Dimensionen:
  - `country_code`
  - `pallet_type_code`
  - `pallet_type_name`
  - `pallet_length_cm`
  - `pallet_width_cm`
  - `max_weight_from_kg`
  - `max_weight_to_kg`
  - `matrix_key`

Neue Admin-Route:
- `/admin/offers/tariff-countries`

Navigation:
- Angebote → Länder & Zonen

Grundsatz:
Die Zonen werden pro Land gepflegt. Die Tarifmatrix verwendet diese Länder-/Zonenlogik und ergänzt Palettengröße sowie Gewichtsklasse.


## Update v29 – Einfache Pflege der Tarifgrundlagen

Schwerpunkt:
- Einfache Backend-Pflege von Ländern, Zonen, PLZ-Bereichen, Palettengrößen und Gewichtsklassen.
- Grundlage für einfache Matrix-Preis-Pflege in v30.

Erweitert:
- `/admin/offers/tariff-countries`

Dort pflegbar:
- Länder
- Zonen je Tarifmatrix/Land
- PLZ-/Postleitzahlbereiche je Zone
- Palettengrößen
- Gewichtsklassen

Bedienprinzip:
- Links Formular
- Rechts Liste
- Bearbeiten über Button
- Speichern direkt auf derselben Seite
- Keine technische Tabellenpflege notwendig

Voraussetzung:
```bash
mysql -u wenzel_u -p wenzel_db < database/migrations/010_tariff_matrix_dimensions.sql
```

Nächster Schritt:
- v30: Matrix-Preis-Pflege: Land + Palettengröße + Gewichtsklasse wählen, Preise in Matrixform direkt bearbeiten.


## Update v30 – Einfache Matrix-Preis-Pflege

Neu:
- `/admin/offers/tariff-matrix`
- Navigation: Angebote → Matrix-Pflege
- Matrixauswahl nach Land / Palettengröße / Gewichtsklasse
- Preise direkt in einer Matrix bearbeiten:
  - Zeilen = Palettenanzahl
  - Spalten = Zonen
  - Zellen = Nettopreis
- Komma- und Punkt-Eingaben werden akzeptiert.
- Sammelspeicherung der ganzen Matrix mit einem Button.

Bedienung:
1. Tarifmatrix auswählen
2. Preise direkt in die Matrix eintragen
3. `Matrix speichern`

Ziel:
Einfache Pflege der Preise ohne technische Tabellenbearbeitung.


## Update v31 – Gewichtsbereich in der Matrix-Pflege

Korrigiert:
- Der Gewichtsbereich von/bis ist jetzt direkt in der Matrix-Pflege sichtbar und bearbeitbar.
- Route `/admin/offers/tariff-matrix` enthält jetzt:
  - Matrix-Grunddaten
  - Land
  - Palettengröße
  - Palettenmaße
  - Gewicht von kg
  - Gewicht bis kg
  - Gültigkeit
  - Währung
  - Beschreibung
- Preis-Matrix bleibt darunter direkt bearbeitbar.

Neue Migration:
```bash
mysql -u wenzel_u -p wenzel_db < database/migrations/011_matrix_weight_range_fields.sql
```

Fachliches Modell:
- Eine Matrix gilt für genau eine Kombination aus:
  - Land
  - Palettengröße
  - Gewicht von/bis
  - Zonen
  - Palettenanzahl


## Update v32 – Fix Matrix-Grunddaten speichern

Korrigiert:
- Fehler 500 beim Speichern der Matrix-Grunddaten behoben.
- Ursache war ein mehrfach verwendeter PDO-Platzhalter:
  - `:max_weight_to_kg`
- `max_weight_to_kg` und `max_weight_kg` verwenden jetzt getrennte Parameter:
  - `:max_weight_to_kg`
  - `:max_weight_kg`

Keine neue Migration erforderlich.


## Update v33 – Preismatrix-Spaltenbreiten und Kunden-Ansprechpartner

Korrigiert/erweitert:
- Preismatrix hat jetzt einheitliche Spaltenbreiten.
- Preisfelder füllen die Zellen sauber aus.
- Angebot erhält ein Feld `Ansprechpartner des Kunden`.
- Ansprechpartner wird im Angebot gespeichert und in der Detailansicht angezeigt.

Neue Migration:
```bash
mysql -u wenzel_u -p wenzel_db < database/migrations/012_offer_customer_contact.sql
```

Hinweis:
Der Kunden-Ansprechpartner basiert auf bestehenden `customer_contacts`.


## Update v34 – Kundenkontakt-Auswahl und Angebotsdaten professionalisiert

Neu:
- Im Angebotsformular wird der Kunden-Ansprechpartner jetzt kundengefiltert angezeigt.
- Bei Auswahl eines Kunden werden nur dessen Kontakte im Dropdown angezeigt.
- Direkt aus dem Angebotsformular kann ein neuer Kunden-Ansprechpartner angelegt werden.
- Neuer Ansprechpartner wird als Angebotskontakt markiert.
- Bei bestehenden Angeboten wird der neu angelegte Ansprechpartner direkt dem Angebot zugeordnet.
- Angebotsdaten wurden in klare Bereiche gegliedert:
  - Kunde & Ansprechpartner
  - Angebot
  - Notizen
- Angebotsprüfung erkennt jetzt:
  - Ansprechpartner des Kunden fehlt
- Migration `012_offer_customer_contact.sql` robuster gestaltet.

Migration:
```bash
mysql -u wenzel_u -p wenzel_db < database/migrations/012_offer_customer_contact.sql
```


## Update v35 – Baustein-Bearbeitung als Angebotsworkflow

Fachliche Korrektur:
- Zuschläge sind keine separaten technischen Positionen, sondern Bausteine.
- Bausteinart und Nummerierung steuern die Reihenfolge im Angebot.

Neu:
- Tabelle `offer_block_groups`
- Bausteinarten:
  - Deckblatt
  - Einleitung
  - Frachtkosten
  - Zuschläge
  - Bedingungen & Hinweise
- Baustein-Instanzen erhalten:
  - `group_code`
  - `display_number`
  - `document_sort_order`
  - `edit_status`
  - `required_hint`
- Angebotsdetail zeigt einen Baustein-Workflow.
- Jeder Baustein kann einzeln bearbeitet werden.
- Von Baustein zu Baustein springen:
  - vorheriger Baustein
  - nächster Baustein
- Neue Route:
  - `/admin/offers/block-edit?offer_id=...&id=...`

Neue Zuschlags-Bausteine:
- Lieferzeiten
- Laufzeiten
- Mehrkosten
- Mautzuschläge
- Zusatzleistungen
- Tauschgebühren
- Längenzuschläge
- Gefahrgutzuschläge
- SVS-Versicherung
- Treibstoffzuschläge

Migration:
```bash
mysql -u wenzel_u -p wenzel_db < database/migrations/013_offer_block_editor.sql
```


## Update v36 – Fix Bausteine laden & bearbeiten

Korrigiert:
- Baustein laden und Baustein bearbeiten funktionierten nicht zuverlässig, wenn Migration 013 unvollständig lief.
- Ursache: `offer_blocks.block_type` war ein ENUM und enthielt `surcharge` noch nicht.
- Dadurch konnten Zuschlags-Bausteine nicht korrekt angelegt werden.
- Neue Fix-Migration `014_fix_offer_block_editor.sql` ergänzt:
  - ENUM `block_type` um `surcharge`
  - Tabelle `offer_block_groups`
  - fehlende Spalten in `offer_blocks`
  - fehlende Spalten in `offer_block_instances`
  - Zuschlags-Bausteine
  - Nummerierung und Sortierung
  - Nachziehen bestehender Baustein-Instanzen

Robustheit:
- Neue Prüfung `offer_block_editor_ready()`
- Wenn die Baustein-Editor-Struktur fehlt, erscheint eine klare Admin-Meldung statt Fehler/500.
- Betroffene Routen prüfen jetzt die Struktur:
  - `/admin/offers/load-block`
  - `/admin/offers/ensure-default-blocks`
  - `/admin/offers/remove-block`
  - `/admin/offers/block-edit`
  - `/admin/offers/show`

Wichtig bei bestehender Installation:
```bash
mysql -u wenzel_u -p wenzel_db < database/migrations/014_fix_offer_block_editor.sql
```

Danach funktionieren:
- Baustein laden
- Pflichtbausteine laden
- Zuschlags-Bausteine laden
- Baustein bearbeiten
- Von Baustein zu Baustein springen


## Update v37 – SVS-Versicherung als Preisstaffel

Fachliche Korrektur:
- Der Baustein `SVS-Versicherung` ist eine Preisstaffel nach Warenwert je Sendung.

Staffel:
- Warenwert bis € 1.000,-- pro Sendung € 4,00
- Warenwert bis € 3.000,-- pro Sendung € 19,00
- Warenwert über € 3.000,--: Versicherung nur auf Anfrage möglich

Neue Tabelle:
- `offer_svs_insurance_scale`

Neue Route:
- `/admin/offers/svs-insurance`

Baustein:
- `surcharge.svs` verwendet jetzt `editor = svs_scale`

Migration:
```bash
mysql -u wenzel_u -p wenzel_db < database/migrations/015_svs_insurance_scale.sql
```


## Update v38 – Fix Bausteine zum Angebot hinzufügen

Korrigiert:
- Bausteine konnten nicht zuverlässig zum Angebot hinzugefügt werden.
- Ursache: Die Ladefunktion verwendete neue Editor-Spalten zwingend:
  - `group_code`
  - `display_number`
  - `document_sort_order`
  - `edit_status`
- Wenn die Migration dafür nicht vollständig ausgeführt war, schlug das Hinzufügen fehl.

Neu:
- sichere Funktion `insert_offer_block_instance_safe()`
- prüft vorhandene Spalten dynamisch
- lädt Bausteine auch dann, wenn die Editor-Erweiterung noch nicht vollständig installiert ist
- Angebotsdetail blockiert nicht mehr hart, wenn der Editor noch nicht vollständig vorhanden ist
- neue Reparaturmigration `016_repair_block_loading.sql`

Migration empfohlen:
```bash
mysql -u wenzel_u -p wenzel_db < database/migrations/016_repair_block_loading.sql
```

Damit funktionieren:
- `+ Baustein laden`
- `Pflichtbausteine laden`
- bestehende Angebote mit älterer DB-Struktur


## Update v39 – Fix physische Offer-Fallback-Routen

Korrigiert:
- Baustein hinzufügen landete wieder auf `/admin/offers/`.
- Ursache: physische Fallback-Dateien unter `public/admin/offers/<route>/index.php` verwiesen eine Ebene zu wenig nach oben.
- Dadurch wurde nicht der echte Frontcontroller `public/index.php` geladen.

Korrigiert:
- alle Unterrouten unter `/admin/offers/.../` verweisen jetzt auf:
  - `../../../../index.php`
- `/admin/offers/index.php` bleibt korrekt auf:
  - `../../index.php`

Betroffen:
- `/admin/offers/load-block/`
- `/admin/offers/block-edit/`
- `/admin/offers/show/`
- `/admin/offers/create/`
- `/admin/offers/settings/`
- alle weiteren Offer-Unterrouten

Neue Diagnose:
- `/admin/offers/load-block-check/`

Diese Seite prüft:
- ob der echte Frontcontroller geladen wird
- REQUEST_URI
- SCRIPT_FILENAME
- `offer_blocks_ready`
- `offer_block_editor_ready`

Keine neue Datenbankmigration erforderlich.


## Update v40 – Fix POST-Redirect beim Baustein-Laden

Korrigiert:
- `+ Baustein laden` landete weiterhin auf `/admin/offers/`.
- Ursache: Formular sendete an `/admin/offers/load-block` ohne Slash.
- Da physisch ein Ordner `/admin/offers/load-block/` existiert, kann Apache/Plesk vorher auf die Slash-URL umleiten.
- Dabei gehen POST-Daten verloren und der Handler leitet zurück.

Fix:
- Formular-Action jetzt:
  - `/admin/offers/load-block/`
- Der Request landet direkt im richtigen physischen Fallback und behält POST-Daten.
- Diagnose eingebaut, falls der Handler trotzdem ohne POST aufgerufen wird.
- Fallback für `/admin/offers/customer-contact/create/` ergänzt.

Keine neue Migration erforderlich.


## Update v41 – Briefpapier-PDF in Einstellungen

Neu:
- Uploadfeld für `Briefpapier-PDF für Angebote` unter:
  - Einstellungen → Design
- Speicherung als Branding-Asset:
  - `asset_key = offer_letterhead_pdf`
  - `asset_type = letterhead`
  - Pfad: `storage/branding/letterhead/...pdf`
- Aktuell hinterlegtes Briefpapier wird angezeigt.
- PDF kann über `/admin/asset?key=offer_letterhead_pdf` geöffnet werden.
- Vorbereitung für spätere Angebots-PDF-Erzeugung.

Neue Migration:
```bash
mysql -u wenzel_u -p wenzel_db < database/migrations/017_offer_letterhead_pdf.sql
```

Hinweis:
Das Briefpapier-PDF wird aktuell gespeichert und abrufbar gemacht. Die tatsächliche Verwendung beim Generieren der Angebots-PDFs folgt im PDF-Modul.


## Update v42 – PDF-Seitenränder in mm

Neu:
- In `Einstellungen → Design` gibt es jetzt den Bereich `PDF-Seitenränder`.
- Pflegbar in Millimeter:
  - links
  - rechts
  - oben
  - unten

Neue zentrale Einstellungen:
- `pdf_margin_left_mm`
- `pdf_margin_right_mm`
- `pdf_margin_top_mm`
- `pdf_margin_bottom_mm`

Standardwerte:
- links: 15 mm
- rechts: 15 mm
- oben: 20 mm
- unten: 20 mm

Neue Migration:
```bash
mysql -u wenzel_u -p wenzel_db < database/migrations/018_pdf_margin_settings.sql
```

Hinweis:
Die Werte werden zentral gespeichert und später vom Angebots-PDF-Modul für Briefpapier und Angebotsseiten verwendet.


## Update v43 – Erste PDF-Ausgabe für Angebote

Neu:
- Route für Angebots-PDF:
  - `/admin/offers/pdf?id=...`
- Button `PDF` in der Angebotsdetailseite.
- Native PDF-Ausgabe ohne externe Composer-Pflicht über `App\Pdf\SimplePdf`.
- Verwendet zentrale PDF-Seitenränder:
  - `pdf_margin_left_mm`
  - `pdf_margin_right_mm`
  - `pdf_margin_top_mm`
  - `pdf_margin_bottom_mm`

Inhalt der ersten PDF-Ausgabe:
- Deckblatt mit Angebotsnummer, Titel, Kunde, Adresse, Ansprechpartner, Angebotsdatum und Gültigkeit
- Einleitungsseite
- Bausteinübersicht
- Fracht-/Tarifpositionen, sofern vorhanden
- Hinweise und Bedingungen aus zentralen Einstellungen

Hinweis:
- Das Briefpapier-PDF ist bereits als Asset gespeichert und abrufbar.
- Die aktuelle v43-PDF-Ausgabe ist eine native technische Erstausgabe.
- Die echte Verwendung des Briefpapier-PDFs als Seitenhintergrund erfordert ein erweitertes PDF-Template-Modul bzw. FPDI/Composer und folgt im nächsten Ausbau.


## Update v44 – PDF-Schrift in den Einstellungen

Neu:
- In `Einstellungen → Design` gibt es jetzt den Bereich `PDF-Schrift`.
- Pflegbar:
  - PDF-Schriftart
  - Basisschriftgröße in pt
  - Überschriftgröße in pt

Neue zentrale Einstellungen:
- `pdf_font_family`
- `pdf_font_size_base`
- `pdf_font_size_heading`

Unterstützte native PDF-Schriften:
- Helvetica
- Times
- Courier

Neue Migration:
```bash
mysql -u wenzel_u -p wenzel_db < database/migrations/019_pdf_font_settings.sql
```

PDF-Ausgabe:
- `/admin/offers/pdf?id=...` verwendet jetzt die definierte PDF-Schrift und Schriftgrößen.


## Update v45 – Briefpapier im Angebots-PDF + mPDF vorbereitet

Neu:
- Angebots-PDF kann das hochgeladene Briefpapier-PDF als Seitenhintergrund verwenden.
- Voraussetzung: Composer-Paket `mpdf/mpdf` ist installiert.
- `composer.json` enthält jetzt:
  - `mpdf/mpdf`
- PDF-Engine-Einstellung in `Einstellungen → Design → PDF-Schrift`:
  - `auto`
  - `mpdf`
  - `native`
- Toggle:
  - Briefpapier-PDF als Hintergrund verwenden

Neue/erweiterte Einstellungen:
- `pdf_engine`
- `pdf_use_letterhead`
- `pdf_font_family`
- `pdf_font_size_base`
- `pdf_font_size_heading`

Neue Migration:
```bash
mysql -u wenzel_u -p wenzel_db < database/migrations/019_pdf_font_and_letterhead_pdf_engine.sql
```

Wichtig:
Für Briefpapier-Hintergrund muss am Server Composer laufen:
```bash
composer install
```

PDF-Verhalten:
- Wenn `mpdf/mpdf` vorhanden ist und `offer_letterhead_pdf` hinterlegt wurde, wird das Briefpapier als Template/Hintergrund verwendet.
- Wenn mPDF nicht vorhanden ist, fällt das System automatisch auf die native PDF-Ausgabe zurück.

Hinweis:
Google Fonts/Webfonts benötigen mit mPDF lokale Font-Dateien bzw. Font-Konfiguration. Die Einstellung `Montserrat` ist vorbereitet; echte Font-Einbettung wird im nächsten Schritt über Font-Upload/Font-Registrierung finalisiert.


## Update v46 – Wenzel-Ansprechpartner administrierbar

Neu:
- `/admin/offers/contacts` ist jetzt eine vollständige Verwaltungsseite.
- Abteilungen können angelegt und bearbeitet werden.
- Wenzel-Ansprechpartner können angelegt und bearbeitet werden.

Pflegbar bei Abteilungen:
- Name
- Sortierung
- aktiv/inaktiv

Pflegbar bei Ansprechpartnern:
- Abteilung
- Name
- Funktion / Rolle
- E-Mail
- Telefon
- Mobil
- Signaturtext
- Bearbeiter ja/nein
- Außendienst ja/nein
- aktiv/inaktiv
- Sortierung

Verwendung:
- Die Ansprechpartner dienen später als Checkbox-Auswahl im Angebot.
- Bearbeiter und Außendienst können getrennt markiert werden.
- Signaturtexte sind für die Einleitungs-/Unterschriftsseite vorbereitet.

Keine neue Migration erforderlich, da die Tabellen bereits mit Migration 007 angelegt wurden.


## Update v47 – Design-Einstellungen schneller und robuster speichern

Korrigiert/verbessert:
- Speichern von `/admin/settings/design/` robuster gemacht.
- Upload-Verarbeitung entschärft:
  - keine langsame `mime_content_type()`-Prüfung mehr für diese Uploads
  - Dateitypprüfung primär über Endung
  - klare Größenlimits
  - klare Fehlermeldungen statt unspezifischem Fehler
- Logo/Icon-Uploads:
  - maximal 5 MB
- Briefpapier-PDF:
  - maximal 20 MB
- Fehler werden als Admin-Meldung angezeigt und nicht mehr nur als Serverfehler.
- `set_time_limit(60)` beim Speichern gesetzt.
- Neue Diagnose-Seite:
  - `/admin/settings/upload-info`

Die Diagnose zeigt:
- `upload_max_filesize`
- `post_max_size`
- `max_execution_time`
- `max_input_time`
- `memory_limit`

Keine neue Migration erforderlich.


## Update v48 – Design-Seite beschleunigt + Header/Nav-Fix

Korrigiert:
- `/admin/settings/design/` lädt auch ohne PDF-Upload zu lange.
- Die Seite lädt keine Logo-/Asset-Vorschauen mehr automatisch.
- Statt `SELECT *` werden gezielte Queries verwendet.
- Asset-Previews wurden durch leichte Platzhalter ersetzt.
- Ladezeit der Designseite wird klein angezeigt.
- Button `Upload-Info` führt zu `/admin/settings/upload-info`.

Header/Nav-Fix:
- Headerhöhe fixiert auf 72px.
- Navbar-Elemente brechen nicht mehr um.
- Dropdown-Menüs sind standardmäßig hart ausgeblendet.
- Dropdowns öffnen nur noch, wenn UIKIT `uk-open` setzt.
- Mobile Navigation wird ab 1100px aktiviert.
- Parent-Menüpunkte `Angebote` und `Einstellungen` verwenden `#`, damit kein ungewollter Seitenwechsel beim Öffnen passiert.

Keine neue Migration erforderlich.


## Update v49 – Fix Angebotsdetailseite: Header/Menüs aufgeklappt

Korrigiert:
- Problem trat offenbar nur auf `/admin/offers/show/?id=...` auf.
- Ursache: Das Baustein-laden-Modal wurde zwar mit `uk-modal` initialisiert, hatte aber nicht explizit die Klasse `uk-modal`.
- Wenn UIKIT nicht sofort initialisiert, kann der komplette Modal-Inhalt sichtbar im Dokument stehen und die Seite/Navigation optisch aufziehen.

Fix:
- `#offer-block-loader` erhält jetzt explizit `class="uk-modal"`.
- CSS-Schutz:
  - `[uk-modal]:not(.uk-modal)` wird ausgeblendet.
  - `.uk-modal` ist standardmäßig verborgen.
  - `.uk-modal.uk-open` wird sichtbar.
- Zusätzlicher Dropdown-Schutz für die Navbar.
- Angebotsdetail-Fallbackquery korrigiert, falls Baustein-Editor-Spalten in der DB noch fehlen.

Keine neue Migration erforderlich.


## Update v50 – Angebotsdetailseite robust neu aufgebaut

Korrigiert:
- Fehler auf `/admin/offers/show/?id=...` blieb bestehen.
- Die Angebotsdetailseite wurde robuster neu aufgebaut.
- Das Baustein-Modal wurde entfernt und durch eine stabile Baustein-Auswahl rechts ersetzt.
- Alle kritischen Teilbereiche sind jetzt per try/catch abgesichert:
  - Angebotsdaten
  - Positionen
  - Angebotsprüfung
  - Bausteine im Angebot
  - Bausteinbibliothek
  - Frachtpositionen

Neu:
- Diagnose-Button auf der Angebotsdetailseite:
  - `/admin/offers/show?id=...&debug=1`
- Die Diagnose zeigt:
  - Bausteine installiert ja/nein
  - Baustein-Editor vollständig ja/nein
  - Anzahl geladene Bausteine
  - Anzahl Bibliotheksbausteine
  - Anzahl Frachtpositionen
  - konkrete Fehlermeldungen pro Teilbereich

Wichtig:
- Keine Modals mehr auf der Angebotsdetailseite.
- Bausteine werden direkt über ein Dropdown hinzugefügt.
- Dadurch kann kein verborgenes Modal mehr Header/Navigation aufziehen.

Keine neue Migration erforderlich.

## v53 - Baustein bearbeiten: Zusatzfelder entfernt

- Im Formular `/admin/offers/block-edit` wurde der Block **Zuschlags-/Zusatzfelder** entfernt.
- Beim Speichern eines Angebots-Bausteins bleiben bestehende Zusatz-/Standardwerte aus `data_json` erhalten und werden nicht mehr durch leere POST-Werte überschrieben.
- Die Pflege der Standardwerte bleibt weiterhin in der Baustein-Bibliothek vorgesehen.

## v59 – Korrektur Frachttarif-Prüfung

Die Sperrmeldung der Frachttarif-/Frachtkosten-Seite wurde korrigiert. Statt pauschal zu behaupten, dass zusätzliche Spalten in `freight_tariff_sets` fehlen, prüft das System nun konkret alle benötigten Tabellen und Spalten und zeigt exakt an, welche Struktur fehlt.

## v89 – Nummerierung innerhalb bestehender Hauptnummern neu setzen

- Button **Nummerierung setzen** auf der Angebotsdetailseite arbeitet jetzt präzise innerhalb der bestehenden Hauptnummern.
- Unterbausteine wie `4.1`, `4.2`, `4.2`, `4.3` werden nach Unterposition und Sortiernummer zu `4.1`, `4.2`, `4.3`, `4.4` korrigiert.
- Die Hauptnummer bleibt erhalten: ein Baustein mit `4.x` wird niemals zu `5.x`.
- Bei gleichen Nummern entscheidet die Sortiernummer: der Eintrag mit höherer Sortiernummer wird nach hinten verschoben.
- Die technische Sortierreihenfolge wird weiterhin in 10er-Schritten synchronisiert.
- Keine neue Migration erforderlich.

## Update v140 – Deckblatt-Abstände und Ansprechpartner-Darstellung

- Deckblatt-Abstände wurden nochmals korrigiert: mPDF verwendet jetzt explizite 10-mm-Spacer statt CSS-Margins.
- Zwischen Überschriftblock und Linie sowie zwischen Linie und Detailblock sind jeweils 10 mm vorgesehen.
- Auf der Angebotsdetailseite werden Ansprechpartner neutral dargestellt; die Rollen „Innendienst“ und „Außendienst“ werden dort nicht mehr als Detailüberschrift ausgegeben.
- In der Ansprechpartnerverwaltung wird in der Detailkarte keine Rollenliste „Innendienst / Außendienst“ mehr angezeigt.
