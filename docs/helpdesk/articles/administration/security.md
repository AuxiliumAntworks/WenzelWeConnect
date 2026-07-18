---
slug: administration/security
title: Sicherheit, Standort-IP und Browser-Testzugang
summary: Geräteauthentifizierung verwalten und kurzlebige Browser-Testzugänge sicher verwenden.
category: Administration
keywords:
  - Sicherheit
  - Geräteauthentifizierung
  - Standort-IP
  - Browser-Testzugang
sysadmin_only: true
verified_build: v1443
verified_at: 2026-07-17
---
# Sicherheit, Standort-IP und Browser-Testzugang

![Live-Ansicht: Sicherheit, Standort-IP und Browser-Testzugang](helpdesk:live-help-center.png)

## Bedienreferenz

### Auf dieser Seite

- Standort-IP-Adressen legen vertrauenswürdige Netze mit Name, IP beziehungsweise CIDR-Bereich, Standort und Beschreibung fest.
- Der Aktiv-Status entscheidet, ob ein gespeichertes Netz berücksichtigt wird.
- Browser-Testzugänge sind kurzlebige, widerrufbare Zugänge für kontrollierte Tests.

### Funktionen und Schaltflächen

- **Testlink erstellen** erzeugt einen zeitlich begrenzten Zugang für den vorgesehenen Test.
- **Speichern** übernimmt Standort, IP/CIDR, Beschreibung und Aktiv-Status.
- **Bearbeiten** öffnet den jeweiligen Netzwerkdatensatz.

### Filter und Auswahlmöglichkeiten

- Das Feld **Filter** grenzt die sichtbaren Standort-IP-Einträge ein.
- **aktiv** schaltet den Datensatz ein oder aus; inaktive Einträge bleiben gespeichert, wirken aber nicht.

### Querverweise

- [Hilfesystem konfigurieren](/admin/help/article?slug=administration%2Fhelp-system)
- [Navigation und persönlicher Bereich](/admin/help/article?slug=getting-started%2Fnavigation)


## Standort-IP-Adressen

Aktive Standort-IP-Regeln überspringen die zusätzliche Geräteprüfung für alle berechtigten Benutzer aus dem eingetragenen Netz. Passwort und Zwei-Faktor-Authentifizierung bleiben erforderlich.

## Browser-Testzugang

Der Browser-Testzugang ist für eingebettete Entwicklungsbrowser vorgesehen, die keine Geräteauthentifizierung unterstützen.

1. Öffnen Sie **Einstellungen → Browser-Testzugang**.
2. Erstellen Sie einen Testlink für Ihr eigenes Konto und die aktuelle Client-IP.
3. Kopieren Sie den Link in den eingebetteten Browser.
4. Widerrufen Sie den Zugang nach dem Test.

Der Link ist zehn Minuten und nur einmal gültig. Die Sitzung ist eine Stunde aktiv, IP-gebunden und besitzt Ihre normalen Berechtigungen.
