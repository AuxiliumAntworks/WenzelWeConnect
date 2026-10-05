# Struktur-Roadmap fuer Wenzel WeConnect

Historischer Ausgangsstand: 2026-07-20.

**Aktueller Arbeitsplan:** [Monolith-Zerlegung: Bestand und Arbeitsplan](monolith-zerlegungsplan.md), Stand 07.09.2026. Pakete 01–12 sind lokal umgesetzt und geprüft; als Nächstes folgen Kundenportal, Reminder und Lead-Grundlagen (13–15). Dort stehen der gemessene Bestand, bereits umgesetzte Bereiche und die priorisierten nächsten Pakete. Die nachfolgenden Phasen und Wochenpläne beschreiben die ursprüngliche Planung; Router und mehrere der damals empfohlenen Auslagerungen sind inzwischen umgesetzt. Für neue Änderungen gelten die aktuellen Architekturregeln in `AGENTS.md`.

Diese Roadmap beschreibt, wie die aktuelle Codebasis schrittweise in eine
sauberere Struktur ueberfuehrt werden kann. Sie ist bewusst als Lern- und
Umsetzungsdokument geschrieben: Jede Phase erklaert nicht nur, was getan wird,
sondern auch, warum diese Struktur robuster ist als die bisherige Umsetzung.

## Zukünftige Projekte

### Adressauffüllung mit VIES + OpenRegister für deutsche Adressen

- **Aufgenommen:** 05.10.2026 auf Nutzerauftrag.
- **Status:** Für später vorgemerkt; Umsetzung noch nicht begonnen. Priorität und Termin offen.
- **Ziel:** Deutsche Unternehmensadressen mithilfe von VIES + OpenRegister vervollständigen.
- **Vor Umsetzung klären:** Zusammenspiel der beiden Quellen, verfügbare Adressdaten, eindeutige Unternehmenszuordnung, Umgang mit fehlenden oder widersprüchlichen Treffern sowie Regeln zur Übernahme und zum Schutz bereits gepflegter Daten. API-Zugang, Nutzungsbedingungen und Kosten prüfen.
- **Rahmen:** Bestehende Gestaltung, Bedienabläufe, Berechtigungen und Mandantengrenzen erhalten. Die Vormerkung umfasst keine Aktivierung, Datenänderung oder Anbindung externer Dienste.

## Ausgangslage

Die Anwendung funktioniert aktuell stark ueber einen zentralen Frontcontroller:

- `index.php` laedt `public/index.php`.
- Viele Dateien unter `public/admin/.../index.php` leiten ebenfalls nur auf
  `public/index.php` weiter.
- `public/index.php` enthaelt sehr viel Routing, HTML-Ausgabe, Formularlogik,
  Datenbankzugriff, PDF-/Mail-Logik und Hilfsfunktionen in einer Datei.
- `app/*` enthaelt bereits gute Ansaetze fuer Services, Auth, Core, PDF und
  Admin-Komponenten.

Der wichtigste Befund:

- `public/index.php`: ca. 46.436 Zeilen
- `public/admin/.../index.php`: viele physische Routen, aber meist nur Wrapper
- `_database/migrations`: ca. 188 Migrationen
- `_docs/changelogs.md`: sehr gross, sollte fuer Codeanalyse ausgeschlossen
  werden

Das Ziel ist nicht, alles auf einmal umzubauen. Das waere riskant. Ziel ist,
die bestehende Anwendung stabil zu halten und die Struktur schrittweise zu
verbessern.

## Warum die neue Struktur besser ist

### Bisheriger Ansatz: zentrale Datei

Vorteile:

- Schnell zu erweitern
- Wenig Einstiegshuerden
- Keine komplexe Architektur noetig

Nachteile:

- Aenderungen an einer Stelle koennen unerwartet andere Bereiche beeinflussen
- Fachlogik, HTML, SQL, Routing und Validierung sind schwer voneinander zu
  trennen
- Tests sind schwierig, weil Funktionen viele globale Abhaengigkeiten haben
- Neue Entwickler muessen eine sehr grosse Datei verstehen
- Code-Suche liefert viele Treffer, aber wenig Orientierung
- Wiederverwendung ist schwer, weil Logik nicht als kleine Module vorliegt

### Zielstruktur: Router, Controller, Services, Views

