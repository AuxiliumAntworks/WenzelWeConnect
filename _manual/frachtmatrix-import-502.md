# Frachtmatriximport: 502 bei langen Fehlermeldungen

Stand 13.10.2026: lokal geprüft und im normalen Projektordner zum Nutzerupload bereitgestellt. Nicht hochgeladen oder produktiv abgenommen.

## Ursache und Änderung

Die geöffnete Produktivseite zeigte nginx „502 Bad Gateway“. Im lesend heruntergeladenen Proxy-Fehlerprotokoll stehen drei POST-Anfragen für Angebot 685, Baustein 9662 mit `upstream sent too big header while reading response header from upstream`. Keine operative Anfrage wurde zur Reproduktion erneut abgesendet. Die ausgelieferten Importdateien stimmen mit der gesicherten lokalen Ausgangsbasis überein.

`OfferFreightSaveService` schrieb bisher die vollständige Fehlerliste URL-kodiert in den Location-Header. Die synthetische Gegenprobe mit 120 ungültigen Preisen ergibt 13.093 Bytes allein für den Fehlertext. Der neue Regressionstest scheitert am Ausgangsstand genau an der zu langen Weiterleitung.

`OfferFreightImportFeedback` hält die vollständige Meldung in der bestehenden Sitzung. Die URL enthält nur eine zufällige 128-Bit-Referenz. Abruf ist an dieselbe Sitzung, Angebots-ID und Baustein-ID gebunden und verbraucht die Meldung einmalig. Zehn getrennte Rückmeldungen unterstützen parallele Tabs; ältere unaufgerufene Meldungen werden entfernt. Fehlende/verbrauchte Referenz oder fehlende Sitzung ergibt eine kurze allgemeine Meldung. Der vorhandene Eingabeentwurf bleibt unabhängig davon erhalten. Alte Weiterleitungen mit Klartextmeldung bleiben lesbar.

Die bestehende UIkit-Benachrichtigung einschließlich Position, Dauer, Beschriftung und Rücksprunganker bleibt erhalten. HTML-Zeichen werden auch im JavaScript-Alert-Ersatz sicher kodiert. Keine Änderung an Parserregeln, fachlichem Import, Transaktionen, Preisen, Berechtigungen, Design, Formularen oder Assets. Die tatsächliche fachliche Meldung des ursprünglichen Importversuchs ist aus dem nginx-Protokoll nicht ersichtlich; dieses Paket behebt den 502 beim Übermitteln der Meldung.

## Prüfungen

- `tests/offer_freight_import_feedback_test.php`: realer Handler mit 120 Parserfehlern; Weiterleitungsadresse unter 256 Zeichen, vollständige Meldungen und Entwurf, keine Datenänderung, Sitzungs-/Angebots-/Bausteingrenzen, parallele Tabs, alte Links, begrenzte Ablage und sichere Ausgabe von `</script>`-Text. Gegenprobe am Ausgangsstand erwartungsgemäß fehlgeschlagen.
- `tests/offer_freight_automatic_zone_test.php`: bestehender Requestpfad, Transaktionsrücknahme und Entwurf bestanden; Test liest die Meldung jetzt über den neuen Transport.
- `tests/freight_matrix_import_selection_test.php`: bestehende Parser-/Basis-/Layoutregressionen bestanden.
- `tests/offer_freight_import_price_basis_test.php`: isolierte, durch Instanzmarker und Datenbankparameter abgesicherte lokale MariaDB; FP/VP, Preise, Wiederholung, Snapshots, Dimensionen, Zonenwiederverwendung, fehlerhafte und alte Formulare bestanden.
- PHP-Syntax aller drei Laufzeitdateien und Klassenimportprüfung bestanden. Grafikprüfung unverändert gegenüber dem Ausgangsstand: 98 bestehende Risikosignale, keine neue globale Richtlinienkonformität behauptet.
- Tatsächliche View und gemeinsamer Seitenkopf in isolierter statischer Browser-Vorschau vor/nachher bei 1440 und 390 px verglichen: leer/befüllt, langer Ortsname, Meldung, gesamte Importfläche. Feldwerte und Feld-/Headerpositionen identisch; genau ein `page_back_action()` im Kopf, unverändertes Ziel. Gemeinsame UIkit-Meldung verwendet. Vorhandene lokale Formular-/Aktionsflächen wurden nicht umgestaltet. Kein CSS-/JS-Asset geändert, deshalb keine neue Asset-Version erforderlich.
- Zusätzlicher Paketländer-MariaDB-Test nicht ausgeführt: dessen gesonderte lokale Socket-Instanz ist nicht vorhanden. Kein Aufbau oder Löschen fremder Testdaten. Vollständige Rechte-, Angebots-/PDF-/Versandabläufe nicht erneut getestet, da unverändert.

