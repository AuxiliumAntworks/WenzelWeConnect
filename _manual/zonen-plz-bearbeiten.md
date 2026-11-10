# Zonen und PLZ bearbeiten, PLZ ins Angebot übernehmen (09.11.2026)

## Auftrag und Entscheidungen (Nutzer, 09.11.2026)

1. Zonenmodelle-Seite (`/system/settings/zone-models?edit=<id>`): Zonen und PLZ besser bearbeiten. Entscheidungen: Akkordeon je Zone mit ihren PLZ-Bereichen; Zonen und PLZ-Bereiche löschbar mit Rückfrage; Bezeichnung frei, leer = automatisch „PLZ von-bis“ (bestehende Bezeichnungen bleiben); nur der Zonen-/PLZ-Teil wird neu gestaltet.
2. Frage „Wie kann ich die Zonen/PLZ im bestehenden Angebot aktualisieren, ohne die importierte Matrix zu löschen?“ Entscheidungen: PLZ aus dem Zonenmodell in die Angebotsmatrix übernehmen; nur aktive globale Sysadmins, nur offene Angebote; nur wenn der Tarifsatz ausschließlich von dieser Angebotsmatrix verwendet wird.

## Befund (lesend, Produktiv)

Angebot 658, Baustein 9021: Matrix 69 beruht auf Tarifsatz 51 (`offer_import_…`, am 07.10.2026 durch den Import angelegt, nur von diesem Angebot verwendet). Preise liegen in der Angebotsmatrix (Zellen „Zone 1…6“). Die PLZ in Frachtseite und PDF werden live aus den Tarifzonen des Satzes gelesen (`FreightZoneLabelService`, Zonenmodell nur als Rückfall). Bisher gab es keinen Oberflächenweg, diese PLZ zu ändern (zentrale Tarifmatrix-Pflege abgeschaltet).

## Umsetzung

**Zonenmodelle-Seite**
- `ZoneModelZoneEditor` (neu): speichert eine Zone samt PLZ-Bereichen in einer Transaktion; Prüfung Pflichtfelder, Zonennummer eindeutig im Modell, PLZ-Format (Ziffern/Buchstaben/Leerzeichen/Bindestrich, max. 20), doppelte Bereiche, fremde Bereichs-IDs; Erkennung paralleler Änderungen (Inhaltsrevision); Zone löschen inkl. PLZ-Bereiche. Nicht übermittelte, parallel ergänzte Bereiche bleiben erhalten. Reihenfolge der PLZ-Bereiche = Zeilenreihenfolge.
- View `settings/zone-models/zones.php` (neu): Section „Zonen und PLZ-Bereiche“ direkt unter dem Zonenmodell, `wc-accordion` je Zone (Titel „Zone N · Name“, PLZ-Zusammenfassung), beschriftete Felder im zweispaltigen `wc-form-grid`, PLZ-Tabelle `wc-table--responsive` (mobil Karten), „PLZ-Bereich hinzufügen“, Entfernen mit Rückfrage, „Zone hinzufügen“/„Neue Zone“, „Zone löschen“ mit Rückfrage. Fehler: rotes Feld, Meldung am Feld, Zone geöffnet, Fokus auf erstes Feld, Eingaben bleiben erhalten.
- `zone-model-zones.js` (neu, inhaltsversioniert).
- `OfferSettingsController::zoneModels()`: neue Aktionen `save_zone`, `delete_zone`; alte Aktionen `save_model_zone`/`save_model_range` bleiben für offene alte Formulare.
- Rücksprung „Zurück zu den Einstellungen“ über `page_back_action()` im Seitenkopf ergänzt (globaler Rücksprung-Check; vorher fehlte er). Oberer Teil der Seite (Zonenmodell-Formular, Liste, Filter) unverändert.
- Beschreibung der Zone als einzeiliges Feld (bisher unbeschriftete Textarea); damit entfällt die Editorfrage der Textarea-Regel. Bei Bedarf als Textarea mit Editor gesondert abstimmen.

