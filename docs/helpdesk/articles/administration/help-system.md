---
slug: administration/help-system
title: Hilfesystem konfigurieren
summary: Sichtbarkeit des Hilfe-Centers und der kontextbezogenen Hilfe festlegen.
category: Administration
keywords:
  - Hilfesystem
  - Hilfe sichtbar
  - Sysadmin
  - ausschalten
sysadmin_only: true
verified_build: v1443
verified_at: 2026-07-17
---
# Hilfesystem konfigurieren

![Live-Ansicht: Hilfesystem konfigurieren](helpdesk:live-help-settings.png)

## Bedienreferenz

### Auf dieser Seite

- **Aus** blendet Hilfe-Center und kontextbezogene Hilfe für alle Benutzer aus.
- **Nur Sysadmin** eignet sich zur redaktionellen Prüfung vor der Freigabe.
- **Alle angemeldeten Benutzer** veröffentlicht die freigegebenen Artikel rollenabhängig.

### Funktionen und Schaltflächen

- **Einstellung speichern** übernimmt den gewählten Sichtbarkeitsmodus.
- **Hilfe-Center öffnen** zeigt unmittelbar den für das aktuelle Konto sichtbaren Artikelbestand.

### Filter und Auswahlmöglichkeiten

- Es gibt keine Listenfilter. Die drei Optionsfelder sind gegenseitig ausschließende Betriebsmodi.

### Querverweise

- [Navigation und persönlicher Bereich](/admin/help/article?slug=getting-started%2Fnavigation)
- [Sicherheit und Testzugang](/admin/help/article?slug=administration%2Fsecurity)


Unter **Einstellungen → Hilfesystem** legen Sysadmins die Sichtbarkeit fest.

![Aufbau des zentralen Hilfe-Centers](helpdesk:03-help-center.svg)

## Verfügbare Modi

- **Aus:** Hilfe-Button, Hilfe-Center und direkte Hilfe-URLs sind deaktiviert.
- **Nur Sysadmin:** Das Hilfesystem kann vollständig geprüft werden, bleibt für andere Benutzer unsichtbar.
- **Alle angemeldeten Benutzer:** Die Hilfe ist produktiv verfügbar; administrative Artikel bleiben weiterhin Sysadmins vorbehalten.

## Empfohlene Einführung

1. Inhalte im Modus **Nur Sysadmin** prüfen.
2. Rollenansichten und Kontextzuordnungen testen.
3. Erst nach fachlicher Freigabe auf **Alle angemeldeten Benutzer** umstellen.