Vorteile:

- Eine Route hat einen klaren Einstiegspunkt
- Controller koordinieren nur Anfrage, Rechte, Eingaben und Antwort
- Services enthalten fachliche Regeln
- Views enthalten HTML-Ausgabe
- Assets liegen als CSS/JS-Dateien statt inline in PHP
- Funktionen werden kleiner und testbarer
- Neue Features koennen direkt in der Zielstruktur entstehen
- Alte Bereiche koennen weiterlaufen, bis sie bewusst migriert werden

Merksatz:

> Gute Struktur trennt Gruende fuer Aenderung. Wenn sich HTML aendert, sollte
> nicht gleichzeitig Datenbanklogik angefasst werden muessen. Wenn sich eine
> Berechnungsregel aendert, sollte nicht die Route zerlegt werden muessen.

## Zielbild

Eine moegliche Zielstruktur:

```text
app/
  Http/
    Router.php
    Request.php
    Response.php
    Controller/
      OfferController.php
      TenderController.php
      LeadController.php
      CustomerController.php
      ToolController.php
  Services/
    Offer/
      OfferBlockService.php
      OfferPdfService.php
      OfferValidationService.php
    Tender/
      TenderService.php
      TenderReminderService.php
    Lead/
      LeadService.php
      LeadCalendarService.php
    Freight/
      FreightMatrixImportService.php
  Views/
    offers/
      block-edit.php
      show.php
    tenders/
      detail.php
    shared/
      layout.php
public/
  index.php
  assets/
    admin/
      offer-create-livesearch.js
      lead-detail-workspace.js
      route-distance.js
      admin-pro.css
```

Wichtig: Das ist ein Zielbild. Es muss nicht in einem Schritt entstehen.

## Projektweite Grafikrichtlinien

Alle neuen und geaenderten UI-Teile muessen die Grafik- und Designregeln aus
`_docs/grafik-und-designregeln.md` einhalten. Das gilt fuer Admin-Ansichten, Tools,
Lead-/Tender-/Offer-Bereiche, oeffentliche Seiten und ausgelagerte Assets.

Die Seiten `/admin/offers/` und `/admin/leads/edit` sind die aktuellen
SOLL-Referenzen fuer Admin-Design. `/admin/offers/` definiert kompakte,
tabellen-/listenorientierte Uebersichten. `/admin/leads/edit` definiert
Detail- und Formulararbeitsflaechen mit gegliederten Arbeitsschritten,
Livesuche und kompakter Zusammenfassung.
Die interne Musterseite `/admin/settings/design-patterns` benennt die
UI-Bereiche und zeigt die zulaessigen Elemente anhand der bestehenden
Design-Definitionen aus den Einstellungen. Jede Namensmarke auf dieser Seite
ist als gemeinsames Vokabular fuer neue und migrierte Oberflaechen zu
verwenden.
Waehrungswerte im UI verwenden, wo passend, das Symbol `€` statt `EUR`.

PDF-Ausgaben gehoeren ausdruecklich zur Designvorgabe. Der Bereich
`/admin/settings/design-patterns#bereich-pdf` definiert Tabellenkopf,
Headline 1, Headline 2, Preisformat und Textgroessen fuer PDFs:

- Preise in PDFs: `€ 000,00`, nicht `000,00 EUR`
- Headline 1: 20 pt, fett
- Headline 2: 13 pt, fett
- Standardtext: 10 pt
- Kleintext: 8 pt
- Fett: 10 pt, Gewicht 700
- Tabellenkopf: 8 pt, fett, kompakte Labeloptik mit neutralem Hintergrund

Damit muessen neue und geaenderte PDF-Renderer dieselbe fachliche und visuelle
Sprache verwenden. SimplePdf-Fallbacks duerfen optisch reduzierter sein, muessen
aber dieselbe Informationshierarchie, Werte und Hinweise behalten.

Externe Verbindungen werden generell vermieden. Schriften, CSS,
JavaScript-Bibliotheken und andere Runtime-Assets werden lokal ausgeliefert.
Zulaessige externe Fachdienste und bewusst externe Quellen sind in
`_docs/externe-quellen.md` zu dokumentieren.

Als schneller technischer Pruefpunkt dient:

```text
php tools/graphics-guidelines-check.php
```

