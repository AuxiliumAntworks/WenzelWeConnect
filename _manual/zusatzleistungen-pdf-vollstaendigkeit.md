# Vollständige Zusatzleistungsangaben im PDF

Stand 08.10.2026: Mindestbetragskorrektur isoliert geprüft und zum Nutzerupload bereitgestellt. B2C-Ergänzung in Angebot 658 nach ausdrücklicher Nutzerbestätigung bereits über den bestehenden Formularweg gespeichert und im produktiven PDF kontrolliert.

## Befund und Umfang

Angebot 658, Baustein 9023: Die Nachnahmeprovision enthält den gespeicherten Preis `1.00`, Modus `percent` und Mindestbetrag `15.00`. Der gemeinsame Preisrenderer berücksichtigte Mindestbeträge ausschließlich für `percent_freight`. Nun gibt er auch für `percent` den gespeicherten Mindestbetrag aus: „1,00 % je Lieferung, mind. € 15,00“. Bestehende Preisreferenzen, Anfrage-/Leerpreisverhalten und enthaltene Leistungen bleiben unverändert. Keine Neubewertung oder Änderung gespeicherter Preise.

Die B2C-Position enthielt weder Preisreferenz noch Beschreibung. Nach Nutzerentscheidung „Auch den B2C-Hinweis ergänzen“ wurde ausschließlich ihre Beschreibung auf „zzgl. Telefonisches Aviso“ gesetzt. Kein Katalog-Neuimport. Nach Speichern/Wiederladen war dies die einzige Abweichung in den verglichenen Zusatzleistungs-/weiteren Laufzeitformularwerten. Das neu geladene produktive PDF zeigt den Hinweis unter dem B2C-Titel auf Seite 3; weiterhin elf Seiten. Kein Versand oder Statuswechsel ausgelöst. Angebot 666 bleibt unberührt.

## Upload und Rückweg

Nur `app/Views/OfferServiceOptionsRenderer.php` aus `zusatzleistungen-pdf-vollstaendigkeit-upload.json` hochladen. Vorher Serverfassung sichern und zwischenzeitliche Änderungen vergleichen. Keine Migration, Aktivierung oder neue Assets für diese Mindestbetragskorrektur. Danach das PDF von Angebot 658 normal neu laden und „mind. € 15,00“ prüfen. Der B2C-Hinweis ist bereits ohne diesen Upload sichtbar.

Während der Bearbeitung wurde parallel die Unterstützung für „je Aviso“ und „je Zeitfensterbuchung“ im Projektordner bereitgestellt. Beide Zweige sind in der gemeinsamen Rendererdatei erhalten und ihre Regressionen mitgeprüft. Der Renderer-Hash in `zusatzleistungen-parameter-upload.json` wurde entsprechend aktualisiert. Das eigenständige Parameterpaket einschließlich seiner Migration bleibt ein separater Umfang; allein die Mindestbetragskorrektur benötigt diese Migration nicht.

Rückweg: ausschließlich die Mindestbetragsänderung zurücknehmen oder eine passende gesicherte Rendererfassung verwenden, ohne zwischenzeitliche Parameteränderungen zu verlieren. Kein Datenbankrestore. Den ausdrücklich ergänzten B2C-Text bei einer technischen Rücknahme erhalten.

## Nachweise und Grenzen

- Isolierte Arbeitskopie: `/private/tmp/weconnect-service-pdf-completeness-20261008`; SQLite-Testdaten, keine produktiven Testdatenänderungen.
- Serverdateien vor Umsetzung und vor Bereitstellung per SFTP mit strikter Hostschlüsselprüfung ausschließlich gelesen. Renderer-Serverfassung unverändert zur Ausgangsbasis; parallele lokale Änderungen separat übernommen und erneut geprüft.
- Fehlerreproduktion gegen Ausgangsrenderer: neuer Regressionstest scheitert gezielt am fehlenden Prozent-Mindestbetrag; mit Korrektur bestanden.
- `tests/offer_service_pdf_minimum_test.php`: Prozent-/Frachttarifminimum, leere/Null-/Kommawerte, Preisreferenzen, enthaltene Leistungen, Anfragepreise, SQLite-Speichern/Wiederladen, Legacy- und Mandanten-PDF sowie SimplePdf-Text.
- Bestehende Renderer-, B2C-, Katalogübernahme-, Mandanten-PDF-/Staffel-, Buchungs- und neue Aviso-/Zeitfensterparameterregressionen bestanden. PHP-Syntax bestanden. Unveränderte PHP-8.5-Deprecation in `SimplePdf::text()` bei PDF-Probeerzeugung.
- Drei synthetische PDF-Proben (Legacy-mPDF, Mandanten-mPDF, SimplePdf) vollständig als PNG gerendert und visuell geprüft: vollständige Texte, keine Überlagerung/Abschneidung, vorhandene kompakte 50:50-Tabelle bzw. native Textdarstellung erhalten. PDF-Regeln aus `_docs/grafik-und-designregeln.md`, Abschnitt „PDF- und Grafikregeln“, berücksichtigt. Keine CSS-/Layoutänderung.
- B2C vor/nach Speicherung im tatsächlichen PDF auf Desktop kontrolliert. Eine Mobilprüfung des nativen Chrome-PDF-Viewers war nicht möglich: die 390-px-Viewportvorgabe wurde dort nicht übernommen und anschließend zurückgesetzt. Kein mobiler Prüfnachweis behauptet.
- Gemeinsamer Kopf-Rücksprung im verwendeten Angebotseditor vor/nach Speicherung vorhanden. Keine Formular-/Navigationsdatei geändert. Bestehende Editorhilfe und JavaScript-Kopfpreisvorschau beschränken die Mindestbetragsanzeige weiterhin auf `percent_freight`; diese Formularanzeige liegt außerhalb der hier beauftragten PDF-Korrektur.

## Offene Arbeitsliste

- **Mindestbetrag bereitgestellt, nicht hochgeladen:** Nutzerupload der einen PHP-Datei ausstehend.
- **Produktive Mindestbetragsabnahme offen:** Abschlusskriterium ist der sichtbare Betrag „mind. € 15,00“ im normal neu geladenen PDF von Angebot 658 nach Upload, ohne Änderung seiner Preise.
- **B2C-Ergänzung produktiv bestätigt:** gespeicherte Beschreibung und PDF-Sichtprüfung abgeschlossen.
