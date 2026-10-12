# Zusatzleistungen: Betrag und Hinweis wie Laufzeiten

Stand 09.10.2026: lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Upload und produktive Abnahme offen.

## Umfang

In der PDF-Tabelle Zusatzleistungen steht der Betrag normalgewichtig in einer eigenen Zeile, die Einheit kleiner darunter: `€ 1,20` / `je Aviso`. Weitere Hinweise folgen ebenfalls kleiner. Bestehende Rechtsausrichtung, Preise, Mindestbeträge, Referenzen, Beschreibungen, Länder, Inklusivleistungen und Staffelzeilen bleiben erhalten. Gemeinsame View für Bestands- und Mandanten-PDF; vorhandene Klassen `transit-price-amount` und `transit-price-note` wiederverwendet. Keine neuen CSS-/JS-Assets, Migration oder Aktivierung. Historische PDFs werden nicht verändert. Der native Fallback behält seine vollständige Klartextdarstellung.

## Prüfung

- Aktuelles Angebots-PDF 658 auf Seiten 3/4 lesend geprüft: Laufzeiten bereits getrennt, Zusatzleistungen noch einzeilig/fett. Betroffene View und vorhandene Styles vor Umsetzung und vor Bereitstellung per SFTP ausschließlich gelesen, jeweils identisch zum lokalen Ausgangsstand.
- Isolierte Kopie unter `/private/tmp/weconnect-additional-price-lines-20261009`, synthetische SQLite-Fixtures; keine produktiven Daten-/Versandaktionen.
- PHP-Syntax sowie Preis-/Hinweis-, Service-Renderer-, Laufzeitlayout- und Mandanten-Service-/Dokumentregressionen bestanden. Preisregression auf Zusatzleistungen erweitert: zehn Preisarten, Mindestbeträge, Betrag/Einheit, Escaping, gespeicherte Referenzen ohne Live-Kataloglesen und Klartextfallback. Bestehende einzeilige Testerwartung entsprechend dem Auftrag aktualisiert.
- Fünfseitige mPDF-Probe beider Ausgabewege visuell geprüft, einschließlich langer Hinweise, wiederholter Köpfe, leerer Preise und Inklusivleistungen; schmale A4-Ansicht mit 390 Pixel Breite ebenfalls betrachtet. Native Referenz-PDF geprüft. Bestehende SimplePdf-PHP-8.5-Deprecation unverändert.
- Grafik-Richtliniencheck: bestehende projektweite Risikosignale; Änderung ausschließlich an der Auswahl des vorhandenen Preismusters, keine neuen Stile. Richtlinienabschnitte PDF-Elementnamen/Tabellen/Fracht und Laufzeiten berücksichtigt.
- Rücksprung-Check vor/nach: keine Webseite, Navigation oder Formularfläche betroffen; kein Seitenkopf zu ändern. Keine Browserasset-/Cacheänderung.

## Upload und Abschluss

Nur `app/Views/offers/service-options/pdf.php` hochladen, siehe `zusatzleistungen-preis-hinweis-upload.json`. Vor Upload Serverdatei sichern; Rückweg durch Wiederherstellung dieser Datei, keine Datenbankrücksicherung. Die vorhandenen Laufzeiten-Styles sind bereits auf dem abgeglichenen Server vorhanden.

Offen: Nutzerupload und anschließende Prüfung einer neu erzeugten PDF im Zielsystem. Abschlusskriterium: Zusatzleistungspreise wie Laufzeiten mit Betrag oben, kleinerer Einheit/Hinweis darunter, rechtsbündig und vollständig, ohne Überlagerungen oder verlorene Inhalte. Die lokale Prüfung ersetzt diese produktive Abnahme nicht.