Bestehende Legacy-Treffer werden schrittweise bereinigt. Neue Strukturarbeit
darf keine neuen Muster einfuehren, die sichtbar von den SOLL-Referenzen
`/admin/offers/` und `/admin/leads/edit` abweichen.

## Phase 2: Neue Aenderungen nicht mehr in den Monolithen schreiben

### Ziel

`public/index.php` bleibt lauffaehig, wird aber nicht weiter als Standardort
fuer neue Fachlogik verwendet.

### Umsetzung

Neue Features bekommen ab sofort:

- eine Controller- oder Handler-Datei in `app/Http/Controller`
- einen Service in `app/Services/...`, falls Fachlogik enthalten ist
- eine View in `app/Views/...`, falls HTML groesser als wenige Zeilen wird
- eigene CSS/JS-Dateien in `public/assets/admin`

### Warum besser?

Das stoppt das Wachstum des groessten Problems. Selbst wenn alte Logik noch im
Monolithen liegt, entsteht neue Logik bereits in der Zielstruktur.

### Erfolgskriterium

Neue Funktionen werden nicht mehr direkt als grosse Bloecke in
`public/index.php` ergaenzt.

### Umsetzungsstand

Phase 2 ist als Arbeitsvertrag im Repository verankert:

- `app/Http/Controller/AbstractController.php` ist der Basistyp fuer neue
  Controller.
- `app/Views/ViewRenderer.php` rendert neue PHP-Views aus `app/Views`.
- `app/Http/Controller/DesignPatternController.php` stellt die zentrale
  Design-Musterseite bereit.
- `app/Views/settings/design-patterns.php` dokumentiert benannte UI-, Diagramm-
  und PDF-Elemente als verbindliche Musterseite.
- `app/Http/Controller/DesignSystemController.php` und
  `app/Views/settings/design-system.php` stellen den verbindlichen
  Komponenten-Katalog bereit; die Route `/admin/settings/design-system` liegt
  nicht mehr als Ausgabeblock im Frontcontroller.
- `app/Views/customers/index.php` enthaelt die ausgelagerte HTML-Ausgabe der
  Unternehmens-/Kundenuebersicht; `public/index.php` delegiert dort nur noch
  die vorbereiteten Daten hin.
- `app/Views/customer-contacts/index.php` enthaelt die ausgelagerte
  Ansprechpartner-Uebersicht inklusive zentraler Suche und Anlage; die Route
  `/admin/customer-contacts` bereitet nur noch Daten und Meldungen vor.
- `public/assets/admin/row-link.js` stellt das globale Tabellenmuster fuer
  klickbare Zeilen bereit: `Details` vor anderen Aktionen, sonst die einzige
  vorhandene Aktion.
- `app/Http/Controller/README.md` und `app/Views/README.md` beschreiben, wo neue
  Einstiegspunkte und HTML-Ausgaben hingehoeren.
- `tools/phase2-structure-check.php` prueft die Zielstruktur und erinnert daran,
  dass `public/index.php` nur noch delegieren soll.

Wichtig: Phase 2 fuehrt noch keinen Router ein. Bestehende Routen duerfen bis
Phase 3 weiter im Monolithen enden, sollen neue Fachlogik aber an Controller,
Services und Views uebergeben.

## Phase 3: Minimalen Router einfuehren

### Ziel

Routen werden in einer zentralen Map sichtbar, statt ueber viele
`if ($path === ...)`-Bloecke verteilt zu sein.

### Beispiel

```php
$router->get('/admin/offers/show', [OfferController::class, 'show']);
$router->post('/admin/offers/block-edit', [OfferController::class, 'saveBlock']);
$router->get('/admin/tools/route-distance', [ToolController::class, 'routeDistance']);
```

### Umsetzung

1. `app/Http/Router.php` anlegen.
2. Bestehenden Pfad aus `$_SERVER['REQUEST_URI']` weiterverwenden.
3. Erst wenige risikoarme Routen in die Map aufnehmen.
4. Wenn keine Route in der neuen Map gefunden wird, an die alte Logik in
   `public/index.php` fallen lassen.

### Warum besser?

Eine Routemap ist wie ein Inhaltsverzeichnis fuer die Anwendung. Man sieht
sofort:

