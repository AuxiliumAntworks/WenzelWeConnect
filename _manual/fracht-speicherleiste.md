# Frachtmatrix: gemeinsame Speicherleiste

Stand: 08.10.2026. Lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Upload und Zielsystemabnahme offen.

## Verhalten und Umfang

Die Frachtmatrix verwendet unten das gemeinsame `w-block-save-dock` mit `wc-button--icon`: Schließen, Baustein speichern, Speichern und zur Übersicht, Speichern und weiter, Fertig/Speichern/weiter. Bearbeitungsstatus offen/fertig/übersprungen; Fertig setzt ausdrücklich complete. Reihenfolge, Aktionsfarben, Icons, Tooltips und 44-px-Klickflächen entsprechen dem vorhandenen Bausteinmuster. Status steht auf Desktop neben, mobil über den einzeiligen Icons.

Doppelte Speicherbuttons im Matrixkopf, bei den Grunddaten und in den Werkzeugflächen sowie der einzelne Weiter-Speicherbutton entfallen. „Matrixpflege“ entfernt. Rücksprung genau einmal über `page_back_action()` im Kopf; der zusätzliche Link „Zur Angebotsansicht“ entfällt zugunsten dieses Rücksprungs und der expliziten Schließen-/Speicheraktionen. Der Informationsabschnitt bleibt bestehen. Import, Löschen, Sortieren, Nummerieren, Preisumrechnung, Zonenänderung und Zeilenanlage behalten ihre vorhandenen separaten Aktionen.

Alle vier Speicheraktionen sind dem bestehenden `customerMatrixForm` zugeordnet, einschließlich externer Grunddaten und Statusauswahl. Status, Basisdaten und Preise werden in einer Transaktion geschrieben. Die neue Statusverarbeitung prüft die aktuelle gemeinsame Berechtigung und Angebots-/Bausteinzuordnung innerhalb der Transaktion erneut; globale Sysadmin-Berechtigung bleibt wirksam, Rollenansicht und fachliche Angebotssperren bleiben erhalten. Alte Formulare ohne Statusfeld ändern den Status nicht. Ohne vorhandene Matrix bleiben Import und bisherige Weiter-Navigation erhalten; es wird keine funktionslose Speicherleiste angezeigt. Kein neuer HTTP-Pfad, keine Schemaänderung oder neue Freigabe-/Versandaktion.

## Prüfungen und Grenzen

- Produktiven Ausgangsstand Angebot 658/Baustein 9021 lesend aufgenommen, Kopf-Rücksprung Desktop/Mobil geprüft. Betroffene Serverdateien und benötigtes Design-CSS vor Umsetzung und vor Bereitstellung per SFTP lesend verglichen: identisch zum Ausgangsstand. Neue Partial-View noch nicht auf dem Server vorhanden. Keine produktiven Daten geändert.
- Neue Tests `offer_freight_save_dock_test.php` und `offer_freight_save_dock_view_test.php`: Status/Grunddaten/Preise/Zeilenkennzeichnung, alle Speicherziele, Fertig-Status, ältere offene Formulare, ungültige Angaben, gesperrtes Konto, Sysadmin ohne Einzelrecht, Rollenentzug, normaler Benutzer, gesperrtes Angebot, fremder Baustein und Rollback bei Schreibfehlern. Bestehende Formularfelder/Zuordnungen im Vorher-Nachher-Vergleich unverändert.
- `offer_freight_save_dock_mariadb_test.php`: native vorbereitete SQL-Abfragen auf lokaler netzwerkloser MariaDB, eigene synthetische Datenbank; Status-/Preis-/Snapshot-Speicherung, Fertig-Ziel, Altformulare, Rollen und atomarer Rollback bestanden. Temporäre Datenbank anschließend entfernt. Start bei Bedarf über `bash tools/local-test/offer-price-mariadb.sh start`.
- Bestehende Navigation-, Zeilenkennzeichnung-, Matrixservice- und Snapshot-Isolationsregressionen sowie Syntax aller vier PHP-Dateien bestanden. Design-System-Audit bestanden. Grafikscanner ausgeführt: 468 bestehende Risikosignale im Gesamtbestand; keine neuen CSS-Regeln oder Assets.
- `offer_freight_new_structure_test.php` auf neue Partial-View angepasst; eine andere Erwartung an den Ausdruck zur zentralen Zeilenbezeichnung scheitert unverändert bereits im Ausgangsstand. Nicht als neue Regression oder vollständiger grüner Gesamtlauf ausgewiesen.
- Isolierte vollständige View mit synthetischen Daten, gemeinsamen Styles und Kopf bei 1440/390 px visuell geprüft; zusätzliche Leistenprüfung bei 320 px. Alle fünf Aktionen 44 × 44 px, mobil einzeilig ohne Seitenüberlauf. Status offen/fertig/übersprungen, lange Inhalte, leere Felder und Zustand ohne Matrix geprüft. Desktop-Feldpositionen relativ zur Grunddatenfläche sowie mobile Eingabegrößen gegenüber Ausgangsstand identisch. Tastaturfokus sichtbar. Browser blockierte den lokalen Formular-POST (`ERR_BLOCKED_BY_CLIENT`); tatsächliche Schreib-/Wiederladeprüfungen erfolgten deshalb über die echten PHP-Services in SQLite/MariaDB, Formularzuordnungen zusätzlich im Browser geprüft.
- Keine neue Layoutabnahme der unveränderten Import-/Werkzeugformulare oder PDF-Gestaltung; vorhandene abweichende Mehrspaltigkeit im Grunddatenformular bleibt außerhalb des Auftrags. Kein produktiver Schreibtest. Lokale visuelle Prüfung ersetzt nicht die Zielsystemabnahme.

