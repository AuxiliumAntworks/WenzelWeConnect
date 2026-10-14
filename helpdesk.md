# Wenzel-Hilfesystem – Aufbau und Funktionsumfang

Status: Produktiver Hilfebestand mit Schritt-für-Schritt-Anleitungen und Live-Screenshots; PDF-Ausgabe folgt
Geltungsbereich: Wenzel WeConnect – Angebots- und Kalkulationstool  
Dokumentationssprache: Deutsch  
Verantwortung: Fachverantwortliche, Systemadministration und Entwicklung gemeinsam

> Die Hilfsartikel verwenden reale Live-Screenshots aus dem freigegebenen Dummy-Unternehmen **Muster GmbH** sowie leere Erfassungsmasken. Produktive Kunden-, Preis- und Personendaten dürfen in Hilfebildern nicht vorkommen.

## Aktueller Implementierungsstand

Umgesetzt sind:

- seitenspezifisches **?**-Icon im Seitenkopf,
- seitliches kontextbezogenes Hilfe-Panel,
- serverseitige Routenzuordnung einschließlich dynamischer Tagespreis-Bausteinerkennung,
- zentrales Hilfe-Center mit Volltextsuche,
- geschützte Artikel- und Bildausgabe,
- Markdown-Artikel mit Metadaten,
- Filterung nach Sysadmin-Status und Artikelberechtigungen,
- Einstellungsmodi **Aus**, **Nur Sysadmin** und **Alle angemeldeten Benutzer**,
- Rückkanal über das vorhandene Verbesserungsvorschlags-System,
- 42 geprüfte Kernartikel mit nummerierten Schritt-für-Schritt-Anleitungen,
- einheitliche Bedienreferenzen zu Seitenzweck, Funktionen, Schaltflächen, Filtern und Auswahlmöglichkeiten,
- klickbare Querverweise zwischen vorherigen, nachfolgenden und fachlich verwandten Prozessschritten,
- Live-Screenshots für jeden Artikel aus freigegebenen Dummy-Datensätzen oder leeren Erfassungsmasken,
- detaillierte Arbeitsabläufe für Kundenstammdaten, Leads, Outlook-/E-Mail-Import, Angebotskontakte, Zuständigkeiten, Bausteine, Prüfung, Freigabe, Versand, Kundenreaktionen, Preisanfragen und Ausschreibungen,
- automatische Anzeige verwandter Prozessschritte am Ende eines Artikels.

Noch offen sind die PDF-Gesamtausgabe, Nutzungsstatistik und Suchfehlertreffer-Auswertung.

Bewusst außerhalb des aktuellen Dokumentationsumfangs bleiben:

- die **MSSQL-Firmenkontrolle**,
- sämtliche Seiten unter **Einstellungen** mit Ausnahme der bereits dokumentierten Hilfesystem- und Sicherheitsfunktionen.

## 1. Ziel

Das Hilfesystem unterstützt Benutzer direkt in ihrem jeweiligen Arbeitsablauf. Der Benutzer soll nicht zuerst ein großes Handbuch durchsuchen müssen, sondern von jeder Seite unmittelbar zum passenden Thema und – wenn möglich – zum konkreten Abschnitt gelangen.

Das System stellt dieselben Inhalte in drei Formen bereit:

1. kontextbezogene Hilfe als seitliches Panel auf der aktuellen Seite,
2. zentrales Hilfe-Center mit Suche und vollständigen Artikeln,
3. druckbares Gesamthandbuch als PDF.

Es gibt nur eine fachliche Inhaltsquelle. Online-Hilfe und PDF dürfen nicht unabhängig voneinander gepflegt werden.

## 2. Grundprinzipien