**Angebot / Frachtseite** („Weitere Einstellungen“, nur Sysadmin ohne Rollenansicht)
- Vergleichstabelle je Tarifzone: PLZ in der Matrix, PLZ im Zonenmodell, Abgleich (gleich / abweichend / nicht im Zonenmodell / Zonenmodell ohne PLZ); zusätzliche Modellzonen werden genannt, aber nicht übernommen.
- Button „PLZ aus Zonenmodell übernehmen (N Zonen)“ mit Rückfrage → `POST /system/offers/freight/zone-plz-sync` (`OfferFreightZoneSyncController`, Recht `offers.edit`, nicht `tenantReady`). `OfferFreightZonePlzSync::apply()` prüft in der Transaktion erneut: Sysadmin live (`SysadminAccess`, gesperrt), Angebot offen (`OfferEditLockService::isLocked`, gesperrt gelesen), Tarifsatz ausschließlich von diesem Angebot+Baustein genutzt (`offer_freight_tariff_lines`, `offer_freight_matrices`), unveränderter Vergleichsstand (Revision). Ersetzt nur die PLZ-Bereiche abweichender Zonen im Tarifsatz; Preise, Zeilen, Zellen, Zonennamen bleiben. Zonen ohne PLZ im Modell werden nicht geleert. Ereignis `offer.freight_zone_plz_synced`; Einzeländerungen mit Vorher-Stand über `AuditedPDO`.
- Gesperrt: Hinweis mit Grund statt Button (nicht offen, mit anderen Angeboten geteilt, Mandantenbereich).
- Ergänzung zum Paket „frachtzonen-sysadmin“: Bei aktiver Rollenansicht wird der Sysadmin-Bereich nicht angezeigt.

Keine Migration. Wirkung auf Bestandsdaten nur durch ausdrückliche Bedienung.

## Prüfungen

- `tests/zone_model_zone_editor_test.php`, `tests/offer_freight_zone_plz_sync_test.php` (SQLite, synthetische Daten nach Struktur von Modell 23 / Satz 51) – bestanden. Fanden einen Fehler im ersten Entwurf (Fehlerzustand ging verloren), behoben.
- `tests/offer_freight_zone_model_overview_test.php` (erweitert: Vergleich, Aktion, gesperrt, Mandantenbereich, gleich, Fehlermeldung, keine verschachtelten Formulare, Rechte/Route), `offer_freight_texts_view_test.php`, `settings_tenant_navigation_test.php`, `settings_navigation_test.php` – bestanden.
- `tests/zone_model_zones_browser_test.cjs` (Playwright/Chrome, 1440/800/390/320): Rücksprung einmal im Kopf, Akkordeons, lange Namen, Feldpaare fluchten, Zeile hinzufügen/entfernen, Pflichtfeld-Markierung/Fokus/Entfernen der Markierung, Server-Fehlerzustand, neue Zone, Löschen mit Rückfrage, versioniertes Asset, kein Überlauf – bestanden. Vergleichsansicht offen/gesperrt bei 1440/800/390/320 visuell geprüft. Screenshots: `_manual/nachweise/zonen-plz-bearbeiten-20261109/`.
- `monolith_growth_guard_test.php` rot wie Ausgangsstand (`app/Views/offers/pdf/styles.php`), keine neue Meldung. `tenant_route_policy_test.php`, `router_declarative_permissions_test.php` lokal nicht ausführbar (keine MySQL-Verbindung).
- Entwicklung in isolierter Kopie außerhalb des Projektordners.

## Stand

Lokal geprüft, im Projektordner bereitgestellt, nicht hochgeladen. Uploadreihenfolge: `zonen-plz-bearbeiten-upload.json`. Produktive Abnahme offen. Sicherung: `../WeConnect-Sicherungen/20261109-zonen-plz-bearbeiten/`.

## Korrektur 09.11.2026 (nach produktivem Fehler)

Befund: „PLZ aus Zonenmodell übernehmen“ meldete produktiv „Die PLZ konnten nicht übernommen werden. Es wurde nichts geändert.“ Lesend bestätigt: keine Änderung an Tarifsatz 51, kein Übernahme-Ereignis. Lokal mit isolierter MariaDB und der lesend übernommenen Produktions-Tabellenstruktur reproduziert: `SQLSTATE[HY093]: Invalid parameter number`. Ursache: In den INSERT-Anweisungen kam der Platzhalter `:now` zweimal vor; produktiv sind native Prepared Statements aktiv (`ATTR_EMULATE_PREPARES=false`), SQLite (bisherige Tests) erlaubt das. Betroffen waren alle INSERTs: Übernahme, neuer PLZ-Bereich und neue Zone im Zonenmodell. Bearbeiten bestehender Einträge war nicht betroffen.

Der neue MariaDB-Test fand zusätzlich: Bei einer neuen Zone lieferte `lastInsertId()` wegen der nachgelagerten Protokollierung (`AuditedPDO`) eine fremde ID. Jetzt wird das Projektmuster `lastInsertIdForTable()` verwendet.

Korrektur: je Platzhalter genau eine Verwendung (`:created`/`:now`), Tabellen-ID über `lastInsertIdForTable()`. Neuer Test `tests/zone_model_plz_mariadb_test.php` (isolierte lokale MariaDB, native Prepares, Produktions-SQL-Modus, `AuditedPDO`) deckt alle Schreibwege ab. Uploadliste `zonen-plz-hotfix-upload.json`, Sicherung `../WeConnect-Sicherungen/20261109-zonen-plz-hotfix/`.