- welche URLs existieren
- welche Klasse zustaendig ist
- welche Methoden GET oder POST bedienen
- wo man eine Aenderung beginnen muss

### Erfolgskriterium

Neue Routen koennen ohne zusaetzlichen `if ($path === ...)`-Block registriert
werden.

### Umsetzungsstand

Phase 3 ist minimal aktiv:

- `app/Http/Router.php` stellt `get()`, `post()` und `dispatch()` bereit.
- `app/Http/routes.php` ist die zentrale Routemap fuer neue Routen.
- `public/index.php` laedt diese Routemap frueh und faellt bei keinem Treffer in
  die bestehende Legacy-Logik zurueck.
- `/admin/tools/structure-check` ist die erste risikoarme Controller-Route und
  zeigt, ob die neue Struktur vorhanden ist.
- `/admin/settings/design-patterns` ist als Controller-Route angebunden.
- Die Root-Weiterleitung `/` fuehrt auf `/admin`, damit die Startadresse nicht
  in leere oder unklare Zustaende laeuft.

Wichtig: Der Router ersetzt den Monolithen noch nicht. Er ist ein
Einstiegspunkt fuer neue und spaeter gezielt migrierte Routen.

## Phase 4: Erste Modul-Extraktion mit geringem Risiko

### Empfehlung: RouteDistance zuerst

Der Bereich RouteDistance ist ein guter Kandidat, weil bereits ein Service
existiert:

- `app/Services/RouteDistanceService.php`
- Funktionen und UI liegen aber teilweise noch in `public/index.php`

### Zielstruktur

```text
app/
  Http/Controller/RouteDistanceController.php
  Services/RouteDistanceService.php
  Views/tools/route-distance.php
public/
  assets/admin/route-distance.js
  assets/admin/route-distance.css
```

### Umsetzung

1. Controller fuer RouteDistance anlegen.
2. Bestehende Service-Aufrufe wiederverwenden.
3. HTML aus `public/index.php` in eine View verschieben.
4. Inline-JavaScript in `public/assets/admin/route-distance.js` verschieben.
5. Inline-CSS in `public/assets/admin/route-distance.css` verschieben.
6. Alte Route auf den neuen Controller zeigen lassen.

### Warum besser?

Dieser Bereich hat klare Grenzen:

- Adresssuche
- Routenberechnung
- Route speichern
- Route loeschen
- UI zur Eingabe

Dadurch kann man an einem echten Modul lernen, ohne gleich die kritischsten
Angebotsfunktionen umzubauen.

### Erfolgskriterium

RouteDistance funktioniert unveraendert, aber die Route besteht aus Controller,
Service, View und Asset-Dateien.

### Umsetzungsstand

Phase 4 ist fuer die Entfernungsberechnung aktiv:

- `app/Http/Controller/RouteDistanceController.php` bedient die Tool-Seite und
  die bisherigen JSON-/POST-Endpunkte.
- `app/Views/tools/route-distance.php` enthaelt das Markup der
  Entfernungsberechnung.
- `public/assets/admin/route-distance.css` und
  `public/assets/admin/route-distance.js` enthalten Styling und Browserlogik.
- `app/Http/routes.php` registriert die RouteDistance-Routen zentral; die alten
  Monolith-Pfade bleiben als Fallback erhalten.

Weitere Tool-Seiten sind in derselben Struktur umgesetzt:

- `app/Http/Controller/ReferenceDataToolsController.php` bedient
  `/admin/tools/fuel-table` und `/admin/tools/exchange-rates`.
- `app/Services/DashboardReferenceDataService.php` kapselt BMWET-/EZB-Abruf,
  Cache-Zugriff und Formatierung.
- `app/Views/tools/fuel-table.php` und
  `app/Views/tools/exchange-rates.php` enthalten die ausgelagerte HTML-Ausgabe.
- Die Treibstofftabelle zeigt auf der Tool-Seite die letzten zwei Jahre und
  darunter ein Liniendiagramm.
- Das Startseiten-Dashboard zeigt Treibstoffpreise nur kompakt fuer fuenf
  Wochen und verweist per Button auf die Unterseite.

Der Umsatzbereich ist ebenfalls an die neue HTTP-Struktur angebunden:

- `app/Http/Controller/RevenueController.php` ist der zentrale Einstiegspunkt
  fuer `/admin/revenue...`.
