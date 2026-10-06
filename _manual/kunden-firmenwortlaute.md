# Firmenwortlaute in der Kundenübersicht – 06.10.2026

Im Register Übersicht zeigt der Bereich Stammdaten zusätzlich Kundenbezeichnung (`name`), Rechtlicher Name (`legal_name`) und Ergänzender Firmenname (`name_addition`). Die Anzeige verwendet gespeicherte Werte, maskiert HTML und zeigt bei leeren Namensfeldern einen Gedankenstrich. Keine Datenänderung, Migration, neue Berechtigung oder Änderung am Bearbeitungsablauf.

Das bestehende Muster `w-customer-fact-grid` bleibt erhalten: Kundenbezeichnung oben über die gesamte Kartenbreite, darunter rechtlicher Name und ergänzender Firmenname gemeinsam in einem ebenfalls vollbreiten Block; beide behalten ihre Beschriftung. Diese Anordnung gilt auch auf Desktop. Mobil stehen alle Faktenblöcke in einer Spalte. Die Gruppierung entspricht dem ergänzenden Nutzerauftrag vom 06.10.2026. Vorhandene Adress-, Kontakt-, UID- und Registerausgaben bleiben erhalten, einschließlich des bisherigen Firmenzusatzes in der Adresse. Die Stammdatenkarte liegt nun in `app/Views/customers/master-data.php`, eingebunden von der bestehenden Kundenansicht. Keine neuen Farben, Abstände oder Bedienelemente. Das Layout versioniert `admin-pro.css` bereits automatisch anhand seines SHA-256-Inhalts.

## Uploadumfang

Für die anschließende vertikale Anordnung nur diese Laufzeitdatei hochladen:

- `public/assets/admin/admin-pro.css`

Die bereits ausgelieferten Dateien `app/Views/customers/master-data.php` (gemeinsamer Block für rechtlichen Namen/Firmenzusatz) und `app/Views/customers/show.php` bleiben unverändert und sind Voraussetzung. Alle drei Serverdateien wurden erneut lesend mit dem lokalen Ausgangsstand verglichen und stimmen überein.

Keine Migration oder gesonderte Aktivierung erforderlich. Nur diese Datei hochladen. Vorherige CSS-Version sichern. Rückweg: die CSS-Datei auf den Stand vor der vertikalen Anordnung zurücksetzen; keine Datenbankänderung.

## Prüfung und Status

- Isoliert außerhalb des Uploadordners vorbereitet.
- Produktive Kundenübersicht und Bearbeitungsfelder ausschließlich lesend aufgenommen. Die ursprüngliche Ergänzung ist inzwischen produktiv sichtbar; vor der Gruppierung alle drei relevanten Dateien per SFTP lesend hashgleich zum lokalen Ausgangsstand bestätigt.
- Drei PHP-Syntaxprüfungen und Regressionen `customer_master_data_names_test.php`, `customer_detail_header_test.php`, `customer_address_additions_test.php` erfolgreich.
- Grafikrichtlinienscanner ausgeführt (459 Hinweise im isolierten Prüfumfang, bestehende Muster; keine neu eingeführten Farben, Radien oder Dekorationen).
- Tatsächliche PHP-Teilansicht mit gemeinsamen Styles und synthetischen Daten lokal im Browser bei 1440/390 Pixeln geprüft: normale, leere und lange Namen; keine Feldüberläufe, Desktop-Namensfelder bündig, mobil einspaltig. Bestehende produktive Karte als visuelle Referenz.
- Gruppierung separat geprüft: aktualisierte Renderregression einschließlich gemeinsamer Blockstruktur und HTML-Maskierung, PHP-Syntax und Grafikscanner erfolgreich. Normale, leere und lange Werte lokal bei 1440/390 Pixeln visuell geprüft; kein Überlauf.
- Vertikale Anordnung auf ergänzenden Nutzerauftrag: ausschließlich bestehende CSS-Rasterflächen geändert. Lokal bei 1440/390 Pixeln visuell geprüft, auch mit langen Namen; volle Breite und fehlender Überlauf im Browser gemessen. Grafikscanner ohne neue Hinweise. Bisherige Renderregressionen weiter gültig, PHP unverändert.
- Eine geänderte Laufzeitdatei im normalen Projektordner für Nutzerupload bereitgestellt. Kein Upload und keine Änderung produktiver Kundendaten durch den Agenten.

Offen: Nach dem Nutzerupload die ausgelieferte Kundenübersicht auf Desktop/Mobil bei normalem Neuladen prüfen; Firmenwortlaute, vollständig erhaltene Stammdaten und geänderte CSS-URL kontrollieren. Bis dahin keine produktive Oberflächenabnahme.