- **Hilfe im Arbeitskontext:** Route, Seitentyp und gegebenenfalls Datensatz oder Bausteintyp bestimmen das Hilfethema.
- **Keine verlorenen Eingaben:** Die Kurzhilfe öffnet sich in einem seitlichen Panel. Die aktuelle Seite wird nicht verlassen.
- **Rollenbezogene Inhalte:** Benutzer sehen nur Funktionen, die zu ihren Berechtigungen und Aufgaben passen.
- **Arbeitsabläufe statt Technik:** Inhalte folgen fachlichen Prozessen wie „Vom Lead zum Angebot“.
- **Dokumentation als Teil jeder Änderung:** Benutzerrelevante Programmänderungen und die zugehörige Hilfe werden gemeinsam umgesetzt.
- **Datenschutz:** Screenshots verwenden ausschließlich synthetische Daten oder eine bereinigte Dokumentationsumgebung.
- **Nachvollziehbarkeit:** Jeder Artikel trägt Versionsstand, Prüfdatum und fachliche Verantwortung.
- **Barrierearme Nutzung:** Tastaturbedienung, klare Sprache, Alternativtexte und ausreichende Kontraste sind verpflichtend.

## 3. Einstieg in die Hilfe

### 3.1 Seitenspezifisches Hilfe-Icon

Auf jeder Backend-Seite erscheint im Seitenkopf an derselben Stelle ein rundes **?**-Icon. Es öffnet die Hilfe zum aktuellen Arbeitsbereich direkt als Seitenpanel.

![Geplanter Hilfeaufruf im Wenzel-Seitenkopf](docs/helpdesk/screenshots/01-navigation-help-entry.svg)

Das Icon besitzt:

- ein dauerhaft sichtbares Fragezeichen,
- einen Tooltip,
- eine Tastaturfokussierung,
- `aria-label="Hilfe zu dieser Seite öffnen"`,
- einen Fallback-Link zum Hilfe-Center, falls kein direktes Thema zugeordnet ist.

### 3.2 Kontextbezogenes Hilfe-Panel

Das Panel öffnet sich rechts über der aktuellen Seite. Es enthält nur die Informationen, die für die aktuelle Aufgabe unmittelbar benötigt werden.

![Kontextbezogenes Hilfe-Panel](docs/helpdesk/screenshots/02-context-help-drawer.svg)

Funktionen des Panels:

- Titel und Ziel der aktuellen Funktion,
- Voraussetzungen und benötigte Berechtigungen,
- kurze nummerierte Arbeitsschritte,
- Hinweise, Warnungen und typische Fehler,
- kleine, gezielt zugeschnittene Screenshots,
- direkte Links zu verwandten Themen,
- Link zum vollständigen Artikel,
- Rückmeldung „Problem melden“ über das vorhandene Verbesserungsvorschlags-System,
- Schließen per Schaltfläche, `Esc` und Tastatursteuerung,
- Beibehaltung aller ungespeicherten Formulareingaben auf der Ausgangsseite.

### 3.3 Zentrales Hilfe-Center

Das Hilfe-Center ist unter `/admin/help` erreichbar. Der zentrale Einstieg **Hilfe & Handbuch** befindet sich im Benutzermenü; in der mobilen Navigation steht derselbe Einstieg im Benutzerbereich zur Verfügung.

![Zentrales Hilfe-Center](docs/helpdesk/screenshots/03-help-center.svg)

Funktionen:

- Volltextsuche über Titel, Inhalt, Synonyme und Schlagwörter,
- Navigation nach Systembereich,
- Navigation nach Arbeitsablauf,
- Filter nach Rolle beziehungsweise Aufgabe,
- häufig verwendete und zuletzt aufgerufene Themen,
- direkte Verlinkung in die zugehörige Systemfunktion,
- verwandte Artikel und nächster sinnvoller Prozessschritt,
- Druckansicht eines Artikels,
- PDF-Download des vollständigen Handbuchs,
- Anzeige des letzten fachlichen Prüfstands.

## 4. Inhaltsstruktur

### 4.1 Erste Schritte

- Anmeldung mit Passwort oder Microsoft 365
- Zwei-Faktor-Authentifizierung
- Geräteauthentifizierung und registrierte Geräte
- sicherer Browser-Testzugang
- Dashboard und persönliche Startseite
- Hauptnavigation und Benutzermenü
- eigenes Profil, Signatur und Microsoft-Mailkonto
- Abmelden und Sitzungsablauf

