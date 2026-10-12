# Basisbausteine in der Vorlagenauswahl ausblenden

Stand: 08.10.2026. Lokal geprüft und im Projektordner bereitgestellt; kein Upload durch den Agenten.

Die Auswahl unter `/system/settings/block-templates` blendet alle Bausteine mit Sparte `basis` aus, auch bei Mehrfachzuordnung und ohne aktivierte Leistungsgruppen. Allgemein und die übrigen Sparten bleiben unverändert. Bestehende Basis-Zuordnungen werden unsichtbar im Formular mitgeführt, damit ein Speichern sie nicht unbeabsichtigt entfernt. Keine Bereinigung bestehender Vorlagen oder Angebote und keine Änderung des serverseitigen Speicherablaufs.

## Upload

Nur `app/Views/settings/block-templates.php` hochladen. Vorher die Serverdatei sichern, dann vollständig ersetzen. Die Datei wurde vor Bereitstellung lesend per SFTP mit Hostschlüsselprüfung abgeglichen; der Serverstand entsprach der lokalen Ausgangsdatei. Keine Migration, Assetänderung oder Betriebsfreigabe erforderlich. Rückweg: gesicherte PHP-Datei wiederherstellen; keine Datenbankrücknahme.

## Prüfungen und offene Abnahme

- PHP-Syntax und erweiterte `offer_block_sector_presentation_test.php` bestanden: beide Betriebsarten, Mehrfachsparte, Allgemein/andere Sparten, vorhandene und nicht ausgewählte Basisbausteine, unveränderter Leerzustand; Rendering ohne Datenbankabfragen.
- Isolierte synthetische Vorschau der vollständigen View auf Desktop (1440) und Mobil (390) visuell geprüft. Bestehende Tabelle, mobile horizontale Tabellenfläche und Formularaktionen erhalten; keine CSS-/JS-Änderung. Vorschau mit vereinfachtem Seitenrahmen; keine vollständige Anwendungsinitialisierung oder Datenbank-Speicherprüfung. Der vorhandene `page_back_action()`-Aufruf und gemeinsame Kopfbereich bleiben unverändert. Produktiven Ausgangskopf auf Desktop lesend geprüft; mobile Zielsystemprüfung steht aus.
- Design-System-Audit bestanden; Grafikcheck meldet 468 vorhandene projektweite Risikosignale. Keine neuen Styles oder pauschale Designfreigabe.
- Offen nach Nutzerupload: URL mit `edit=4` normal neu laden; Basiszeilen fehlen, übrige Auswahl und beide Speicheraktionen bleiben vorhanden. Desktop/Mobil einschließlich gemeinsamem Rücksprung prüfen. Keine operativen Vorlagen zu Testzwecken gespeichert. Zielsystemabnahme noch offen.
