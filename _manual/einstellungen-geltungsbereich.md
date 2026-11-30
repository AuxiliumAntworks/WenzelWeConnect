# Geltungsbereich der Einstellungen

Festlegung des Nutzers am 05.10.2026; maßgeblich für Übersicht `/system/settings/offers` und Einstellungsmenü auf Desktop und Mobilgeräten.

## Bedeutung

- **G – Globale Einstellung:** verbindlich für alle Mandanten. Es gibt keine eigenen Mandantenwerte für diesen Katalog. Änderungen am gemeinsamen Katalog wirken überall, wo seine aktuellen Werte verwendet werden.
- **M – Mandantenfähig:** die Einstellungsseite verwaltet mandantenbezogene Werte oder Zuordnungen. Vererbbare Grundwerte gehören zu M, sobald eigene Mandantenwerte möglich sind. Gemeinsame Vorgaben für Unternehmen sind deshalb M und nicht G.
- **Ohne Kennzeichnung:** keine bestätigte Zuordnung in dieser Kennzeichnung. Das ist weder eine Aussage „global“ noch ein Nachweis fehlender Mandantenfähigkeit. Neue Zuordnungen müssen fachlich bestätigt und am konkreten Einstellungsweg geprüft werden.

Die Kennzeichnung ist keine Berechtigung und keine Betriebsfreigabe. Vorhandene Rechte, Sysadmin-Regel, Rollenansicht, Impersonation, technische Freigaben und fachliche Zustandsregeln bleiben wirksam. Gemeinsame Statuskataloge ändern weder die Mandantenzugehörigkeit eines Angebots/Leads/einer Ausschreibung noch die zulässigen Übergänge. Historische Inhalte, gespeicherte PDFs und Archive werden nicht geändert.

## Verbindlich globale Einstellungen und Kataloge

| Einstellung | Ziel | Quelle |
| --- | --- | --- |
| Zentrale Variablen | `/system/settings/global-variables` | `global_text_variables` und gemeinsamer Systemvariablenkatalog |
| Bausteine | `/system/settings/blocks` | `offer_blocks` einschließlich Vorgabewerten und `offer_block_sector_map` |
| KI-Einstellungen | `/system/settings/ai` | `offer_settings.contact_signature_ai_secret_config` (Schlüssel), gemeinsame Erkennungsprofile und Zugangskonfiguration |
| Sparten | `/system/settings/sectors` | `offer_block_sectors` |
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

Mandanten & Rechte, Mandantenpflege, Benutzerzuordnung, Unternehmen, Nummernkreise, Lagerlogistik, Mustertexte (Nutzerentscheidung T1 vom 06.11.2026, Paket C-II-c1), Mandantendesign und Menüstruktur je Mandant. Die fünf Seiten im Bereich Design tragen M bei aktiviertem `TENANT_DESIGN_PARAMETERS`; die Design-Musterseite außerdem weiterhin beim älteren aktivierten Mandantendesign. Mailvorlagen tragen M nur bei tatsächlich aktivem `TenantMailTemplateStore`; bei nicht verfügbarer Datenbank wird keine Fähigkeit behauptet. Bestehende Eintrags- und Berechtigungsfilter bleiben unverändert.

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


## Ergänzung 06.10.2026 – Sparten als globaler Datenbestand

Der Nutzer bestätigt `/system/settings/sectors` als gemeinsamen globalen Datenbestand für alle Mandanten. `offer_block_sectors` enthält bereits im geprüften lokalen Speicherweg keine Mandantenzuordnung; Lesen, Anlage, Änderung und Deaktivierung beziehen sich auf denselben Katalog. Die Entscheidung ersetzt die frühere M/F-Einordnung dieser Tabelle. Codes, Beschreibungen, Sortierung, Aktivierung, Zuordnungen, Rechte und bestehende Formulare bleiben erhalten. Keine Datenmigration, Aktivierung oder Änderung von CSS/JavaScript erforderlich.

In der gemeinsamen G-Positivliste wurde ausschließlich Sparten ergänzt. Übersicht und beide Menüvarianten verwenden weiterhin `SettingsScopeBadge` mit `wc-badge--warning`. Drei Navigationsregressionen, PHP-Syntax und Design-System-Audit bestanden. Isolierte Vorschau: Spartenkarte und Einstellungsmenü bei 1440 und 390 px visuell geprüft; keine Überlappung am ergänzten Badge. Der Grafikscanner meldet 468 Hinweise im unveränderten Bestand; Ausgabe mit Ausgangsstand identisch.