### 4.2 Kunden

- Unternehmen suchen und anzeigen
- Unternehmen anlegen und bearbeiten
- Kundennummern und externe Kennungen
- UID- und Adressprüfung
- Kundenadressen verwalten
- Ansprechpartner anlegen und bearbeiten
- mehrere Ansprechpartner einem Angebot zuordnen
- Hauptkontakt und zusätzliche Empfänger unterscheiden
- kundenspezifische Zahlungsbedingungen
- interne und externe Kontaktdaten

### 4.3 Leads

- alle und eigene Leads
- Lead anlegen und bearbeiten
- Status, Verantwortlichkeit und Wiedervorlage
- Aktivitäten und Kommentare
- Lead-Kalender
- E-Mail einlesen
- Outlook-Termine übernehmen
- Kunde, Ansprechpartner, Adresse und Angebot verknüpfen
- aus einem Lead ein Angebot erstellen

### 4.4 Angebote

- alle und eigene Angebote
- Suche, Filter und gespeicherter Suchzustand
- neues Angebot erstellen
- Kundenunternehmen auswählen
- Hauptkontakt und weitere Kunden-Ansprechpartner
- Angebotsdaten und Gültigkeit
- Kundenbetreuer, Innendienst, Disponenten und Bereichsleiter
- Zuständigkeiten nach Bereichen
- Angebotsvorlagen auswählen
- Angebotsstruktur und automatische Nummerierung
- Bausteine hinzufügen, sortieren, deaktivieren und bearbeiten
- Pflichtbausteine und Angebotsprüfung
- Änderungs- und Sperrstatus eines Bausteins
- PDF-Vorschau und Inhaltsverzeichnis
- Freigabe anfordern und erteilen
- Angebot per E-Mail versenden
- öffentliches Kundenportal
- Annahme, Änderungswunsch und Ablehnung durch den Kunden
- automatische Benachrichtigungen nach Annahme
- gesendetes Angebot entsperren und überarbeiten
- Papierkorb und Wiederherstellung

### 4.5 Angebotsbausteine und Kalkulation

- allgemeiner Aufbau eines Bausteins
- Überschrift, Einleitung und Abschluss
- Mustertexte und Variablen
- Seitenumbruch und Textausrichtung
- Frachtkosten Stückgut
- Frachtkosten Teil- und Komplettladung
- Frachtkosten Tagespreis
- Werte aus Schnell-Preisanfrage übernehmen
- Disponent automatisch oder manuell zuordnen
- Frachtmatrix, Länder, Zonen und Gewichte
- Zuschläge
- Zusatzleistungen
- Lagerlogistik
- Intermodalverkehre und Umschlagplätze
- Offert- und Übernahmebedingungen
- eingebettete kundenspezifische Zahlungsbedingungen

### 4.6 Preisanfragen

- neue Preisanfrage erstellen
- Strecke und Transportdaten erfassen
- Disponenten zuordnen
- Anfrage beantworten
- Status und Fristen
- Antwort in ein Angebot übernehmen
- zugehörigen Disponenten im Angebot speichern
- automatische Ablehnung abgelaufener Tagespreisangebote

### 4.7 Ausschreibungen

- Ausschreibungsübersicht
- neue Ausschreibung
- Preisabfrage durchführen
- Dokumente und Kalkulation
- zur Freigabe senden
- Freigabestatus
- finale Dokumente an Kunden senden

### 4.8 Kooperationsvereinbarungen

- Übersicht und Status
- Vereinbarung erstellen und bearbeiten
- Dokument erzeugen
- Freigabe und Versand

### 4.9 Umsätze

- Umsatzübersicht
- Filter, Zeiträume und Auswertung
- Diagramme und Kennzahlen
- Berechtigung und Datensicht

### 4.10 Tools

