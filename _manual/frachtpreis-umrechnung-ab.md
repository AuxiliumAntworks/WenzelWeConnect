# Preisumrechnung: Ab Preise nicht mitberechnen

Stand: 08.10.2026. Lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Upload und produktive Abnahme offen.

## Verhalten

Im bestehenden Bereich „Preise umrechnen“ der Angebotsfrachtmatrix steht die Checkbox **Ab Preise nicht mitberechnen**. Sie ist zunächst ausgeschaltet. Aktiviert bleiben gespeicherte Zeilen mit „ab“-Kennzeichnung bei beiden Richtungen (Sendungspreis/Lademittelpreis) unverändert, einschließlich Preis, Summe und Änderungsangaben. Ohne Option gilt das bisherige Verhalten, ebenso bei bereits geöffneten alten Formularen. Die Auswahl gilt für den jeweiligen Umrechnungsvorgang; sie ist keine dauerhaft gespeicherte Matrixeinstellung.

Maßgeblich ist die gespeicherte Zeilenkennzeichnung. Änderungen an „ab Menge“ daher wie bisher mit der Matrix speichern. Mit dem Folgeauftrag vom 08.10.2026 wird WP abgelöst: Historische WP-Preise bleiben bei der Umrechnung unverändert; der Faktor „vorherige Menge + 1“ entfällt. Details und gemeinsames Folgepaket: `wp-abloesung.md` und `wp-abloesung-upload.json`. Andere Angebote, Bausteine und zentrale Tarifpreise werden nicht geändert. Bestehende Bestätigung, Rundung, Rechte-, CSRF- und Speicherwege bleiben erhalten.

## Umsetzung und Prüfungen

- Zwei gezielte Backendzeilen im vorhandenen `OfferFreightSaveService`; Erkennung über den bereits ausgelieferten `OfferFreightRowLabelService::isFrom()`.
- Checkbox im gemeinsamen `wc-check`-Muster mit 44-px-Klickfläche gemäß `_docs/grafik-und-designregeln.md`, Abschnitte Formulare, Bedienbarkeit und Implementierungsregeln. Bestehendes Layout erhalten; Kopf-Rücksprung weiterhin über `page_back_action()`. Keine CSS-/JavaScript-Änderung, keine neue Asset-Version nötig.
- Produktive Ansicht für Angebot 658/Baustein 9021 ausschließlich lesend aufgenommen. Fünf betroffene/abhängige Serverdateien vor Umsetzung und vor Bereitstellung lesend per SFTP verglichen: identisch zum lokalen Ausgangsstand. Keine operativen Angebote verändert.
- `php tests/offer_freight_conversion_skip_from_test.php`: echter Schreibservice mit nativen vorbereiteten MariaDB-Abfragen in eigener synthetischer Datenbank auf netzwerkloser lokaler Instanz. Beide Richtungen; Option gesetzt, ausgeschaltet, fehlend und fehlerhaft; Groß-/Kleinschreibung; historische WP-Zeilen unverändert (Folgeauftrag WP-Ablösung); Null-/Negativpreise; Mengen-Gesamtsummen; Wiederladen über den Angebots-/PDF-Datenweg; gespeicherte Snapshots; unveränderte Nachbarangebote, Bausteine und Stammtarife. Temporäre Datenbank wird danach entfernt. Lokaler Start über `bash tools/local-test/offer-price-mariadb.sh start`.
- Bestehende Tests für Zeilenkennzeichnung, Matrixservice, Snapshot-Isolation und Navigation bestanden. PHP-Syntax bestanden. Design-System-Audit erfolgreich. Grafikscanner ausgeführt; bestehende Risikosignale betreffen unveränderten Bestand, keine allgemeine Designabnahme behauptet.
- Tatsächliches View-Markup in isolierter Browserhülle mit gemeinsamen Styles und Kopf bei 1440 und 390 px verglichen. Neue Option an/aus, beide Richtungen, Tastaturbedienung und vorhandene Nachbaraktionen geprüft. Kopf-Rücksprung auf Desktop/Mobil erhalten. Kein vollständiger Rollen-Audit oder produktiver Schreibtest; unveränderte übrige Seitenbereiche und PDFs nicht neu visuell abgenommen.

## Upload und Rückweg

Nur diese zwei Laufzeitdateien in dieser Reihenfolge hochladen:

1. `app/Services/OfferFreightSaveService.php`
2. `app/Views/offers/freight.php`

Prüfsummen stehen in `frachtpreis-umrechnung-ab-upload.json`. Keine Migration oder Aktivierung erforderlich. Tests und Dokumentation sind keine Laufzeitabhängigkeiten. Vor Upload die beiden Serverdateien sichern; zum technischen Rückweg gemeinsam wiederherstellen. Bereits bewusst umgerechnete Preise werden durch einen Dateirückweg nicht rückgängig gemacht; keine Datenbank zurückspielen. Parallele Projektänderungen sind erhalten; die Uploadliste begrenzt einen allgemeinen Projektupload nicht automatisch.

## Offene Abnahme

Nach Nutzerupload normal neu laden und die ausgelieferte Checkbox auf Desktop/Mobil sowie die vorhandenen Aktionen prüfen. Der Agent kann diese Prüfung lesend durchführen. Ein produktiver Umrechnungstest bleibt einem ausdrücklich autorisierten Testfall vorbehalten. Abschlusskriterium: bereitgestellte Option erreicht das Zielsystem vollständig und ist dort bedienbar; bis dahin Status **bereitgestellt, nicht produktiv abgenommen**.