Die produktive Spartenliste wurde am 06.10.2026 ausschließlich lesend aufgenommen (sechs Einträge). Kein Speichern, keine Echtaktionen. Der aktuelle lesende Plesk-Abgleich der zwei ausdrücklich freigegebenen Dateien blieb durch automatische Freigabeprüfung blockiert, auch beim direkten Dateiziel: Zugriff auf den Plesk-Ursprung wurde als zu weitreichend bewertet. Daher kein aktueller produktiver Quellcode-/Datenbanknachweis.

Bereitstellung: Geprüfter Navigationskatalog, Regression und Dokumentation im normalen Projektordner; Uploadumfang **nur `app/Admin/SettingsNavigationCatalog.php`**, kumulativ mit den bisherigen globalen Angebotskatalogen. Manifest `einstellungen-global-angebote-upload.json` fortgeschrieben. Vor Nutzerupload Serverdatei sichern und zwischenzeitliche Änderungen vergleichen. Rückweg: gesicherte Katalogdatei wiederherstellen, keine Datenbank zurückspielen. Upload und produktive Abnahme bleiben offen. Abschlusskriterium: Serverabgleich sowie nach normalem Neuladen G bei Sparten in Übersicht und Desktop-/Mobilmenü; keine operative Formularspeicherung erforderlich.


## Ergänzung 06.10.2026 – KI-Einstellungen global

Auf Nutzerauftrag gilt `/system/settings/ai` global für die gesamte Installation und alle Mandanten, ohne eigene Mandantenwerte. Die produktive Seite zeigt diesen Geltungsbereich bereits ausdrücklich. `AiSettingsService` liest und speichert die gemeinsame Konfiguration unter dem Schlüssel `contact_signature_ai_secret_config` in `offer_settings`; Erkennungsprofile, Anweisungen und ihre Versionen sowie Zugangskonfiguration sind installationsweit. Vorhandene Berechtigungen, Verschlüsselung, Versionsprüfung, Formulare und KI-Laufzeitfunktionen bleiben unverändert. Weder fachliche Eingaben/Ergebnisse noch das separate KI-Protokoll werden dadurch global freigegeben. Keine Secrets gelesen oder dokumentiert; keine Einstellungen gespeichert und keine KI-Testanfrage ausgelöst.

Nur die G-Positivliste im `SettingsNavigationCatalog` erweitert. Gemeinsames `SettingsScopeBadge` unverändert genutzt; Karte und Desktop-/Mobilmenü bei 1440/390 px visuell geprüft. Drei Navigationsregressionen einschließlich vorhandener Berechtigungsfilter, PHP-Syntax und Design-Audit bestanden. Grafikscanner unverändert mit 468 Bestandshinweisen.

Uploadumfang weiterhin ausschließlich `app/Admin/SettingsNavigationCatalog.php`, kumulativ einschließlich Sparten und bisheriger G-Ergänzungen; beide bestehenden Uploadmanifeste fortgeschrieben. Keine Migration/Aktivierung, keine CSS-/JS-Änderung. Geprüfte Dateien im normalen Projektordner bereitgestellt; Nutzerupload und produktive G-Nachprüfung offen. Der zuvor von automatischer Freigabeprüfung blockierte Plesk-Serverabgleich bleibt offen; kein erneuter Zugriff versucht. Vor Upload aktuelle Serverdatei sichern und abgleichen. Rückweg nur gesicherter Navigationskatalog. Abschlusskriterium: nach Nutzerupload G bei KI-Einstellungen in Übersicht und beiden Menüs bei normalem Neuladen.


## Ergänzung 06.10.2026 – Mandantenkennzeichnung im Designmenü

Nutzerauftrag: Designseiten im Menü als mandantenfähig kennzeichnen. Der gemeinsame Katalog berücksichtigt jetzt `TenantDesignParameters::enabled()` für Design-Musterseite, Design & PDF, Design-System, Aktionsfarben und Kundenportal. Diese fünf bestehenden Controller verwenden bereits diesen Schalter für ihre mandantenbezogene Verwaltung beziehungsweise Vorschau. Bei ausgeschaltetem Schalter wird keine neue Fähigkeit behauptet; der ältere Mandantendesign-Weg der Musterseite bleibt berücksichtigt. M bezeichnet die Verwaltung/Vorschau und aktiviert keine operativen Designverbraucher.

Gemeinsames Muster: `SettingsScopeBadge` mit unverändertem blauem `wc-badge--info`. Desktopmenü, Mobilmenü und Einstellungsübersicht beziehen die Kennzeichnung aus derselben Quelle. Rechte, Menübezeichnungen, Gruppen, Reihenfolge, Formulare, Speicherwege und Assets bleiben unverändert. Parallel bereitgestellte globale Zuordnungen einschließlich Sparten und KI-Einstellungen bleiben erhalten.