- Treibstofftabelle
- Währungs-Wechselkurse
- europäische Feiertage
- Entfernungsberechnung
- MSSQL-Firmenkontrolle
- öffentliches Anfrageformular

### 4.11 Einstellungen – Grundlagen

- Angebotsübersicht und Grundeinstellungen
- Angebotsstruktur
- Angebotsprüfung
- Nummernkreise
- Länder, Bundesländer und Regionen
- Zonenmodelle und Zonenimport
- Lademittel und Gewichtsklassen
- zentrale Variablen
- Angebots- und Leadstati

### 4.12 Einstellungen – Bausteine und Kalkulation

- Bausteine und Kategorien
- Sparten
- Vorlagen und Mustertexte
- Leistungen und Leistungskategorien
- Lagerlogistik
- Intermodal-Umschlagplätze
- Frachtkosten und Frachtkostenimport
- Zuschläge und Preiswartung

### 4.13 Einstellungen – Kontakte und Kommunikation

- Firmendaten
- interne Ansprechpartner und Zuständigkeiten
- Mailversand
- Mailvorlagen
- Startseiten-Begrüßung
- Signaturen
- Kontaktdaten-Prüfung
- Kundenportal

### 4.14 Einstellungen – Design

- Design und PDF
- Design-Musterseite
- Design-System
- Aktionsfarben
- Logos, Schriftgrößen und PDF-Elemente

### 4.15 System und Kontrolle

- Benutzer
- Rollen und Berechtigungen
- Microsoft Login
- Ansicht als Funktion
- Adressdaten und UID
- monatliche UID-Prüfung und Berichte
- Shipping.net-Firmenimport
- ADDRESS0-Importtest
- MSSQL-Verbindung und Treiber
- Sicherheit und Standort-IP-Adressen
- Browser-Testzugang
- Änderungsprotokoll
- Verbesserungsvorschläge
- Systemstatus und Fehlerseite

## 5. Standardaufbau eines Hilfeartikels

Jeder Artikel folgt derselben Struktur:

1. **Titel** – beschreibt eine konkrete Aufgabe.
2. **Kurzbeschreibung** – welches Ergebnis erreicht wird.
3. **Zielgruppe** – Rollen und typische Aufgaben.
4. **Berechtigungen** – benötigte Permission-Codes, sofern relevant.
5. **Voraussetzungen** – notwendige Stammdaten oder Status.
6. **Schritt-für-Schritt-Anleitung** – nummeriert, handlungsorientiert und ohne technische Interna.
7. **Ergebnis** – woran der Benutzer den Erfolg erkennt.
8. **Hinweise und Warnungen** – Auswirkungen, Fristen und automatische Folgeaktionen.
9. **Häufige Fehler** – sichtbare Meldung, Ursache und Lösung.
10. **Verwandte Themen** – vorheriger und nächster Prozessschritt.
11. **Versionsangabe** – letzter geprüfter Build und Prüfdatum.
12. **Feedback** – hilfreich/nicht hilfreich und Verbesserung melden.

![Aufbau eines vollständigen Hilfeartikels](docs/helpdesk/screenshots/04-article-feedback.svg)

### 5.1 Beispiel für Artikelmetadaten

```yaml
---
slug: offers/create
title: Ein neues Angebot erstellen
summary: Kundenunternehmen auswählen und ein bearbeitbares Angebot anlegen.
category: offers
audience:
  - Vertrieb Innendienst
  - Vertrieb Kundenbetreuer
permissions:
  - offers.edit
routes:
  - /admin/offers/create
keywords:
  - Angebot anlegen
  - neues Angebot
  - Kunde auswählen
related:
  - offers/customer-contacts
  - offers/blocks
verified_build: v1443
verified_at: 2026-07-17
owner: Vertrieb / Angebotsmanagement
---
```

## 6. Kontextauflösung

### 6.1 Statische Routenzuordnung

Eindeutige Seiten werden direkt einem Artikel zugeordnet:

