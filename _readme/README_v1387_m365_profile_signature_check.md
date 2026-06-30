# Installation v1387 – Microsoft-365-Profilprüfung

## Installation

1. Paket vollständig über den bestehenden Programmstand kopieren.
2. Keine Datenbankmigration ausführen.
3. Unter **Meine Benutzerdaten** die Seite `/admin/profile/` öffnen.

## Funktionstest

### Bestehende Microsoft-Verbindung

1. `/admin/profile/` öffnen.
2. Im Bereich **Microsoft-365-Profil** ein verbundenes Konto auswählen.
3. **Profil laden** klicken.
4. Prüfen, ob Profilwerte und – sofern vorhanden – das Benutzerfoto angezeigt werden.
5. In der **Eignungsprüfung für Signaturen** kontrollieren, welche Daten verfügbar bzw. in Microsoft 365 noch nicht gepflegt sind.

### Noch keine Microsoft-Verbindung

1. **Microsoft-Profil verbinden** klicken.
2. Das eigene Microsoft-365-Konto auswählen.
3. Die Berechtigung `User.Read` bestätigen.
4. Nach der Rückleitung die ausgelesenen Profildaten prüfen.

## Sicherheit und Rückwärtskompatibilität

- Die Profilverbindung fordert keine Mail- oder Kalenderrechte an.
- Bereits bestehende Mail-/Kalenderverbindungen behalten ihre bisherigen Scopes und Tokens.
- Das Profilfoto kann nur für eine Microsoft-Verbindung des angemeldeten WeConnect-Benutzers geladen werden.
- Die Profilwerte werden live gelesen und nicht dauerhaft in WeConnect gespeichert.

## Ergebnisinterpretation

Für ein Signaturtool direkt nutzbar sind insbesondere:

- Name
- Funktion
- Unternehmen
- Telefon/Mobil/Fax
- E-Mail
- Website
- Adresse
- Mitarbeiterfoto

Nicht zuverlässig als Microsoft-Benutzerfeld verfügbar und daher zentral in WeConnect zu verwalten sind:

- Unternehmenslogo
- Werbebanner/Kampagnen
- verbindliche Signaturtexte und rechtliche Hinweise
- Design, Layout und Signaturvorlagen

## Noch nicht Bestandteil

- zentrale Synchronisation aller Tenant-Benutzer
- Signaturdesigner
- Kampagnenverwaltung
- Outlook-Add-in
- serverseitige Signaturergänzung beim Mailversand
- Rollout und Versionierung von Signaturen