## Upload und Rückweg

Nur diese Laufzeitdateien in der folgenden Reihenfolge hochladen:

1. `app/Services/OfferFreightImportFeedback.php` (neu)
2. `app/Views/offers/freight.php`
3. `app/Services/OfferFreightSaveService.php`

Die Reihenfolge hält den Übergang kompatibel: zuerst die Hilfsklasse und die auch alte Fehlermeldungen lesende View, zuletzt den neuen Schreiber. Keine Migration, Webserveranpassung, Wartungssperre oder Abmeldung nötig. Tests und Dokumentation sind lokale Übergabedateien. Manifest: `frachtmatrix-import-502-upload.json`.

Unmittelbar vor Bereitstellung beide geänderten Bestandsdateien nochmals lesend per SFTP abgeglichen: bytegleich zur gesicherten Ausgangsbasis; parallele lokale Änderungen ebenfalls unverändert. Isolierte Sicherung und Prüfstand: `/private/tmp/weconnect-freight-502-20261013`. Rohlogs bleiben geschützt dort und werden nicht ins Projekt oder Uploadpaket übernommen.

Nach Nutzerupload den geladenen Stand und die reguläre Rückkehr zur Importseite prüfen. Einen schreibenden Import auf dem operativen Angebot nicht allein zur Abnahme auslösen. Konkrete fachliche Eingabefehler anschließend anhand der wieder sichtbaren Meldung beurteilen. Produktive Abnahme ist offen; Abschlusskriterium: vollständiges Paket ausgeliefert und regulärer Import-/Fehlerrückkehrpfad im Zielsystem geprüft.

Für einen notwendigen Rückbau zunächst aktuellen Serverstand sichern, dann nur diese Änderungen unter Erhalt zwischenzeitlicher Arbeiten zurücknehmen: zuerst Schreiber, dann View. Hilfsklasse kann während laufender Requests liegen bleiben. Kein Datenbank-Restore; Sitzungsentwürfe nicht löschen. Der alte Headerfehler kehrt beim Rückbau zurück.

## Sicherheit und NIS2

Risikobezogener Umfang: Verfügbarkeit der Fehlerrückkehr, Vertraulichkeit von Importdetails in URLs/Proxylogs, sichere Wartung und nachvollziehbare Regression. Keine neuen Abhängigkeiten, externen Runtime-URLs, Zugangsdaten oder Berechtigungen. Authentifizierung/MFA, Live-Sysadmin, Mandantenzugriff und bestehende Schreibprüfungen bleiben im unveränderten Controllerpfad. Referenzen ersetzen keine Autorisierung.

Offizielle Grundlage: [NIS2, insbesondere Art. 20, 21 und 23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) und [österreichisches NISG 2026, geltende Fassung am 13.10.2026](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), insbesondere §§ 24–28 sowie Inkrafttreten/Übergänge nach § 51. RIS wurde erneut geprüft; EUR-Lex war beim Abruf durch eine JavaScript-Prüfung nicht textuell zugänglich. Betreiber-/Mandantenbetroffenheit und organisatorische Pflichten bleiben gesondert zu beurteilen; keine Konformitätsbehauptung. Betriebsverantwortliche bewerten Umfang/Wiederholung der Störung und etwaige Meldepflichten nach dem bestehenden Ablauf in `07-sicherheit-und-notfall.md`; der Code ersetzt diese Bewertung nicht.
