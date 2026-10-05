# Geltungsbereich der Einstellungen

Festlegung des Nutzers am 05.10.2026; maßgeblich für Übersicht `/system/settings/offers` und Einstellungsmenü auf Desktop und Mobilgeräten.

## Bedeutung

- **G – Globale Einstellung:** verbindlich für alle Mandanten. Es gibt keine eigenen Mandantenwerte für diesen Katalog. Änderungen am gemeinsamen Katalog wirken überall, wo seine aktuellen Werte verwendet werden.
- **M – Mandantenfähig:** die Einstellungsseite verwaltet mandantenbezogene Werte oder Zuordnungen. Vererbbare Grundwerte gehören zu M, sobald eigene Mandantenwerte möglich sind. Gemeinsame Vorgaben für Unternehmen sind deshalb M und nicht G.
- **Ohne Kennzeichnung:** keine bestätigte Zuordnung in dieser Kennzeichnung. Das ist weder eine Aussage „global“ noch ein Nachweis fehlender Mandantenfähigkeit. Neue Zuordnungen müssen fachlich bestätigt und am konkreten Einstellungsweg geprüft werden.

Die Kennzeichnung ist keine Berechtigung und keine Betriebsfreigabe. Vorhandene Rechte, Sysadmin-Regel, Rollenansicht, Impersonation, technische Freigaben und fachliche Zustandsregeln bleiben wirksam. Gemeinsame Statuskataloge ändern weder die Mandantenzugehörigkeit eines Angebots/Leads/einer Ausschreibung noch die zulässigen Übergänge. Historische Inhalte, gespeicherte PDFs und Archive werden nicht geändert.

## Verbindlich globale Kataloge

| Einstellung | Ziel | Quelle |
| --- | --- | --- |
| Zentrale Variablen | `/system/settings/global-variables` | `global_text_variables` und gemeinsamer Systemvariablenkatalog |
| Bausteine | `/system/settings/blocks` | `offer_blocks` einschließlich Vorgabewerten und `offer_block_sector_map` |
| Kategorien (Bausteine) | `/system/settings/block-groups` | `offer_block_groups` |
| Leistungskategorien | `/system/settings/service-categories` | `offer_service_categories` |
| Leistungen | `/system/settings/services` | `offer_service_options` |
| Kundenarten | `/system/settings/customer-types` | `customer_types` |
| Länder | `/system/settings/tariff-countries` | `freight_countries` |
| Bundesländer & Regionen | `/system/settings/country-regions` | `freight_country_regions` |
| Angebotsstati | `/system/settings/offer-statuses` | `offer_statuses` und bestehende gemeinsame Statusfarben |
| Ausschreibungsstati | `/system/settings/tender-statuses` | `tender_statuses` |
| Leadstati | `/system/settings/lead-statuses` | `lead_statuses` |
| Ablehnungsgründe | `/system/settings/offer-rejection-reasons` | `offer_rejection_reasons` |
| Ausschreibungskategorien | `/system/settings/tender-categories` | `tender_categories` |
| Lademittel | `/system/settings/package-sizes` | `freight_pallet_types` |
| Intermodal-Umschlagplätze | `/system/settings/intermodal-terminals` | `offer_intermodal_terminals` |
| Angebotsstruktur | `/system/settings/offer-structure` | `offer_structure_rules` |
| Angebotsprüfung | `/system/settings/offer-validation` | `offer_settings.offer_validation_base_rules_json` (Schlüssel) |
| Vorlagen / Angebotsvorlagen | `/system/settings/block-templates` | `offer_block_template_sets`, `offer_block_template_items` |

Die Bestätigung umfasst die gepflegten Katalogwerte einschließlich ihrer bisherigen Aktivierung/Sortierung. Die ausdrücklich bestätigten zentralen Leistungen umfassen auch die dort gepflegten Katalogpreise und Preisregeln. Sonstige Preise, Tarifmatrizen, operative Datensätze und historische Schnappschüsse werden dadurch nicht global. Die Festlegung ersetzt frühere Vorschläge für M/F bzw. G+M ausschließlich für diese Kataloge.