```php
return [
    '/admin/customers' => 'customers/overview',
    '/admin/customer-contacts' => 'customers/contacts',
    '/admin/leads' => 'leads/overview',
    '/admin/offers/create' => 'offers/create',
    '/admin/offers/price-requests' => 'price-requests/overview',
    '/admin/tenders' => 'tenders/overview',
    '/admin/settings/trusted-networks' => 'administration/security',
];
```

### 6.2 Dynamische Auflösung

Bei Seiten wie dem Baustein-Editor reicht die Route nicht aus. Dort bestimmen Bausteincode und Kontext den Artikel:

```php
function helpTopicForOfferBlock(array $block): string
{
    return match ((string)($block['code'] ?? '')) {
        'freight.spot' => 'offers/blocks/spot-price#dispatcher',
        'freight.ltl_ftl' => 'offers/blocks/ltl-ftl',
        'logistics.additional_services' => 'offers/blocks/additional-services',
        'offer.conditions' => 'offers/conditions#payment-terms',
        default => 'offers/blocks/general',
    };
}
```

Weitere dynamische Merkmale:

- `scope=mine`, `scope=all` und Freigabeansichten,
- Status einer Ausschreibung,
- Bearbeitungs- oder Sperrstatus eines Angebots,
- eingeloggte Rolle und Berechtigungen,
- konkreter Einstellungsbereich,
- öffentliches Kundenportal versus internes Backend.

### 6.3 Fallback

Wenn keine genaue Zuordnung vorhanden ist:

1. nächsthöheres Routenthema verwenden,
2. passende Kategorie im Hilfe-Center öffnen,
3. Suchbegriff aus Seitentitel übernehmen,
4. „Für diese Seite fehlt eine Hilfe“ als Verbesserungsvorschlag ermöglichen.

Eine fehlende Hilfezuordnung darf niemals einen Fehler auf der Arbeitsseite verursachen.

## 7. Suche

Die Suche berücksichtigt:

- Artikeltitel und Zwischenüberschriften,
- Volltext,
- Schlagwörter und Synonyme,
- sichtbare Menübegriffe,
- technische Begriffe nur als unsichtbare Suchsynonyme,
- häufige Schreibvarianten,
- Fehlermeldungen,
- Rollen und Systembereiche.

Beispiele für Synonyme:

| Suchbegriff | Passende Themen |
|---|---|
| Offert | Angebot, Bedingungen, PDF |
| Kontakt | Ansprechpartner, Zuständigkeit |
| Tagespreis | Schnell-Preisanfrage, SPOT, Disponent |
| Komplettladung | Teil- und Komplettladung, Relation, Frachtkosten |
| Annahme | Kundenportal, Auftragsannahme, Benachrichtigung |

Suchergebnisse werden anhand von Berechtigungen gefiltert. Ein Benutzer darf über die Hilfe keine versteckten Administrationsfunktionen entdecken, die für seine Rolle nicht vorgesehen sind.

## 8. Rollen und Berechtigungen

Die Hilfe übernimmt die bestehende Authentifizierungs- und Berechtigungslogik.

- Artikel können für alle angemeldeten Benutzer gelten.
- Kapitel können bestimmte Berechtigungen voraussetzen.
- Sysadmin-Themen sind nur für Sysadmins sichtbar.
- „Ansicht als Funktion“ muss auch die passende Hilfesicht simulieren.
- Direkte Links auf unzulässige Artikel liefern eine neutrale Meldung und keine vertraulichen Details.
- Öffentliche Hilfen für Kundenportal oder Anfrageformular werden strikt vom internen Handbuch getrennt.

## 9. Screenshots und visuelle Erklärungen

### 9.1 Bildtypen

- **Orientierungsbild:** zeigt, wo sich eine Funktion in Navigation oder Seite befindet.
- **Schrittbild:** zeigt genau eine Benutzeraktion.
- **Ergebnisbild:** zeigt den erwarteten Zustand nach dem Speichern.
- **Vergleichsbild:** zeigt korrekt/falsch oder vorher/nachher.
- **Prozessgrafik:** erklärt einen Ablauf über mehrere Systemseiten.