- `app/Http/routes.php` registriert die Umsatz-Routen zentral fuer GET und
  POST.
- `app/Admin/RevenueModule.php` bleibt vorerst die interne Fach- und
  Rendering-Schicht, damit die bestehende Logik stabil weiterlaeuft.

Naechster sinnvoller Feinschnitt fuer Umsaetze: grosse HTML-Bloecke aus
`RevenueModule` schrittweise in Views unter `app/Views/revenue/` auslagern.

Ergaenzende Stabilitaetsnotiz: Legacy-Wrapper wie
`public/admin/customers/index.php` muessen den gewuenschten Request-Pfad sauber
setzen, bevor sie an `public/index.php` delegieren. Gleichzeitig duerfen
Schleifenvariablen aus Routemap-Dateien keine globalen Frontcontroller-Variablen
ueberschreiben.

## Phase 5: Offer-Bereich fachlich schneiden

### Ziel

Der Angebotsbereich ist fachlich zentral und gross. Er sollte nicht auf einmal
extrahiert werden, sondern in kleine Submodule.

### Empfohlene Reihenfolge

1. `OfferValidationService`
2. `OfferStructureService`
3. `OfferBlockService`
4. `OfferPdfService`
5. `OfferMailService`
6. `OfferController`

### Zusaetzliche Designvorgabe fuer Offer-PDFs

Alle Angebots-, Tagespreis- und Spot-PDFs muessen ab jetzt gegen
`/admin/settings/design-patterns#bereich-pdf` geprueft werden. Der erste
Feinschnitt im PDF-Bereich sollte nicht bei visuellen Einzelstyles beginnen,
sondern bei gemeinsamen Formatierungsfunktionen:

- zentrale Preisformatierung `€ 000,00`
- zentrale Textgroessen fuer Headline 1, Headline 2, Standard, Klein und Fett
- zentrale Tabellenkopf-Definition
- einheitliche Fallback-Abbildung in SimplePdf

### Warum diese Reihenfolge?

Validierung und Strukturregeln lassen sich oft leichter isolieren als die
vollstaendige Bearbeitungsseite. Sie haben fachliche Eingaben und Ausgaben,
aber muessen nicht sofort das komplette Rendering uebernehmen.

### Erfolgskriterium

Die Angebotslogik kann fachlich getestet werden, ohne eine komplette Adminseite
im Browser auszufuehren.

## Phase 6: Tender- und Lead-Bereiche entkoppeln

### Ziel

Tender und Lead bilden eigene Arbeitsprozesse und sollten eigene Controller und
Services bekommen.

### Kandidaten

```text
app/Http/Controller/TenderController.php
app/Services/Tender/TenderService.php
app/Services/Tender/TenderReminderService.php

app/Http/Controller/LeadController.php
app/Services/Lead/LeadService.php
app/Services/Lead/LeadCalendarService.php
```

### Warum besser?

Tender, Lead und Angebot haben unterschiedliche Lebenszyklen. Wenn sie im Code
getrennt sind, kann man sie fachlich weiterentwickeln, ohne versehentlich
Angebotslogik zu beruehren.

### Erfolgskriterium

Ein Entwickler kann im Ordnernamen erkennen, wo die Fachlogik fuer Tender oder
Lead liegt.

## Phase 7: Views auslagern

### Ziel

HTML-Ausgabe soll nicht mehr als lange `echo`-Ketten in Controller- oder
Service-Code liegen.

### Beispiel

Statt:

```php
echo '<div class="uk-card"><h3>'.e($title).'</h3></div>';
```

besser:

```php
return view('offers/show.php', [
    'offer' => $offer,
    'blocks' => $blocks,
]);
```

### Warum besser?

Views machen sichtbar, was Darstellung ist. Controller machen sichtbar, was
Ablauf ist. Services machen sichtbar, was Fachlogik ist.

### Erfolgskriterium

Groessere HTML-Bloecke liegen in `app/Views`, nicht in Services oder
Frontcontroller.

### Aktueller Fokus

Nach RouteDistance und den Referenzdaten-Tools ist der naechste risikoarme
Feinschnitt der Umsatzbereich:

