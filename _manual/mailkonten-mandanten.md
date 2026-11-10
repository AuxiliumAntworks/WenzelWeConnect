# Eigene Microsoft-Mailkonten in jedem Mandanten (09.11.2026)

## Anlass
Auf `weconnect.wecombi-intermodal.com` landete ein WeCombi-Benutzer nach dem Microsoft-Login auf „Bereich nicht
freigegeben“. Das betraf `/system/leads/mail-accounts?mail_status=missing`. Ursache: Benutzer ohne verbundenes
Microsoft-Mailkonto werden nach dem Login dorthin geleitet (`AfterLoginRedirectService`). Seite und
Microsoft-Verbindungsablauf liegen technisch unter `/system/leads`, und `TenantAreaBoundary` sperrt sie für jeden
Mandanten außer dem Altmandanten. Damit konnte in WeCombi niemand ein persönliches Postfach verbinden, obwohl die
Nutzerentscheidung „Versand über persönliche Absender“ genau das voraussetzt.

## Entscheidung (Nutzer, 09.11.2026)
Die eigenen Microsoft-Mailkonten sind eine Grundfunktion in jedem Mandanten, wie das eigene Profil.

## Umsetzung
- `TenantAreaBoundary::PERSONAL_MAIL` gibt diese Pfade frei:
  - die Seite `/system/leads/mail-accounts`;
  - ihre sechs Aktionen: Postfach hinzufügen, ändern und entfernen, Standard-Eingang, Standard-Absender, Konto trennen;
  - `/system/leads/microsoft/connect` und `/system/leads/microsoft/callback`.
- Die Routen behalten ihre Rechteprüfung (`customers.edit` bzw. Login). Die Daten gehören ausschließlich dem
  angemeldeten Benutzer. Das Paket enthält keinen mandantenspezifischen Code.
- Weiter gesperrt: Lead-Posteingang, Outlook-Posteingang, Kalender-Trennen und der übrige Leads-Bereich. Die
  Seitenaktion „E-Mail einlesen“ erscheint nur, wo `/system/leads/mail-inbox` erreichbar ist. Für Wenzel ändert
  sich nichts.
- Nebenwirkung: Die Microsoft-Verbindung im eigenen Profil (Profilbild) nutzt denselben Connect-Ablauf und
  funktioniert damit ebenfalls in weiteren Mandanten.

## Voraussetzung in Entra
Der Verbindungsablauf verwendet die Redirect-URI der aktuellen Domain (`M365UserOAuthConfig::redirectUri`, ohne
gesetztes `app_url`). Für WeCombi muss deshalb zusätzlich zur Login-URI diese URI in Entra eingetragen sein:
`https://weconnect.wecombi-intermodal.com/admin/leads/microsoft/callback`.

## Prüfung
- Lokal: `tests/tenant_area_boundary_test.php` erweitert. Der Test ist am alten Code rot und am neuen grün.
- Lokal: View-Rendering für Wenzel und WeCombi verglichen.
- Wächtertests liefern vorher und nachher dieselbe Ausgabe.
- Offen: Sichtprüfung mit vollständigem Layout auf der WeCombi-Domain nach dem Upload.

Details: `mailkonten-mandanten-upload.json`.
Sicherung: `../WeConnect-Sicherungen/20261109-mailkonten-mandanten/`.

## Bekannte Bestandsabweichung (nicht geändert)
Das Hauptmenü zeigt in WeCombi Lead-Einträge, die auf die Sperrseite führen.
