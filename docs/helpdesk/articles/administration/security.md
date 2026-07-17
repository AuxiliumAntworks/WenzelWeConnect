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

## Standort-IP-Adressen

Aktive Standort-IP-Regeln überspringen die zusätzliche Geräteprüfung für alle berechtigten Benutzer aus dem eingetragenen Netz. Passwort und Zwei-Faktor-Authentifizierung bleiben erforderlich.

## Browser-Testzugang

Der Browser-Testzugang ist für eingebettete Entwicklungsbrowser vorgesehen, die keine Geräteauthentifizierung unterstützen.

1. Öffnen Sie **Einstellungen → Browser-Testzugang**.
2. Erstellen Sie einen Testlink für Ihr eigenes Konto und die aktuelle Client-IP.
3. Kopieren Sie den Link in den eingebetteten Browser.
4. Widerrufen Sie den Zugang nach dem Test.

Der Link ist zehn Minuten und nur einmal gültig. Die Sitzung ist eine Stunde aktiv, IP-gebunden und besitzt Ihre normalen Berechtigungen.