Prüfung: drei Navigationsregressionen, PHP-Syntax und Design-System-Audit bestanden. Regression umfasst beide Zustände des Parameterschalters, Kombinationen mit dem älteren Designschalter, URL-Parameter, Grundwert und Mandant, Rollenansichten, Menüanpassungen sowie Gleichheit von Übersicht und beiden Menüs. Isolierte Browserprüfung des Designmenüs bei 1440 und 390 px: alle fünf M-Badges lesbar, keine Überlagerung. Synthetische Navigation mit unveränderten lokalen Assets; kein vollständiger Produktivvergleich der Designformulare. Grafikscanner: 468 Bestandssignale, keine in der geänderten Katalogdatei.

Produktive Musterseite und das bestehende Menü ausschließlich lesend aufgenommen: Mandantenreiter vorhanden, fünf Designmenüeinträge ohne M. Der aktuelle lesende Plesk-Dateiabgleich wurde von der automatischen Freigabeprüfung wegen fehlender ausdrücklicher Zielautorisierung blockiert; Freigabe angefragt. Kein aktueller Serverdateivergleich behauptet.

**Bereitgestellt zum Nutzerupload; nicht hochgeladen und nicht produktiv abgenommen.** Upload nur `app/Admin/SettingsNavigationCatalog.php`, Manifest `einstellungen-design-mandanten-upload.json`. Keine Migration, Konfigurationsänderung oder Aktivierung nötig; keine CSS-/JS-Änderung. Vor Upload aktuellen Serverkatalog vergleichen und sichern, um parallele Änderungen zu erhalten. Rückweg ausschließlich über diese gesicherte Datei, keine Datenbankwiederherstellung. Offen: Serverabgleich und nach Nutzerupload die fünf Kennzeichnungen durch normales Neuladen in Übersicht, Desktop- und Mobilmenü prüfen.


## Ergänzung 06.10.2026 – Gruppierung und kleinere Kennzeichen

Nutzerauftrag: Benutzer und Rollen & Berechtigungen unter Kontaktdaten; neue gleichrangige Einstellungsgruppe Mail mit Mail und Mailvorlagen direkt danach. Die fachlichen Kontaktrollen bleiben als „Rollen“ erhalten. Auftragsmail bleibt in Kontaktdaten, Mail-Log in Protokollierung. Ziele, Rechte, Tenant-Menüanpassungen und G/M-Zuordnungen ändern sich nicht. Vorhandene explizite Mandanten-Menüanpassungen behalten ihren bisherigen Vorrang.

Auf ergänzenden Nutzerauftrag werden G/M in Übersicht und beiden Menüvarianten kleiner, dezenter und rechtsbündig dargestellt: `SettingsScopeBadge` mit `wc-settings-scope-badge` auf Basis der vorhandenen Badge-Komponente; 10 px Schrift, 16 px Mindesthöhe, reduzierter Innenabstand und aufgehellte bestehende Farbflächen. In Menüzeilen rechts am Ende des Beschriftungsbereichs vor der unveränderten Neu-Tab-Aktion. Tooltip und Screenreader-Bedeutung bleiben erhalten. Eine gezielte globale Komponentenregel übersteuert die älteren pauschalen Badge-Maße der Einstellungsübersicht; keine anderen Badges werden verändert.

Vier Dateien gemäß `einstellungen-navigation-upload.json` zusammen hochladen: CSS, Badge- und Linkrenderer sowie Navigationskatalog. Das Paket enthält die bereits vorbereiteten globalen Kennzeichnungen und Design-M-Kennzeichnungen. Die vorherigen Ein-Datei-Manifeststände beschreiben ältere Katalogbytes; für diese Änderung ist das neue Manifest maßgeblich. Keine Migration, Konfigurationsänderung oder Betriebsaktivierung. Vor Upload den aktuellen Serverstand dieser vier Dateien sichern und mit dem lokalen Ausgangsstand abgleichen; Rückweg nur über diese gesicherten Dateien, keine Datenbankwiederherstellung. Der vorhandene `Layout::staticAssetVersion()` liefert für das CSS den neuen SHA-256-Präfix `bb94443c0ab7` automatisch.

Prüfung: drei PHP-Navigationsregressionen einschließlich Katalog-/Übersichts-/Desktop-/Mobil-Parität, Gruppenzuordnung ohne Duplikate und bestehender Rollen-/Ansichts-/Mandantenfilter; Syntax und Design-Audit erfolgreich. Grafikscanner meldet weiterhin 468 Bestandshinweise. Isolierte Browserprüfung mit synthetischem Benutzer ohne Datenbank bei 1440 und 390 px: Karte, Desktopmenü, dunkles Mobilmenü, lange Bezeichnungen, aktive/hovernde Zeilen, neue Gruppen und rechte Badge-Kanten. Schrift 10 px, Höhe 16 px, kein horizontaler Seitenüberlauf; Desktoptexte und Kennzeichen ohne Überschneidung. Die Vorschau nutzt keinen produktiven Datenbestand; fehlendes Vorschau-Logo und vereinfachter Seitenkopf sind Fixture-Grenzen, keine ausgelieferten Änderungen.

