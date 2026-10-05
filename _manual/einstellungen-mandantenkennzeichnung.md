# Kennzeichnung mandantenfähiger Einstellungen

Stand: 05.10.2026. Lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt; noch nicht hochgeladen oder produktiv abgenommen.

## Bedeutung und Pflege

Die Übersicht `/system/settings/offers` und das Einstellungsmenü auf Desktop und Mobil verwenden das neutrale gemeinsame `Ui::badge()` mit dem Text **Mandantenfähig**. Die zentrale Zuordnung liegt in `SettingsNavigationCatalog::tenantCapable()`. Sie hängt vom Linkziel ab und bleibt bei umbenannten oder umgruppierten Mandantenmenüs erhalten. Einträge, Ziele, Reihenfolge, Berechtigungen und fachliche Speicherwege werden nicht geändert. Kein CSS-/JavaScript-Asset geändert, daher keine neue Assetversion erforderlich.

Die Kennzeichnung bezeichnet eine bereits mandantenbezogene Einstellungsverwaltung, keine vollständige Umstellung sämtlicher fachlicher Verbraucher oder eine Produktivfreigabe aller Funktionen. Fehlende Kennzeichnung bedeutet, dass für dieses Einstellungsziel keine durchgängige Mandantenverwaltung ausgewiesen wird; globale gemeinsame Kataloge sind nicht automatisch ein Fehler.

| Einstellung | Beleg / Bedingung |
| --- | --- |
| Mandanten & Rechte | Bestehende mandantenbezogene Rechteverwaltung; vorhandene Sichtbarkeitsfreigabe bleibt wirksam. |
| Mandantenpflege | Verwaltung einzelner Mandanten und ihrer Firmendaten. |
| Benutzerzuordnung | Mitgliedschaften und Rollen je Mandant. |
| Unternehmen | `CustomerDefaultsController` / `TenantCustomerDefaults`, Grundwerte und eigene Mandantenwerte. |
| Nummernkreise | `OfferNumberingController` / `TenantOfferNumberingSettings`, mandantenbezogene Zähler und Grundwerte. |
| Lagerlogistik | `OfferSettingsController::warehouseLogistics()` / `TenantWarehouseCatalogSettings`, Arbeitsmandant und eigener Katalog. |
| Mandantendesign / Menüstruktur je Mandant | Bestehende separate Mandantenziele; erscheinen weiterhin nur bei ihrer bestehenden Freigabe. |
| Design-Musterseite | Nur bei `TenantDesignController::enabled()`, entsprechend der vorhandenen Umschaltung im `DesignPatternController`. |
| Mailvorlagen | Nur bei `TenantMailTemplateStore::active()`; entspricht dem tatsächlich verwendeten Speicherweg. Ohne verfügbare Statusabfrage kein Badge und keine Unterbrechung der Navigation. |

Insbesondere die globalen Ziele Design & PDF, Aktionsfarben, Mail, Ansprechpartner, Statuskataloge, Angebotsstruktur und gemeinsame Baustein-/Preiskataloge werden nicht allein deshalb markiert, weil mandantenbezogene Abläufe sie verwenden. Weitere Umstellungen müssen die zentrale Zuordnung und ihre Regression im selben Paket aktualisieren.

## Prüfung

- Produktive Übersicht und Desktopmenü vorab lesend aufgenommen. Unternehmensvorgaben, Nummernkreise und Lagerlogistik im angemeldeten Zielsystem lesend mit Mandantenbezug bestätigt; keine Formulare gespeichert und kein Arbeitsmandant gewechselt.
- Isolierte Kopie ohne produktive `.env`, eigene PHP-Vorschau und synthetische Navigation. Übersicht und Menü bei 1440 und 390 px visuell geprüft, zusätzlich breite Ansicht und lange Bezeichnungen. Kein horizontaler Seitenüberlauf oder Badgeüberlauf. Gemeinsame neutrale Badges bleiben auf hellem Desktopmenü und dunklem Mobilmenü lesbar.
- `tests/settings_tenant_navigation_test.php`: identische Links, Beschriftungen, Gruppen, Reihenfolge und Badges in Übersicht sowie Desktop-/Mobilmenü; vorhandene Sichtbarkeitsregeln, Mandantenpräferenzen, globale und unbekannte Ziele, aktive/inaktive Mailvorlagen, fehlende Datenbankverfügbarkeit und Designfreigabe.
- `tests/submenu_navigation_test.php`, `tests/settings_navigation_test.php`, `tests/tenant_menu_structure_test.php` bestanden. PHP-Syntax und Design-System-Audit bestanden. Grafikscanner: 467 bereits vorhandene Risikosignale, keine neuen Laufzeitstyles.
- Der ausschließlich lesende Serverdateiabgleich scheiterte an der FTPS-Zertifikats-Hostnamenprüfung. Kein unsicherer Verbindungsrückfall. Daher ist Bytegleichheit des Serverausgangsstands nicht bestätigt.

## Upload und Rückweg

Exakt die vier Laufzeitdateien aus `einstellungen-mandantenkennzeichnung-upload.json` gemeinsam übertragen. Zuerst Katalog und Linkrenderer, danach die beiden Views. Keine Migration, keine Änderung von Betriebsfreigaben oder Daten. Tests und diese Dokumentation müssen nicht auf den Webserver.

Vor Upload die vorhandenen Serverdateien sichern und mit dem vorgesehenen Paket abgleichen; fremde zwischenzeitliche Änderungen erhalten. Rückweg: nur diese vier gesicherten Dateien, keine Datenbankwiederherstellung.

Offen: Nutzerupload und Zielsystemabnahme. Abschlusskriterium: Nach normalem Neuladen identische Kennzeichnung in Übersicht, Desktop- und Mobilmenü, unveränderte Linkziele und Berechtigungen sowie korrekte Kennzeichnung bei vorhandenem Mandantenmenü und aktuellen Mail-/Designfreigaben. Die lokale Prüfung ersetzt diesen ausgelieferten Nachweis nicht.
