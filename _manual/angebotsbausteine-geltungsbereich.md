# Geltungsbereich in der Angebotsübersicht

Stand: 08.10.2026. Lokal geprüft und im Projektordner bereitgestellt. Nutzerupload und produktive Abnahme offen.

Die Tabelle „Angebotsbausteine“ zeigt unter dem Titel eines Frachtmatrix-Bausteins den in dessen `data_json` gespeicherten `freight_matrix_basis_country_scope` ohne vorangestellte Beschriftung. Leere oder ungültige Werte ergeben keine zusätzliche Zeile. Keine Ableitung aus anderen Bausteinen oder aktuellen Stammmatrizen; Freitext bleibt unverändert und wird HTML-escaped. Die Anzeige gilt für bearbeitbare und gesperrte Angebote.

## Ergänzung vom 08.10.2026 – kompakte Anzeige für alle Bausteine

Auf ausdrücklichen Folgeauftrag entfallen bei allen Bausteinen die zweite Titelzeile und die erläuternde Unterpunkt-/Gruppenzeile. Der fett gesetzte Bausteinname bleibt sichtbar; Frachtmatrix-Bausteine zeigen darunter ausschließlich den gespeicherten Geltungsbereich ohne „Geltungsbereich:“. Nummerierung, visuelle Gruppenkennzeichnung, Zuordnungen, Status, Sperrhinweise, Aktionen und Kopf-Rücksprung bleiben erhalten. Keine gespeicherten Inhalte geändert.

Aktuellen Produktivstand lesend aufgenommen; aktuelle Serverdatei einschließlich zwischenzeitlich ergänzter Gruppenmarker zweimal mit der lokalen Ausgangsdatei identisch abgeglichen. Änderung in neuer isolierter Arbeitskopie vorbereitet. Regression für alle Bausteine erweitert; synthetische Logistik-Unterpunkte und Gruppenzuordnungen enthalten. Vorher zehn Unterpunkthinweise, nachher keiner. PHP-Syntax, View-Regression und visuelle Desktop-/Mobilprüfung (1440/390 px), einschließlich langer/leerer Werte und gesperrter Darstellung bestanden. Bestehende Textklassen und Kopfkomponente verwendet. Designprüfung weiterhin 468 unveränderte Bestands-Risikosignale. Breite mobile Bestandstabelle und Abblendung gesperrter Zeilen bleiben bestehen.

Die neue Fassung ist zum Nutzerupload bereitgestellt; produktive Prüfung nach Upload weiterhin offen. Abschlusskriterium zusätzlich: bei allen Bausteinen keine zweite Titel-/Unterpunktzeile, bei Frachtwerten keine vorangestellte Beschriftung.

## Upload und Rückweg

Nur `app/Views/offers/show.php` hochladen. Vorherige Serverdatei sichern. Keine Migration, Aktivierung oder geänderte CSS-/JavaScript-Datei. Der Serverstand wurde vor Umsetzung und unmittelbar vor Bereitstellung per lesendem SFTP mit der lokalen Ausgangsdatei verglichen; identisch. Parallele Projektänderungen bleiben erhalten. Bei Rücknahme nur diese Anzeigeergänzung zurücknehmen bzw. die gesicherte Datei verwenden, sofern inzwischen keine weiteren Änderungen an ihr erfolgten; keine Datenbankrücksetzung.

## Prüfungen

- Produktivseiten des Angebots 666 und Frachtbausteins 9121 lesend aufgenommen; dortiger Geltungsbereich „AT 8324 Kirchberg/Raab“. Keine operativen Daten geändert.
- Isolierte Arbeitskopie außerhalb des Uploadordners; synthetische Bausteine ohne Datenbankzugriff.
- `php tests/offer_freight_scope_view_test.php`: mehrere getrennte Geltungsbereiche, leere/fehlende/ungültige Daten, HTML-Escaping, andere Bausteintypen, gesperrte und offene Zeilen, unveränderte Spalten/Aktionen und ein Rücksprung im Kopf bestanden.
- Syntaxprüfung für View und Testdateien bestanden.
- Visueller Vorher-/Nachhervergleich der echten Bausteintabelle mit vorhandenen Styles auf Desktop (1440 px) und Mobil (390 px), zusätzlich gesperrte Darstellung und lange Texte geprüft. Gemeinsames Muster `w-small w-muted`, globales `uk-text-break`; vorhandener `page_back_action()` bleibt erhalten. Lange Werte umbrechen innerhalb ihrer Zelle.
- Die bestehende breite Tabelle und die starke Abblendung gesperrter Zeilen bleiben bestehen; kein begleitender Tabellen-/Responsive-Umbau. Die lokale Vorschau prüft den betroffenen Viewausschnitt, nicht die vollständige produktive Seite oder ihre komplette JavaScript-Initialisierung.
- `php tools/graphics-guidelines-check.php`: 468 repositoryweite Risikosignale im vorhandenen Bestand; keine neuen Styles durch dieses Paket. Keine pauschale Designkonformität behauptet.

## Offene Abnahme

Nach Nutzerupload Angebot 666 normal neu laden und die Zeile des Bausteins 9121 mit der Frachtbearbeitung vergleichen; weitere Frachtbausteine müssen ihre jeweils eigenen gespeicherten Werte zeigen. Desktop/Mobil, Rücksprung, unveränderte Aktionen sowie vollständig initialisierte Bestandskomponenten im Zielsystem kontrollieren. Abschlusskriterium: richtige Zuordnung ohne Darstellungs- oder Bedienabweichung im tatsächlich ausgelieferten Stand. Bis dahin ist die Änderung bereitgestellt, nicht produktiv abgenommen.
