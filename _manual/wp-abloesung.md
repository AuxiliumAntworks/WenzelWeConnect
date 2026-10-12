# WP durch explizite Mengenstaffeln ablösen

Stand: 08.10.2026. Nutzerauftrag: WP-Funktion insgesamt ablösen, historische Daten erhalten. Isoliert lokal geprüft; elf PHP-Dateien im Projektordner zum Nutzerupload bereitgestellt. Upload und produktive Abnahme sind getrennte offene Schritte.

## Verhalten

- Neue WP-Zeilen und der Importmodus WP werden nicht mehr importiert. Die Fehlermeldung fordert eine konkrete Menge; die vorhandene Option „ab Menge“ im Angebot kennzeichnet die Staffel. Mengen und Preise werden nicht aus einer vorhergehenden Zeile geraten.
- Auch manuelles Anlegen einer WP-Zeile im Angebot und Umbenennen einer normalen Stammtarifzeile in WP werden abgewiesen. Ein abgewiesener Import verändert keine vorhandenen Matrixpreise, Positionen oder Snapshots.
- Bestehende WP-Zeilen, gespeicherte Preise und historische Kopier-/Wiederherstellungswege bleiben erhalten. Keine Datenmigration, keine Umdeutung von WP zu „ab x“. Bewusste normale Preisbearbeitung und bestehende Kopierwege bleiben verfügbar.
- Historische WP-Zeilen werden bei Preisumrechnung und Mengen-Neunummerierung unverändert ausgelassen. Der bisherige Faktor „vorherige Menge + 1“ entfällt. Die Checkbox „ab Menge“ steht bei historischen WP-Zeilen nicht mehr zur Verfügung; auch entsprechende Angaben aus älteren offenen Formularen werden ohne Änderung der WP-Beschriftung ignoriert.
- Automatisch ergänzte WP-Legenden entfallen bei neu erzeugten mPDF- und Native-PDF-Ausgaben. Die historischen WP-Zeilen selbst bleiben sichtbar. Archivierte bzw. bereits versendete PDF-Dateien werden nicht neu geschrieben. Manuell gespeicherte Bausteintexte werden nicht pauschal bereinigt.
- Normale Mengen, „ab“-Kennzeichnungen, FP-/VP-Importe, PLZ-Zuordnung und die Option „Ab Preise nicht mitberechnen“ bleiben erhalten. Die separate Umrechnungsdokumentation wird durch diese WP-Regel ergänzt.

## Bestandsaufnahme und Grenzen

Angebot 658 / Baustein 9021 produktiv ausschließlich lesend geprüft. Die gespeicherte Matrix hat 1–10 EUP, ab 11 EUP und ab 17 EUP. Auch das am 08.10.2026 frisch geöffnete PDF zeigt nur die EUP-Legende, keine WP-Zeile und keinen WP-Legendentext. Die Herkunft des vom Nutzer zuvor gesehenen PDF-Standes ist nicht belegt; keine Vermutung als Fehlerursache festgeschrieben.

Betroffene Serverdateien vor Umsetzung und unmittelbar vor Bereitstellung lesend per SFTP mit der lokalen Ausgangsbasis verglichen. Parallel vorhandene Projektänderungen bleiben erhalten. Keine operativen Angebote geändert, keine Freigabe, kein Versand und kein produktiver Schreibtest.

## Prüfungen