### 9.2 Aufnahmeregeln

- Screenshots werden in einer eigenen Dokumentations- oder Testumgebung erstellt.
- Nur synthetische Unternehmen, Namen, E-Mail-Adressen, Preise und Sendungsdaten verwenden.
- Browserbreite für Desktopbilder: 1440 Pixel.
- Zusätzliche Mobilaufnahme nur bei abweichender Bedienung.
- Fokus mit Wenzel-Grün markieren; Warnungen mit der bestehenden Warnfarbe.
- Pro Bild maximal drei nummerierte Markierungen.
- Bildausschnitt so klein wie möglich, aber groß genug zur Orientierung.
- Mauszeiger, Browser-Lesezeichen und private Tabs nicht aufnehmen.
- Alternativtext beschreibt Funktion und relevante Position.
- PNG/WebP für reale Screenshots; SVG für Prozessgrafiken und annotierte UI-Entwürfe.

### 9.3 Dateinamen

```text
docs/helpdesk/screenshots/
  customers/
    customer-list-search.webp
    customer-contact-create.webp
  offers/
    offer-create-customer.webp
    offer-edit-contacts.webp
    block-spot-dispatcher.webp
  administration/
    users-role-assignment.webp
    browser-test-access.webp
```

### 9.4 Aktualisierung

Ein Screenshot wird ersetzt, wenn:

- sich Beschriftung, Position oder Aussehen der gezeigten Funktion ändert,
- ein Feld hinzukommt oder entfällt,
- ein Schritt nicht mehr der tatsächlichen Reihenfolge entspricht,
- der Artikel mit einem neuen Hauptbuild fachlich neu geprüft wird.

## 10. Rückmeldungen und Verbesserungsvorschläge

Das bestehende Verbesserungsvorschlags-System wird wiederverwendet. Beim Aufruf aus der Hilfe werden automatisch ergänzt:

- Artikel-Slug und Überschrift,
- Abschnitt beziehungsweise Sprungmarke,
- aktuelle Systemroute,
- Rolle und relevante Berechtigungsgruppe, ohne vertrauliche Sessiondaten,
- Browser- und Darstellungsinformationen,
- optional ein datenschutzgeprüfter Screenshot.

Rückmeldungsarten:

- Anleitung unverständlich,
- Schritt fehlt,
- Screenshot veraltet,
- Funktion verhält sich anders,
- Suchbegriff liefert kein Ergebnis,
- neues Hilfethema vorschlagen.

## 11. Pflege- und Änderungsprozess

### 11.1 Definition of Done

Bei jeder benutzerrelevanten Änderung wird im selben Arbeitspaket geprüft:

- Muss ein Artikel geändert oder angelegt werden?
- Ändert sich eine Routenzuordnung?
- Ist ein Screenshot betroffen?
- Ändern sich Berechtigungen, Voraussetzungen oder Folgeaktionen?
- Muss ein Suchsynonym ergänzt werden?
- Muss die PDF-Fassung neu erzeugt werden?

Der Abschlussbericht enthält:

```text
Hilfeartikel: aktualisiert / nicht erforderlich
Kontextzuordnung: aktualisiert / nicht erforderlich
Screenshots: aktualisiert / nicht erforderlich
PDF-Handbuch: neu erzeugt / nicht erforderlich
```

### 11.2 Verantwortlichkeiten

- **Entwicklung:** technische Richtigkeit, Route, Berechtigungen und Aktualisierung bei Programmänderungen.
- **Fachverantwortliche:** fachliche Reihenfolge, Begriffe, Sonderfälle und Freigabe.
- **Systemadministration:** Rollen, Sicherheitsinhalte und Veröffentlichung.
- **Redaktionelle Verantwortung:** verständliche Sprache, Bildqualität und einheitlicher Stil.

### 11.3 Versionsführung

