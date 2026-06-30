# v1387 – Microsoft-365-Profil und Signatur-Eignungsprüfung

## Profilseite

Unter `/admin/profile/` werden die Daten des verbundenen Microsoft-365-Benutzers live über Microsoft Graph ausgelesen und angezeigt.

Ausgelesene Felder:

- Anzeigename, Vorname und Nachname
- Funktion, Abteilung und Unternehmen
- E-Mail und User Principal Name
- geschäftliche Telefonnummern, Mobiltelefon und Fax
- Büro/Standort und Geschäftsadresse
- bevorzugte Sprache
- Website (`mySite`)
- Mitarbeiter-ID und Mitarbeitertyp
- Microsoft-Profiltext (`aboutMe`)
- Microsoft-Profilfoto

## Signatur-Eignungsprüfung

Die Profilseite enthält eine Matrix, die prüft, welche Signaturbestandteile aus Microsoft 365 verfügbar sind.

Dabei wird getrennt zwischen:

- Benutzerdaten aus Microsoft 365
- internen Signaturdaten in WeConnect
- zentralen Assets wie Unternehmenslogo
- zentral verwalteten Werbebannern/Kampagnen

Fehlende Microsoft-Werte werden als „nicht gepflegt“ ausgewiesen. Das ist kein technischer Fehler, sondern zeigt, welche Felder im Microsoft-365-/Entra-Benutzerprofil noch ergänzt werden müssen.

## Microsoft-Berechtigung

Für die Profilprüfung wird ausschließlich die delegierte Berechtigung `User.Read` angefordert.

Bestehende Microsoft-Mail- und Kalenderverbindungen werden nicht erweitert und nicht zurückgestuft. Eine Profilfreigabe darf bestehende Tokens mit erweiterten Scopes nicht überschreiben.

## Profilfoto

Das Microsoft-Profilfoto wird über einen geschützten WeConnect-Proxy ausgeliefert. Der Zugriff ist auf den angemeldeten WeConnect-Benutzer und dessen eigene Microsoft-Verbindung beschränkt.

## Abgrenzung

Dieser Stand prüft Datenverfügbarkeit und technische Eignung. Er installiert noch keine Signaturen in Outlook und verändert keine Microsoft-365-Benutzerdaten.

## Technik

- keine Datenbankmigration erforderlich
- Live-Abfrage, keine dauerhafte Speicherung der ausgelesenen Profilwerte
- Unterstützung mehrerer verbundener Microsoft-Konten
- Build-Marker: `v1387_m365_profile_signature_check`
