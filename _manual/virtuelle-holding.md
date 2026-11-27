# Kundenart „Virtuelle Holding“ (26.11.2026)

Nutzerauftrag 26.11.2026: neue Kundenart „Virtuelle Holding“.

## Entscheidungen (Nutzer, 26.11.2026)

- Gilt für alle Mandanten (gemeinsamer Katalog `customer_types`, kein Mandantenbezug).
- Anlage per Migration 550 mit festem Code `virtual_holding`.
- UID und Firmenbuchnummer werden ausgeblendet. Neuer UID-Ausnahmegrund „Virtuelle Holding“, da eine virtuelle Holding keine UID hat.
- Nur als Muttergesellschaft wählbar: Eine Virtuelle Holding hat selbst keine Muttergesellschaft (immer Konzernspitze). Andere Unternehmen können sie als Muttergesellschaft wählen.
- Der online bereits über die Einstellungen angelegte Eintrag `type_c3c8a4bfe7422cd2` „Virtuelle Holding“ (Sortierung 50, aktiv, am 26.11.2026 von 0 Kunden verwendet) wird per Migration auf `virtual_holding` umgestellt.

## Umsetzung

- `CustomerRegisterPolicy`: `virtual_holding` blendet die Unternehmensregister aus. Serverseitig bleiben gespeicherte Werte erhalten, gesendete Werte werden ignoriert.
- `CustomerVatRequirementService::reasons()`: Ausnahmegrund `virtual_holding` → „Virtuelle Holding“. Er erscheint auch in der Auswahl „UID-Ausnahmegrund“ (wie Verein/Privatperson).
- `CustomerFormService`: Speichern mit Kundenart `virtual_holding` und gesetzter Muttergesellschaft wird abgelehnt (bestehender Fehlerweg `error=company-relationship` mit Meldung).
- `customer-creation-validation.js`: Umschalten im Browser blendet die Register aus. Die Einbindung in `uid-absence.php` nutzt jetzt eine Inhaltsversion statt `?v=3`.
- Migration 550: `UPDATE IGNORE` des unbenutzten `type_…`-Eintrags namens „Virtuelle Holding“, danach `INSERT IGNORE`.
- Bekannte Grenze: Die Muttergesellschafts-Auswahl bleibt bei einer Virtuellen Holding sichtbar. Die Regel greift beim Speichern. Ein Ausblenden in der Oberfläche wäre eine Designänderung und ist nicht beauftragt.

## Prüfungen (lokal, 26.11.2026)

- `php tests/customer_register_policy_test.php`: grün, erweitert um Sichtbarkeit, Ausnahmegrund, Neuanlage ohne UID, ignorierte UID/FB-Posts, Ablehnung der Muttergesellschaft und Holding als Mutter.
- `node tests/customer_register_browser_test.js`: grün (4 Breiten 1440/800/390/320, 4 Szenarien, inkl. `virtual_holding`, Umschalten). Bildschirmfotos unter `nachweise/virtuelle-holding-20261126/`.
- `customer_types_test.php`, `customer_creation_identity_test.php`, `tenant_customer_payment_form_test.php`: grün.
- Migration 550 auf isolierter MariaDB 10.11: Online-Stand (Umstellung), verwendeter Code (keine Umstellung, Neuanlage), leer (Neuanlage), jeweils doppelt ausgeführt. Runner in Arbeitskopie: Dry-Run, Migrate, `status --check`, Wiederholung ohne Wirkung.

## Offen

- Upload, Ausführung von Migration 550 und produktive Abnahme durch den Nutzer.