- Hilfeinhalte liegen gemeinsam mit dem Anwendungscode in Git.
- Artikeländerung und Programmänderung werden gemeinsam ausgeliefert.
- Jeder Artikel enthält `verified_build` und `verified_at`.
- Veraltete Artikel werden nicht gelöscht, sondern über Versionshistorie nachvollziehbar gehalten.
- Das System kann Artikel markieren, deren Prüfbuild deutlich hinter dem aktuellen Build liegt.

## 12. Technischer Aufbau

### 12.1 Vorgeschlagene Verzeichnisstruktur

```text
docs/helpdesk/
├── articles/
│   ├── getting-started/
│   ├── customers/
│   ├── leads/
│   ├── offers/
│   ├── price-requests/
│   ├── tenders/
│   ├── cooperations/
│   ├── tools/
│   ├── administration/
│   └── troubleshooting/
├── screenshots/
├── glossary.md
└── manifest.php

app/Help/
├── HelpArticleRepository.php
├── HelpContextResolver.php
├── HelpMarkdownRenderer.php
├── HelpSearchIndex.php
└── HelpPdfExporter.php
```

### 12.2 Neue Seiten und Endpunkte

```text
GET  /admin/help
GET  /admin/help/search?q=...
GET  /admin/help/article/{slug}
GET  /admin/help/context?path=...
GET  /admin/help/pdf
POST /admin/help/feedback
```

Der Kontextendpunkt liefert nur bereinigte Darstellungsdaten und niemals rohe Dateipfade oder nicht autorisierte Artikel.

### 12.3 Speicherung

Empfohlen wird **Docs-as-Code**:

- Markdown ist die führende Inhaltsquelle.
- YAML-Frontmatter enthält Metadaten.
- Bilder liegen versioniert im Repository.
- Beim Deployment wird ein Suchindex erzeugt.
- Datenbanktabellen werden nur für Nutzungsstatistik, Feedback und persönliche Lesestände benötigt.

Optionale Tabellen:

```text
help_article_views
help_article_feedback
help_user_progress
help_search_misses
```

### 12.4 Darstellung

- Markdown wird serverseitig in erlaubtes HTML umgewandelt.
- Rohes HTML in Artikeln ist standardmäßig nicht gestattet.
- Links und Bildpfade werden validiert.
- Codebeispiele werden nur in Administrationsartikeln angezeigt.
- Die Gestaltung verwendet vorhandene Wenzel-Komponenten, Farben und Abstände.
- Hilfe-Panel und Hilfe-Center benötigen keine zweite Designbibliothek.

### 12.5 PDF-Ausgabe

Aus denselben Markdown-Artikeln wird eine PDF-Fassung erstellt:

- Deckblatt und Ausgabedatum,
- System- und Handbuchversion,
- automatisches Inhaltsverzeichnis,
- Kapitelnummerierung,
- Kopf- und Fußzeile,
- Seitenzahlen,
- Bilder mit Bildunterschriften,
- Stichwortverzeichnis beziehungsweise Glossar,
- Kennzeichnung administrativer Kapitel.

## 13. Sicherheit und Datenschutz

- Keine Tokens, Passwörter, Sessionwerte oder Authentifizierungsdetails in Artikeln und Bildern.
- Keine produktiven Kundendaten in Screenshots.
- Hilfe übernimmt dieselben Berechtigungsprüfungen wie die Zielseite.
- Interne Artikel dürfen nicht öffentlich indexiert werden.
- PDF-Exporte administrativer Inhalte benötigen eine passende Berechtigung.
- Feedback-Screenshots müssen vor dem Absenden sichtbar geprüft und entfernbar sein.
- Suchprotokolle speichern Suchbegriffe nur im notwendigen Umfang und ohne Formulardaten der Ausgangsseite.
- Kontextparameter werden serverseitig gegen erlaubte interne Routen validiert.

## 14. Barrierefreiheit und Sprache

