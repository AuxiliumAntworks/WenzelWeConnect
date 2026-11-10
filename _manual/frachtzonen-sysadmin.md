# Frachtzonen unter „Weitere Einstellungen“ für Sysadmins (09.11.2026)

## Auftrag und Entscheidungen

Nutzerauftrag 09.11.2026: Auf der Frachtseite eines Angebots (`/system/offers/freight`) für Sysadmins die Frachtzonen unter „Weitere Einstellungen“ darstellen und zur Einstellungsseite verlinken. Entscheidungen 09.11.2026:

- Dargestellt werden Zonen und PLZ-Bereiche des **Zonenmodells** der Matrix (das, was der Link bearbeitet).
- Link „Zonenmodell bearbeiten“ öffnet `/system/settings/zone-models?edit=<id>` in einem **neuen Tab** (ungespeicherte Eingaben der Angebotsseite bleiben erhalten).
- **Nur Anzeige:** Änderungen am Zonenmodell werden nicht in Tarifsätze oder Angebotsmatrizen übernommen.

## Befund (lesend, Produktiv)

Tarifsatz 51 („AT 8402 Werndorf → AT · 6 Zonen …“) verwendet Zonenmodell 23 („AT_AT_8402_WERNDORF_10_6 Zonen“) und hat je Tarifzone eigene PLZ-Bereiche. Die Matrix liest PLZ vorrangig aus dem Tarifsatz (`FreightZoneLabelService`), das Zonenmodell nur als Rückfall. Eine Änderung am Zonenmodell ändert die PLZ dieser Matrix daher nicht; die Seite weist darauf hin.

## Umsetzung

- `App\Services\OfferFreightZoneModelOverview` (neu, nur lesend): Zonenmodell-ID mit derselben Vorrangregel wie die Matrixbasis (gespeicherter Bausteinwert `freight_matrix_basis_zone_model_id` vor `zone_model_id` des Tarifsatzes); zwei Abfragen (Modell; Zonen mit PLZ per JOIN), begrenzt auf 5.000 Zeilen, Tabellenprüfung über `DatabaseSchema`.
- `OfferSettingsController::freight()`: Daten nur, wenn „Weitere Einstellungen“ angezeigt wird und `Auth::isSysadmin()` (live über `SysadminAccess`) zutrifft. Der Link erscheint nur, wenn `TenantAreaBoundary::opens()` die Einstellungsroute öffnet (im Arbeitsbereich weiterer Mandanten ist sie geschlossen; die Zonen bleiben sichtbar).
- `app/Views/offers/freight/zone-model.php` (neu), eingebunden am Ende von „Weitere Einstellungen“ in `freight/texts.php`. Gemeinsame Muster: `wc-table-heading`, `wc-table-wrap`, `wc-table wc-table--responsive` (mobil Kartenansicht mit `data-label`), Länder über `CountryDisplayService::name()`. Zustände: Zonen mit PLZ, Zone ohne PLZ, Modell ohne Zonen, inaktives Modell, Matrix ohne Zonenmodell (Link „Zonenmodelle öffnen“).

Keine Änderung an bestehenden Feldern, Formularen, Speicherwegen, Rechten, Routen oder Daten. Keine Migration, kein neues Asset.

## Prüfungen

- `tests/offer_freight_zone_model_overview_test.php` (neu): Vorrangregel, echte SQLite-Abfrage (Reihenfolge, PLZ-Format, Duplikate), Platzierung im Akkordeon, Link im neuen Tab, geschlossene Route, Leer-/Inaktiv-/Ohne-Modell-Zustand, mobile Labels, keine zusätzlichen Formularfelder, Sysadmin-Bedingung im Controller.
- `tests/offer_freight_texts_view_test.php` unverändert grün.
- Browser (Playwright/Chrome, isolierte Fixture) bei 1440/800/390/320 px, Akkordeon geöffnet: kein horizontaler Überlauf, Link-Klickfläche ≥ 38 px, keine JS-Fehler. Screenshots: `_manual/nachweise/frachtzonen-sysadmin-20261109/`.
- Weitere 130 Fracht-PHP-Tests: 39 rot, identisch rot im Ausgangsstand (isolierte Kopie ohne Änderung). `monolith_growth_guard_test.php` rot wie Ausgangsstand (`app/Views/offers/pdf/styles.php`). `tenant_route_policy_test.php`/`router_declarative_permissions_test.php` hier nicht ausführbar (keine lokale MySQL-Verbindung); Routen unverändert.
- Entwicklung in isolierter Kopie außerhalb des Projektordners; Übernahme erst nach Prüfung.

## Stand

Lokal geprüft, im Projektordner bereitgestellt, nicht hochgeladen. Uploadreihenfolge siehe `frachtzonen-sysadmin-upload.json`. Produktive Abnahme offen. Sicherung: `../WeConnect-Sicherungen/20261109-frachtzonen-sysadmin/`.