## Bestehende M-Zuordnung

Mandanten & Rechte, Mandantenpflege, Benutzerzuordnung, Unternehmen, Nummernkreise, Lagerlogistik, Mandantendesign und Menüstruktur je Mandant. Die Design-Musterseite trägt M nur bei aktiviertem Mandantendesign. Mailvorlagen tragen M nur bei tatsächlich aktivem `TenantMailTemplateStore`; bei nicht verfügbarer Datenbank wird keine Fähigkeit behauptet. Bestehende Eintrags- und Berechtigungsfilter bleiben unverändert.

## Darstellung und Pflege

`SettingsNavigationCatalog::scopeCode()` ist die gemeinsame Quelle. Globale Kataloge sind ausdrücklich aufgezählt; es gibt keinen pauschalen globalen Rückfall. `tenantCapable()` bleibt für die vorhandene Mandantenprüfung erhalten. URL-Parameter und mandantenspezifische Menübezeichnungen beeinflussen die Einordnung nicht.

`SettingsScopeBadge` verwendet die bestehenden `wc-badge`-Varianten: M blau (`info`), G ocker (`warning`). Die Farben unterscheiden den Geltungsbereich; G ist keine Fehlermeldung. Die ausgeschriebene Bedeutung steht in Legende, Tooltip und zugänglichem Namen. Karten zeigen das Zeichen rechts oben; Menüzeilen am Eintragsnamen. Keine neuen CSS-/JS-Dateien oder Farben. Bestehende Karten, Gruppen, Reihenfolgen, Ziele und separate Neu-Tab-Aktionen bleiben erhalten.

## Bereitstellung und Rückweg

Fünf PHP-Laufzeitdateien in `einstellungen-geltungsbereich-upload.json`. Zuerst die neue `app/Views/SettingsScopeBadge.php` und den Katalog hochladen, danach Menürenderer und die zwei Views. Keine Datenbankmigration, Konfigurationsänderung, Aktivierung oder Composer-Neugenerierung erforderlich. Vor Upload die vier bestehenden Dateien sichern. Ein Rückweg betrifft nur diese fünf Dateien; keine Datenbank zurückspielen. Das bisherige Mandanten-Badge-Paket wird durch dieses Paket fortgeschrieben.

Die vier produktiven Ausgangsdateien wurden am 05.10.2026 im angemeldeten Plesk-Codeeditor ausschließlich gelesen/kopiert und per SHA-256 mit dem aktuellen Projektstand abgeglichen: alle identisch. FTPS-Datenabrufe waren zuvor wegen Timeouts nicht möglich; keine Zertifikatsprüfung abgeschaltet. Basissicherung im isolierten Arbeitsverzeichnis unter `reviewed-baseline/`.

## Prüfung und verbleibende Abnahme

- Lokale Navigationsregressionen: vollständige Übereinstimmung der Ziele, Labels, Reihenfolge, Gruppen und Badge-Zuordnung zwischen Übersicht, Desktopmenü und Mobilmenü; Rollen-/Ansichtsfilter, aktive/inaktive Mailvorlagenfähigkeit, URL-Parameter und Menüanpassungen eingeschlossen.
- Globale Positivliste, fehlender globaler Rückfall, Grundwerte als M, unterschiedliche Farben und zugängliche Vollbezeichnungen geprüft. Untermenü- und Einstellungs-Rücksprungtests bestanden.
- Isolierte Browserprüfung bei 1680, 1440 und 390 px: Karten rechtsbündig, Menükennzeichnung auf hellem/dunklem Hintergrund, lange Katalogbezeichnungen und alle Badge-Grenzen ohne horizontalen Überlauf/Überlagerungen. Produktionsansichten vor Änderung lesend aufgenommen. Vorschau nutzt synthetische Navigation und lokale Assets, keine produktiven Datensätze; kein pixelgleicher Gesamtabgleich behauptet.
- PHP-Syntax und Design-System-Audit bestanden. Grafikscanner: 467 unveränderte Bestandssignale, keine in den geänderten Darstellungsdateien; keine nebenläufige Behebung.
- **Bereitgestellt zum Nutzerupload; nicht hochgeladen und nicht produktiv abgenommen.** Abschlusskriterium: nach Nutzerupload normal neu laden und G/M in produktiver Übersicht und beiden Menüs prüfen, auch bei langen Bezeichnungen und tatsächlich aktivem Mandanten-/Mailvorlagenstatus. Keine operativen Teständerungen nötig.

