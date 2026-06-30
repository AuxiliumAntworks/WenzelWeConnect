# Changelog v1414 – HMRC-Prüfung britischer VAT IDs

## Neu

- Britische VAT IDs mit Präfix `GB` werden über die HMRC API **Check a UK VAT number v2** geprüft.
- Präfix `UK` wird für Altbestände automatisch auf `GB` normalisiert.
- Unterstützung für 9- und 12-stellige britische VAT Registration Numbers.
- HMRC-Konfiguration unter **Einstellungen → Monatliche UID-/VAT-Prüfung**:
  - Aktivierung
  - Sandbox oder Produktion
  - Client ID
  - Client Secret
  - Verbindungstest
- OAuth-2.0-Client-Credentials mit Scope `read:vat`.
- Client Secret und Access Token werden mit AES-256-GCM verschlüsselt gespeichert.
- Access Token wird bis kurz vor Ablauf wiederverwendet und automatisch erneuert.

## Prüfablauf

- EU-UIDs: weiterhin VIES.
- Großbritannien (`GB`): HMRC.
- Nicht unterstützte Länder: eigener Status ohne externen Aufruf.
- Eigene Statuswerte für:
  - HMRC nicht konfiguriert
  - HMRC nicht erreichbar/authentifizierbar
  - ungültiges britisches VAT-ID-Format
  - nicht registrierte VAT ID

## Berichte

- Prüfbericht, CSV und Berichtsmail enthalten den verwendeten Prüfdienst `VIES` oder `HMRC`.
- Filter „Register / Technik“ umfasst VIES- und HMRC-Fehler.
- Britische Registeradressen werden als eingeschränkte HMRC-Daten ausgewiesen.
- Keine automatische Adresskorrektur aus HMRC-Lookup-Daten, weil die API keinen separat strukturierten Ort liefert.
- Vergleich britischer Adressen erfolgt nur anhand der tatsächlich gelieferten Komponenten Straße/Adresszeile und Postcode.

## Kompatibilität

- Bestehende VIES-Prüfungen und gespeicherte Berichte bleiben kompatibel.
- Bestehende Datenbankspalten mit historischen `vies_*`-Namen werden intern weiterverwendet.
- Keine Datenbankmigration erforderlich.
