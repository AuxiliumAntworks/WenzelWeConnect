# Gruppenkennzeichen in der Angebotsübersicht

Stand: 08.10.2026. Lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Upload und Zielsystemabnahme stehen aus.

## Anzeige

Kleine Kennzeichen stehen direkt nach der Positionsnummer. LO = Logistik (bestehende Logistikgruppen), SG = Stückgut, SF = Seefracht, LF = Luftfracht. Weitere Arten: LL = Lagerlogistik, Teilladung, Komplettladung, Teil- und Komplettladung, TP = Tagespreis, IM = Intermodal, WL = Weitere Leistung. Jede Art zählt ab 1 in der bestehenden sichtbaren Gruppenreihenfolge, auch bei nur einer Gruppe. Unterpunkte und zugehörige Bedingungen am Angebotsende tragen dasselbe Kennzeichen. Deaktivierte Gruppen zählen nicht. Individuelle Gruppentitel bleiben erhalten und im Tooltip sichtbar.

Ohne Gruppenzuordnung zeigt der bestehende Zuordnungsgriff „–“. Vorhandene Logistikgruppen werden nicht anhand ihrer Inhalte in andere Leistungsarten umgedeutet. Keine Speicherung der Kennzeichen, keine Datenmigration, keine Änderung an Positionsnummern, PDF-Inhalten, Freigaben oder Gruppenzuordnungen.

Das vorhandene Hilfsicon-Muster `wc-helper-icon` mit `wc-helper-icon__symbol` verwendet eine kleinere sichtbare Fläche; interaktive Griffe behalten mindestens 44 × 44 px Bedienfläche, Fokus, Ziehverhalten und Tastaturalternative. Gesperrte Angebote und nicht ziehbare Logistiküberschriften zeigen die Zuordnung rein als Textkennzeichen.

## Upload

Diese drei Dateien gemeinsam bereitstellen, Service vor View:

- `app/Services/OfferServiceGroupViewData.php`
- `public/assets/admin/offer-service-groups.css`
- `app/Views/offers/show.php`

Hashes: `angebots-gruppenkennzeichen-upload.json`. Die Ausgangsbasis wurde lesend mit dem Server verglichen; zwischenzeitliche Unterstützung für das Ziehen in Bestandsgruppen ist erhalten. Bestehenden Gruppenschalter unverändert lassen. Keine Migration oder neue Einstellung. Das Stylesheet erhält über die vorhandene Toolbar automatisch eine neue Inhalts-Hash-URL. Rückweg: die drei gesicherten Ausgangsdateien zusammen wiederherstellen; keine Datenbankrücksicherung.

## Prüfungen und offene Abnahme

PHP-Syntax, neue Regression für Gruppenkürzel/Zählung/Bestandsstruktur/Unterpunkte/Bedingungen/leere und deaktivierte Gruppen sowie bestehende Reihenfolge-, hierarchische Nummerierungs- und Gruppen-PDF-Regression bestanden. Designprüfung ausgeführt; keine neuen Risikosignale im geänderten Bereich, vorhandene Warnungen außerhalb dieses Umfangs bleiben bestehen.

Originalansicht mit synthetischen Daten lokal bei 1440 px und 390 px visuell geprüft, einschließlich wiederholter Arten, langen Namen und gesperrter Ansicht. Kennzeichen stehen nach der Nummer, Bedienflächen per Browser gemessen; Enter öffnet weiterhin die vorhandene Zuordnung. Rücksprung einmalig im gemeinsamen Seitenkopf. Keine produktiven Datensätze geändert und keine Versand-/Freigabeaktion ausgelöst.

Nach Nutzerupload offen: normal neu laden, neue CSS-Hash-URL und initialisierte Griffe im Zielsystem prüfen; Desktop/Mobil einschließlich tatsächlicher Bestandsgruppen kontrollieren. Erst danach produktiv abgenommen. Der Nutzerupload ist die noch fehlende Voraussetzung für diese lesende Zielsystemprüfung.

Nutzerfreigabe 14.10.2026: Teilladung, Komplettladung und Teil- und Komplettladung werden auch im Kennzeichen ausgeschrieben. Nur diese Texte umbrechen in begrenzter Breite; der bestehende Griff, seine Klickfläche und die Nummerierung bleiben erhalten. CSS mit Inhalts-Hash ausliefern; siehe `transportarten-ausgeschrieben.md`.