## Ergänzung 05.10.2026 – Angebotsstruktur, Angebotsprüfung und Vorlagen

Ausdrücklich global für alle Mandanten ohne eigene Mandantenwerte bestätigt. Die Angebotsprüfung umfasst Aktivierung und Schweregrad der Grundregeln; bestehende automatische Fachmodule und fachliche Freigabebedingungen bleiben erhalten. Vorlagen umfasst die auf `/system/settings/block-templates` verwalteten Bausteinzusammenstellungen, keine pauschale Freigabe anderer Vorlagenkataloge oder operativer Angebotsinhalte.

Die drei produktiven Seiten wurden ohne Formularspeicherung aufgenommen. Ihre bestehenden Controller verwenden gemeinsame Regeln beziehungsweise Vorlagentabellen. Nur die G-Positivliste im gemeinsamen Navigationskatalog wird erweitert; Formulare, Rechte, Inhalte, Speicherwege und Assets bleiben unverändert. Gemeinsames Muster: `SettingsScopeBadge` mit bestehendem `wc-badge`.

Upload für diese Ergänzung: **nur `app/Admin/SettingsNavigationCatalog.php`**, siehe `einstellungen-global-angebote-upload.json`. Das vorherige G/M-Paket ist im erfassten Zielsystem vorhanden. Der Katalog wurde unmittelbar vor Bereitstellung im Plesk-Codeeditor ausschließlich gelesen/kopiert; SHA-256 des Serverstands entspricht dem lokalen Ausgangsstand (`a09bf2dd0feffad34f0d3e995e2b0ad1f263b24bc5e47e6b9f4638a47a7e6e83`). Ausgangsdatei vor Upload sichern; Rückweg nur diese Datei. Keine Migration oder Aktivierung.

Drei Navigationsregressionen und PHP-Syntax bestanden; Übersicht und beide Menüvarianten enthalten dieselben G-Zuordnungen, auch bei umbenannten Einträgen und URL-Parametern. Design-Audit bestanden; Grafikscanner weiterhin 467 Bestandssignale. Desktop-/Mobilprüfung mit synthetischer Navigation (1440/390 px); keine Änderung der eigentlichen Formulare. **Bereitgestellt; Nutzerupload und produktive Nachprüfung der drei G-Kennzeichnungen nach normalem Neuladen offen.**

## Ergänzung 05.10.2026 – Zentrale Variablen

Auch `/system/settings/global-variables` ist auf Nutzerauftrag global gültig, ohne eigene Mandantenwerte des zentral gepflegten Katalogs. Eigene Textvariablen verwenden bereits die gemeinsame Tabelle `global_text_variables`. Automatisch befüllte System-, Mandanten-, Kunden- und Angebotsvariablen behalten ihre bisherige kontextbezogene Auflösung und Vorrangregeln. Die Festlegung macht weder Mandantenkontakte noch Angebotsdaten global und ändert keine gespeicherten Werte oder historischen Inhalte.