**Bereitgestellt zum Nutzerupload, nicht hochgeladen oder produktiv abgenommen.** Die produktive Einstellungsübersicht vor der Änderung lesend geprüft. Der erneute Quellcodeabgleich im Plesk-Dateieditor scheiterte an `ERR_CONNECTION_REFUSED`; kein erfolgreicher aktueller Serverdateivergleich behauptet. Abschlusskriterium: nach Nutzerupload normal neu laden, neue CSS-URL sowie Gruppierung und rechte, kleine G/M-Kennzeichen in produktiver Übersicht und Desktop-/Mobilmenü prüfen.

## Ergänzung 07.10.2026 – Verwendung globaler Kataloge

Ausdrückliche Nutzerentscheidung: Die als global bestätigten Kataloge sind unmittelbar für alle Mandanten verwendbar; keine zusätzliche Mandantenfreigabe einzelner Katalogeinträge verlangen. Dies umfasst im Angebotsweg insbesondere Bausteine, Angebotsstruktur und Bausteinvorlagen. Die bestätigten globalen Leistungen/Kategorien behalten dieselbe globale Geltung. Aktivitätsfilter, Aktionsrechte und fachliche Zustandsregeln bleiben wirksam. Tarifmatrizen, andere nicht global bestätigte Ressourcen und gespeicherte Angebotsdaten bleiben mandantenbezogen.

Umsetzungsstand: Die vorbereiteten Mandantendienste prüfen teilweise noch Eigentum/Einzelfreigabe für diese globalen Kataloge. Vor ihrer Aktivierung alle betroffenen Lese-, Übernahme-, Vorlagen- und PDF-Pfade konsistent an die Entscheidung anbinden und durch mandantenübergreifende Katalognutzung bei weiterhin isolierten Angeboten/Tarifen nachweisen. Im Paket `angebotspruefung-datenstand.md` ist die Entscheidung dokumentiert; diese Zugriffspfade wurden darin noch nicht umgestellt.

## Umsetzungsfortschritt 07.10.2026 – Globale Katalogverwendung im Angebotsweg

Die zuvor bestätigte unmittelbare Nutzung wurde in `TenantOfferResources` für `service`, `block`, `block_template` und `structure_rule` umgesetzt; bestehende Aufrufer verwenden dieselbe Klassifikation. Alte Registrierungen/Freigaben bleiben erhalten, beeinflussen globale Kataloge aber nicht mehr. `TenantOfferResourceOwnership` übernimmt nur die fünf übrigen geschützten Arten. Globale Bausteine geben verknüpfte fremde Tarifmatrizen nicht frei. Native Angebots-/PDF-/Struktur-/Übernahmeprüfungen bestanden. Zwei Dateien im Projekt bereitgestellt; Nutzerupload und produktive Gesamt-/Zielabnahme bleiben getrennt offen. Details: `angebotskataloge-global.md`.

## Ergänzung 30.11.2026 – Zentrale Variablen: Werte je Mandant (GM-5)

Nutzerentscheidung 29./30.11.2026 (Grundmandant-Konzept, GM-5): Die **Definitionen** der eigenen Textvariablen (Schlüssel, Bezeichnung, Beschreibung, aktiv, Sortierung) bleiben gemeinsam für alle Mandanten. Die **Werte** gelten je Mandant, mit einem Grundwert als Rückfall. Ab Migration 572 stehen sie in `global_text_variable_values` (Bereich 0 = Grundwert). Ein leerer eigener Wert fällt auf den Grundwert zurück.

- Sysadmins wählen auf der Seite per Reiterleiste (wie Design-Seite) zwischen Arbeitsmandant, Grundwert und allen Mandanten. Andere Benutzer mit `offers.templates` pflegen nur die Werte ihres Arbeitsmandanten; ein fremder Bereich wird mit 403 abgewiesen, ohne Arbeitsmandant ebenfalls 403.
- Die Altspalte `global_text_variables.variable_value` wird nur noch mit dem Wert des Wenzel-Bereichs mitgeschrieben (Rückweg für den alten Code).
- Vor Ausführung von Migration 572 gilt das bisherige Verhalten (ein Wert, nur Wenzel).
- Offen: Das Kennzeichen „G“ in Übersicht und Menüs ist unverändert; Entscheidung zur Kennzeichnung steht aus.
- Paket: `_manual/gm5-textvariablen-upload.json`.
