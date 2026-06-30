# Einrichtung der HMRC-Prüfung für britische VAT IDs

## Voraussetzung

Für die HMRC API Version 2 wird eine registrierte Anwendung im HMRC Developer Hub benötigt. Die Anwendung muss für **Check a UK VAT number** freigeschaltet sein und Client Credentials bereitstellen.

## Konfiguration in WeConnect

1. **Einstellungen → Monatliche UID-/VAT-Prüfung** öffnen.
2. Im Abschnitt **HMRC · britische VAT IDs** die HMRC-Prüfung aktivieren.
3. Umgebung auswählen:
   - `Sandbox/Test` für die HMRC-Testumgebung
   - `Produktion` für reale VAT IDs
4. Client ID und Client Secret eintragen.
5. Einstellungen speichern.
6. Im Bereich **HMRC-Verbindung testen** eine zur jeweiligen Umgebung passende britische VAT ID eingeben.

## Verarbeitung

- VAT IDs müssen mit `GB` beginnen oder bei einem Kunden mit Land Großbritannien ohne Präfix gespeichert sein.
- `UK` wird automatisch auf `GB` normalisiert.
- Zulässig sind 9 oder 12 Ziffern nach dem Länderpräfix.
- Die monatliche Prüfung routet automatisch:
  - EU → VIES
  - GB → HMRC

## Sicherheit

- Das Client Secret wird nicht im Klartext gespeichert.
- Client Secret und OAuth Access Token werden mit AES-256-GCM auf Basis des vorhandenen Anwendungsschlüssels verschlüsselt.
- Token werden automatisch zwischengespeichert und erneuert.
- Secret und Token werden nicht in Audit-Protokolle geschrieben.

## Einschränkung der HMRC-Adressdaten

Die einfache HMRC-Lookup-Antwort liefert nur:

- `line1`
- `postcode`
- `countryCode`

Ein separat strukturierter Ort wird nicht geliefert. Deshalb werden HMRC-Adressen im Bericht angezeigt und für Straße/Postcode verglichen, aber nicht für die automatische Hauptadresskorrektur angeboten.

## Datenbank

Keine neue Migration erforderlich. Die Konfiguration wird in der vorhandenen Tabelle `offer_settings` gespeichert.