- Neue Regressionen `freight_wp_retirement_test.php` und `freight_wp_native_pdf_test.php`: WP-Ablehnung für alte/neue Importaufrufe, konkrete Mengen und unveränderte Preise, Erkennung historischer Varianten, Stammtarif-Schutz sowie erhaltene historische PDF-Zeilen ohne automatische Legende. Native-Ausgabe über die echte Renderer-Closure mit synthetischem äußeren Datenlader und echtem Matrixpfad/Textauszug geprüft. Der zusätzliche seltene Native-Fallbackzweig wurde statisch auf dieselbe Entfernung geprüft, nicht separat dynamisch erreicht.
- `offer_freight_conversion_skip_from_test.php`: native vorbereitete MariaDB-Abfragen auf einer lokalen, netzwerklosen Testinstanz mit eigener temporärer Datenbank. Beide Richtungen, ausgeschlossene ab-Zeilen, ältere/fehlerhafte Optionswerte, Null-/Negativpreise, vollständige Erhaltung der WP-Zeilen einschließlich Notiz/Akteur/Zeitstempel, Neunummerierung, alte Checkbox-POSTs, Ablehnung neuer WP-Zeilen und Import ohne Datenänderung. Nachbarangebote/-bausteine und Stammpreise erhalten; Wiederladen und Snapshots verglichen. Testdatenbank danach entfernt.
- Bestehende Importauswahl-, Europaletten-/Einwegpaletten-, LDM-, Einzelpreis- und Zonenblocktests bestanden. Matrixservice, Snapshot-Isolation, PDF-Datenservice/-Renderer, ab-Zeilen, Navigation, Struktur-/Monolith-Schranke, Speicherdock mit Rechte-/Kontosperr-/Rollbackfällen und Klonen geprüft. Beim Klon-Test bestehen die vorhandenen Meldungen zur unvollständigen Benachrichtigungs-Testtabelle; kein Laufzeitumbau dazu.
- Vollständige synthetische Angebots-PDFs mit zwei Matrizen einschließlich WP, FP/VP, Null-/Negativpreisen über Legacy- und Mandantenpfad erzeugt; vierseitige Ausgaben und HTML-Parität geprüft. Vorher-/Nachher-Seite visuell verglichen: nur der beauftragte automatische WP-Legendentext entfällt, Tabellen und historische Preise bleiben erhalten.
- Betroffene Frachtmatrix und Importvorschau in isolierten Browserhüllen mit tatsächlichen Views und gemeinsamen Styles bei 1440 und 390 px geprüft; Mengenkennzeichnung an/aus und Umrechnungsoptionen geprüft. Importhinweis der Tarifmatrix auf Desktop/Mobil geprüft. Bestehender Kopf-Rücksprung über `page_back_action()` bleibt erhalten. Keine CSS-/JavaScript-Datei geändert, daher keine neue Asset-Version erforderlich.
- Gemeinsame Tabellen-, Checkbox-, Hinweis- und Header-Muster beibehalten; Vorgaben aus `_docs/grafik-und-designregeln.md`, insbesondere Navigation, Formulare, Responsive Regeln und PDF-Regeln berücksichtigt. Design-System-Audit und Grafikscanner ausgeführt. Vorbestehende globale Risikomeldungen/Altgestaltungen nicht als Teil dieses Auftrags umgebaut. Keine allgemeine Designabnahme der gesamten Einstellungsseite behauptet.
- Alle elf Laufzeitdateien PHP-syntaxgeprüft. Der bestehende Native-Renderer meldet unter PHP 8.5 eine vorbestehende Nullable-Deprecation in `SimplePdf::text()`; nicht Teil dieses Pakets.

## Upload und Rückweg

Exakte relative Pfade, Reihenfolge und SHA-256-Prüfsummen: `wp-abloesung-upload.json`. Alle Paketdateien werden im normalen Projektordner an diesen Pfaden bereitgestellt. Nur diese elf Laufzeitdateien zusammengehörig hochladen; Dokumentation und Tests sind keine zusätzlichen Laufzeitabhängigkeiten.

Zuerst `OfferFreightRowLabelService.php` (neue gemeinsam verwendete Prüfmethoden), danach `FreightMatrixParser.php`, danach `FreightMatrixImportService.php`. Der Parser muss vor dem Importservice ausgetauscht werden, damit alte WP-Importe auch während eines dateiweisen Uploads abgewiesen werden. Weitere Reihenfolge laut Manifest. Die bisherigen WP-Legendenmethoden bleiben als wirkungslose Kompatibilität für ältere Aufrufer während des Uploads bestehen. Keine neue Betriebsfreigabe, Migration, allgemeine Schreibsperre oder Abmeldung erforderlich.

Vor Upload die elf Serverdateien sichern. Technischer Rückweg: diese zusammengehörigen Dateien wiederherstellen; keine Datenbank zurückspielen. Zwischenzeitliche normale Bearbeitungen bleiben gespeichert. Der Nutzer führt den Upload selbst aus.

## Offene Abschlusskriterien

Status: lokal geprüft und nach Paketbereitstellung **bereitgestellt, nicht hochgeladen und nicht produktiv abgenommen**. Nach Nutzerupload normal neu laden, tatsächlich ausgelieferte Fracht-/Importansichten auf Desktop/Mobil und das aktuelle Angebots-PDF lesend prüfen. Keine operativen WP- oder Preisänderungen als Test. Erst danach die Zielsystemabnahme als erledigt markieren.