- `app/Views/revenue/` anlegen: begonnen
- wiederkehrende Panels, Tabellen und Filter aus `RevenueModule` herausloesen:
  begonnen mit `app/Views/revenue/summary-table.php` und
  `app/Views/revenue/kpi-card.php`
- Controller und bestehende Fachlogik unveraendert lassen
- erst nach stabiler View-Auslagerung Services weiter schneiden

## Phase 8: Assets stabilisieren

### Ziel

Versionierte Dateien wie `lead-detail-workspace-v1440.js`,
`lead-detail-workspace-v1441.js`, `lead-detail-workspace-v1442.js` werden durch
stabile Dateinamen ersetzt.

### Ziel

```text
public/assets/admin/lead-detail-workspace.js
public/assets/admin/lead-detail-workspace.css
```

Cache-Busting dann ueber:

```text
/assets/admin/lead-detail-workspace.js?v=1442
```

### Warum besser?

Mehrere fast gleiche Dateien fuehren zu Divergenzen. Eine stabile Datei mit
Version im Querystring ist leichter zu pflegen.

### Erfolgskriterium

Pro Feature gibt es eine aktuelle CSS- und JS-Datei statt mehrerer historischer
Varianten.

### Ergaenzung

Sichtbare Designaenderungen verwenden stabile Asset-Dateien mit Querystring-
Versionierung, z. B. `design-patterns.css?v=3`. Neue externe CDN-Verweise sind
zu vermeiden; benoetigte Assets werden lokal unter `public/`, `storage/` oder
einem dokumentierten Vendor-Pfad abgelegt.

## Phase 9: Migration Runner einfuehren

### Ziel

Migrationen sollen nachvollziehbar ausgefuehrt werden.

### Vorschlag

Tabelle:

```sql
CREATE TABLE schema_migrations (
  migration VARCHAR(190) PRIMARY KEY,
  executed_at DATETIME NOT NULL
);
```

CLI/Web-Admin-Funktion:

- listet offene Migrationen
- fuehrt offene Migrationen in Reihenfolge aus
- schreibt erfolgreiche Migrationen in `schema_migrations`
- bricht bei Fehlern kontrolliert ab

### Warum besser?

Bei vielen Migrationen reicht "manuell ausfuehren" irgendwann nicht mehr. Ein
Runner verhindert doppelte oder vergessene Migrationen.

### Erfolgskriterium

Es ist jederzeit sichtbar, welche Migrationen auf einer Installation bereits
ausgefuehrt wurden.

### Umsetzungsstand

Stand 20.07.2026: umgesetzt. `tools/migrate.php` bietet Status, Dry-Run,
Ausführung und einen explizit zu bestätigenden Baseline-Modus. Der vollständige
Dateiname ist wegen bestehender doppelter Migrationsnummern die ID; Checksummen,
Batch, Laufzeit und Ausführungszeitpunkt werden in `schema_migrations`
protokolliert. Die Betriebsanleitung steht in `_docs/migration-runner.md`.

## Phase 10: Codebase-Index sauber halten

### Ziel

Codeanalyse soll Code finden, nicht Dokumentationsrauschen.

### Kandidaten fuer Excludes

- `vendor/`
- `_docs/`
- `_readme/`
- `_changelog/`, falls Einzeldateien erhalten bleiben
- `.git/`
- `.vscode/`
- `storage/`

### Warum besser?

Die Datei `_docs/changelogs.md` ist sehr gross und kann Such- oder
Graph-Ergebnisse dominieren. Fuer Architekturfragen ist das Stoerrauschen.

### Erfolgskriterium

Der Codebase-Graph priorisiert `app/`, `public/` und relevante Skripte statt
Dokumentation oder Vendor-Code.

### Umsetzungsstand

Der Codegraph wurde neu indexiert und schliesst Stoerquellen wie `.git`,
`.vscode`, `vendor` und `public/vendor` aus. Markdown-Dokumente koennen fuer
Roadmap-Pflege weiterhin direkt gelesen werden, waehrend Code-Discovery zuerst
ueber den Graphen erfolgen soll.

## Lernprinzipien fuer die Umsetzung

### 1. Kleine Schritte statt grosser Rewrite

Ein grosser Rewrite klingt sauber, ist aber riskant. Besser ist ein
Strangler-Fig-Ansatz:

