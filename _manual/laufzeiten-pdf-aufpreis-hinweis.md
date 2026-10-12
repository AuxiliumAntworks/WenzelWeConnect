# Weitere Laufzeiten: Aufpreis und Hinweis rechtsbündig

Stand 09.10.2026: lokal geprüft, im Projektordner zum Nutzerupload bereitgestellt. Upload und produktive Abnahme offen.

## Folgekorrektur vom 09.10.2026

Nutzerpräzisierung: Bei weiteren Laufzeiten steht ausschließlich der Betrag (z. B. `€ 23,92`) in normaler Schrift, nicht fett, in der ersten Zeile. Die Einheit (`je Lieferung`, entsprechend auch andere Einheiten) folgt kleiner darunter. Vorhandene zusätzliche Hinweise folgen weiterhin in kleiner Schrift. Prozentbasis und Mindestbetrag bleiben vollständig erhalten. Zudem sind jetzt ausdrücklich auch die Preisspalte und der zugehörige Kopf der normalen Zusatzleistungen rechtsbündig, über die vorhandene zentrale Klasse `pdf-table-numeric`. Deren übrige Preisformatierung bleibt erhalten.

Erneut isoliert umgesetzt und mit dem aktuellen Serverstand vor/nach den Prüfungen lesend abgeglichen. Beide Serverdateien entsprechen dem Ausgangsstand. Regression auf zehn Preisarten erweitert: Betrag/Einheit getrennt, Preisinhalt unverändert, fehlende Hinweise ohne Leerzeile, beide Mandanten-/Bestandspfade und rechtsbündige Zusatzleistungen. Service-Renderer-, Laufzeitlayout- und Mandanten-Serviceprüfungen bestanden. Neue mPDF-Probe visuell einschließlich langer Inhalte, Seitenumbrüche und schmaler A4-Ansicht geprüft; rechte Kanten von Betrag und Einheit zusätzlich aus PDF-Koordinaten verglichen. Bestehende SimplePdf-Deprecation unverändert. Webnavigation und Browserassets weiterhin unberührt.

Die beiden Dateien im bisherigen Uploadmanifest sind aktualisiert und müssen erneut gemeinsam übertragen werden. Keine Migration. Nutzerupload und Prüfung der neuen Ausgabe im Zielsystem bleiben offen.

## Ursprünglicher Umfang

Ausschließlich die Preisspalte der PDF-Tabelle „Weitere Laufzeiten“: Aufpreis in der ersten Zeile, Hinweis einschließlich vorhandenem Leistungsbezug darunter, normalgewichtig mit 80 % der Preis-Schriftgröße. Beide Zeilen und die bestehende Spaltenüberschrift rechtsbündig. Lange Hinweise umbrechen innerhalb derselben Spalte. Gemeinsame Service-PDF-View und zentrale PDF-Styles, Orientierung an `pdf.table.numeric` und der Kleintexthierarchie der PDF-Musterseite. Die parallel bereitgestellte Korrektur des linken Tabellenrands bleibt erhalten.

Preisberechnung, Mindestbetrag, Texte, gespeicherte Leistungsbezüge, übrige Zusatzleistungen und gewählte Hauptlaufzeit erhalten. Beide HTML-PDF-Pfade verwenden dieselbe View; gespeicherte Mandantenstände lösen keine zusätzlichen Live-Katalogabfragen aus. Der native SimplePdf-Fallback behält seine vorhandene Klartextdarstellung mit vollständigen Werten und Hinweisen.

Keine Webformular-/Navigationsänderung; Rücksprung-Check vor/nach: kein betroffener Seitenkopf. Keine CSS-/JS-Browserassets, Cacheversion, Migration oder Aktivierung erforderlich. Nur neu erzeugte PDFs ändern sich; Archive bleiben erhalten.

## Prüfung

- Aktuellen PDF-Tab von Angebot 658, Seite 3, sowie PDF-Musterreferenz lesend aufgenommen. Betroffene Serverdateien zweimal per SFTP ausschließlich gelesen. Beim ersten Abgleich unterschied sich die gemeinsame View nur durch die bereits bereitgestellte linke Randausrichtung; beim abschließenden Abgleich waren alle vier geprüften Serverdateien identisch zum lokalen Ausgangsstand.
- Isolierte Arbeitskopie und synthetische SQLite-Fixtures. Keine operative Speicherung, Freigabe, Versand oder Serveränderung.
- PHP-Syntax und neue Regression `tests/offer_transit_price_note_test.php`: beide PDF-Pfade, Preisarten, Mindestbetrag, Escaping, leere Hinweise, Inklusivleistung, gespeicherte Referenzen ohne Live-Lesen und Fallback bestanden.
- Bestehende Laufzeit-Layout-, Service-Renderer-, weitere-Laufzeiten- und Mandanten-PDF-Serviceprüfungen bestanden. Anfangs fehlende Assets in der isolierten Kopie ergänzt; betroffener Renderer-Test danach erfolgreich.
- Vorher-/Nachher-Probe sowie sechs mPDF-Seiten mit langen Hinweisen und wiederholten Tabellenköpfen visuell geprüft; A4-Ausgabe auch auf 390 Pixel Breite betrachtet. Native PDF gerendert und geprüft. Unbeteiligte Zusatzleistungs-HTML bytegleich zum Ausgangsstand.
- Grafik-Richtliniencheck: bestehende projektweite Risikosignale, keine in den zwei geänderten Views. Bestehende PHP-8.5-Deprecation in `SimplePdf::text()` unverändert.

## Upload und offener Abschluss

Beide Dateien aus `laufzeiten-pdf-aufpreis-hinweis-upload.json` gemeinsam hochladen: zuerst `app/Views/offers/pdf/styles.php`, danach `app/Views/offers/service-options/pdf.php`. Vorher Serverdateien sichern. Rückweg: nur diese Dateien aus der Sicherung wiederherstellen, keine Datenbankrücksicherung.

Offen: Nutzerupload und anschließende Prüfung der tatsächlich neu erzeugten Ziel-PDF im vollständigen Angebot. Abschlusskriterium: Preis oben, kleinerer Hinweis darunter, beide rechtsbündig, vollständige Inhalte und saubere Seitenumbrüche. Keine produktiven Teständerungen allein zur Prüfung durchführen.