## Upload

Nur die vier Laufzeitdateien aus `fracht-speicherleiste-upload.json` hochladen, in dieser Reihenfolge:

1. `app/Services/OfferFreightSaveService.php`
2. `app/Http/Controller/OfferSettingsController.php`
3. `app/Views/offers/freight-save-dock.php` (neu)
4. `app/Views/offers/freight.php`

Keine Migration, Aktivierung oder CSS-/JavaScript-Auslieferung nötig. Gemeinsame Styles wurden bereits im ausgelieferten Serverstand nachgewiesen. Tests/Dokumentation sind keine Laufzeitabhängigkeiten. Ein allgemeiner Projektupload würde außerdem parallele Änderungen erfassen; diese Liste bezeichnet ausschließlich dieses Paket.

Vor Upload die bisherigen drei Dateien sichern. Technischer Rückweg: diese gemeinsam wiederherstellen; neue Partial-View kann ungenutzt verbleiben. Gespeicherte Preise/Statuswerte bleiben gültig; keine Datenbank zurückspielen.

## Offene Zielsystemabnahme

Nach Nutzerupload normal neu laden und die Leiste, Statusanzeige, Tooltips, Kopf-Rücksprung sowie das Fehlen doppelter Speicherbuttons/Matrixpflege auf Desktop/Mobil lesend prüfen. Produktive Schreibtests nur mit konkret autorisiertem synthetischem Testfall. Abschlusskriterium: vollständiges Paket wird im Zielsystem korrekt angezeigt und bedient. Bis dahin **bereitgestellt, nicht produktiv abgenommen**.

## Nachtrag 08.10.2026 – Matrixaktionen unter der Tabelle

Auf Nutzerauftrag stehen „Nach Bezeichnung sortieren“ und „Matrix löschen“ neben „Neu nummerieren“ im bestehenden Werkzeugbereich unter der Matrix. Der Erklärungstext „Gewicht, Lademittel, Matrixdaten und Preise gelten für dieses Angebot und können hier angepasst werden.“ wurde entfernt. Gemeinsames `w-actions`-Muster im vorhandenen responsiven Grid: Desktop eine fluchtende Zeile mit Startwert und allen drei Aktionen, mobil drei 44-px-Aktionen untereinander. Formularzuordnung zu `customerMatrixForm`, Aktionswerte, `formnovalidate` und Löschbestätigung exakt erhalten. Keine Backend-/Assetänderung.

Aktueller produktiver Ausgangsstand lesend aufgenommen; View vor Umsetzung und Bereitstellung per SFTP identisch zum lokalen Ausgangsstand. PHP-Syntax, vorhandener Speicherleisten-Viewtest und Design-System-Audit bestanden; Grafikscanner ausgeführt. Betroffene Werkzeugfläche bei 1440 und 390 px visuell geprüft, Desktop-Bedienelemente fluchten, mobil kein horizontaler Seitenüberlauf. Rücksprung weiterhin im gemeinsamen Kopf. Keine echten Sortier-/Löschaktionen ausgelöst; reine Anordnungsänderung ohne erneute fachliche Schreibprüfung.

Für diesen Nachtrag nur `app/Views/offers/freight.php` erneut hochladen. Die vorherigen drei Paketdateien bleiben erforderlich, falls das erste Paket noch nicht vollständig hochgeladen wurde. Prüfsumme in `fracht-speicherleiste-upload.json` aktualisiert. Keine Migration. Status: lokal geprüft und bereitgestellt; Nutzerupload und produktive Abnahme dieser Korrektur offen.
