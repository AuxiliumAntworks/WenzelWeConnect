# Frachtkosten-Tabelle in „Weitere Leistung“

## Änderung am 21.10.2026

Auf Nutzerauftrag die vorhandene globale Bausteineinstellung für `freight.table` (Katalog-ID 3) über `/system/settings/block-service-group?id=3` erweitert. Zu Stückgut, Teilladung, Komplettladung und Teil- und Komplettladung kommt „Weitere Leistung“ (`custom`) hinzu. Andere Auswahlwerte und die ausgeschaltete Bedingungskennzeichnung bleiben erhalten.

Die Einstellung gilt zentral für diesen Bausteintyp. Sie ermöglicht insbesondere die manuelle Zuordnung der Frachtkosten-Tabelle 9457 im Angebot 669 zur vorhandenen Leistungsgruppe „Paketlogistik“ 10677 (`custom`). Keine Angebotsinstanz wurde dafür verändert oder automatisch verschoben. Kein Code-, Layout-, PDF-, Asset- oder Schemaeingriff; kein Upload und keine Migration erforderlich.

## Nachweise und Grenzen

- Produktiv gespeichert und Einstellungsseite erneut geladen: bisherige vier Häkchen plus „Weitere Leistung“, alle übrigen Werte unverändert.
- Produktiver Zuordnungsdialog für Baustein 9457 bietet danach „Stückgut“ und „Paketlogistik“ an; vorher nur „Stückgut“.
- Neu geladene Angebotsübersicht liefert für den Drag-and-drop-Griff `data-service-allowed=["piece_goods","ltl","ftl","ltl_ftl","custom"]`; gespeicherte Zuordnung bleibt 9238 (Stückgut).
- Bestehender serverseitiger Zuordnungsweg prüft den Bausteinkatalog über `OfferServiceGroupPolicy::assertTargetAssignment()`. Der vorhandene Drag-and-drop-Weg verwendet dieselbe Zulässigkeitsliste.
- Keine produktive Testverschiebung, kein Freigabe-/Versand-/Statuswechsel. Tatsächliches Ablegen und Speichern einer Angebotszuordnung wurde nicht als Test ausgelöst. Keine neue Desktop-/Mobil-Layoutabnahme, da ausschließlich eine bestehende Katalogoption gespeichert wurde.

## Betrieb, Sicherheit und Rückweg

Vorhandenen angemeldeten Adminweg mit Berechtigungs-, CSRF- und Versionsprüfung verwendet; keine Änderungen an Rollen, Mandantengrenzen, Verbindungen, Abhängigkeiten oder externen Diensten. Keine zusätzlichen Abfragen oder Dateizugriffe im Laufzeitcode. Keine Aussage über eine umfassende NIS2-Konformität.

Rückweg: In derselben Einstellung ausschließlich „Weitere Leistung“ abwählen und speichern. Bereits danach ausdrücklich vorgenommene Angebotszuordnungen vorher berücksichtigen; keine Angebotsdaten zurücksetzen.