- klare, kurze Sätze und aktive Formulierungen,
- einheitliche Bezeichnungen entsprechend der sichtbaren Oberfläche,
- keine alleinige Farbcodierung,
- ausreichender Farbkontrast,
- vollständige Tastaturbedienung,
- Fokus bleibt beim Öffnen und Schließen nachvollziehbar,
- Alternativtexte für alle Bilder,
- nummerierte Schritte als echte Listen,
- Tabellen nur für echte Zuordnungen und Vergleiche,
- Fachbegriffe werden im Glossar erklärt.

## 15. Qualitätssicherung

Automatische Prüfungen:

- jeder Artikel hat eindeutigen Slug und Titel,
- jeder Bildverweis existiert,
- jeder interne Link verweist auf einen vorhandenen Artikel,
- Routenzuordnungen sind syntaktisch gültig,
- alle Navigationshauptseiten besitzen mindestens eine Hilfezuordnung,
- Artikel mit Berechtigungen verwenden bekannte Permission-Codes,
- Artikel besitzen Prüfbuild und Prüfdatum,
- Markdown enthält kein unerlaubtes HTML,
- PDF kann ohne fehlende Assets erzeugt werden.

Manuelle Prüfungen:

- Fachprüfung durch zuständige Abteilung,
- Test mit typischen Rollen,
- Test der Tastaturbedienung,
- Prüfung auf vertrauliche Daten,
- Vergleich der beschriebenen Schritte mit der aktuellen Anwendung,
- Prüfung von Desktop- und Mobilansicht.

## 16. Einführungsphasen

### Phase 1 – Technisches Grundsystem

- Hilfe-Button im globalen Layout
- Hilfe-Panel
- Hilfe-Center
- Markdown-Renderer
- Kontextauflösung
- Berechtigungsfilter
- Suche
- Grunddesign und mobile Darstellung

### Phase 2 – Kernprozesse

- Anmeldung und Navigation
- Kunden und Ansprechpartner
- Leads
- Angebote
- Bausteine
- Preisanfragen und Tagespreise
- Freigabe, PDF, Versand und Kundenannahme

### Phase 3 – Erweiterte Bereiche

- Ausschreibungen
- Kooperationsvereinbarungen
- Umsätze
- Tools
- alle Einstellungsbereiche
- Benutzer, Rollen und Sicherheit

### Phase 4 – Betrieb und Ausgabe

- PDF-Gesamthandbuch
- Feedbackauswertung
- Suchbegriffe ohne Treffer
- Artikelprüfung nach Buildstand
- automatisierte Link-, Routen- und Bildprüfung
- redaktioneller Freigabeprozess

## 17. Abnahmekriterien für den ersten produktiven Stand

- Von jeder Hauptnavigation ist eine passende Hilfe erreichbar.
- Kernseiten öffnen direkt das richtige Thema.
- Der Baustein-Editor löst mindestens die zentralen Bausteintypen dynamisch auf.
- Ungespeicherte Formulareingaben bleiben beim Hilfeaufruf erhalten.
- Suchergebnisse respektieren Rollen und Berechtigungen.
- Alle Kernartikel besitzen geprüfte, datenschutzsichere Screenshots.
- Hilfeartikel und PDF stammen aus derselben Quelle.
- Verbesserungsvorschläge enthalten Artikel- und Seitenkontext.
- Fehlende oder beschädigte Hilfeinhalte beeinträchtigen die Arbeitsseite nicht.
- Desktop- und mobile Navigation sind bedienbar.

## 18. Nächster Umsetzungsschritt

Als nächstes wird Phase 1 technisch umgesetzt. Parallel entstehen die ersten Kernartikel in dieser Reihenfolge:

1. Navigation und persönliches Profil,
2. Kunden und Ansprechpartner,
3. Angebot erstellen,
4. Angebot bearbeiten und Zuständigkeiten,
5. Bausteine bearbeiten,
6. Tagespreis und Disponent,
7. Freigabe und Versand,
8. Annahme durch den Kunden.

Nach Fertigstellung des Hilfe-Panels werden die vier Konzeptabbildungen durch reale Screenshots aus einer bereinigten Testumgebung ergänzt und anschließend für Desktopdarstellung, Lesbarkeit und Datenschutz freigegeben.