1. neue Struktur daneben aufbauen
2. einzelne Routen migrieren
3. alte Logik erst loeschen, wenn neue Logik stabil laeuft

### 2. Erst Grenzen erkennen, dann Dateien verschieben

Eine Datei ist nicht automatisch ein gutes Modul. Ein gutes Modul hat:

- einen klaren Zweck
- wenige Eingaben
- klare Ausgaben
- wenig globale Seiteneffekte
- eigene Tests oder zumindest klare manuelle Pruefpunkte

### 3. Controller sind keine Fachlogik

Controller sollen koordinieren:

- Request lesen
- Rechte pruefen
- Service aufrufen
- View oder Redirect zurueckgeben

Fachregeln gehoeren in Services.

### 4. Views sind keine Datenbanklogik

Views sollen anzeigen, nicht entscheiden, welche Daten aus der Datenbank
geladen werden.

### 5. Services sollen nicht HTML ausgeben

Services sollen berechnen, validieren, speichern, senden oder laden. HTML
gehoert in Views.

## Konkreter Startplan

### Woche 1: Absichern und Dokumentieren

- Public Debug-/Setup-Dateien entfernen oder schuetzen
- Diese Roadmap im Team als Zielbild bestaetigen
- `.gitignore` und Codebase-Index-Excludes pruefen

### Woche 2: Router-Grundlage

- `app/Http/Router.php` anlegen
- einfache `Request`-/`Response`-Hilfen anlegen
- Fallback auf bestehendes `public/index.php` beibehalten
- eine kleine Test-Route migrieren

### Woche 3: RouteDistance extrahieren

- `RouteDistanceController` anlegen
- View und Assets auslagern
- bestehende Funktionen in Controller/Service ueberfuehren
- manuell pruefen: Adresssuche, Berechnung, Speichern, Loeschen

### Woche 4: OfferValidation extrahieren

- Validierungsfunktionen in `OfferValidationService`
- bestehende Ausgabe zunaechst beibehalten
- Ergebnisstruktur vereinheitlichen

### Danach

- Umsatz-Views aus `RevenueModule` auslagern
- OfferStructure
- OfferBlock
- OfferPdf mit zentralen PDF-Formatierungsregeln
- Tender
- Lead
- Asset-Konsolidierung
- Migration Runner

## Definition of Done pro migrierter Route

Eine Route gilt als sauber migriert, wenn:

- sie in der Routemap eingetragen ist
- ein Controller die Anfrage verarbeitet
- Fachlogik in einem Service liegt
- groessere HTML-Ausgabe in einer View liegt
- groessere CSS/JS-Anteile in Asset-Dateien liegen
- alte Pfade weiterhin funktionieren
- Rechtepruefung und CSRF weiterhin greifen
- Redirects und Fehlermeldungen gleich oder besser sind
- ein kurzer Changelog- oder Doku-Eintrag existiert

## Priorisierte To-do-Liste

| Prioritaet | Aufgabe | Warum |
| --- | --- | --- |
| Hoch | Public Debug-/Setup-Dateien sperren | Sicherheitsrisiko reduzieren |
| Hoch | Neue Features nicht mehr in `public/index.php` | Monolith-Wachstum stoppen |
| Hoch | Minimalen Router einfuehren | Routen sichtbar und steuerbar machen |
| Mittel | RouteDistance extrahieren | Guter Lernkandidat mit klarer Grenze |
| Mittel | OfferValidation extrahieren | Fachlogik testbarer machen |
| Mittel | Views auslagern | Darstellung von Ablauf trennen |
| Mittel | Assets konsolidieren | Dubletten reduzieren |
| Niedrig | Migration Runner | Betrieb langfristig robuster machen |
| Niedrig | Codebase-Index-Excludes | Bessere Such- und Analysequalitaet |

## Kurzfazit

Die bisherige Struktur war gut, um schnell viel Funktionalitaet aufzubauen.
Die naechste Entwicklungsphase braucht aber mehr Trennung:

- Routen sagen, wohin eine Anfrage geht.
- Controller steuern den Ablauf.
- Services enthalten Fachlogik.
- Views zeigen HTML.
- Assets enthalten Browserlogik und Styling.

Dadurch wird die Anwendung nicht nur "schoener", sondern konkret wartbarer,
testbarer, sicherer und leichter zu erweitern.