Nur die G-Zuordnung in `SettingsNavigationCatalog` ergänzt; vorhandenes `SettingsScopeBadge` für Karte und beide Menüs. Formular, Editor, Speicherweg, Rechte und Assets unverändert. Produktive Variablenliste ohne Formularspeicherung aufgenommen. Produktiven Navigationskatalog erneut lesend in Plesk kopiert: SHA-256 `9166bcbc678ad410958813c4936c778ceab43fe239c661fefaaddfcc9e6873d5`, identisch zum lokalen Ausgangsstand einschließlich der drei vorherigen G-Ergänzungen.

Drei Navigationsregressionen, PHP-Syntax und Design-Audit bestanden. Grafikscanner unverändert 467 Bestandssignale. Kennzeichnung in synthetischer Desktop-/Mobilvorschau (1440/390 px) geprüft. Upload weiterhin **nur `app/Admin/SettingsNavigationCatalog.php`**; kumulatives Manifest `einstellungen-global-angebote-upload.json` aktualisiert. Keine Migration/Aktivierung. Vor Upload diese Serverdatei sichern; Rückweg nur diese Datei, keine Datenbankwiederherstellung. **Bereitgestellt; Nutzerupload und produktive Nachprüfung der Kennzeichnung in Übersicht und beiden Menüs nach normalem Neuladen offen.**

## Ergänzung 05.10.2026 – Bausteine, Kategorien und Leistungen

Nutzerauftrag: Bausteine unter `/system/settings/blocks`, Kategorien unter `/system/settings/block-groups`, Leistungskategorien und Leistungen global für alle Mandanten ohne eigene Mandantenwerte. Gemeinsame Tabellen `offer_blocks` mit ihren Vorgaben und Spartenverknüpfungen, `offer_block_groups`, `offer_service_categories` und `offer_service_options`; bei Leistungen einschließlich Laufzeiten, Katalogpreisregeln, Mindestwerten, Staffeln, Länder-/Sparten-/Kategoriezuordnungen und Aktivierung. Bestehende Filter und fachliche Sichtbarkeitsregeln bleiben bestehen. Angebotsspezifische Preise und historische Stände werden durch diese Kennzeichnung nicht geändert.

Alle vier produktiven Seiten ohne Formularspeicherung aufgenommen; vorhandene Speicherwege arbeiten bereits mit gemeinsamen Katalogen. Nur vier Einträge der G-Positivliste ergänzt. Bausteininstanzen bleiben mandantengebundene Angebotsdaten; vorhandene explizite Übernahme-/Aktualisierungsaktionen werden weder ausgeführt noch verändert. Keine Formular-/Editor-/Berechtigungs-/Speicheränderung, keine zusätzlichen Kataloge oder Tabellen umklassifiziert. Vorhandene Kategorien-Codeänderungen mit ihren bisherigen Zuordnungsfolgen bleiben unverändert.

Lokal: drei Navigationsregressionen, Syntax und Design-Audit bestanden; Kennzeichnung in Übersicht, Desktop- und Mobilmenü bei 1440/390 px visuell geprüft. Grafikscanner weiterhin 467 Bestandssignale. Vorhandenes `SettingsScopeBadge` unverändert genutzt. Uploadumfang bleibt **nur `app/Admin/SettingsNavigationCatalog.php`** mit allen bisherigen Ergänzungen; aktualisierte Prüfsumme in `einstellungen-global-angebote-upload.json`. Keine Migration/Aktivierung. **Bereitgestellt, Nutzerupload und produktive Nachprüfung der zusätzlichen G-Kennzeichnungen offen.**

Der Serverkatalog wurde nach Aufnahme aller vier Seiten erneut ausschließlich lesend abgeglichen: weiterhin SHA-256 `9166bcbc678ad410958813c4936c778ceab43fe239c661fefaaddfcc9e6873d5`. Die bisher bereitgestellte Variablen-Kennzeichnung und diese vier Ergänzungen sind gemeinsam im aktuellen Ein-Datei-Paket enthalten.
